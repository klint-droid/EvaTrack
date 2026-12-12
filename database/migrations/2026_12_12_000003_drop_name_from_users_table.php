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

        if (! $schema->hasTable('users') || ! $schema->hasColumn('users', 'name')) {
            return;
        }

        // 1. Backfill first_name / last_name for any row that only had name populated
        $rows = $conn->table('users')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->where(function ($q): void {
                $q->whereNull('first_name')->orWhere('first_name', '');
            })
            ->where(function ($q): void {
                $q->whereNull('last_name')->orWhere('last_name', '');
            })
            ->get(['user_id', 'name']);

        foreach ($rows as $row) {
            $parts = preg_split('/\s+/', trim((string) $row->name), 2);
            $conn->table('users')
                ->where('user_id', $row->user_id)
                ->update([
                    'first_name' => $parts[0] ?? null,
                    'last_name'  => $parts[1] ?? null,
                ]);
        }

        // 2. Drop redundant derived column users.name (derived from first_name + last_name)
        $schema->table('users', function (Blueprint $table): void {
            $table->dropColumn('name');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('users') || $schema->hasColumn('users', 'name')) {
            return;
        }

        $schema->table('users', function (Blueprint $table): void {
            $table->string('name', 255)->nullable()->after('last_name');
        });

        $conn->statement("UPDATE `users` SET `name` = NULLIF(TRIM(CONCAT(COALESCE(`first_name`, ''), ' ', COALESCE(`last_name`, ''))), '')");
    }
};
