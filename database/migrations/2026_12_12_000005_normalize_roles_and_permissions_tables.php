<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CANONICAL_PERMISSIONS = [
        ['permission_key' => 'module:dashboard', 'category' => 'web_module', 'label' => 'Dashboard'],
        ['permission_key' => 'module:geospatial_analytics', 'category' => 'web_module', 'label' => 'Geospatial & Analytics'],
        ['permission_key' => 'module:response_operations', 'category' => 'web_module', 'label' => 'Response Operations'],
        ['permission_key' => 'module:resources_requests', 'category' => 'web_module', 'label' => 'Resource Requests'],
        ['permission_key' => 'module:reports_documentation', 'category' => 'web_module', 'label' => 'Reports & Documentation'],
        ['permission_key' => 'module:personnel_access', 'category' => 'web_module', 'label' => 'Personnel & Access Management'],
        ['permission_key' => 'module:profile', 'category' => 'web_module', 'label' => 'Profile'],
        ['permission_key' => 'module:notifications', 'category' => 'web_module', 'label' => 'Notifications'],
        ['permission_key' => 'module:inquiries', 'category' => 'web_module', 'label' => 'Landing Inquiries'],
        ['permission_key' => 'module:field_assignments', 'category' => 'web_module', 'label' => 'Field Assignments'],
        ['permission_key' => 'capability:manage_personnel', 'category' => 'capability', 'label' => 'Manage Personnel'],
        ['permission_key' => 'capability:approve_requests', 'category' => 'capability', 'label' => 'Approve Requests'],
    ];

    public function up(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('roles')) {
            return;
        }

        // 1. Create normalized permissions table
        if (! $schema->hasTable('permissions')) {
            $schema->create('permissions', function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_0900_ai_ci';

                $table->increments('permission_id');
                $table->string('permission_key', 100)->unique('uk_permissions_key');
                $table->string('category', 50)->index('idx_permissions_category');
                $table->string('label', 150);
                $table->timestamps();
            });
        }

        // 2. Create normalized role_permissions bridge table (M:N)
        if (! $schema->hasTable('role_permissions')) {
            $schema->create('role_permissions', function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_0900_ai_ci';

                $table->integer('role_id');
                $table->unsignedInteger('permission_id');
                $table->timestamp('created_at')->nullable();

                $table->primary(['role_id', 'permission_id']);
                $table->index('permission_id', 'idx_role_permissions_permission');

                $table->foreign('role_id', 'fk_role_permissions_role')
                    ->references('role_id')
                    ->on('roles')
                    ->cascadeOnDelete()
                    ->cascadeOnUpdate();

                $table->foreign('permission_id', 'fk_role_permissions_permission')
                    ->references('permission_id')
                    ->on('permissions')
                    ->cascadeOnDelete()
                    ->cascadeOnUpdate();
            });
        }

        // 3. Seed canonical permissions catalog
        $now = now();
        foreach (self::CANONICAL_PERMISSIONS as $perm) {
            $conn->table('permissions')->updateOrInsert(
                ['permission_key' => $perm['permission_key']],
                [
                    'category'   => $perm['category'],
                    'label'      => $perm['label'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        $permIds = $conn->table('permissions')->pluck('permission_id', 'permission_key')->all();

        // 4. Preserve role_name if any row only had legacy roles.name populated
        if ($schema->hasColumn('roles', 'name') && $schema->hasColumn('roles', 'role_name')) {
            $conn->statement("UPDATE `roles` SET `role_name` = `name` WHERE (`role_name` IS NULL OR `role_name` = '') AND `name` IS NOT NULL AND `name` != ''");
        }

        // 5. Backfill role_permissions from legacy web_modules / can_manage_personnel / can_approve_requests
        $hasWebModules = $schema->hasColumn('roles', 'web_modules');
        $hasManage = $schema->hasColumn('roles', 'can_manage_personnel');
        $hasApprove = $schema->hasColumn('roles', 'can_approve_requests');

        if ($hasWebModules || $hasManage || $hasApprove) {
            $roles = $conn->table('roles')->get();
            foreach ($roles as $role) {
                if ($hasWebModules && $role->web_modules !== null) {
                    $modules = is_string($role->web_modules) ? json_decode($role->web_modules, true) : (array) $role->web_modules;
                    if (is_array($modules)) {
                        foreach ($modules as $mod) {
                            $modKey = 'module:' . trim((string) $mod);
                            if (! isset($permIds[$modKey])) {
                                $newId = $conn->table('permissions')->insertGetId([
                                    'permission_key' => $modKey,
                                    'category'       => 'web_module',
                                    'label'          => ucwords(str_replace('_', ' ', (string) $mod)),
                                    'created_at'     => $now,
                                    'updated_at'     => $now,
                                ]);
                                $permIds[$modKey] = $newId;
                            }
                            $conn->table('role_permissions')->updateOrInsert(
                                ['role_id' => $role->role_id, 'permission_id' => $permIds[$modKey]],
                                ['created_at' => $now]
                            );
                        }
                    }
                }

                if ($hasManage && (int) $role->can_manage_personnel === 1 && isset($permIds['capability:manage_personnel'])) {
                    $conn->table('role_permissions')->updateOrInsert(
                        ['role_id' => $role->role_id, 'permission_id' => $permIds['capability:manage_personnel']],
                        ['created_at' => $now]
                    );
                }

                if ($hasApprove && (int) $role->can_approve_requests === 1 && isset($permIds['capability:approve_requests'])) {
                    $conn->table('role_permissions')->updateOrInsert(
                        ['role_id' => $role->role_id, 'permission_id' => $permIds['capability:approve_requests']],
                        ['created_at' => $now]
                    );
                }
            }
        }

        // 6. Drop redundant/unnormalized columns from roles
        $columnsToDrop = array_values(array_filter(
            ['name', 'web_modules', 'can_manage_personnel', 'can_approve_requests'],
            fn (string $col): bool => $schema->hasColumn('roles', $col)
        ));

        if (! empty($columnsToDrop)) {
            $schema->table('roles', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql_v2');
        $conn = DB::connection('mysql_v2');

        if (! $schema->hasTable('roles')) {
            return;
        }

        $schema->table('roles', function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('roles', 'name')) {
                $table->string('name', 255)->nullable()->after('role_name');
            }
            if (! $schema->hasColumn('roles', 'web_modules')) {
                $table->json('web_modules')->nullable();
            }
            if (! $schema->hasColumn('roles', 'can_manage_personnel')) {
                $table->boolean('can_manage_personnel')->nullable();
            }
            if (! $schema->hasColumn('roles', 'can_approve_requests')) {
                $table->boolean('can_approve_requests')->nullable();
            }
        });

        $conn->statement("UPDATE `roles` SET `name` = `role_name` WHERE `name` IS NULL");

        if ($schema->hasTable('role_permissions') && $schema->hasTable('permissions')) {
            $links = $conn->table('role_permissions as rp')
                ->join('permissions as p', 'p.permission_id', '=', 'rp.permission_id')
                ->get(['rp.role_id', 'p.permission_key', 'p.category']);

            $byRole = $links->groupBy('role_id');
            $roles = $conn->table('roles')->get(['role_id', 'base_role_key']);

            foreach ($roles as $role) {
                $perms = $byRole->get($role->role_id, collect());
                if ($role->base_role_key === null && $perms->isEmpty()) {
                    continue;
                }
                $modules = $perms->where('category', 'web_module')
                    ->map(fn ($p) => preg_replace('/^module:/', '', (string) $p->permission_key))
                    ->values()
                    ->all();
                $canManage = $perms->contains('permission_key', 'capability:manage_personnel') ? 1 : 0;
                $canApprove = $perms->contains('permission_key', 'capability:approve_requests') ? 1 : 0;

                $conn->table('roles')->where('role_id', $role->role_id)->update([
                    'web_modules'          => json_encode($modules),
                    'can_manage_personnel' => $canManage,
                    'can_approve_requests' => $canApprove,
                ]);
            }
        }

        $schema->dropIfExists('role_permissions');
        $schema->dropIfExists('permissions');
    }
};
