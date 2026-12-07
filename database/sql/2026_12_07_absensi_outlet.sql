-- ============================================================================
-- NEO PHOTO — Absensi karyawan + tabel outlet
-- Untuk MariaDB 10.11 (produksi). Jalankan sekali, urut dari atas.
--
-- Cara jalanin di Plesk:
--   Databases > pilih database > phpMyAdmin > tab SQL > paste > Go
-- Atau dari terminal:
--   mysql -u <user> -p <nama_database> < 2026_12_07_absensi_outlet.sql
--
-- Script ini aman diulang: semua pakai IF NOT EXISTS / INSERT IGNORE.
-- Backup dulu sebelum jalanin:
--   mysqldump -u <user> -p <nama_database> > backup-sebelum-absensi.sql
-- ============================================================================

-- ── 1. Tabel outlet ─────────────────────────────────────────────────────────
-- Daftar cabang. Yang tutup ditandai is_active = 0, bukan dihapus, supaya
-- riwayat order dan absen lama tetap kebaca.

CREATE TABLE IF NOT EXISTS `outlets` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama`       VARCHAR(255)    NOT NULL,
  `is_active`  TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP       NULL DEFAULT NULL,
  `updated_at` TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `outlets_nama_unique` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `outlets` (`nama`, `is_active`, `created_at`, `updated_at`) VALUES
  ('Blok-M',          1, NOW(), NOW()),
  ('Gandaria City',   1, NOW(), NOW()),
  ('Neo Soho',        0, NOW(), NOW()),
  ('Kota Kasablanka', 0, NOW(), NOW());

-- ── 2. Kolom baru di tabel users ────────────────────────────────────────────
-- `role`  : 'karyawan' buat akun absen. Akun kasir dan admin dibiarkan NULL,
--           jadi tidak ada akun lama yang berubah perilakunya.
-- `outlet`: kolom lama, dipakai mengikat karyawan ke outlet (isi sama dengan
--           outlets.nama). Untuk akun admin isinya tetap 'admin'/'superadmin'/
--           'marketing' seperti sekarang.

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `role`                   VARCHAR(255)     NULL     AFTER `outlet`,
  ADD COLUMN IF NOT EXISTS `shift_start`            TIME             NULL     AFTER `role`,
  ADD COLUMN IF NOT EXISTS `late_tolerance_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `shift_start`,
  ADD COLUMN IF NOT EXISTS `is_active`              TINYINT(1)       NOT NULL DEFAULT 1 AFTER `late_tolerance_minutes`;

ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `users_role_index` (`role`);

-- ── 3. Tabel absensi ───────────────────────────────────────────────────────
-- Satu baris = satu sesi kerja: absen masuk mengisi clock_in_*, absen pulang
-- mengisi clock_out_*. `outlet` disimpan sebagai salinan saat absen, supaya
-- riwayat tidak berubah kalau karyawannya dipindah outlet.

CREATE TABLE IF NOT EXISTS `attendances` (
  `id`                 BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`            BIGINT UNSIGNED  NOT NULL,
  `outlet`             VARCHAR(255)     NULL,
  `clock_in_at`        TIMESTAMP        NOT NULL,
  `clock_in_lat`       DECIMAL(10,7)    NULL,
  `clock_in_lng`       DECIMAL(10,7)    NULL,
  `clock_in_accuracy`  INT UNSIGNED     NULL,
  `clock_in_photo_path` VARCHAR(255)    NULL,
  `clock_out_at`       TIMESTAMP        NULL DEFAULT NULL,
  `clock_out_lat`      DECIMAL(10,7)    NULL,
  `clock_out_lng`      DECIMAL(10,7)    NULL,
  `clock_out_accuracy` INT UNSIGNED     NULL,
  `clock_out_photo_path` VARCHAR(255)   NULL,
  `late_minutes`       SMALLINT UNSIGNED NULL,
  `created_at`         TIMESTAMP        NULL DEFAULT NULL,
  `updated_at`         TIMESTAMP        NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `attendances_user_id_clock_in_at_index` (`user_id`, `clock_in_at`),
  KEY `attendances_clock_in_at_index` (`clock_in_at`),
  KEY `attendances_outlet_index` (`outlet`),
  CONSTRAINT `attendances_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. Catat migration biar artisan nggak jalanin ulang ────────────────────
-- Kalau nanti `php artisan migrate` dipanggil di produksi, tiga baris ini
-- bikin Laravel nganggep migration-nya sudah jalan.

SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES
  ('2026_12_07_220225_create_outlets_table',               @batch),
  ('2026_12_07_220226_add_role_and_shift_to_users_table',   @batch),
  ('2026_12_07_220227_create_attendances_table',            @batch),
  ('2026_12_07_225222_add_photo_columns_to_attendances_table', @batch);

-- ── 5. Bikin akun karyawan (opsional, bisa juga lewat dashboard) ───────────
-- Lebih enak lewat /dashboard/absensi karena password otomatis di-hash.
-- Kalau mau lewat SQL, password HARUS hash bcrypt, bukan teks biasa.
-- Bikin hash-nya di server:
--   php artisan tinker --execute 'echo bcrypt("passwordbaru");'
--
-- INSERT INTO `users`
--   (`name`, `email`, `password`, `outlet`, `role`, `shift_start`,
--    `late_tolerance_minutes`, `is_active`, `created_at`, `updated_at`)
-- VALUES
--   ('Budi', 'budi@neophoto.id', '$2y$12$GANTI_DENGAN_HASH_BCRYPT',
--    'Blok-M', 'karyawan', '09:00', 10, 1, NOW(), NOW());

-- ── 6. Folder foto absen ───────────────────────────────────────────────────
-- Foto selfie disimpan di luar docroot, di storage/app/private/absen.
-- Laravel bikin foldernya sendiri, asal `storage` bisa ditulis. Di Plesk,
-- jalanin ini sekali dari terminal (ganti <domain>):
--
--   cd /var/www/vhosts/<domain>/httpdocs
--   mkdir -p storage/app/private/absen
--   chown -R :psacln storage
--   chmod -R u+rwX,g+rwX storage
--
-- Ukurannya sekitar 140 KB per foto, jadi dua outlet kira-kira 0,8 GB setahun.

-- ── 7. Cek hasilnya ────────────────────────────────────────────────────────
-- SELECT * FROM `outlets`;
-- SHOW COLUMNS FROM `users` LIKE 'role';
-- SELECT `name`, `email`, `outlet`, `role`, `shift_start`, `is_active`
--   FROM `users` WHERE `role` = 'karyawan';
