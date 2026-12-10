<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection('mysql_v2');

        $usersTable = $conn->select("SHOW TABLE STATUS LIKE 'users'");
        $collation = $usersTable[0]->Collation ?? 'utf8mb4_0900_ai_ci';

        $conn->statement("
            CREATE TABLE IF NOT EXISTS `center_issue_report_comments` (
                `comment_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `report_id` VARCHAR(255) NOT NULL,
                `user_id` VARCHAR(255) NOT NULL,
                `body` TEXT NOT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `deleted_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`comment_id`),
                KEY `idx_circ_report_created` (`report_id`, `created_at`),
                KEY `idx_circ_user` (`user_id`),
                KEY `idx_circ_deleted` (`deleted_at`),
                CONSTRAINT `fk_circ_report` FOREIGN KEY (`report_id`) REFERENCES `center_issue_reports` (`report_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_circ_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={$collation}
        ");

        $conn->statement("
            CREATE TABLE IF NOT EXISTS `resource_request_comments` (
                `comment_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `request_id` VARCHAR(255) NOT NULL,
                `user_id` VARCHAR(255) NOT NULL,
                `body` TEXT NOT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `deleted_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`comment_id`),
                KEY `idx_rrc_request_created` (`request_id`, `created_at`),
                KEY `idx_rrc_user` (`user_id`),
                KEY `idx_rrc_deleted` (`deleted_at`),
                CONSTRAINT `fk_rrc_request` FOREIGN KEY (`request_id`) REFERENCES `resource_requests` (`request_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_rrc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={$collation}
        ");
    }

    public function down(): void
    {
        $conn = DB::connection('mysql_v2');
        $conn->statement('DROP TABLE IF EXISTS `center_issue_report_comments`');
        $conn->statement('DROP TABLE IF EXISTS `resource_request_comments`');
    }
};
