<?php

namespace App\Domains\Authentication\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Class UserResource
 *
 * Adheres to Liskov Substitution Principle (LSP) & Single Responsibility Principle (SRP).
 * Provides a standardized, predictable contract for User JSON serialization across all endpoints:
 * - POST /login
 * - GET  /user
 * - GET  /users
 * - POST /users
 * - PUT  /users/{id}
 * - POST /users/{id}/assign-center
 * - PUT  /user/profile
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Resolve active assignment from center_personnel_assignments (Single Source of Truth)
        $currentAssignment = $this->relationLoaded('currentPersonnelAssignment')
            ? $this->currentPersonnelAssignment
            : ($this->relationLoaded('currentAssignment')
                ? $this->currentAssignment
                : $this->currentAssignment()->with('center')->first());

        $assignedCenterId = $currentAssignment?->evacuation_center_id !== null
            ? (string) $currentAssignment->evacuation_center_id
            : null;

        $centerModel = $currentAssignment?->center
            ?? ($this->relationLoaded('assignedCenter') ? $this->assignedCenter : null);

        $assignedCenterData = null;
        if ($centerModel) {
            \App\Domains\Households\Models\HouseholdStatus::ensureSeeded();

            $activeEvacQuery = \App\Domains\Evacuations\Models\EvacuationRecord::where('center_id', $centerModel->evacuation_center_id)
                ->where('household_status_id', \App\Domains\Households\Models\HouseholdStatus::EVACUATED)
                ->where(function ($q) {
                    $q->whereNull('event_id')
                      ->orWhereHas('event', function ($eq) {
                          $eq->whereNull('ended_at');
                      });
                });

            $currentOccupancy = (int) (clone $activeEvacQuery)->sum('evacuated_count');
            $householdCount   = (int) (clone $activeEvacQuery)->distinct('household_id')->count('household_id');

            $assignedCenterData = [
                'id'                   => (string) $centerModel->evacuation_center_id,
                'evacuation_center_id' => (string) $centerModel->evacuation_center_id,
                'name'                 => $centerModel->name,
                'osm_address'          => $centerModel->osm_address,
                'capacity'             => (int) ($centerModel->capacity ?? 0),
                'current_occupancy'    => $currentOccupancy,
                'household_count'      => $householdCount,
            ];
        }

        $currentAssignmentData = null;
        if ($currentAssignment) {
            $currentAssignmentData = [
                'assignment_id'        => $currentAssignment->assignment_id,
                'evacuation_center_id' => $currentAssignment->evacuation_center_id,
                'center_name'          => $currentAssignment->center?->name,
                'assigned_by'          => $currentAssignment->assigned_by,
                'event_id'             => $currentAssignment->event_id,
                'status'               => $currentAssignment->status,
                'remarks'              => $currentAssignment->remarks,
                'assigned_at'          => $currentAssignment->assigned_at?->toISOString(),
                'relieved_at'          => $currentAssignment->relieved_at?->toISOString(),
            ];
        }

        return [
            'user_id'            => $this->user_id,
            'first_name'         => $this->first_name,
            'last_name'          => $this->last_name,
            'name'               => $this->name,
            'email'              => $this->email,
            'role_id'            => (int) $this->role_id,
            'role'               => $this->role?->role_key,
            'role_label'         => $this->role?->role_name ?? match ($this->role?->role_key) {
                'super_admin'    => 'Super Admin',
                'evac_admin'     => 'Evacuation Admin',
                'evac_personnel' => 'Evacuation Personnel',
                default          => 'User',
            },
            'assigned_center_id' => $assignedCenterId,
            'assigned_center'    => $assignedCenterData,
            'current_assignment' => $currentAssignmentData,
            'contact_number'     => $this->contact_number,
            'profile_photo_url'  => $this->profile_photo_url,
            'is_active'          => (bool) ($this->is_active ?? true),
            'is_archived'        => $this->deleted_at !== null,
            'archived_at'        => $this->deleted_at?->toISOString(),
            'created_at'         => $this->created_at?->toISOString(),
            'updated_at'         => $this->updated_at?->toISOString(),
        ];
    }
}
