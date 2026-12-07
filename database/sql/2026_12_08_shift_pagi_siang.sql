-- ============================================================================
-- NEO PHOTO — Shift pagi/siang + catatan pulang
-- Untuk MariaDB 10.11 (produksi). Lanjutan dari 2026_12_07_absensi_outlet.sql
-- dan 2026_12_08_hotfix_kolom_foto_absen.sql, jadi jalanin keduanya dulu
-- kalau belum.
--
-- Yang berubah:
--   1. Ada tabel `shifts` berisi Pagi (09:00) dan Siang (15:00).
--   2. Shift menempel di sesi absen, bukan di akun: karyawan memilih sendiri
--      pagi atau siang setiap kali absen masuk. Jadi kolomnya di `attendances`,
--      bukan di `users`.
--   3. Kolom `shift_start` dan `late_tolerance_minutes` di `users` dibuang.
--      Kalau sudah ada karyawan yang jam masuknya diisi, absen lamanya
--      diberi shift terdekat dulu supaya rekap lama tidak jadi kosong.
--   4. Ada kolom `clock_out_note`: catatan bebas yang diisi karyawan saat
--      absen pulang.
--
-- Jalanin SETELAH kode barunya ter-deploy. Kalau dijalanin lebih dulu,
-- `shift_start` keburu hilang sementara kode lama masih membacanya.
--
-- Script ini aman diulang: semua langkahnya dicek dulu, jadi tidak ada baris
-- yang perlu dilewati manual. Backup dulu:
--   mysqldump -u <user> -p <nama_database> > backup-sebelum-shift.sql
-- ============================================================================

-- ── 1. Tabel shift ──────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `shifts` (
  `id`              BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `nama`            VARCHAR(255)      NOT NULL,
  `jam_masuk`       TIME              NOT NULL,
  `toleransi_menit` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `is_active`       TINYINT(1)        NOT NULL DEFAULT 1,
  `created_at`      TIMESTAMP         NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP         NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `shifts_nama_unique` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jamnya bisa diubah nanti dari /dashboard/absensi, tidak perlu lewat SQL.
INSERT IGNORE INTO `shifts` (`nama`, `jam_masuk`, `toleransi_menit`, `is_active`, `created_at`, `updated_at`) VALUES
  ('Pagi',  '09:00:00', 10, 1, NOW(), NOW()),
  ('Siang', '15:00:00', 10, 1, NOW(), NOW());

-- ── 2. Kolom shift_id dan catatan di attendances ────────────────────────────

ALTER TABLE `attendances`
  ADD COLUMN IF NOT EXISTS `shift_id`       BIGINT UNSIGNED NULL AFTER `outlet`,
  ADD COLUMN IF NOT EXISTS `clock_out_note` VARCHAR(500)    NULL AFTER `clock_out_photo_path`;

ALTER TABLE `attendances`
  ADD INDEX IF NOT EXISTS `attendances_shift_id_index` (`shift_id`);

-- ADD CONSTRAINT tidak punya IF NOT EXISTS di MariaDB, jadi dicek dulu ke
-- information_schema. Kalau foreign key-nya sudah ada, blok ini tidak
-- melakukan apa-apa dan tidak memunculkan error, jadi script tetap aman
-- dijalankan berulang.
SET @fk_sudah_ada := (
  SELECT COUNT(*)
    FROM `information_schema`.`TABLE_CONSTRAINTS`
   WHERE `CONSTRAINT_SCHEMA` = DATABASE()
     AND `TABLE_NAME`        = 'attendances'
     AND `CONSTRAINT_NAME`   = 'attendances_shift_id_foreign'
);

SET @buat_fk := IF(@fk_sudah_ada = 0,
  'ALTER TABLE `attendances`
     ADD CONSTRAINT `attendances_shift_id_foreign`
     FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE SET NULL',
  'DO 0'
);

PREPARE pernyataan FROM @buat_fk;
EXECUTE pernyataan;
DEALLOCATE PREPARE pernyataan;

-- ── 3. Beri shift untuk absen yang sudah tercatat ───────────────────────────
-- Absen lama diarahkan ke shift yang jam masuknya paling dekat dengan
-- shift_start karyawannya.
--
-- Kolom shift_start dibuang di langkah 4, jadi pada jalan kedua kolom itu
-- sudah tidak ada dan UPDATE-nya akan error "Unknown column". Karena itu
-- keberadaan kolomnya dicek dulu: kalau sudah hilang, blok ini tidak
-- melakukan apa-apa dan tidak memunculkan error.

SET @ada_shift_start := (
  SELECT COUNT(*)
    FROM `information_schema`.`COLUMNS`
   WHERE `TABLE_SCHEMA` = DATABASE()
     AND `TABLE_NAME`   = 'users'
     AND `COLUMN_NAME`  = 'shift_start'
);

SET @pindah_jadwal := IF(@ada_shift_start = 1,
  'UPDATE `attendances` AS `a`
     JOIN `users` AS `u` ON `u`.`id` = `a`.`user_id`
      SET `a`.`shift_id` = (
            SELECT `s`.`id` FROM `shifts` AS `s`
             ORDER BY ABS(TIME_TO_SEC(`s`.`jam_masuk`) - TIME_TO_SEC(`u`.`shift_start`))
             LIMIT 1
          )
    WHERE `u`.`shift_start` IS NOT NULL
      AND `a`.`shift_id` IS NULL',
  'DO 0'
);

PREPARE pernyataan FROM @pindah_jadwal;
EXECUTE pernyataan;
DEALLOCATE PREPARE pernyataan;

-- Sisanya diarahkan ke shift yang paling dekat dengan jam masuk aslinya.
UPDATE `attendances` AS `a`
SET `a`.`shift_id` = (
  SELECT `s`.`id` FROM `shifts` AS `s`
  ORDER BY ABS(TIME_TO_SEC(`s`.`jam_masuk`) - TIME_TO_SEC(TIME(`a`.`clock_in_at`)))
  LIMIT 1
)
WHERE `a`.`shift_id` IS NULL;

-- ── 4. Buang kolom lama di users ────────────────────────────────────────────
-- Termasuk shift_id kalau versi sebelumnya sempat dijalankan: shift sekarang
-- hanya ada di attendances.

ALTER TABLE `users`
  DROP FOREIGN KEY IF EXISTS `users_shift_id_foreign`;

ALTER TABLE `users`
  DROP COLUMN IF EXISTS `shift_id`,
  DROP COLUMN IF EXISTS `shift_start`,
  DROP COLUMN IF EXISTS `late_tolerance_minutes`;

-- ── 5. Catat migration ──────────────────────────────────────────────────────

SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES
  ('2026_12_07_234000_create_shifts_table', @batch),
  ('2026_12_08_000100_add_clock_out_note_to_attendances_table', @batch);

-- ── 6. Cek hasilnya ─────────────────────────────────────────────────────────
-- SELECT * FROM `shifts`;
-- SELECT a.`clock_in_at`, u.`name`, s.`nama` AS shift, a.`late_minutes`,
--        a.`clock_out_note`
--   FROM `attendances` a
--   JOIN `users` u  ON u.`id` = a.`user_id`
--   LEFT JOIN `shifts` s ON s.`id` = a.`shift_id`
--  ORDER BY a.`clock_in_at` DESC LIMIT 20;
