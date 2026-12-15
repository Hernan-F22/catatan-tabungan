-- ============================================================================
-- Skema Database: Catatan & Target Tabungan
-- Kompatibel dengan TiDB Cloud (Serverless / Dedicated) & MySQL 8.0+
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `tabungan_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `tabungan_db`;

-- ----------------------------------------------------------------------------
-- 1. Tabel users (login privat, tanpa registrasi publik)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel savings_targets (target tabungan pribadi)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `savings_targets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `target_amount` BIGINT NOT NULL,
  `deadline` DATE NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_targets_user` (`user_id`),
  CONSTRAINT `fk_targets_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel transactions (catatan pemasukan, pengeluaran & tabungan bersih)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `source` ENUM('ORTU', 'DEPOT', 'LAINNYA') NOT NULL,
  `gallon_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `price_per_gallon` BIGINT NOT NULL DEFAULT 5000,
  `gross_amount` BIGINT NOT NULL DEFAULT 0,
  `expense_amount` BIGINT NOT NULL DEFAULT 0,
  `net_saved` BIGINT NOT NULL DEFAULT 0,
  `note` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tx_user_date` (`user_id`, `date`),
  KEY `idx_tx_user_source` (`user_id`, `source`),
  CONSTRAINT `fk_tx_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Akun awal (Ganti password setelah login pertama)
-- Username : admin
-- Password : tabungan123
-- Hash bcrypt dibuat via PHP password_hash('tabungan123', PASSWORD_BCRYPT, ['cost' => 12])
-- ----------------------------------------------------------------------------
INSERT INTO `users` (`username`, `password_hash`)
VALUES (
  'admin',
  '$2y$12$0gz39VKN0en6PbDyFKOvbOHa6HOsl.Upx.5YjlguWvaVBuGSxkM/6'
)
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

-- Contoh target tabungan awal untuk user_id = 1 (opsional)
INSERT INTO `savings_targets` (`user_id`, `title`, `target_amount`, `deadline`)
SELECT `id`, 'Dana Darurat & Target Awal', 3000000, DATE_ADD(CURDATE(), INTERVAL 6 MONTH)
FROM `users`
WHERE `username` = 'admin'
  AND NOT EXISTS (
    SELECT 1 FROM `savings_targets` st WHERE st.`user_id` = `users`.`id`
  );
