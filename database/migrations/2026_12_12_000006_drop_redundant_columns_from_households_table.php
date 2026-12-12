<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');
        $dbName = $conn->getDatabaseName();

        if (! $schema->hasTable('households')) {
            return;
        }

        // 1. Update MySQL views so they alias h.household_id instead of dropped h.household_code / h.household_number
        $views = collect($conn->select(
            "SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?",
            [$dbName]
        ))->pluck('TABLE_NAME')->all();

        if (in_array('v_household_status_board', $views, true)) {
            $conn->statement("
                CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_household_status_board` AS
                SELECT
                    `mds`.`disaster_id` AS `disaster_id`,
                    `h`.`household_id` AS `household_id`,
                    `h`.`household_id` AS `household_code`,
                    `h`.`household_name` AS `household_name`,
                    `hs`.`status_id` AS `household_status_id`,
                    `hs`.`status_label` AS `household_status_label`,
                    `hs`.`color_hex` AS `household_status_color`,
                    COUNT(0) AS `total_members`,
                    SUM((`ms`.`status_key` = 'unknown')) AS `unreported`,
                    SUM((`ms`.`status_key` IN ('safe', 'safe_at_home', 'evacuated'))) AS `accounted_safe`,
                    SUM((`ms`.`requires_rescue` = 1)) AS `needs_rescue_count`,
                    SUM((`ms`.`status_key` = 'missing')) AS `missing_count`,
                    SUM((`ms`.`status_key` = 'injured')) AS `injured_count`,
                    SUM((`ms`.`status_key` = 'deceased')) AS `deceased_count`,
                    MAX(`mds`.`severity_rank`) AS `worst_severity`,
                    MAX(`mds`.`reported_at`) AS `last_reported_at`,
                    MAX(`mds`.`latitude`) AS `latitude`,
                    MAX(`mds`.`longitude`) AS `longitude`
                FROM `member_disaster_statuses` `mds`
                JOIN `household_members` `hm` ON (`hm`.`member_id` = `mds`.`member_id` AND `hm`.`deleted_at` IS NULL)
                JOIN `households` `h` ON (`h`.`household_id` = `mds`.`household_id`)
                JOIN `member_statuses` `ms` ON (`ms`.`status_id` = `mds`.`status_id`)
                LEFT JOIN `household_disasters` `hd` ON (`hd`.`disaster_id` = `mds`.`disaster_id` AND `hd`.`household_id` = `mds`.`household_id`)
                LEFT JOIN `household_statuses` `hs` ON (`hs`.`status_id` = `hd`.`current_status_id`)
                GROUP BY `mds`.`disaster_id`, `h`.`household_id`, `h`.`household_name`, `hs`.`status_id`, `hs`.`status_label`, `hs`.`color_hex`
            ");
        }

        if (in_array('v_member_status_monitor', $views, true)) {
            $conn->statement("
                CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_member_status_monitor` AS
                SELECT
                    `mds`.`member_status_id` AS `member_status_id`,
                    `mds`.`disaster_id` AS `disaster_id`,
                    `de`.`name` AS `event_name`,
                    `de`.`started_at` AS `event_started_at`,
                    `de`.`ended_at` AS `event_ended_at`,
                    (`de`.`ended_at` IS NULL) AS `event_is_active`,
                    `h`.`household_id` AS `household_id`,
                    `h`.`household_id` AS `household_code`,
                    `h`.`household_id` AS `household_number`,
                    `h`.`household_name` AS `household_name`,
                    `h`.`contact_number` AS `household_contact`,
                    `hm`.`member_id` AS `member_id`,
                    TRIM(CONCAT_WS(' ', `hm`.`first_name`, `hm`.`middle_name`, `hm`.`last_name`)) AS `member_name`,
                    TIMESTAMPDIFF(YEAR, `hm`.`birth_date`, CURDATE()) AS `age`,
                    `g`.`gender_label` AS `gender`,
                    `r`.`relationship_label` AS `relationship_label`,
                    `hm`.`is_household_head` AS `is_household_head`,
                    `hm`.`is_pwd` AS `is_pwd`,
                    `hm`.`is_senior` AS `is_senior`,
                    `hm`.`is_pregnant` AS `is_pregnant`,
                    `u`.`user_id` AS `account_user_id`,
                    `u`.`username` AS `account_username`,
                    `u`.`email` AS `account_email`,
                    (`u`.`user_id` IS NOT NULL) AS `has_account`,
                    `mds`.`status_id` AS `status_id`,
                    `ms`.`status_key` AS `status_key`,
                    `ms`.`status_label` AS `status_label`,
                    `ms`.`color_hex` AS `status_color`,
                    `mds`.`severity_rank` AS `severity_rank`,
                    `mds`.`needs_rescue` AS `needs_rescue`,
                    `mds`.`priority_level` AS `priority_level`,
                    `prev`.`status_label` AS `previous_status_label`,
                    `mds`.`report_source` AS `report_source`,
                    `mds`.`reported_by_user_id` AS `reported_by_user_id`,
                    `mds`.`reported_by_member_id` AS `reported_by_member_id`,
                    TRIM(CONCAT_WS(' ', `rep`.`first_name`, `rep`.`last_name`)) AS `reported_by_name`,
                    `mds`.`latitude` AS `latitude`,
                    `mds`.`longitude` AS `longitude`,
                    `mds`.`location_label` AS `location_label`,
                    `mds`.`location_accuracy_m` AS `location_accuracy_m`,
                    `mds`.`battery_level` AS `battery_level`,
                    `mds`.`signal_strength` AS `signal_strength`,
                    `mds`.`evacuation_center_id` AS `evacuation_center_id`,
                    `mds`.`notes` AS `notes`,
                    `mds`.`is_verified` AS `is_verified`,
                    `mds`.`verified_at` AS `verified_at`,
                    `mds`.`reported_at` AS `reported_at`,
                    `mds`.`updated_at` AS `updated_at`,
                    TIMESTAMPDIFF(MINUTE, `mds`.`reported_at`, NOW()) AS `minutes_since_report`
                FROM `member_disaster_statuses` `mds`
                JOIN `household_members` `hm` ON (`hm`.`member_id` = `mds`.`member_id`)
                JOIN `households` `h` ON (`h`.`household_id` = `mds`.`household_id`)
                JOIN `member_statuses` `ms` ON (`ms`.`status_id` = `mds`.`status_id`)
                JOIN `disaster_events` `de` ON (`de`.`event_id` = `mds`.`disaster_id`)
                LEFT JOIN `member_statuses` `prev` ON (`prev`.`status_id` = `mds`.`previous_status_id`)
                LEFT JOIN `relationships` `r` ON (`r`.`relationship_id` = `hm`.`relationship_id`)
                LEFT JOIN `genders` `g` ON (`g`.`gender_id` = `hm`.`gender_id`)
                LEFT JOIN `users` `u` ON (`u`.`member_id` = `hm`.`member_id` AND `u`.`deleted_at` IS NULL)
                LEFT JOIN `household_members` `rep` ON (`rep`.`member_id` = `mds`.`reported_by_member_id`)
                WHERE (`hm`.`deleted_at` IS NULL AND `h`.`deleted_at` IS NULL)
            ");
        }

        // 2. Drop unique index on household_code if present, then drop redundant/derived columns
        $idx = $conn->selectOne(
            "SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'households' AND COLUMN_NAME = 'household_code' LIMIT 1",
            [$dbName]
        );
        if ($idx) {
            $conn->statement("ALTER TABLE `households` DROP INDEX `{$idx->INDEX_NAME}`");
        }

        $columnsToDrop = array_values(array_filter(
            ['household_code', 'household_number', 'member_count'],
            fn (string $col): bool => $schema->hasColumn('households', $col)
        ));

        if (! empty($columnsToDrop)) {
            $schema->table('households', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('households')) {
            return;
        }

        $schema->table('households', function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('households', 'household_code')) {
                $table->string('household_code', 255)->nullable()->unique('uk_households_code')->after('household_id');
            }
            if (! $schema->hasColumn('households', 'household_number')) {
                $table->string('household_number', 255)->nullable()->after('household_code');
            }
            if (! $schema->hasColumn('households', 'member_count')) {
                $table->unsignedInteger('member_count')->default(0)->after('email');
            }
        });

        $conn->statement("
            UPDATE `households` h
            SET h.member_count = (
                SELECT COUNT(*) FROM `household_members` hm
                WHERE hm.household_id = h.household_id AND hm.deleted_at IS NULL
            )
        ");
    }
};
