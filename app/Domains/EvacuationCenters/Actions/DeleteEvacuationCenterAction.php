<?php

namespace App\Domains\EvacuationCenters\Actions;

use App\Domains\EvacuationCenters\Repositories\EvacuationCenterRepositoryInterface;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DeleteEvacuationCenterAction
{
    public function __construct(
        private EvacuationCenterRepositoryInterface $repository
    ) {}

    /**
     * Enables or disables an evacuation center for logging/auditing purposes
     * instead of deleting it. Prevents disabling when active evacuations exist.
     */
    public function execute(EvacuationCenter $center, ?string $targetStatus = null): EvacuationCenter
    {
        $currentStatus = strtolower((string) ($center->status ?: 'active'));
        $nextStatus = $targetStatus
            ? strtolower($targetStatus)
            : ($currentStatus === 'inactive' ? 'active' : 'inactive');

        $capacityInfo = $this->repository->getCapacityInfo($center);
        $currentOccupancy = (int) ($capacityInfo['current_occupancy'] ?? 0);
        $householdCount = (int) ($capacityInfo['household_count'] ?? 0);

        if ($nextStatus === 'inactive' && ($currentOccupancy > 0 || $householdCount > 0)) {
            throw new \DomainException(
                "Cannot disable {$center->name} while there are active evacuations ({$householdCount} household(s), {$currentOccupancy} evacuee(s) currently admitted)."
            );
        }

        $updated = $this->repository->update($center, [
            'status'     => $nextStatus,
            'updated_at' => now(),
        ]);

        try {
            $user = Auth::user();
            DB::connection('mysql_v2')->table('audit_logs')->insert([
                'user_id'         => $user?->user_id,
                'role_key'        => $user?->role?->role_key ?? null,
                'module'          => 'evacuation_centers',
                'action'          => $nextStatus === 'active' ? 'enable_center' : 'disable_center',
                'reference_table' => 'evacuation_centers',
                'reference_id'    => (string) $center->evacuation_center_id,
                'old_values'      => json_encode(['status' => $currentStatus]),
                'new_values'      => json_encode(['status' => $nextStatus]),
                'ip_address'      => request()?->ip(),
                'user_agent'      => substr((string) request()?->userAgent(), 0, 255),
                'created_at'      => now(),
            ]);
        } catch (\Throwable $e) {
            // Best-effort audit log insert
        }

        $updated->current_occupancy = $currentOccupancy;
        $updated->household_count = $householdCount;

        return $updated;
    }
}
