<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_v2';

    public function up(): void
    {
        $conn = DB::connection($this->connection);
        $schema = Schema::connection($this->connection);

        if (!$schema->hasTable('evacuation_centers')) {
            return;
        }

        // 1. Preserve any active current_event_id links in event_center_history before dropping column
        if ($schema->hasColumn('evacuation_centers', 'current_event_id') && $schema->hasTable('event_center_history')) {
            $activeLinks = $conn->table('evacuation_centers')
                ->whereNotNull('current_event_id')
                ->get(['evacuation_center_id', 'current_event_id']);

            foreach ($activeLinks as $row) {
                $exists = $conn->table('event_center_history')
                    ->where('event_id', $row->current_event_id)
                    ->where('evacuation_center_id', $row->evacuation_center_id)
                    ->exists();

                if (!$exists) {
                    $conn->table('event_center_history')->insert([
                        'event_id'             => $row->current_event_id,
                        'evacuation_center_id' => $row->evacuation_center_id,
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ]);
                }
            }
        }

        // 2. Backfill NULL created_at timestamps so every row has a valid creation timestamp
        if ($schema->hasColumn('evacuation_centers', 'created_at')) {
            $conn->table('evacuation_centers')
                ->whereNull('created_at')
                ->update([
                    'created_at' => DB::raw('COALESCE(updated_at, deleted_at, NOW())'),
                ]);
        }

        // 3. Drop any foreign key constraint on current_event_id
        if ($schema->hasColumn('evacuation_centers', 'current_event_id')) {
            $fks = $conn->select(
                "SELECT CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'evacuation_centers'
                   AND COLUMN_NAME = 'current_event_id'
                   AND REFERENCED_TABLE_NAME IS NOT NULL"
            );

            foreach ($fks as $fk) {
                $conn->statement("ALTER TABLE `evacuation_centers` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
            }
        }

        // 4. Drop dead and derived columns (16 -> 10 columns)
        $dropCols = array_values(array_filter([
            'current_event_id',
            'center_type',
            'current_occupancy',
            'contact_person',
            'contact_number',
            'notes',
        ], fn (string $col) => $schema->hasColumn('evacuation_centers', $col)));

        if (!empty($dropCols)) {
            $schema->table('evacuation_centers', function (Blueprint $table) use ($dropCols) {
                $table->dropColumn($dropCols);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $conn = DB::connection($this->connection);

        if (!$schema->hasTable('evacuation_centers')) {
            return;
        }

        $schema->table('evacuation_centers', function (Blueprint $table) use ($schema) {
            if (!$schema->hasColumn('evacuation_centers', 'current_event_id')) {
                $table->string('current_event_id', 255)->nullable()->after('evacuation_center_id');
            }
            if (!$schema->hasColumn('evacuation_centers', 'center_type')) {
                $table->string('center_type', 80)->nullable()->after('name');
            }
            if (!$schema->hasColumn('evacuation_centers', 'current_occupancy')) {
                $table->integer('current_occupancy')->nullable()->default(0)->after('status');
            }
            if (!$schema->hasColumn('evacuation_centers', 'contact_person')) {
                $table->string('contact_person', 150)->nullable()->after('current_occupancy');
            }
            if (!$schema->hasColumn('evacuation_centers', 'contact_number')) {
                $table->string('contact_number', 30)->nullable()->after('contact_person');
            }
            if (!$schema->hasColumn('evacuation_centers', 'notes')) {
                $table->text('notes')->nullable()->after('osm_address');
            }
        });

        // Re-link active events from event_center_history
        if ($schema->hasTable('event_center_history') && $schema->hasTable('disaster_events')) {
            $activeRows = $conn->table('event_center_history as ech')
                ->join('disaster_events as de', 'de.event_id', '=', 'ech.event_id')
                ->whereNull('de.ended_at')
                ->whereNull('de.deleted_at')
                ->orderByDesc('de.started_at')
                ->get(['ech.evacuation_center_id', 'ech.event_id']);

            foreach ($activeRows as $row) {
                $conn->table('evacuation_centers')
                    ->where('evacuation_center_id', $row->evacuation_center_id)
                    ->whereNull('current_event_id')
                    ->update(['current_event_id' => $row->event_id]);
            }
        }

        if ($schema->hasTable('disaster_events')) {
            $hasFk = $conn->select(
                "SELECT CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'evacuation_centers'
                   AND COLUMN_NAME = 'current_event_id'
                   AND REFERENCED_TABLE_NAME = 'disaster_events'"
            );
            if (empty($hasFk)) {
                $conn->statement(
                    "ALTER TABLE `evacuation_centers`
                     ADD CONSTRAINT `fk_evac_centers_event`
                     FOREIGN KEY (`current_event_id`) REFERENCES `disaster_events`(`event_id`)
                     ON DELETE SET NULL"
                );
            }
        }
    }
};
