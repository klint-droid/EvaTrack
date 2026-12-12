<?php

namespace App\Domains\Authentication\Repositories;

use App\Domains\Authentication\Models\CenterPersonnelAssignment;
use App\Domains\Authentication\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Class EloquentUserRepository
 *
 * Implements UserRepositoryInterface using Laravel Eloquent on the mysql_v2 database connection.
 * Encapsulates all direct database query operations for the User domain (SRP).
 */
class EloquentUserRepository implements UserRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function paginateWithFilters(?string $search, ?string $role, array $allowedRoles, int $perPage = 10, string $status = 'active'): LengthAwarePaginator
    {
        $query = match ($status) {
            'archived' => User::onlyTrashed()->with(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']),
            'all'      => User::withTrashed()->with(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']),
            default    => User::with(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']),
        };

        // Scope to caller's allowed roles
        $query->whereHas('role', function ($q) use ($allowedRoles) {
            $q->whereIn('role_key', $allowedRoles);
        });

        // Search query filter
        if ($search !== null && trim($search) !== '') {
            $q = trim($search);
            $query->where(function ($sub) use ($q) {
                $sub->where('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$q}%")
                    ->orWhere('user_id', 'like', "%{$q}%")
                    ->orWhere('contact_number', 'like', "%{$q}%");
            });
        }

        // Specific role filter
        if ($role !== null && trim($role) !== '') {
            $query->whereHas('role', function ($q) use ($role) {
                $q->where('role_key', $role);
            });
        }

        $orderColumn = $status === 'archived' ? 'deleted_at' : 'created_at';

        return $query->orderBy($orderColumn, 'desc')->paginate($perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function countByStatus(array $allowedRoles, bool $archived = false): int
    {
        $query = $archived ? User::onlyTrashed() : User::query();

        return $query->whereHas('role', function ($q) use ($allowedRoles) {
            $q->whereIn('role_key', $allowedRoles);
        })->count();
    }

    /**
     * {@inheritDoc}
     */
    public function findById(string $id): ?User
    {
        return User::with(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center'])->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findTrashedById(string $id): ?User
    {
        return User::onlyTrashed()
            ->with(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center'])
            ->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByContactNumber(string $contactNumber): ?User
    {
        return User::where('contact_number', $contactNumber)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): User
    {
        $user = User::create($data);
        return $user->load(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']);
    }

    /**
     * {@inheritDoc}
     */
    public function update(User $user, array $data): User
    {
        $user->update($data);
        return $user->load(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']);
    }

    /**
     * Archive (soft-delete) the user instead of hard-deleting:
     * - Deactivates account (`is_active = false`)
     * - Revokes all active Sanctum API tokens
     * - Relieves active center assignment in center_personnel_assignments
     * - Sets `deleted_at` via Eloquent SoftDeletes
     */
    public function delete(User $user): bool
    {
        $user->tokens()->delete();

        CenterPersonnelAssignment::where('user_id', $user->user_id)
            ->where('status', 'active')
            ->whereNull('relieved_at')
            ->update([
                'status'      => 'completed',
                'relieved_at' => now(),
                'remarks'     => 'Relieved automatically upon account archiving',
            ]);

        $user->forceFill([
            'is_active' => false,
        ])->save();

        return (bool) $user->delete();
    }

    /**
     * Restore a soft-deleted (archived) user and re-activate their account.
     */
    public function restore(User $user): User
    {
        $user->restore();
        $user->forceFill(['is_active' => true])->save();

        return $user->fresh(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']);
    }

    /**
     * {@inheritDoc}
     */
    public function countSuperAdmins(): int
    {
        return User::whereHas('role', function ($q) {
            $q->where('role_key', 'super_admin');
        })->count();
    }
}
