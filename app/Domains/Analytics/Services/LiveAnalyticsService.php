<?php

namespace App\Domains\Analytics\Services;

use App\Domains\Analytics\Calculators\BroadcastMetricsCalculator;
use App\Domains\Analytics\Calculators\DemographicMetricsCalculator;
use App\Domains\Analytics\Calculators\EvacuationMetricsCalculator;
use App\Domains\Analytics\Calculators\OperationsMetricsCalculator;
use App\Domains\Analytics\Support\AnalyticsDateRange;
use App\Domains\EvacuationEvents\Models\DisasterEvent;

/**
 * Facade/orchestrator aggregating live dashboard analytics across domain calculators.
 */
class LiveAnalyticsService
{
    public function __construct(
        protected EvacuationMetricsCalculator  $evacuations,
        protected DemographicMetricsCalculator $demographics,
        protected OperationsMetricsCalculator  $operations,
        protected BroadcastMetricsCalculator   $broadcasts,
    ) {}

    public function getEventsList()
    {
        return DisasterEvent::withCount('evacuationRecords')
            ->with('primaryType:type_id,type_name')
            ->orderByDesc('started_at')
            ->get()
            ->map(function ($event) {
                return [
                    'event_id'     => $event->event_id,
                    'name'         => $event->name,
                    'type'         => $event->primaryType?->type_name ?? 'Unknown',
                    'started_at'   => $event->started_at?->toDateTimeString(),
                    'ended_at'     => $event->ended_at?->toDateTimeString(),
                    'is_active'    => is_null($event->ended_at),
                    'record_count' => $event->evacuation_records_count,
                ];
            });
    }

    public function getDashboardAnalytics($eventId, $centerId = null, $startDate = null, $endDate = null): array
    {
        // Normalize to full datetime bounds so rolling windows (24h / 3d / 7d)
        // and legacy date-only filters are both handled precisely.
        [$startDate, $endDate] = AnalyticsDateRange::normalize($startDate, $endDate);

        return [
            'summary'             => $this->evacuations->getSummaryKPIs($eventId, $centerId, $startDate, $endDate),
            'evacuation_trends'   => $this->evacuations->getEvacuationTrends($eventId, $centerId, $startDate, $endDate),
            'status_distribution' => $this->evacuations->getStatusDistribution($eventId, $centerId, $startDate, $endDate),
            'demographics'        => $this->demographics->getDemographics($eventId, $centerId, $startDate, $endDate),
            'center_performance'  => $this->evacuations->getCenterPerformance($eventId, $centerId, $startDate, $endDate),
            'resource_requests'   => $this->operations->getResourceRequestMetrics($eventId, $centerId, $startDate, $endDate),
            'center_issues'       => $this->operations->getCenterIssueMetrics($eventId, $centerId, $startDate, $endDate),
            'broadcasts'          => $this->broadcasts->getBroadcastMetrics($eventId, $centerId, $startDate, $endDate),
        ];
    }

    public function getEventAnalytics($eventId): array
    {
        return $this->demographics->getEventAnalytics($eventId);
    }

    public function getCenterAnalytics($eventId, $centerId): array
    {
        return $this->demographics->getCenterAnalytics($eventId, $centerId);
    }
}
