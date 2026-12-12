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

        if (!$schema->hasTable('resource_requests')) {
            return;
        }

        // 1. Backfill resource_type_id where NULL using resource_request_types lookup
        if ($schema->hasColumn('resource_requests', 'resource_type') && $schema->hasTable('resource_request_types')) {
            $missingTypes = $conn->table('resource_requests')
                ->whereNull('resource_type_id')
                ->whereNotNull('resource_type')
                ->get(['request_id', 'resource_type', 'item_name']);

            $otherId = $conn->table('resource_request_types')->where('type_key', 'other')->value('type_id');

            foreach ($missingTypes as $row) {
                $lower = strtolower(trim((string) $row->resource_type));
                $matchedId = $conn->table('resource_request_types')
                    ->whereRaw('LOWER(TRIM(type_label)) = ?', [$lower])
                    ->orWhereRaw('LOWER(TRIM(type_key)) = ?', [$lower])
                    ->value('type_id');

                $updates = ['resource_type_id' => $matchedId ?? $otherId];
                if (!$matchedId && empty($row->item_name) && $schema->hasColumn('resource_requests', 'item_name')) {
                    $updates['item_name'] = $row->resource_type;
                }
                if ($updates['resource_type_id'] !== null) {
                    $conn->table('resource_requests')->where('request_id', $row->request_id)->update($updates);
                }
            }
        }

        // 2. Preserve validated_by_user_id in handled_by if handled_by is NULL
        if ($schema->hasColumn('resource_requests', 'validated_by_user_id') && $schema->hasColumn('resource_requests', 'handled_by')) {
            $conn->table('resource_requests')
                ->whereNull('handled_by')
                ->whereNotNull('validated_by_user_id')
                ->update(['handled_by' => DB::raw('validated_by_user_id')]);
        }

        // 3. Ensure any validation metadata exists in request_validations before dropping cached columns
        if ($schema->hasTable('request_validations') && $schema->hasColumn('resource_requests', 'validated_at')) {
            $unlogged = $conn->table('resource_requests as rr')
                ->where(function ($q) {
                    $q->whereNotNull('rr.validated_at')
                      ->orWhereNotNull('rr.validation_notes')
                      ->orWhereNotNull('rr.validated_by_user_id');
                })
                ->whereNotExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('request_validations as rv')
                        ->whereColumn('rv.request_id', 'rr.request_id');
                })
                ->get(['rr.request_id', 'rr.validation_status', 'rr.validated_by_user_id', 'rr.handled_by', 'rr.validation_notes', 'rr.validated_at']);

            foreach ($unlogged as $row) {
                $ts = $row->validated_at ?? now();
                $conn->table('request_validations')->insert([
                    'request_id'          => $row->request_id,
                    'validation_status'   => $row->validation_status ?: 'verified',
                    'validator_user_id'   => $row->validated_by_user_id ?? $row->handled_by,
                    'validation_notes'    => $row->validation_notes,
                    'missing_information' => null,
                    'duplicate_request_id'=> null,
                    'validated_at'        => $ts,
                    'created_at'          => $ts,
                    'updated_at'          => $ts,
                ]);
            }
        }

        // 4. Drop any FK constraints referencing columns to be dropped
        $fks = $conn->select(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'resource_requests'
               AND COLUMN_NAME IN ('validated_by_user_id', 'urgency_id')
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        foreach ($fks as $fk) {
            $conn->statement("ALTER TABLE `resource_requests` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        // 5. Drop the 6 redundant / orphaned columns (24 -> 18 columns)
        $dropCols = array_values(array_filter([
            'urgency_id',
            'resource_type',
            'category',
            'validated_by_user_id',
            'validated_at',
            'validation_notes',
        ], fn (string $col) => $schema->hasColumn('resource_requests', $col)));

        if (!empty($dropCols)) {
            $schema->table('resource_requests', function (Blueprint $table) use ($dropCols) {
                $table->dropColumn($dropCols);
            });
        }
    }

    public function down(): void
    {
        $conn = DB::connection($this->connection);
        $schema = Schema::connection($this->connection);

        if (!$schema->hasTable('resource_requests')) {
            return;
        }

        $schema->table('resource_requests', function (Blueprint $table) use ($schema) {
            if (!$schema->hasColumn('resource_requests', 'category')) {
                $table->string('category', 30)->nullable()->after('source_reference');
            }
            if (!$schema->hasColumn('resource_requests', 'resource_type')) {
                $table->string('resource_type', 100)->nullable()->after('resource_type_id');
            }
            if (!$schema->hasColumn('resource_requests', 'validation_notes')) {
                $table->text('validation_notes')->nullable()->after('validation_status');
            }
            if (!$schema->hasColumn('resource_requests', 'validated_by_user_id')) {
                $table->string('validated_by_user_id', 255)->nullable()->after('validation_notes');
            }
            if (!$schema->hasColumn('resource_requests', 'validated_at')) {
                $table->dateTime('validated_at')->nullable()->after('validated_by_user_id');
            }
            if (!$schema->hasColumn('resource_requests', 'urgency_id')) {
                $table->integer('urgency_id')->nullable()->after('updated_at');
            }
        });

        // Repopulate resource_type & category from resource_request_types
        if ($schema->hasTable('resource_request_types')) {
            $conn->statement(
                "UPDATE resource_requests rr
                 JOIN resource_request_types rrt ON rrt.type_id = rr.resource_type_id
                 SET rr.resource_type = rrt.type_label,
                     rr.category = rrt.category"
            );
        }

        // Repopulate latest validation metadata from request_validations
        if ($schema->hasTable('request_validations')) {
            $conn->statement(
                "UPDATE resource_requests rr
                 JOIN (
                     SELECT rv.request_id, rv.validator_user_id, rv.validation_notes, rv.validated_at
                     FROM request_validations rv
                     JOIN (
                         SELECT request_id, MAX(validation_id) AS max_id
                         FROM request_validations
                         GROUP BY request_id
                     ) latest ON latest.max_id = rv.validation_id
                 ) lv ON lv.request_id = rr.request_id
                 SET rr.validated_by_user_id = lv.validator_user_id,
                     rr.validation_notes = lv.validation_notes,
                     rr.validated_at = lv.validated_at"
            );
        }
    }
};
