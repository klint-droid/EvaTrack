<?php

namespace App\Domains\Analytics\Calculators;

use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Households\Models\HouseholdStatus;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Computes evacuation summary KPIs, hourly intake trends, status distribution, and center performance.
 */
class EvacuationMetricsCalculator
{
    public function getSummaryKPIs(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        HouseholdStatus::ensureSeeded();

        $query = EvacuationRecord::query();

        AnalyticsQueryScope::applyAnalyticsStatusFilter($query, $eventId);
        AnalyticsQueryScope::applyEvacuationScope($query, $eventId, $centerId, $startDate, $endDate);

        $records = $query->get();

        $totalHouseholds  = $records->pluck('household_id')->unique()->count();
        $totalIndividuals = $records->sum('evacuated_count');
        $centerIds        = $records->pluck('center_id')->unique()->filter();

        $centers = $centerId
            ? EvacuationCenter::where('evacuation_center_id', $centerId)->get()
            : ($centerIds->isNotEmpty()
                ? EvacuationCenter::whereIn('evacuation_center_id', $centerIds)->get()
                : EvacuationCenter::all());

        $totalCenters    = $centerIds->isNotEmpty() ? $centerIds->count() : $centers->count();
        $totalCapacity   = $centers->sum('capacity');
        $avgOccupancyPct = $totalCapacity > 0
            ? round(($totalIndividuals / $totalCapacity) * 100, 1)
            : 0;

        return [
            'total_households'  => $totalHouseholds,
            'total_individuals' => (int) $totalIndividuals,
            'active_centers'    => $totalCenters,
            'avg_occupancy_pct' => $avgOccupancyPct,
        ];
    }

    public function getEvacuationTrends(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): Collection
    {
        $hourBucketExpr = "DATE_FORMAT(COALESCE(verified_at, updated_at, created_at), '%Y-%m-%d %H:00:00')";

        $query = EvacuationRecord::select(
            DB::raw("{$hourBucketExpr} as hour_bucket"),
            DB::raw('COUNT(*) as households'),
            DB::raw('SUM(evacuated_count) as individuals')
        )->whereRaw('COALESCE(verified_at, updated_at, created_at) IS NOT NULL');

        AnalyticsQueryScope::applyEvacuationScope($query, $eventId, $centerId, $startDate, $endDate);

        $rows = $query
            ->groupBy(DB::raw($hourBucketExpr))
            ->orderBy('hour_bucket')
            ->get();

        $uniqueDays = $rows
            ->map(fn ($row) => substr((string) $row->hour_bucket, 0, 10))
            ->unique()
            ->count();

        return $rows->map(function ($row) use ($uniqueDays) {
            $dt = Carbon::parse($row->hour_bucket);

            return [
                'date'        => $uniqueDays > 1 ? $dt->format('M j, g:00 A') : $dt->format('g:00 A'),
                'full_time'   => $dt->format('M j, Y • g:00 A'),
                'hour_bucket' => $row->hour_bucket,
                'households'  => (int) $row->households,
                'individuals' => (int) $row->individuals,
            ];
        });
    }

    public function getStatusDistribution(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): Collection
    {
        HouseholdStatus::ensureSeeded();

        $query = EvacuationRecord::select(
            'household_status_id',
            DB::raw('COUNT(*) as count')
        );

        AnalyticsQueryScope::applyEvacuationScope($query, $eventId, $centerId, $startDate, $endDate);

        $distribution = $query->groupBy('household_status_id')->get();
        $statuses     = HouseholdStatus::all()->keyBy('status_id');

        return $distribution->map(function ($row) use ($statuses) {
            $status = $statuses->get($row->household_status_id);

            return [
                'status_id'    => $row->household_status_id,
                'status_key'   => $status?->status_key ?? 'unknown',
                'status_label' => $status?->status_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();
    }

    public function getCenterPerformance(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): Collection
    {
        $query = EvacuationRecord::select(
            'center_id',
            DB::raw('COUNT(DISTINCT household_id) as household_count'),
            DB::raw('SUM(evacuated_count) as individual_count')
        );

        AnalyticsQueryScope::applyAnalyticsStatusFilter($query, $eventId);
        AnalyticsQueryScope::applyEvacuationScope($query, $eventId, $centerId, $startDate, $endDate);

        $recordsByCenter = $query->groupBy('center_id')->get()->keyBy('center_id');
        $centers         = EvacuationCenter::whereIn('evacuation_center_id', $recordsByCenter->keys())->get();

        return $centers->map(function ($center) use ($recordsByCenter) {
            $stats          = $recordsByCenter->get($center->evacuation_center_id);
            $capacity       = (int) $center->capacity;
            $occupancy      = (int) ($stats?->individual_count ?? 0);
            $utilizationPct = $capacity > 0 ? round(($occupancy / $capacity) * 100, 1) : 0;

            return [
                'center_id'       => $center->evacuation_center_id,
                'name'            => $center->name,
                'capacity'        => $capacity,
                'occupancy'       => $occupancy,
                'households'      => (int) ($stats?->household_count ?? 0),
                'utilization_pct' => $utilizationPct,
                'status'          => $utilizationPct >= 90 ? 'critical'
                                   : ($utilizationPct >= 70 ? 'warning' : 'normal'),
            ];
        })
        ->sortByDesc('utilization_pct')
        ->values();
    }
}
