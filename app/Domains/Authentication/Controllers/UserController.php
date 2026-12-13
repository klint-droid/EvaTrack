<?php

namespace App\Domains\Authentication\Controllers;

use App\Domains\Authentication\Actions\AssignCenterAction;
use App\Domains\Authentication\Actions\CreateUserAction;
use App\Domains\Authentication\Actions\DeleteUserAction;
use App\Domains\Authentication\Actions\ListUsersAction;
use App\Domains\Authentication\Actions\RestoreUserAction;
use App\Domains\Authentication\Actions\UpdatePasswordAction;
use App\Domains\Authentication\Actions\UpdateProfileAction;
use App\Domains\Authentication\Actions\UpdateUserAction;
use App\Domains\Authentication\DTOs\CreateUserDTO;
use App\Domains\Authentication\DTOs\UpdateProfileDTO;
use App\Domains\Authentication\DTOs\UpdateUserDTO;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Repositories\UserRepositoryInterface;
use App\Domains\Authentication\Requests\AssignCenterRequest;
use App\Domains\Authentication\Requests\StoreUserRequest;
use App\Domains\Authentication\Requests\UpdatePasswordRequest;
use App\Domains\Authentication\Requests\UpdateProfileRequest;
use App\Domains\Authentication\Requests\UpdateUserRequest;
use App\Domains\Authentication\Resources\UserResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Class UserController
 *
 * Adheres to SOLID Principles:
 * - Single Responsibility (SRP): Thin HTTP orchestrator; business logic is delegated to Actions,
 *   validation to FormRequests, data transfer to DTOs, persistence to UserRepository, and serialization to UserResource.
 * - Dependency Inversion (DIP): Injects Actions and UserRepositoryInterface rather than directly referencing Eloquent models.
 * - Open-Closed (OCP): New capabilities or policies are added by creating/decorating Actions without bloating this controller.
 * - Liskov Substitution (LSP): All endpoints return standardized UserResource schemas.
 */
class UserController extends Controller
{
    /**
     * List users with optional search and role filtering.
     */
    #[OA\Get(
        path: '/users',
        summary: 'List users',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Search term for name/contact', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'role', in: 'query', description: 'Filter by role', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Filter by account status (active, archived, all)', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'archived', 'all'], default: 'active'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function index(Request $request, ListUsersAction $action): JsonResponse
    {
        $status = (string) $request->input('status', 'active');

        $users = $action->execute(
            authUser: $request->user(),
            search: $request->input('q'),
            role: $request->input('role'),
            status: $status
        );

        $users->getCollection()->transform(function ($user) use ($request) {
            return (new UserResource($user))->toArray($request);
        });

        $payload = $users->toArray();
        $payload['counts'] = $action->getStatusCounts($request->user());

        return response()->json($payload);
    }

    /**
     * Create a new user.
     */
    #[OA\Post(
        path: '/users',
        summary: 'Create user',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['first_name', 'last_name', 'password', 'contact_number'],
            properties: [
                new OA\Property(property: 'first_name', type: 'string'),
                new OA\Property(property: 'last_name', type: 'string'),
                new OA\Property(property: 'password', type: 'string', format: 'password'),
                new OA\Property(property: 'role', type: 'string', enum: ['evac_personnel', 'evac_admin', 'super_admin']),
                new OA\Property(property: 'contact_number', type: 'string')
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Created successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function createUser(StoreUserRequest $request, CreateUserAction $action): JsonResponse
    {
        $dto = CreateUserDTO::fromRequest($request);
        $user = $action->execute($request->user(), $dto);

        return response()->json([
            'message' => 'User created successfully',
            'user'    => new UserResource($user),
        ], 201);
    }

    /**
     * Update an existing user.
     */
    #[OA\Put(
        path: '/users/{id}',
        summary: 'Update user',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'first_name', type: 'string'),
                new OA\Property(property: 'last_name', type: 'string'),
                new OA\Property(property: 'role', type: 'string', enum: ['evac_personnel', 'evac_admin', 'super_admin']),
                new OA\Property(property: 'contact_number', type: 'string')
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Updated successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function updateUser(
        UpdateUserRequest $request,
        string $id,
        UpdateUserAction $action,
        UserRepositoryInterface $userRepository
    ): JsonResponse {
        $targetUser = $userRepository->findById($id);
        if (!$targetUser) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $dto = UpdateUserDTO::fromRequest($request);
        $updatedUser = $action->execute($request->user(), $targetUser, $dto);

        return response()->json([
            'message' => 'User updated successfully',
            'user'    => new UserResource($updatedUser),
        ]);
    }

    /**
     * Archive (soft-delete) an existing user. Hard deletion is disallowed.
     */
    #[OA\Delete(
        path: '/users/{id}',
        summary: 'Archive user',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Archived successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function deleteUser(
        Request $request,
        string $id,
        DeleteUserAction $action,
        UserRepositoryInterface $userRepository
    ): JsonResponse {
        $targetUser = $userRepository->findById($id);
        if (!$targetUser) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $action->execute($request->user(), $targetUser);

        return response()->json([
            'message' => 'User archived successfully'
        ]);
    }

    /**
     * Restore a previously archived user account.
     */
    #[OA\Post(
        path: '/users/{id}/restore',
        summary: 'Restore archived user',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Restored successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    #[OA\Response(response: 404, description: 'Archived user not found')]
    public function restoreUser(
        Request $request,
        string $id,
        RestoreUserAction $action,
        UserRepositoryInterface $userRepository
    ): JsonResponse {
        $archivedUser = $userRepository->findTrashedById($id);
        if (!$archivedUser) {
            return response()->json(['message' => 'Archived user not found'], 404);
        }

        $restored = $action->execute($request->user(), $archivedUser);

        return response()->json([
            'message' => 'User restored successfully',
            'user'    => new UserResource($restored),
        ]);
    }

    /**
     * Assign an evacuation center to a user.
     */
    #[OA\Post(
        path: '/users/{user}/assign-center',
        summary: 'Assign evacuation center to user',
        security: [['bearerAuth' => []]],
        tags: ['Users']
    )]
    #[OA\Parameter(name: 'user', in: 'path', description: 'User ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'assigned_center_id', type: 'string', nullable: true)
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Assigned successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function assignCenter(
        AssignCenterRequest $request,
        string $user_id,
        AssignCenterAction $action,
        UserRepositoryInterface $userRepository
    ): JsonResponse {
        $targetUser = $userRepository->findById($user_id);
        if (!$targetUser) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $result = $action->execute(
            authUser: $request->user(),
            targetUser: $targetUser,
            assignedCenterId: $request->input('assigned_center_id')
        );

        return response()->json([
            'message' => $result['already_assigned']
                ? 'User already assigned to this center'
                : 'User assigned successfully',
            'data'    => new UserResource($result['user']),
        ]);
    }

    /**
     * Update current authenticated user's self profile.
     */
    public function updateProfile(UpdateProfileRequest $request, UpdateProfileAction $action): JsonResponse
    {
        $dto = UpdateProfileDTO::fromRequest($request);
        $updatedUser = $action->execute($request->user(), $dto);

        return response()->json([
            'message' => 'Profile updated successfully',
            'user'    => new UserResource($updatedUser),
        ]);
    }

    /**
     * Update current authenticated user's self password.
     */
    public function updatePassword(UpdatePasswordRequest $request, UpdatePasswordAction $action): JsonResponse
    {
        $action->execute(
            user: $request->user(),
            currentPassword: $request->input('current_password'),
            newPassword: $request->input('new_password')
        );

        return response()->json([
            'message' => 'Password updated successfully'
        ]);
    }

    /**
     * Get all personnel station assignment logs across centers and events.
     */
    public function assignmentLogs(): JsonResponse
    {
        $rows = \Illuminate\Support\Facades\DB::connection('mysql_v2')
            ->table('center_personnel_assignments as cpa')
            ->leftJoin('users as u', 'u.user_id', '=', 'cpa.user_id')
            ->leftJoin('users as ab', 'ab.user_id', '=', 'cpa.assigned_by')
            ->leftJoin('evacuation_centers as ec', 'ec.evacuation_center_id', '=', 'cpa.evacuation_center_id')
            ->leftJoin('disaster_events as de', 'de.event_id', '=', 'cpa.event_id')
            ->select([
                'cpa.assignment_id',
                'cpa.user_id',
                'cpa.evacuation_center_id',
                'cpa.event_id',
                'cpa.status',
                'cpa.assigned_at',
                'cpa.relieved_at',
                'cpa.remarks',
                'cpa.created_at',
                'u.first_name as user_first_name',
                'u.last_name as user_last_name',
                'u.email as user_email',
                'u.contact_number as user_contact_number',
                'ab.first_name as assigned_by_first_name',
                'ab.last_name as assigned_by_last_name',
                'ec.name as center_name',
                'de.name as event_name',
                'de.started_at as event_started_at',
                'de.ended_at as event_ended_at',
            ])
            ->orderByDesc('cpa.assigned_at')
            ->orderByDesc('cpa.assignment_id')
            ->limit(250)
            ->get()
            ->map(function ($row) {
                $userName = trim(($row->user_first_name ?? '') . ' ' . ($row->user_last_name ?? ''));
                $assignedByName = trim(($row->assigned_by_first_name ?? '') . ' ' . ($row->assigned_by_last_name ?? ''));
                return [
                    'assignment_id'        => $row->assignment_id,
                    'user_id'              => $row->user_id,
                    'user_name'            => $userName !== '' ? $userName : ($row->user_email ?: $row->user_id),
                    'user_contact_number'  => $row->user_contact_number,
                    'evacuation_center_id' => $row->evacuation_center_id,
                    'center_name'          => $row->center_name ?: 'Unassigned Center',
                    'event_id'             => $row->event_id,
                    'event_name'           => $row->event_name,
                    'status'               => $row->status ?: 'active',
                    'assigned_at'          => $row->assigned_at,
                    'relieved_at'          => $row->relieved_at,
                    'assigned_by_name'     => $assignedByName !== '' ? $assignedByName : 'System',
                    'remarks'              => $row->remarks,
                    'created_at'           => $row->assigned_at ?? $row->created_at,
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
        ]);
    }

    /**
     * Get assignment history for a given user.
     */
    public function assignments(string $user_id, UserRepositoryInterface $userRepository): JsonResponse
    {
        $targetUser = $userRepository->findById($user_id);
        if (!$targetUser) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $assignments = $targetUser->assignments()
            ->with(['center:evacuation_center_id,name,osm_address,capacity', 'assignedBy:user_id,first_name,last_name,email'])
            ->get();

        return response()->json([
            'data' => $assignments,
        ]);
    }

    /**
     * Lightweight active staff directory for @mention tagging in comments.
     */
    public function mentionable(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $query = User::query()
            ->with(['role:role_id,role_key,role_name', 'currentAssignment.center:evacuation_center_id,name'])
            ->whereIn('role_id', [
                User::ROLE_SUPER_ADMIN_ID,
                User::ROLE_EVAC_ADMIN_ID,
                User::ROLE_EVAC_PERSONNEL_ID,
            ])
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhereNull('is_active');
            })
            ->whereNull('deleted_at');

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like])
                    ->orWhere('email', 'like', $like);
            });
        }

        $users = $query
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(50)
            ->get()
            ->map(function (User $u) {
                $fullName = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));
                if ($fullName === '') {
                    $fullName = $u->name ?: ($u->email ? explode('@', $u->email)[0] : $u->user_id);
                }

                return [
                    'user_id'              => (string) $u->user_id,
                    'name'                 => $fullName,
                    'first_name'           => $u->first_name,
                    'last_name'            => $u->last_name,
                    'email'                => $u->email,
                    'role_key'             => $u->role?->role_key,
                    'role_name'            => $u->role?->role_name,
                    'assigned_center_id'   => $u->assigned_center_id,
                    'assigned_center_name' => $u->currentAssignment?->center?->name,
                ];
            })
            ->values();

        return response()->json([
            'data' => $users,
        ]);
    }
}