<?php

namespace App\Domains\Authentication\Actions;

use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Repositories\UserRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Class RestoreUserAction
 *
 * Restores an archived (soft-deleted) user account.
 * Enforces role-level authorization:
 * - Evacuation Admins may only restore personnel accounts.
 * - Super Admins may restore any archived staff account.
 */
class RestoreUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {}

    public function execute(User $authUser, User $archivedUser): User
    {
        if ($authUser->isEvacAdmin() && $archivedUser->role?->role_key !== 'evac_personnel') {
            throw new HttpException(403, 'Admin can only restore personnel accounts');
        }

        return $this->userRepository->restore($archivedUser);
    }
}
