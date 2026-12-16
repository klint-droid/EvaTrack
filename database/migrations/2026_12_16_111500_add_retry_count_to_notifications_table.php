<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::connection('mysql_v2')->hasColumn('notifications', 'retry_count')) {
            Schema::connection('mysql_v2')->table('notifications', function (Blueprint $table) {
                $table->unsignedInteger('retry_count')->default(0)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql_v2')->hasColumn('notifications', 'retry_count')) {
            Schema::connection('mysql_v2')->table('notifications', function (Blueprint $table) {
                $table->dropColumn('retry_count');
            });
        }
    }
};
