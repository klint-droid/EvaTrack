<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_v2';

    public function up(): void
    {
        Schema::connection($this->connection)->table('center_issue_reports', function (Blueprint $table) {
            $table->text('attachment_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('center_issue_reports', function (Blueprint $table) {
            $table->string('attachment_path', 255)->nullable()->change();
        });
    }
};

