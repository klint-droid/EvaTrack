<?php

namespace App\Domains\Authentication\Actions;

use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Repositories\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Class ListUsersAction
 *
 * Adheres to Single Responsibility Principle (SRP).
 * Handles user querying, role scoping based on caller authorization, and pagination.
 */
class ListUsersAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {}

    public function execute(User $authUser, ?string $search = null, ?string $role = null, int $perPage = 10, string $status = 'active'): LengthAwarePaginator
    {
        $allowedRoles = $this->allowedRolesFor($authUser);
        $normalizedStatus = in_array($status, ['active', 'archived', 'all'], true) ? $status : 'active';

        return $this->userRepository->paginateWithFilters(
            search: $search,
            role: $role,
            allowedRoles: $allowedRoles,
            perPage: $perPage,
            status: $normalizedStatus
        );
    }

    public function getStatusCounts(User $authUser): array
    {
        $allowedRoles = $this->allowedRolesFor($authUser);

        return [
            'active'   => $this->userRepository->countByStatus($allowedRoles, false),
            'archived' => $this->userRepository->countByStatus($allowedRoles, true),
        ];
    }

    private function allowedRolesFor(User $authUser): array
    {
        // evac_admin cannot view super_admin
        return $authUser->isEvacAdmin()
            ? ['evac_personnel', 'evac_admin']
            : ['evac_personnel', 'evac_admin', 'super_admin'];
    }
}
