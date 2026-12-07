-- ============================================================================
-- NEO PHOTO — Shift pagi dan siang
-- Untuk MariaDB 10.11 (produksi). Lanjutan dari 2026_12_07_absensi_outlet.sql,
-- jadi jalanin yang itu dulu kalau belum.
--
-- Yang berubah: jam masuk tidak lagi diatur per karyawan, tapi per shift.
-- Kolom shift_start dan late_tolerance_minutes di users dibuang dan diganti
-- shift_id. Kalau sudah ada karyawan yang jam masuknya diisi, nilainya
-- dipindah dulu ke shift terdekat sebelum kolomnya dibuang, jadi tidak ada
-- jadwal yang hilang.
--
-- Script ini aman diulang. Backup dulu:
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

-- ── 2. Kolom shift_id di users ──────────────────────────────────────────────

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `shift_id` BIGINT UNSIGNED NULL AFTER `role`;

ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `users_shift_id_index` (`shift_id`);

-- Foreign key tidak pakai IF NOT EXISTS karena MariaDB tidak mendukungnya.
-- Kalau constraint-nya sudah ada, baris ini error "Duplicate key name" dan
-- boleh dilewati — tidak ada yang rusak.
ALTER TABLE `users`
  ADD CONSTRAINT `users_shift_id_foreign`
  FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE SET NULL;

-- ── 3. Pindahkan jadwal yang sudah ada ──────────────────────────────────────
-- Tiap karyawan diarahkan ke shift yang jam masuknya paling dekat dengan
-- shift_start lamanya. Kalau kolom shift_start sudah tidak ada, MariaDB akan
-- menolak baris ini dengan "Unknown column" — itu berarti langkahnya sudah
-- pernah jalan, lewati saja.

UPDATE `users` AS `u`
SET `u`.`shift_id` = (
  SELECT `s`.`id` FROM `shifts` AS `s`
  ORDER BY ABS(TIME_TO_SEC(`s`.`jam_masuk`) - TIME_TO_SEC(`u`.`shift_start`))
  LIMIT 1
)
WHERE `u`.`shift_start` IS NOT NULL
  AND `u`.`shift_id` IS NULL;

-- Karyawan yang belum punya jadwal dikasih shift pagi sebagai titik awal.
UPDATE `users`
SET `shift_id` = (SELECT `id` FROM `shifts` WHERE `nama` = 'Pagi' LIMIT 1)
WHERE `role` = 'karyawan' AND `shift_id` IS NULL;

-- ── 4. Buang kolom lama ─────────────────────────────────────────────────────

ALTER TABLE `users`
  DROP COLUMN IF EXISTS `shift_start`,
  DROP COLUMN IF EXISTS `late_tolerance_minutes`;

-- ── 5. Catat migration ──────────────────────────────────────────────────────

SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES
  ('2026_12_07_234000_create_shifts_table', @batch);

-- ── 6. Cek hasilnya ─────────────────────────────────────────────────────────
-- SELECT * FROM `shifts`;
-- SELECT u.`name`, u.`email`, u.`outlet`, s.`nama` AS shift, s.`jam_masuk`
--   FROM `users` u LEFT JOIN `shifts` s ON s.`id` = u.`shift_id`
--  WHERE u.`role` = 'karyawan';
