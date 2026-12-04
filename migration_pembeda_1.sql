-- Migrasi PEMBEDA-1: Tambah tabel work_logs untuk pencatatan jam on-bid & jumlah order harian
-- Aman dijalankan pada database catatan_ojol yang sudah memiliki data.

USE `catatan_ojol`;

CREATE TABLE IF NOT EXISTS `work_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `tanggal` DATE NOT NULL,
    `jam_onbid` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    `jumlah_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_work_logs_user_tanggal` (`user_id`, `tanggal`),
    CONSTRAINT `fk_work_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
