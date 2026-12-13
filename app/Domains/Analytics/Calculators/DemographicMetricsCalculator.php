<?php

namespace App\Domains\Analytics\Calculators;

use App\Domains\Evacuations\Models\EvacuatedMember;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Households\Models\HouseholdMember;
use App\Domains\Households\Models\HouseholdStatus;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Computes age, gender, and vulnerable-group demographics as well as legacy event/center breakdowns.
 */
class DemographicMetricsCalculator
{
    public function getDemographics(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $evacuationQuery = EvacuationRecord::query();

        AnalyticsQueryScope::applyAnalyticsStatusFilter($evacuationQuery, $eventId);
        AnalyticsQueryScope::applyEvacuationScope($evacuationQuery, $eventId, $centerId, $startDate, $endDate);

        $evacuationRecords = $evacuationQuery->get();
        $evacuationIds     = $evacuationRecords->pluck('evacuation_id');
        $householdIds      = $evacuationRecords->pluck('household_id')->unique()->filter();

        $evacuatedMembers = EvacuatedMember::with([
            'member.gender',
            'member.vulnerableGroupDetails',
        ])
        ->whereIn('evacuation_id', $evacuationIds)
        ->get();

        $memberList = collect();
        foreach ($evacuatedMembers as $em) {
            if ($em->member) {
                $memberList->push($em->member);
            }
        }

        // Fallback: If no explicit evacuated_members records matched, load members of evacuated households
        if ($memberList->isEmpty() && $householdIds->isNotEmpty()) {
            $memberList = HouseholdMember::with([
                'gender',
                'vulnerableGroupDetails',
            ])
            ->whereIn('household_id', $householdIds)
            ->get();
        }

        $children = 0;
        $youth    = 0;
        $adults   = 0;
        $elderly  = 0;
        $male     = 0;
        $female   = 0;
        $vulnerableCounts = [];

        foreach ($memberList as $member) {
            if (!$member) {
                continue;
            }

            if ($member->birth_date) {
                $age = Carbon::parse($member->birth_date)->age;
                if ($age <= 12) $children++;
                elseif ($age >= 13 && $age <= 17) $youth++;
                elseif ($age >= 18 && $age <= 59) $adults++;
                elseif ($age >= 60) $elderly++;
            }

            $genderModel = $member->getRelation('gender') ?? $member->gender;
            $genderKey   = strtolower($genderModel?->gender_key ?? '');
            if ($genderKey === 'male') $male++;
            elseif ($genderKey === 'female') $female++;

            $vgroups = $member->getRelation('vulnerableGroupDetails') ?? $member->vulnerableGroupDetails;
            if ($vgroups) {
                foreach ($vgroups as $vg) {
                    $key   = $vg->vulnerable_group_key;
                    $label = $vg->vulnerable_group_label;
                    if (!isset($vulnerableCounts[$key])) {
                        $vulnerableCounts[$key] = ['key' => $key, 'label' => $label, 'count' => 0];
                    }
                    $vulnerableCounts[$key]['count']++;
                }
            }
        }

        return [
            'age_groups' => [
                ['group' => 'Children (0-12)', 'count' => $children],
                ['group' => 'Youth (13-17)',   'count' => $youth],
                ['group' => 'Adults (18-59)',  'count' => $adults],
                ['group' => 'Elderly (60+)',   'count' => $elderly],
            ],
            'gender' => [
                ['gender' => 'Male',   'count' => $male],
                ['gender' => 'Female', 'count' => $female],
            ],
            'vulnerable_groups' => array_values($vulnerableCounts),
        ];
    }

    public function getEventAnalytics(mixed $eventId): array
    {
        $evacuationIds = EvacuationRecord::where('event_id', $eventId)->pluck('evacuation_id');

        return $this->buildLegacyAnalytics($this->loadEvacuatedMembers($evacuationIds));
    }

    public function getCenterAnalytics(mixed $eventId, string $centerId): array
    {
        $evacuationIds = EvacuationRecord::where('event_id', $eventId)
            ->where('center_id', $centerId)
            ->pluck('evacuation_id');

        return $this->buildLegacyAnalytics($this->loadEvacuatedMembers($evacuationIds));
    }

    private function loadEvacuatedMembers(Collection $evacuationIds): Collection
    {
        return EvacuatedMember::with([
            'member.gender',
            'member.vulnerableGroupDetails',
            'evacuationRecord',
        ])
        ->whereIn('evacuation_id', $evacuationIds)
        ->get();
    }

    private function buildLegacyAnalytics(Collection $members): array
    {
        $maleCount = 0;
        $femaleCount = 0;
        $childrenCount = 0;
        $adultCount = 0;
        $elderlyCount = 0;
        $pwdCount = 0;
        $pregnantCount = 0;

        foreach ($members as $evacuatedMember) {
            $member = $evacuatedMember->member;
            if (!$member) {
                continue;
            }

            $genderKey = $member->getRelation('gender')?->gender_key;
            if ($genderKey === 'male') $maleCount++;
            elseif ($genderKey === 'female') $femaleCount++;

            if ($member->birth_date) {
                $age = Carbon::parse($member->birth_date)->age;
                if ($age <= 12) $childrenCount++;
                elseif ($age >= 18 && $age <= 59) $adultCount++;
                elseif ($age >= 60) $elderlyCount++;
            }

            $vgroups = $member->vulnerableGroupDetails;
            if ($vgroups?->contains('vulnerable_group_key', 'pwd')) {
                $pwdCount++;
            }
            if ($vgroups?->contains('vulnerable_group_key', 'pregnant')) {
                $pregnantCount++;
            }
        }

        return [
            'total_population' => $members->count(),
            'total_households' => $members->pluck('evacuationRecord.household_id')->unique()->count(),
            'male_count'       => $maleCount,
            'female_count'     => $femaleCount,
            'children_count'   => $childrenCount,
            'adult_count'      => $adultCount,
            'elderly_count'    => $elderlyCount,
            'pwd_count'        => $pwdCount,
            'pregnant_count'   => $pregnantCount,
        ];
    }
}
