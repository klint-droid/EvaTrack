<?php

namespace App\Domains\Authentication\Actions;

use App\Domains\Authentication\Models\CenterPersonnelAssignment;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Repositories\UserRepositoryInterface;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Notifications\Contracts\SmsGatewayInterface;
use App\Domains\Notifications\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Class AssignCenterAction
 *
 * Adheres to Single Responsibility Principle (SRP).
 * Validates center assignment authorization, logs assignments in center_personnel_assignments
 * (Single Source of Truth), and notifies personnel via in-app & SMS.
 */
class AssignCenterAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly SmsGatewayInterface $smsGateway
    ) {}

    /**
     * @return array{user: User, already_assigned: bool}
     */
    public function execute(User $authUser, User $targetUser, ?string $assignedCenterId): array
    {
        $targetUser = $targetUser->fresh() ?? $targetUser;

        // Evac admin cannot assign a super admin
        if ($authUser->isEvacAdmin() && $targetUser->role?->role_key === 'super_admin') {
            throw new HttpException(403, 'You cannot assign a super admin');
        }

        $currentAssignment = $targetUser->currentAssignment()->first();
        $oldCenterId = $currentAssignment?->evacuation_center_id;

        // Idempotent check: if already assigned to this center (or already unassigned)
        if ($oldCenterId === $assignedCenterId) {
            return [
                'user'             => $targetUser->loadMissing(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']),
                'already_assigned' => true,
            ];
        }

        DB::connection('mysql_v2')->transaction(function () use ($authUser, $targetUser, $assignedCenterId) {
            if (!empty($assignedCenterId)) {
                // Verify target center exists
                $center = EvacuationCenter::find($assignedCenterId);
                if (!$center) {
                    throw new HttpException(404, 'Evacuation center not found');
                }

                // 1. Relieve any current active assignment(s) as transferred
                CenterPersonnelAssignment::where('user_id', $targetUser->user_id)
                    ->active()
                    ->update([
                        'status'      => 'transferred',
                        'relieved_at' => now(),
                        'remarks'     => "Transferred to center {$assignedCenterId} ({$center->name}) by {$authUser->user_id}",
                    ]);

                // 2. Create new active assignment record (Single Source of Truth)
                CenterPersonnelAssignment::create([
                    'user_id'              => $targetUser->user_id,
                    'evacuation_center_id' => $assignedCenterId,
                    'assigned_by'          => $authUser->user_id,
                    'event_id'             => $center->current_event_id,
                    'status'               => 'active',
                    'assigned_at'          => now(),
                ]);
            } else {
                // Unassignment / Relieving
                CenterPersonnelAssignment::where('user_id', $targetUser->user_id)
                    ->active()
                    ->update([
                        'status'      => 'completed',
                        'relieved_at' => now(),
                        'remarks'     => "Relieved from assignment by {$authUser->user_id}",
                    ]);
            }
        });

        $updated = $targetUser->fresh(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']) ?? $targetUser;

        // Send notifications (In-app + SMS)
        $this->notifyPersonnel($authUser, $updated, $assignedCenterId, $oldCenterId);

        return [
            'user'             => $updated,
            'already_assigned' => false,
        ];
    }

    /**
     * Notify personnel of center assignment/unassignment via in-app notification and SMS.
     */
    protected function notifyPersonnel(User $authUser, User $targetUser, ?string $newCenterId, ?string $oldCenterId): void
    {
        $adminName = trim($authUser->name) ?: 'EvaTrack Administration';

        if (!empty($newCenterId)) {
            $center = EvacuationCenter::find($newCenterId);
            $centerName = $center ? $center->name : 'Assigned Evacuation Center';

            // 1. In-App Notification
            try {
                UserNotification::create([
                    'user_id' => $targetUser->user_id,
                    'type'    => 'center_assignment',
                    'title'   => 'Evacuation Center Assignment',
                    'message' => "You have been assigned to {$centerName} by {$adminName}.",
                    'data'    => [
                        'center_id'   => $newCenterId,
                        'center_name' => $centerName,
                        'assigned_by' => $adminName,
                    ],
                ]);
            } catch (\Throwable $e) {
                Log::error('[AssignCenterAction] Failed to create in-app notification: ' . $e->getMessage());
            }

            // 2. SMS Notification via Android SMS Gateway
            if (!empty($targetUser->contact_number)) {
                $recipientPhone = $this->normalizePhoneNumber($targetUser->contact_number);
                $smsMessage = "EvaTrack Alert: Hello {$targetUser->first_name}, you have been assigned to {$centerName} by {$adminName}. Please report to the center or check your EvaTrack portal.";

                try {
                    $this->smsGateway->send($recipientPhone, $smsMessage);
                } catch (\Throwable $e) {
                    Log::warning('[AssignCenterAction] Failed to send assignment SMS: ' . $e->getMessage(), [
                        'user_id' => $targetUser->user_id,
                        'phone'   => $recipientPhone,
                    ]);
                }
            }
        } else {
            // Unassignment
            $oldCenterName = null;
            if (!empty($oldCenterId)) {
                $oldCenter = EvacuationCenter::find($oldCenterId);
                $oldCenterName = $oldCenter ? $oldCenter->name : null;
            }

            $unassignMsg = $oldCenterName
                ? "You have been unassigned from {$oldCenterName} by {$adminName}."
                : "You have been unassigned from your evacuation center by {$adminName}.";

            // 1. In-App Notification
            try {
                UserNotification::create([
                    'user_id' => $targetUser->user_id,
                    'type'    => 'center_unassignment',
                    'title'   => 'Center Assignment Updated',
                    'message' => $unassignMsg,
                    'data'    => [
                        'assigned_by' => $adminName,
                    ],
                ]);
            } catch (\Throwable $e) {
                Log::error('[AssignCenterAction] Failed to create in-app unassignment notification: ' . $e->getMessage());
            }

            // 2. SMS Notification via Android SMS Gateway
            if (!empty($targetUser->contact_number)) {
                $recipientPhone = $this->normalizePhoneNumber($targetUser->contact_number);
                $smsMessage = "EvaTrack Alert: Hello {$targetUser->first_name}, {$unassignMsg}";

                try {
                    $this->smsGateway->send($recipientPhone, $smsMessage);
                } catch (\Throwable $e) {
                    Log::warning('[AssignCenterAction] Failed to send unassignment SMS: ' . $e->getMessage(), [
                        'user_id' => $targetUser->user_id,
                        'phone'   => $recipientPhone,
                    ]);
                }
            }
        }
    }

    /**
     * Normalizes a Philippine contact number into standard E.164 (+63...).
     */
    protected function normalizePhoneNumber(string $contactNumber): string
    {
        $cleaned = preg_replace('/[^0-9]/', '', $contactNumber);

        if (str_starts_with($cleaned, '09')) {
            return '+63' . substr($cleaned, 1);
        }

        if (str_starts_with($cleaned, '9') && strlen($cleaned) === 10) {
            return '+63' . $cleaned;
        }

        if (str_starts_with($cleaned, '639')) {
            return '+' . $cleaned;
        }

        return str_starts_with($contactNumber, '+') ? $contactNumber : '+' . $cleaned;
    }
}
