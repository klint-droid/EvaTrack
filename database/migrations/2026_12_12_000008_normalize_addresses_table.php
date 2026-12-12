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

        if (! $schema->hasTable('addresses')) {
            return;
        }

        // 1. Backfill street from street_address if street is empty
        if ($schema->hasColumn('addresses', 'street_address') && $schema->hasColumn('addresses', 'street')) {
            $conn->statement("
                UPDATE `addresses`
                SET `street` = CAST(`street_address` AS CHAR)
                WHERE (`street` IS NULL OR `street` = '') AND `street_address` IS NOT NULL
            ");
        }

        // 2. Backfill barangay_id from barangay_name if missing
        if ($schema->hasColumn('addresses', 'barangay_name') && $schema->hasColumn('addresses', 'barangay_id') && $schema->hasTable('barangays')) {
            $brgyMap = $conn->table('barangays')->get()->keyBy(fn ($b) => strtolower(trim((string) $b->barangay_name)));
            $rows = $conn->table('addresses')->whereNull('barangay_id')->whereNotNull('barangay_name')->where('barangay_name', '!=', '')->get(['address_id', 'barangay_name']);
            foreach ($rows as $row) {
                $match = $brgyMap->get(strtolower(trim((string) $row->barangay_name)));
                if ($match) {
                    $conn->table('addresses')->where('address_id', $row->address_id)->update(['barangay_id' => $match->barangay_id]);
                }
            }
        }

        // 3. Backfill sitio_id from purok_sitio if missing
        if ($schema->hasColumn('addresses', 'purok_sitio') && $schema->hasColumn('addresses', 'sitio_id') && $schema->hasTable('sitios')) {
            $sitioMap = $conn->table('sitios')->get()->keyBy(fn ($s) => strtolower(trim((string) $s->sitio_name)));
            $rows = $conn->table('addresses')->whereNull('sitio_id')->whereNotNull('purok_sitio')->where('purok_sitio', '!=', '')->get(['address_id', 'purok_sitio']);
            foreach ($rows as $row) {
                $match = $sitioMap->get(strtolower(trim((string) $row->purok_sitio)));
                if ($match) {
                    $conn->table('addresses')->where('address_id', $row->address_id)->update(['sitio_id' => $match->sitio_id]);
                }
            }
        }

        // 4. Drop the 5 redundant / derived columns from addresses
        $columnsToDrop = array_values(array_filter(
            ['street_address', 'barangay_name', 'purok_sitio', 'zip_code', 'full_address'],
            fn (string $col): bool => $schema->hasColumn('addresses', $col)
        ));

        if (! empty($columnsToDrop)) {
            $schema->table('addresses', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('addresses')) {
            return;
        }

        $schema->table('addresses', function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('addresses', 'street_address')) $table->integer('street_address')->nullable()->after('address_id');
            if (! $schema->hasColumn('addresses', 'barangay_name')) $table->string('barangay_name', 255)->nullable()->after('barangay_id');
            if (! $schema->hasColumn('addresses', 'purok_sitio')) $table->string('purok_sitio', 255)->nullable()->after('sitio_id');
            if (! $schema->hasColumn('addresses', 'zip_code')) $table->string('zip_code', 50)->nullable()->after('zipcode_id');
            if (! $schema->hasColumn('addresses', 'full_address')) $table->string('full_address', 500)->nullable()->after('zip_code');
        });

        $conn->statement("
            UPDATE `addresses` a
            LEFT JOIN `sitios` s ON s.sitio_id = a.sitio_id
            LEFT JOIN `puroks` p ON p.purok_id = a.purok_id
            LEFT JOIN `barangays` b ON b.barangay_id = a.barangay_id
            SET
                a.purok_sitio = COALESCE(s.sitio_name, p.purok_name),
                a.barangay_name = b.barangay_name,
                a.full_address = NULLIF(TRIM(CONCAT_WS(', ', NULLIF(a.house_number, ''), NULLIF(a.street, ''), COALESCE(s.sitio_name, p.purok_name), b.barangay_name)), '')
        ");
    }
};
