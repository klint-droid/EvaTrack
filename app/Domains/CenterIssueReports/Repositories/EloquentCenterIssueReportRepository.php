<?php

namespace App\Domains\CenterIssueReports\Repositories;

use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\CenterIssueReports\Models\CenterIssueReportStatus;
use App\Domains\CenterIssueReports\Models\CenterIssueCategory;
use App\Domains\CenterIssueReports\DTOs\CenterIssueReportFilterDTO;
use Illuminate\Support\Facades\Storage;
use Exception;

class EloquentCenterIssueReportRepository implements CenterIssueReportRepositoryInterface
{
    private function ensureLookupsSeeded(): void
    {
        if (CenterIssueReportStatus::count() === 0) {
            CenterIssueReportStatus::upsert([
                ['status_id' => 1, 'status_key' => 'open',        'status_label' => 'Open'],
                ['status_id' => 2, 'status_key' => 'in_progress', 'status_label' => 'In Progress'],
                ['status_id' => 3, 'status_key' => 'resolved',    'status_label' => 'Resolved'],
                ['status_id' => 4, 'status_key' => 'closed',      'status_label' => 'Closed'],
            ], ['status_id'], ['status_key', 'status_label']);
        }

        if (CenterIssueCategory::count() === 0) {
            CenterIssueCategory::upsert([
                ['category_id' => 1, 'category_key' => 'incident',       'category_label' => 'Incident'],
                ['category_id' => 2, 'category_key' => 'facility_issue', 'category_label' => 'Facility Issue'],
                ['category_id' => 3, 'category_key' => 'health_issue',   'category_label' => 'Health Issue'],
                ['category_id' => 4, 'category_key' => 'safety_issue',   'category_label' => 'Safety Issue'],
                ['category_id' => 5, 'category_key' => 'other',          'category_label' => 'Other'],
            ], ['category_id'], ['category_key', 'category_label']);
        }
    }

    private function reportRelations(): array
    {
        return [
            'center',
            'reporter',
            'handler',
            'category',
            'status',
        ];
    }

    public function getFilteredReports(CenterIssueReportFilterDTO $filter, int|string|null $enforcedCenterId = null): array
    {
        $this->ensureLookupsSeeded();

        $query = CenterIssueReport::with($this->reportRelations());

        if ($enforcedCenterId !== null) {
            $query->where('evacuation_center_id', $enforcedCenterId);
        } elseif ($filter->centerId !== null) {
            $query->where('evacuation_center_id', $filter->centerId);
        }

        if ($filter->category !== null) {
            $query->whereHas('category', function ($q) use ($filter) {
                $q->where('category_key', $filter->category);
            });
        }

        if ($filter->status !== null) {
            $query->whereHas('status', function ($q) use ($filter) {
                $q->where('status_key', $filter->status);
            });
        }

        if ($filter->q !== null) {
            $search = $filter->q;
            $query->where(function ($q) use ($search) {
                $q->where('report_id', 'LIKE', "%{$search}%")
                  ->orWhere('title', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%");
            });
        }

        $openStatusId = CenterIssueReportStatus::where('status_key', 'open')->value('status_id');
        $inProgressStatusId = CenterIssueReportStatus::where('status_key', 'in_progress')->value('status_id');
        $resolvedStatusId = CenterIssueReportStatus::where('status_key', 'resolved')->value('status_id');

        $summary = [
            'open'        => $openStatusId ? (clone $query)->where('status_id', $openStatusId)->count() : 0,
            'in_progress' => $inProgressStatusId ? (clone $query)->where('status_id', $inProgressStatusId)->count() : 0,
            'resolved'    => $resolvedStatusId ? (clone $query)->where('status_id', $resolvedStatusId)->count() : 0,
        ];

        if ($filter->limit > 0) {
            $query->limit($filter->limit);
        }

        return [
            'data'    => $query->latest('created_at')->get(),
            'summary' => $summary,
        ];
    }

    public function getReportById(string $id, int|string|null $enforcedCenterId = null): ?CenterIssueReport
    {
        $query = CenterIssueReport::with($this->reportRelations())->where('report_id', $id);

        if ($enforcedCenterId !== null) {
            $query->where('evacuation_center_id', $enforcedCenterId);
        }

        return $query->first();
    }

    public function createReport(array $data): CenterIssueReport
    {
        $this->ensureLookupsSeeded();

        if (isset($data['category'])) {
            $data['category_id'] = CenterIssueCategory::where('category_key', $data['category'])->value('category_id');
            unset($data['category']);
        }

        $data['status_id'] = CenterIssueReportStatus::where('status_key', 'open')->value('status_id');
        $data['handled_by'] = null;

        $report = CenterIssueReport::create($data);

        return $report->load($this->reportRelations());
    }

    public function updateReport(CenterIssueReport $report, array $data): CenterIssueReport
    {
        if (isset($data['category'])) {
            $data['category_id'] = CenterIssueCategory::where('category_key', $data['category'])->value('category_id');
            unset($data['category']);
        }

        if (isset($data['attachment_path']) && $report->attachment_path) {
            $paths = $report->getStoredAttachmentPaths();
            if (!empty($paths)) {
                Storage::disk('public')->delete($paths);
            }
        }

        $report->update($data);

        return $report->fresh($this->reportRelations());
    }

    public function updateStatus(CenterIssueReport $report, string $statusKey, int|string $handlerUserId): CenterIssueReport
    {
        $statusId = CenterIssueReportStatus::where('status_key', $statusKey)->value('status_id');
        
        if (!$statusId) {
            throw new Exception("The selected status is invalid.");
        }

        $report->update([
            'status_id'  => $statusId,
            'handled_by' => $handlerUserId,
        ]);

        return $report->fresh($this->reportRelations());
    }

    public function deleteReport(CenterIssueReport $report): void
    {
        if ($report->attachment_path) {
            $paths = $report->getStoredAttachmentPaths();
            if (!empty($paths)) {
                Storage::disk('public')->delete($paths);
            }
        }
        $report->delete();
    }
}
