<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql_v2');

        if (! $schema->hasTable('users') || ! $schema->hasColumn('users', 'email_verified_at')) {
            return;
        }

        $schema->table('users', function (Blueprint $table): void {
            $table->dropColumn('email_verified_at');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');

        if (! $schema->hasTable('users') || $schema->hasColumn('users', 'email_verified_at')) {
            return;
        }

        $schema->table('users', function (Blueprint $table): void {
            $table->timestamp('email_verified_at')->nullable()->after('email');
        });
    }
};
