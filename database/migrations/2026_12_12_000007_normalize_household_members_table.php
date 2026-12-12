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

        if (! $schema->hasTable('household_members')) {
            return;
        }

        // 1. Ensure Vocational exists in education_levels before backfilling education_level_id
        if ($schema->hasTable('education_levels')) {
            $hasVocational = $conn->table('education_levels')
                ->where('education_level_key', 'vocational')
                ->orWhereRaw('LOWER(education_level_label) = ?', ['vocational'])
                ->exists();

            if (! $hasVocational) {
                $nextId = (int) $conn->table('education_levels')->max('education_level_id') + 1;
                $conn->table('education_levels')->insert([
                    'education_level_id'    => $nextId,
                    'education_level_key'   => 'vocational',
                    'education_level_label' => 'Vocational',
                ]);
            }
        }

        // 2. Backfill any missing FK IDs from legacy text columns before dropping them
        if ($schema->hasColumn('household_members', 'education_level') && $schema->hasColumn('household_members', 'education_level_id') && $schema->hasTable('education_levels')) {
            $eduMap = $conn->table('education_levels')->get()->keyBy(fn ($r) => strtolower(trim((string) $r->education_level_label)));
            $rows = $conn->table('household_members')
                ->whereNull('education_level_id')
                ->whereNotNull('education_level')
                ->where('education_level', '!=', '')
                ->get(['member_id', 'education_level']);
            foreach ($rows as $row) {
                $match = $eduMap->get(strtolower(trim((string) $row->education_level)));
                if ($match) {
                    $conn->table('household_members')->where('member_id', $row->member_id)->update([
                        'education_level_id' => $match->education_level_id,
                    ]);
                }
            }
        }

        if ($schema->hasColumn('household_members', 'gender_id') && $schema->hasTable('genders')) {
            $hasGenderText = $schema->hasColumn('household_members', 'gender');
            $hasSexText = $schema->hasColumn('household_members', 'sex');
            if ($hasGenderText || $hasSexText) {
                $cols = array_values(array_filter(['member_id', $hasGenderText ? 'gender' : null, $hasSexText ? 'sex' : null]));
                $rows = $conn->table('household_members')->whereNull('gender_id')->get($cols);
                foreach ($rows as $row) {
                    $raw = strtolower(trim((string) (($row->gender ?? '') ?: ($row->sex ?? ''))));
                    $gid = match ($raw) {
                        'm', 'male'   => 1,
                        'f', 'female' => 2,
                        'other'       => 3,
                        default       => null,
                    };
                    if ($gid !== null) {
                        $conn->table('household_members')->where('member_id', $row->member_id)->update(['gender_id' => $gid]);
                    }
                }
            }
        }

        if ($schema->hasColumn('household_members', 'civil_status') && $schema->hasColumn('household_members', 'civil_status_id') && $schema->hasTable('civil_statuses')) {
            $csMap = $conn->table('civil_statuses')->get()->keyBy(fn ($r) => strtolower(trim((string) $r->status_label)));
            $rows = $conn->table('household_members')
                ->whereNull('civil_status_id')
                ->whereNotNull('civil_status')
                ->where('civil_status', '!=', '')
                ->get(['member_id', 'civil_status']);
            foreach ($rows as $row) {
                $match = $csMap->get(strtolower(trim((string) $row->civil_status)));
                if ($match) {
                    $conn->table('household_members')->where('member_id', $row->member_id)->update([
                        'civil_status_id' => $match->status_id,
                    ]);
                }
            }
        }

        if ($schema->hasColumn('household_members', 'relation') && $schema->hasColumn('household_members', 'relationship_id') && $schema->hasTable('relationships')) {
            $relMap = $conn->table('relationships')->get()->keyBy(fn ($r) => strtolower(trim((string) $r->relationship_label)));
            $rows = $conn->table('household_members')
                ->whereNull('relationship_id')
                ->whereNotNull('relation')
                ->where('relation', '!=', '')
                ->get(['member_id', 'relation']);
            foreach ($rows as $row) {
                $match = $relMap->get(strtolower(trim((string) $row->relation)));
                if ($match) {
                    $conn->table('household_members')->where('member_id', $row->member_id)->update([
                        'relationship_id' => $match->relationship_id,
                    ]);
                }
            }
        }

        // 3. Reconcile is_senior from birth_date (age >= 60)
        if ($schema->hasColumn('household_members', 'is_senior') && $schema->hasColumn('household_members', 'birth_date')) {
            $conn->statement("
                UPDATE `household_members`
                SET `is_senior` = CASE WHEN TIMESTAMPDIFF(YEAR, `birth_date`, CURDATE()) >= 60 THEN 1 ELSE 0 END
                WHERE `birth_date` IS NOT NULL
            ");
        }

        // 4. Sync member_vulnerable_groups from canonical demographic flags + age
        if ($schema->hasTable('member_vulnerable_groups') && $schema->hasTable('vulnerable_groups')) {
            $vgIds = $conn->table('vulnerable_groups')->pluck('vulnerable_group_id', 'vulnerable_group_key')->all();
            $members = $conn->table('household_members')
                ->whereNull('deleted_at')
                ->get(['member_id', 'birth_date', 'is_senior', 'is_pwd', 'is_pregnant']);

            foreach ($members as $m) {
                $age = $m->birth_date ? (int) (new \DateTime((string) $m->birth_date))->diff(new \DateTime())->y : null;
                $keys = [];
                if ((int) $m->is_senior === 1 || ($age !== null && $age >= 60)) {
                    $keys[] = 'elderly';
                }
                if ($age !== null && $age < 18) {
                    $keys[] = 'children';
                }
                if ((int) $m->is_pwd === 1) {
                    $keys[] = 'pwd';
                }
                if ((int) $m->is_pregnant === 1) {
                    $keys[] = 'pregnant';
                }

                foreach ($keys as $key) {
                    if (! isset($vgIds[$key])) {
                        continue;
                    }
                    $exists = $conn->table('member_vulnerable_groups')
                        ->where('member_id', $m->member_id)
                        ->where('vulnerable_group_id', $vgIds[$key])
                        ->exists();
                    if (! $exists) {
                        $conn->table('member_vulnerable_groups')->insert([
                            'member_id'           => $m->member_id,
                            'vulnerable_group_id' => $vgIds[$key],
                        ]);
                    }
                }
            }
        }

        // 5. Drop the 8 redundant / legacy columns from household_members
        $columnsToDrop = array_values(array_filter(
            ['name', 'sex', 'gender', 'relation', 'civil_status', 'education_level', 'special_needs', 'legacy_member_id'],
            fn (string $col): bool => $schema->hasColumn('household_members', $col)
        ));

        if (! empty($columnsToDrop)) {
            $schema->table('household_members', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('household_members')) {
            return;
        }

        $schema->table('household_members', function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('household_members', 'name')) $table->string('name', 255)->nullable();
            if (! $schema->hasColumn('household_members', 'sex')) $table->string('sex', 1)->nullable();
            if (! $schema->hasColumn('household_members', 'gender')) $table->string('gender', 20)->nullable();
            if (! $schema->hasColumn('household_members', 'relation')) $table->string('relation', 50)->nullable();
            if (! $schema->hasColumn('household_members', 'civil_status')) $table->string('civil_status', 50)->nullable();
            if (! $schema->hasColumn('household_members', 'education_level')) $table->string('education_level', 100)->nullable();
            if (! $schema->hasColumn('household_members', 'special_needs')) $table->string('special_needs', 50)->nullable();
            if (! $schema->hasColumn('household_members', 'legacy_member_id')) $table->string('legacy_member_id', 255)->nullable();
        });

        $conn->statement("
            UPDATE `household_members` hm
            LEFT JOIN `genders` g ON g.gender_id = hm.gender_id
            LEFT JOIN `relationships` r ON r.relationship_id = hm.relationship_id
            LEFT JOIN `civil_statuses` cs ON cs.status_id = hm.civil_status_id
            LEFT JOIN `education_levels` el ON el.education_level_id = hm.education_level_id
            SET
                hm.name = NULLIF(TRIM(CONCAT_WS(' ', hm.first_name, hm.middle_name, hm.last_name)), ''),
                hm.gender = g.gender_label,
                hm.sex = CASE WHEN g.gender_key = 'female' THEN 'F' WHEN g.gender_key = 'male' THEN 'M' ELSE NULL END,
                hm.relation = r.relationship_label,
                hm.civil_status = cs.status_label,
                hm.education_level = el.education_level_label,
                hm.special_needs = CASE
                    WHEN hm.is_pwd = 1 THEN 'pwd'
                    WHEN hm.is_pregnant = 1 THEN 'pregnant'
                    WHEN hm.is_senior = 1 THEN 'senior'
                    WHEN TIMESTAMPDIFF(YEAR, hm.birth_date, CURDATE()) < 18 THEN 'child'
                    ELSE 'adult'
                END
        ");
    }
};
