-- ============================================================================
-- Skema Database Lengkap (v2): Catatan & Target Tabungan
-- Kompatibel dengan TiDB Cloud (Serverless / Dedicated) & MySQL 8.0+ / XAMPP
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `tabungan_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `tabungan_db`;

-- ----------------------------------------------------------------------------
-- 1. Tabel users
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
-- 2. Tabel savings_targets (Multi-Kantong / Sinking Funds + Lock)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `savings_targets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `category` VARCHAR(50) NOT NULL DEFAULT 'Umum',
  `target_amount` BIGINT NOT NULL,
  `current_balance` BIGINT NOT NULL DEFAULT 0,
  `deadline` DATE NULL,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `lock_pin_hash` VARCHAR(255) NULL DEFAULT NULL,
  `unlock_date` DATE NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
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
-- 4. Tabel smoke_free_profiles (pelacak berhenti merokok total)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `smoke_free_profiles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `quit_started_at` DATETIME NOT NULL,
  `cigarettes_per_day` INT UNSIGNED NOT NULL DEFAULT 12,
  `cigarettes_per_pack` INT UNSIGNED NOT NULL DEFAULT 12,
  `pack_price` BIGINT NOT NULL DEFAULT 25000,
  `motivation_note` VARCHAR(255) NULL DEFAULT NULL,
  `longest_streak_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `relapse_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `previous_saved_total` BIGINT NOT NULL DEFAULT 0,
  `total_claimed_amount` BIGINT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_smoke_user` (`user_id`),
  CONSTRAINT `fk_smoke_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel pocket_mutations (riwayat setoran, penarikan, & transfer kantong)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pocket_mutations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `target_id` BIGINT UNSIGNED NOT NULL,
  `related_target_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `type` ENUM('DEPOSIT', 'WITHDRAW', 'TRANSFER_IN', 'TRANSFER_OUT') NOT NULL,
  `amount` BIGINT NOT NULL,
  `source_or_reason` VARCHAR(150) NOT NULL,
  `note` VARCHAR(255) NULL DEFAULT NULL,
  `date` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pm_user_date` (`user_id`, `date`),
  KEY `idx_pm_target_date` (`target_id`, `date`),
  CONSTRAINT `fk_pm_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_pm_target`
    FOREIGN KEY (`target_id`) REFERENCES `savings_targets` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel gold_transactions (pelacakan tabungan aset emas hingga 4 desimal)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `gold_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `type` ENUM('BUY', 'SELL') NOT NULL,
  `grams` DECIMAL(12, 4) NOT NULL,
  `price_per_gram` BIGINT NOT NULL,
  `total_amount` BIGINT NOT NULL,
  `platform` VARCHAR(100) NULL DEFAULT NULL,
  `note` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gold_user_date` (`user_id`, `date`),
  CONSTRAINT `fk_gold_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel gold_settings (harga buyback emas terbaru per user)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `gold_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `buyback_price_per_gram` BIGINT NOT NULL DEFAULT 1400000,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gold_settings_user` (`user_id`),
  CONSTRAINT `fk_gold_settings_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Tabel audit_logs (jejak aktivitas tambah, edit, hapus, & mutasi data)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `action` ENUM('CREATE', 'UPDATE', 'DELETE', 'DEPOSIT', 'WITHDRAW', 'TRANSFER', 'LOCK', 'UNLOCK', 'CLAIM', 'RELAPSE') NOT NULL,
  `entity_type` VARCHAR(50) NOT NULL,
  `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user_created` (`user_id`, `created_at`),
  KEY `idx_audit_user_entity` (`user_id`, `entity_type`),
  CONSTRAINT `fk_audit_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Akun awal (Ganti password setelah login pertama)
-- Username : admin
-- Password : tabungan123
-- ----------------------------------------------------------------------------
INSERT INTO `users` (`username`, `password_hash`)
VALUES (
  'admin',
  '$2y$12$0gz39VKN0en6PbDyFKOvbOHa6HOsl.Upx.5YjlguWvaVBuGSxkM/6'
)
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

INSERT INTO `savings_targets` (`user_id`, `title`, `category`, `target_amount`, `current_balance`, `deadline`)
SELECT `id`, 'Dana Darurat Awal', 'Dana Darurat', 3000000, 0, DATE_ADD(CURDATE(), INTERVAL 6 MONTH)
FROM `users`
WHERE `username` = 'admin'
  AND NOT EXISTS (
    SELECT 1 FROM `savings_targets` st WHERE st.`user_id` = `users`.`id`
  );
