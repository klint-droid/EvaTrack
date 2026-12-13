<?php

namespace App\Domains\Households\Repositories;

use App\Domains\Households\DTOs\HouseholdDTO;
use App\Domains\Households\DTOs\HouseholdFilterDTO;
use App\Domains\Households\DTOs\MemberDTO;
use App\Domains\Households\Models\Household;
use App\Domains\Households\Models\HouseholdMember;
use App\Domains\Households\Models\HouseholdStatus;
use App\Domains\ReferenceData\Models\Address;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentHouseholdRepository implements HouseholdRepositoryInterface
{
    private array $relations = [
        'members',
        'members.gender',
        'members.relationship',
        'members.civilStatus',
        'members.vulnerableGroupDetails',
        'members.evacuatedMembers.evacuationRecord.center',
        'members.evacuatedMembers.evacuationRecord.event',
        'address',
        'address.barangay',
        'address.sitio',
        'address.purok',
        'currentEvacuation.center',
        'currentEvacuation.event',
        'currentEvacuation.unitAllocation.unit.type', 
        'currentEvacuation.verifier',                 
        'currentEvacuation.evacuatedMembers',
        'currentEvacuations.center',
        'currentEvacuations.event',
        'currentEvacuations.unitAllocation.unit.type',
        'currentEvacuations.evacuatedMembers',
        'latestEvacuation.center',
        'latestEvacuation.event',
    ];

    public function findWithRelations(string $id): Household
    {
        return Household::with($this->relations)
            ->where('household_id', $id)
            ->firstOrFail();
    }

    private function buildFilteredQuery(
        HouseholdFilterDTO $filters,
        ?string $assignedCenterId,
        bool $applyRegistrationType = true
    ) {
        $query = Household::query();

        $targetCenterId = $filters->centerId ?? ($assignedCenterId && $filters->status === 'evacuated' ? $assignedCenterId : null);

        if ($targetCenterId) {
            $query->whereHas('currentEvacuation', fn($q) => $q->where('center_id', $targetCenterId));
        }

        $cleanSearch = trim($filters->search ?? '');
        if (!empty($cleanSearch)) {
            $tokens = array_values(array_filter(explode(' ', $cleanSearch)));
            $query->where(function ($builder) use ($cleanSearch, $tokens) {
                $builder->where('household_name', 'LIKE', "%{$cleanSearch}%")
                    ->orWhere('household_id', 'LIKE', "%{$cleanSearch}%")
                    ->orWhere('contact_number', 'LIKE', "%{$cleanSearch}%")
                    ->orWhereHas('members', function ($q) use ($cleanSearch) {
                        $q->where('first_name', 'LIKE', "%{$cleanSearch}%")
                            ->orWhere('last_name', 'LIKE', "%{$cleanSearch}%")
                            ->orWhere(DB::raw("CONCAT(first_name, ' ', last_name)"), 'LIKE', "%{$cleanSearch}%")
                            ->orWhere(DB::raw("CONCAT(last_name, ' ', first_name)"), 'LIKE', "%{$cleanSearch}%")
                            ->orWhere(DB::raw("CONCAT_WS(' ', first_name, middle_name, last_name)"), 'LIKE', "%{$cleanSearch}%");
                    });

                if (count($tokens) > 1) {
                    $builder->orWhere(function ($subBuilder) use ($tokens) {
                        foreach ($tokens as $token) {
                            $subBuilder->where(function ($tokenBuilder) use ($token) {
                                $tokenBuilder->where('household_name', 'LIKE', "%{$token}%")
                                    ->orWhere('household_id', 'LIKE', "%{$token}%")
                                    ->orWhere('contact_number', 'LIKE', "%{$token}%")
                                    ->orWhereHas('members', function ($q) use ($token) {
                                        $q->where('first_name', 'LIKE', "%{$token}%")
                                            ->orWhere('last_name', 'LIKE', "%{$token}%")
                                            ->orWhere('middle_name', 'LIKE', "%{$token}%");
                                    });
                            });
                        }
                    });
                }
            });
        }

        if (!empty($filters->eventId)) {
            if ($filters->status === 'evacuated') {
                $query->whereHas('evacuations', function ($q) use ($filters) {
                    $q->where('event_id', $filters->eventId);
                });
            } else {
                $query->whereDoesntHave('evacuations', function ($q) use ($filters) {
                    $q->where('event_id', $filters->eventId);
                });
            }
        } else {
            if ($filters->status === 'evacuated') {
                $query->whereHas('currentEvacuation');
            } elseif ($filters->status === 'not_evacuated') {
                $query->whereDoesntHave('currentEvacuation');
            }
        }

        if ($applyRegistrationType) {
            if ($filters->registrationType === 'new') {
                $query->where('household_id', 'LIKE', 'NHH-%');
            } elseif ($filters->registrationType === 'registered') {
                $query->where('household_id', 'NOT LIKE', 'NHH-%');
            }
        }

        if ($filters->vulnerableOnly) {
            $query->whereHas('members', function ($q) {
                $q->where('is_senior', 1)
                    ->orWhere('is_pwd', 1)
                    ->orWhere('is_pregnant', 1)
                    ->orWhereHas('vulnerableGroupDetails');
            });
        }

        return $query;
    }

    public function getFilteredList(HouseholdFilterDTO $filters, ?string $assignedCenterId): LengthAwarePaginator
    {
        return $this->buildFilteredQuery($filters, $assignedCenterId, true)
            ->withCount([
                'members',
                'members as vulnerable_members_count' => function ($q) {
                    $q->where('is_senior', 1)
                        ->orWhere('is_pwd', 1)
                        ->orWhere('is_pregnant', 1)
                        ->orWhereHas('vulnerableGroupDetails');
                },
            ])
            ->with([
                'address.barangay',
                'address.sitio',
                'address.purok',
                'currentEvacuation.center',
                'currentEvacuation.event',
                'currentEvacuation.unitAllocation.unit',
                'latestEvacuation.center',
                'latestEvacuation.event',
            ])
            ->orderBy('household_id', 'asc')
            ->paginate(15, ['*'], 'page', $filters->page);
    }

    public function getSummaryStats(HouseholdFilterDTO $filters, ?string $assignedCenterId): array
    {
        $baseQuery = $this->buildFilteredQuery($filters, $assignedCenterId, false);

        $totalHouseholds      = (clone $baseQuery)->count();
        $newHouseholds        = (clone $baseQuery)->where('household_id', 'LIKE', 'NHH-%')->count();
        $registeredHouseholds = max(0, $totalHouseholds - $newHouseholds);

        $evacuatedHouseholds = (clone $baseQuery)
            ->whereHas('currentEvacuation', function ($q) {
                $q->where('evacuated_count', '>', 0);
            })
            ->count();

        $notEvacuatedHouseholds = max(0, $totalHouseholds - $evacuatedHouseholds);

        $totalMembers = HouseholdMember::whereIn(
            'household_id',
            (clone $baseQuery)->select('household_id')
        )->count();

        return [
            'total_households'         => $totalHouseholds,
            'registered_households'    => $registeredHouseholds,
            'new_households'           => $newHouseholds,
            'evacuated_households'     => $evacuatedHouseholds,
            'not_evacuated_households' => $notEvacuatedHouseholds,
            'total_members'            => $totalMembers,
        ];
    }

    public function create(HouseholdDTO $dto): Household
    {
        return Household::create([
            'household_name' => $dto->householdName,
            'contact_number' => $dto->contactNumber,
            'address_id'     => $dto->addressId,
        ]);
    }

    public function update(string $id, HouseholdDTO $dto): Household
    {
        $household = Household::with('address')->where('household_id', $id)->firstOrFail();

        $household->update(array_filter([
            'household_name' => $dto->householdName,
            'contact_number' => $dto->contactNumber,
        ]));

        if ($household->address) {
            $updates = array_filter([
                'street' => $dto->street,
            ]);
            if (!empty($dto->barangay)) {
                $brgyId = \App\Domains\ReferenceData\Models\Barangay::where('barangay_name', 'like', "%{$dto->barangay}%")->value('barangay_id');
                if ($brgyId) $updates['barangay_id'] = $brgyId;
            }
            if (!empty($dto->purok)) {
                $sitioId = \App\Domains\ReferenceData\Models\Sitio::where('sitio_name', 'like', "%{$dto->purok}%")->value('sitio_id');
                if ($sitioId) $updates['sitio_id'] = $sitioId;
            }
            if (!empty($updates)) {
                $household->address->update($updates);
            }
        }

        return $household;
    }

    public function delete(string $id): void
    {
        $household = Household::where('household_id', $id)->firstOrFail();
        
        if ($household->address) {
            $household->address->delete();
        }

        $household->members()->delete();
        $household->delete();
    }

    public function createAddress(Household $household, HouseholdDTO $dto): void
    {
        $brgyId = !empty($dto->barangay)
            ? \App\Domains\ReferenceData\Models\Barangay::where('barangay_name', 'like', "%{$dto->barangay}%")->value('barangay_id')
            : null;
        $sitioId = !empty($dto->purok)
            ? \App\Domains\ReferenceData\Models\Sitio::where('sitio_name', 'like', "%{$dto->purok}%")->value('sitio_id')
            : null;

        $address = Address::create([
            'barangay_id' => $brgyId,
            'sitio_id'    => $sitioId,
            'street'      => $dto->street,
        ]);

        $household->update(['address_id' => $address->address_id]);
    }

    public function addMember(string $householdId, MemberDTO $dto): HouseholdMember
    {
        $member = HouseholdMember::create([
            'household_id'    => $householdId,
            'first_name'      => $dto->firstName,
            'middle_name'     => $dto->middleName,
            'last_name'       => $dto->lastName,
            'birth_date'      => $dto->birthDate,
            'gender_id'       => $dto->genderId,
            'relationship_id' => $dto->relationshipId,
            'civil_status_id' => $dto->civilStatusId,
        ]);

        if (!empty($dto->vulnerableGroupIds)) {
            $member->vulnerableGroupDetails()->sync($dto->vulnerableGroupIds);
        }

        return $member;
    }

    public function updateMember(string $memberId, MemberDTO $dto): HouseholdMember
    {
        $member = HouseholdMember::findOrFail($memberId);

        $member->update(array_filter([
            'first_name'      => $dto->firstName,
            'middle_name'     => $dto->middleName,
            'last_name'       => $dto->lastName,
            'birth_date'      => $dto->birthDate,
            'gender_id'       => $dto->genderId,
            'relationship_id' => $dto->relationshipId,
            'civil_status_id' => $dto->civilStatusId,
        ]));

        if ($dto->vulnerableGroupIds !== null) {
            $member->vulnerableGroupDetails()->sync($dto->vulnerableGroupIds);
        }

        return $member;
    }

    public function deleteMember(string $memberId): void
    {
        $member = HouseholdMember::findOrFail($memberId);
        $member->delete();
    }
}
