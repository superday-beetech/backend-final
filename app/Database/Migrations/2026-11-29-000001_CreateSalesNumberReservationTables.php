<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreateSalesNumberReservationTables extends Migration
{
    public function up(): void
    {

        $this->db->query("
            CREATE TABLE IF NOT EXISTS `sales_number_reservations` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reservation_key` VARCHAR(128) NOT NULL,
                `sale_number` VARCHAR(40) NOT NULL,
                `user_id` BIGINT UNSIGNED NOT NULL,
                `sale_id` BIGINT UNSIGNED DEFAULT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'reserved',
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_sales_number_reservation_key`
                    (`reservation_key`),
                UNIQUE KEY `uq_sales_number_reservation_number`
                    (`sale_number`),
                UNIQUE KEY `uq_sales_number_reservation_sale`
                    (`sale_id`),
                KEY `idx_sales_number_reservation_user_status`
                    (`user_id`, `status`),
                KEY `idx_sales_number_reservation_created`
                    (`created_at`),

                CONSTRAINT `fk_sales_number_reservation_sale`
                    FOREIGN KEY (`sale_id`)
                    REFERENCES `sales` (`id`)
                    ON DELETE RESTRICT
                    ON UPDATE CASCADE
            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->db->query(
            'DROP TABLE IF EXISTS `sales_number_reservations`'
        );

    }
}
