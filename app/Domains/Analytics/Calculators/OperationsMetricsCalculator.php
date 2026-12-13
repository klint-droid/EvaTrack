<?php

namespace App\Domains\Analytics\Calculators;

use App\Domains\CenterIssueReports\Models\CenterIssueCategory;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\CenterIssueReports\Models\CenterIssueReportStatus;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use App\Domains\ResourceRequests\Models\ResourceRequestStatus;
use Illuminate\Support\Facades\DB;

/**
 * Computes logistics/resource request and center issue report operational metrics.
 */
class OperationsMetricsCalculator
{
    public function getResourceRequestMetrics(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = AnalyticsQueryScope::scopedCenterModelQuery(
            ResourceRequest::class,
            $eventId,
            $centerId,
            $startDate,
            $endDate
        );

        $statusCounts = $query->clone()
            ->select('status_id', DB::raw('COUNT(*) as count'))
            ->groupBy('status_id')
            ->get();

        $statuses = ResourceRequestStatus::all()->keyBy('status_id');
        $statusData = $statusCounts->map(function ($row) use ($statuses) {
            $status = $statuses->get($row->status_id);

            return [
                'status_key'   => $status?->status_key ?? 'unknown',
                'status_label' => $status?->status_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        $resolvedTypeExpr = "CASE WHEN rrt.type_key = 'other' AND resource_requests.item_name IS NOT NULL AND resource_requests.item_name <> '' THEN resource_requests.item_name ELSE COALESCE(rrt.type_label, resource_requests.item_name, 'Other') END";

        $typeCounts = $query->clone()
            ->leftJoin('resource_request_types as rrt', 'rrt.type_id', '=', 'resource_requests.resource_type_id')
            ->select(
                DB::raw("{$resolvedTypeExpr} as resolved_resource_type"),
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(resource_requests.quantity) as total_qty')
            )
            ->groupBy(DB::raw($resolvedTypeExpr))
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                return [
                    'type'           => $row->resolved_resource_type,
                    'count'          => (int) $row->count,
                    'total_quantity' => (int) $row->total_qty,
                ];
            });

        return [
            'status_distribution' => $statusData,
            'top_types'           => $typeCounts,
        ];
    }

    public function getCenterIssueMetrics(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = AnalyticsQueryScope::scopedCenterModelQuery(
            CenterIssueReport::class,
            $eventId,
            $centerId,
            $startDate,
            $endDate
        );

        $statusCounts = $query->clone()
            ->select('status_id', DB::raw('COUNT(*) as count'))
            ->groupBy('status_id')
            ->get();

        $statuses = CenterIssueReportStatus::all()->keyBy('status_id');
        $statusData = $statusCounts->map(function ($row) use ($statuses) {
            $status = $statuses->get($row->status_id);

            return [
                'status_key'   => $status?->status_key ?? 'unknown',
                'status_label' => $status?->status_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        $categoryCounts = $query->clone()
            ->select('category_id', DB::raw('COUNT(*) as count'))
            ->groupBy('category_id')
            ->get();

        $categories = CenterIssueCategory::all()->keyBy('category_id');
        $categoryData = $categoryCounts->map(function ($row) use ($categories) {
            $category = $categories->get($row->category_id);

            return [
                'category_key'   => $category?->category_key ?? 'unknown',
                'category_label' => $category?->category_label ?? 'Unknown',
                'count'          => (int) $row->count,
            ];
        })->values();

        return [
            'status_distribution'   => $statusData,
            'category_distribution' => $categoryData,
        ];
    }
}
