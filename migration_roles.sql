-- Migrasi RBAC-1: Upgrade tabel users untuk mendukung 3 Role (admin, driver, pasangan)
-- Aman dijalankan pada database catatan_ojol yang sudah memiliki data (tanpa DROP TABLE).

USE `catatan_ojol`;

ALTER TABLE `users`
    ADD COLUMN `role` ENUM('admin', 'driver', 'pasangan') NOT NULL DEFAULT 'driver' AFTER `password`,
    ADD COLUMN `kode_tautan` VARCHAR(12) NULL UNIQUE AFTER `role`,
    ADD COLUMN `linked_driver_id` INT NULL AFTER `kode_tautan`,
    ADD COLUMN `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif' AFTER `linked_driver_id`,
    ADD INDEX `idx_users_role_status` (`role`, `status`),
    ADD INDEX `idx_users_linked_driver` (`linked_driver_id`),
    ADD CONSTRAINT `fk_users_linked_driver`
        FOREIGN KEY (`linked_driver_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;
