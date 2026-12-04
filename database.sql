-- Database: catatan_ojol
CREATE DATABASE IF NOT EXISTS `catatan_ojol`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `catatan_ojol`;

-- 1. Tabel users
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'driver', 'pasangan') NOT NULL DEFAULT 'driver',
    `kode_tautan` VARCHAR(12) NULL UNIQUE,
    `linked_driver_id` INT NULL,
    `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
    `target_harian` INT DEFAULT 150000,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_role_status` (`role`, `status`),
    INDEX `idx_users_linked_driver` (`linked_driver_id`),
    CONSTRAINT `fk_users_linked_driver`
        FOREIGN KEY (`linked_driver_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel categories
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori` VARCHAR(50) NOT NULL,
    `jenis` ENUM('pemasukan', 'pengeluaran') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel transactions
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `metode_pembayaran` ENUM('tunai', 'non_tunai') NOT NULL,
    `nominal` INT NOT NULL,
    `catatan` VARCHAR(255) NULL,
    `tanggal` DATE NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_transactions_user_tanggal` (`user_id`, `tanggal`),
    INDEX `idx_transactions_category` (`category_id`),
    CONSTRAINT `fk_transactions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_transactions_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed data awal categories
INSERT INTO `categories` (`nama_kategori`, `jenis`) VALUES
('Gojek', 'pemasukan'),
('Grab', 'pemasukan'),
('Maxim', 'pemasukan'),
('ShopeeFood', 'pemasukan'),
('Tip/Lainnya', 'pemasukan'),
('Bensin', 'pengeluaran'),
('Makan/Minum', 'pengeluaran'),
('Parkir', 'pengeluaran'),
('Kuota/Pulsa', 'pengeluaran'),
('Perawatan Motor', 'pengeluaran'),
('Lainnya', 'pengeluaran');
