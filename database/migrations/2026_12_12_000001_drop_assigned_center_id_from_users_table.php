<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection('mysql_v2');
        $dbName = $conn->getDatabaseName();

        $hasColumn = $conn->selectOne(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'assigned_center_id'",
            [$dbName]
        );

        if (!$hasColumn) {
            return;
        }

        // 1. Relieve active assignments belonging to archived (soft-deleted) users
        $archivedUsers = $conn->table('users')
            ->whereNotNull('deleted_at')
            ->get(['user_id', 'deleted_at']);

        foreach ($archivedUsers as $u) {
            $conn->table('center_personnel_assignments')
                ->where('user_id', $u->user_id)
                ->where('status', 'active')
                ->whereNull('relieved_at')
                ->update([
                    'status'      => 'completed',
                    'relieved_at' => $u->deleted_at,
                    'remarks'     => 'Reconciled archived account before dropping users.assigned_center_id',
                    'updated_at'  => now(),
                ]);
        }

        // 2. Reconcile any active user whose users.assigned_center_id drifted from center_personnel_assignments
        $activeAssignedUsers = $conn->table('users')
            ->whereNull('deleted_at')
            ->whereNotNull('assigned_center_id')
            ->where('assigned_center_id', '!=', '')
            ->get(['user_id', 'assigned_center_id', 'created_at']);

        foreach ($activeAssignedUsers as $u) {
            $centerExists = $conn->table('evacuation_centers')
                ->where('evacuation_center_id', $u->assigned_center_id)
                ->exists();

            if (!$centerExists) {
                continue;
            }

            $currentCpa = $conn->table('center_personnel_assignments')
                ->where('user_id', $u->user_id)
                ->where('status', 'active')
                ->whereNull('relieved_at')
                ->orderByDesc('assignment_id')
                ->first();

            if ($currentCpa && $currentCpa->evacuation_center_id === $u->assigned_center_id) {
                continue;
            }

            if ($currentCpa) {
                $conn->table('center_personnel_assignments')
                    ->where('user_id', $u->user_id)
                    ->where('status', 'active')
                    ->whereNull('relieved_at')
                    ->update([
                        'status'      => 'transferred',
                        'relieved_at' => now(),
                        'remarks'     => "Reconciled drift with users.assigned_center_id ({$u->assigned_center_id})",
                        'updated_at'  => now(),
                    ]);
            }

            $conn->table('center_personnel_assignments')->insert([
                'user_id'              => $u->user_id,
                'evacuation_center_id' => $u->assigned_center_id,
                'assigned_by'          => null,
                'event_id'             => null,
                'role_at_center'       => 'personnel',
                'status'               => 'active',
                'assigned_at'          => now(),
                'remarks'              => 'Synced from users.assigned_center_id before SSOT cutover',
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);
        }

        // 3. Drop FK constraint if present
        $fk = $conn->selectOne(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'assigned_center_id'
               AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$dbName]
        );
        if ($fk && !empty($fk->CONSTRAINT_NAME)) {
            $conn->statement("ALTER TABLE `users` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        // 4. Drop index if present
        $idx = $conn->selectOne(
            "SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'assigned_center_id'",
            [$dbName]
        );
        if ($idx && !empty($idx->INDEX_NAME)) {
            $conn->statement("ALTER TABLE `users` DROP INDEX `{$idx->INDEX_NAME}`");
        }

        // 5. Drop redundant column
        $conn->statement('ALTER TABLE `users` DROP COLUMN `assigned_center_id`');
    }

    public function down(): void
    {
        $conn = DB::connection('mysql_v2');
        $dbName = $conn->getDatabaseName();

        $hasColumn = $conn->selectOne(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'assigned_center_id'",
            [$dbName]
        );

        if (!$hasColumn) {
            $conn->statement("ALTER TABLE `users` ADD COLUMN `assigned_center_id` VARCHAR(255) NULL DEFAULT NULL AFTER `contact_number`");
            $conn->statement("ALTER TABLE `users` ADD KEY `idx_users_assigned_center` (`assigned_center_id`)");
            $conn->statement("ALTER TABLE `users` ADD CONSTRAINT `fk_users_assigned_center` FOREIGN KEY (`assigned_center_id`) REFERENCES `evacuation_centers` (`evacuation_center_id`) ON DELETE SET NULL ON UPDATE CASCADE");

            $activeAssignments = $conn->table('center_personnel_assignments')
                ->where('status', 'active')
                ->whereNull('relieved_at')
                ->orderBy('assignment_id')
                ->get(['user_id', 'evacuation_center_id']);

            foreach ($activeAssignments as $a) {
                $conn->table('users')
                    ->where('user_id', $a->user_id)
                    ->update(['assigned_center_id' => $a->evacuation_center_id]);
            }
        }
    }
};
