-- ============================================================================
-- HOTFIX — kolom foto absen
--
-- Jalanin ini kalau absen gagal dengan:
--   SQLSTATE[42S22]: Unknown column 'clock_in_photo_path'
--
-- Penyebabnya: tabel attendances dibuat dari versi awal
-- 2026_12_07_absensi_outlet.sql, yang belum punya dua kolom ini.
-- Aman diulang, dan tidak menyentuh data absen yang sudah masuk.
--
-- phpMyAdmin: Databases > pilih database > SQL > paste > Go
-- Terminal:   mysql -u <user> -p <nama_database> < file-ini.sql
-- ============================================================================

ALTER TABLE `attendances`
  ADD COLUMN IF NOT EXISTS `clock_in_photo_path`  VARCHAR(255) NULL AFTER `clock_in_accuracy`,
  ADD COLUMN IF NOT EXISTS `clock_out_photo_path` VARCHAR(255) NULL AFTER `clock_out_accuracy`;

-- Supaya `php artisan migrate` nanti tidak menjalankannya lagi.
SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES
  ('2026_12_07_225222_add_photo_columns_to_attendances_table', @batch);

-- Cek:
-- SHOW COLUMNS FROM `attendances` LIKE 'clock_%_photo_path';
