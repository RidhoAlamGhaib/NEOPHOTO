-- ============================================================================
-- Halaman soft file /s/{kode} — tabel softfile_sessions
--
-- Pengganti `php artisan migrate` untuk migration
-- 2026_12_08_120000_create_softfile_sessions_table. Aman diulang: tabel yang
-- sudah ada tidak disentuh, data lain tidak berubah.
--
-- phpMyAdmin: Databases > pilih database > SQL > paste > Go
-- Terminal:   mysql -u <user> -p <nama_database> < file-ini.sql
-- ============================================================================

CREATE TABLE IF NOT EXISTS `softfile_sessions` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`         VARCHAR(16)  NOT NULL,          -- /s/{code} di hasil cetak
  `folder_id`    VARCHAR(80)  NOT NULL,          -- folder Google Drive sesi
  `session_name` VARCHAR(120) NULL,
  `machine`      VARCHAR(80)  NULL,
  `outlet`       VARCHAR(120) NULL,
  `expires_at`   TIMESTAMP    NULL,              -- dihapus dari Drive setelah ini
  `held_until`   TIMESTAMP    NULL,              -- disimpan member sampai
  `member_id`    BIGINT UNSIGNED NULL,           -- customer_memberships.id
  `deleted_at`   TIMESTAMP    NULL,              -- booth sudah menghapus foldernya
  `created_at`   TIMESTAMP    NULL,
  `updated_at`   TIMESTAMP    NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `softfile_sessions_code_unique` (`code`),
  UNIQUE KEY `softfile_sessions_folder_id_unique` (`folder_id`),
  KEY `softfile_sessions_expires_at_index` (`expires_at`),
  KEY `softfile_sessions_deleted_at_index` (`deleted_at`),
  KEY `softfile_sessions_member_id_foreign` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supaya `php artisan migrate` nanti tidak membuatnya lagi.
SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_08_120000_create_softfile_sessions_table', @batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_08_120000_create_softfile_sessions_table'
);

-- Relasi ke member: member dihapus = sesinya tetap ada, member_id jadi NULL.
-- Taruh paling akhir. Kalau baris ini error (mis. "Duplicate foreign key" karena
-- sudah pernah dijalankan, atau tipe kolom id customer_memberships beda), abaikan:
-- halamannya tetap jalan tanpa relasi ini.
ALTER TABLE `softfile_sessions`
  ADD CONSTRAINT `softfile_sessions_member_id_foreign`
  FOREIGN KEY (`member_id`) REFERENCES `customer_memberships` (`id`) ON DELETE SET NULL;

-- Cek:
-- SHOW CREATE TABLE `softfile_sessions`;
-- SELECT * FROM `migrations` WHERE `migration` LIKE '%softfile%';
