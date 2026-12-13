<?php

namespace App\Domains\Analytics\Calculators;

use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Households\Models\HouseholdStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared query scoping helpers for event, center, and rolling date window filters.
 */
final class AnalyticsQueryScope
{
    public static function applyEvacuationScope(
        Builder $query,
        mixed $eventId,
        ?string $centerId = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): Builder {
        if ($eventId !== 'all') {
            $query->where('event_id', $eventId);
        }

        if ($centerId) {
            $query->where('center_id', $centerId);
        }

        return self::applyEvacuationDateFilter($query, $startDate, $endDate);
    }

    public static function applyEvacuationDateFilter(
        Builder $query,
        ?string $startDate = null,
        ?string $endDate = null
    ): Builder {
        if ($startDate) {
            $query->where(function ($q) use ($startDate) {
                $q->whereRaw('COALESCE(verified_at, updated_at, created_at) >= ?', [$startDate])
                  ->orWhere(function ($nq) {
                      $nq->whereNull('verified_at')
                         ->whereNull('updated_at')
                         ->whereNull('created_at');
                  });
            });
        }

        if ($endDate) {
            $query->where(function ($q) use ($endDate) {
                $q->whereRaw('COALESCE(verified_at, updated_at, created_at) <= ?', [$endDate])
                  ->orWhere(function ($nq) {
                      $nq->whereNull('verified_at')
                         ->whereNull('updated_at')
                         ->whereNull('created_at');
                  });
            });
        }

        return $query;
    }

    /**
     * Scope evacuation status for analytics KPIs, demographics, and center utilization.
     * - Ongoing active event: only currently EVACUATED admissions.
     * - Ended historical event or 'all' events: include both EVACUATED and CHECKED_OUT
     *   admissions (since closing an event transitions its records to CHECKED_OUT).
     */
    public static function applyAnalyticsStatusFilter(Builder $query, mixed $eventId): Builder
    {
        if ($eventId === 'all') {
            return $query->whereIn('household_status_id', [
                HouseholdStatus::EVACUATED,
                HouseholdStatus::CHECKED_OUT,
            ]);
        }

        $event = DisasterEvent::find($eventId);
        if ($event && $event->ended_at !== null) {
            return $query->whereIn('household_status_id', [
                HouseholdStatus::EVACUATED,
                HouseholdStatus::CHECKED_OUT,
            ]);
        }

        return $query->where('household_status_id', HouseholdStatus::EVACUATED);
    }

    /**
     * Scope a center-owned model (ResourceRequest / CenterIssueReport) by center, event, and date bounds.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     */
    public static function scopedCenterModelQuery(
        string $modelClass,
        mixed $eventId,
        ?string $centerId = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): Builder {
        $query = $modelClass::query();

        if ($centerId) {
            $query->where('evacuation_center_id', $centerId);
        } elseif ($eventId !== 'all') {
            $centerIds = EvacuationRecord::where('event_id', $eventId)
                ->pluck('center_id')
                ->unique()
                ->filter();
            $query->whereIn('evacuation_center_id', $centerIds);
        }

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        // When filtering a specific disaster event across its full duration (no explicit
        // rolling window), bound requests/issues to that event's declared timeline.
        if (!$startDate && !$endDate && $eventId !== 'all') {
            $event = DisasterEvent::find($eventId);
            if ($event?->started_at) {
                $query->where('created_at', '>=', $event->started_at);
            }
            if ($event?->ended_at) {
                $query->where('created_at', '<=', $event->ended_at);
            }
        }

        return $query;
    }
}
