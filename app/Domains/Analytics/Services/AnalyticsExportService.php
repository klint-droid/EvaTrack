<?php

namespace App\Domains\Analytics\Services;

use App\Domains\Analytics\Calculators\DemographicMetricsCalculator;
use App\Domains\Analytics\Calculators\EvacuationMetricsCalculator;
use App\Domains\Analytics\DTOs\ExportReportPayload;
use App\Domains\Analytics\Support\AnalyticsDateRange;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\Evacuations\Models\EvacuatedMember;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Households\Models\HouseholdStatus;
use App\Domains\ReferenceData\Models\Gender;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pure report data builder for EvaTrack analytics exports (shared by internal and external APIs).
 */
class AnalyticsExportService
{
    public function __construct(
        protected EvacuationMetricsCalculator $evacuationMetrics,
        protected DemographicMetricsCalculator $demographicMetrics,
    ) {}

    /**
     * Build the consolidated External General Report (JSON & PDF 1:1) without time-series
     * evacuation trends or broadcast logs: includes Executive KPIs, Demographics, Center
     * Performance, Household Evacuation Operation Records, Resource Request Records, and
     * Center Issue Records.
     */
    public function buildExternalGeneralReport(
        Request $request,
        string $eventId = 'all',
        ?string $centerId = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): array {
        [$normStart, $normEnd] = AnalyticsDateRange::normalize($startDate, $endDate);

        $summary           = $this->evacuationMetrics->getSummaryKPIs($eventId, $centerId, $normStart, $normEnd);
        $demographics      = $this->demographicMetrics->getDemographics($eventId, $centerId, $normStart, $normEnd);
        $centerPerformance = $this->evacuationMetrics->getCenterPerformance($eventId, $centerId, $normStart, $normEnd)->values()->all();

        $evacuationOperations = $this->getEvacuationOperationRecords($request);
        $resourceRequests     = $this->getResourceRequestRecords($request);
        $centerIssues         = $this->getCenterIssueRecords($request);

        $summary['total_evacuation_operations'] = count($evacuationOperations);
        $summary['total_resource_requests']     = count($resourceRequests);
        $summary['total_center_issues']         = count($centerIssues);

        return [
            'summary'               => $summary,
            'demographics'          => $demographics,
            'center_performance'    => $centerPerformance,
            'evacuation_operations' => $evacuationOperations,
            'resource_requests'     => $resourceRequests,
            'center_issues'         => $centerIssues,
        ];
    }

    /**
     * Return individual household evacuation operation records matching the active filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEvacuationOperationRecords(Request $request): array
    {
        $query = EvacuationRecord::with([
            'household.address.barangay.city.province',
            'household.address.purok',
            'household.address.sitio',
            'unitAllocations.unit',
            'event',
            'center',
            'status',
            'verifier',
        ]);

        $this->applyFilters($request, $query);
        $records = $query->latest('verified_at')->latest('created_at')->get();

        return $records->map(function ($record) {
            $hh       = $record->household;
            $unit     = $record->unitAllocations->first();
            $statusId = (int) $record->household_status_id;

            $statusLabel = match ($statusId) {
                HouseholdStatus::EVACUATED   => 'Evacuated',
                HouseholdStatus::CHECKED_OUT => 'Returned',
                default                      => $record->status?->status_label ?? 'Recorded',
            };

            return [
                'evacuation_id'     => $record->evacuation_id,
                'event'             => $record->event?->name ?? 'General',
                'household_id'      => $record->household_id,
                'household_name'    => $hh?->household_name ?? 'Unknown Household',
                'evacuation_center' => $record->center?->name ?? 'Unassigned',
                'unit_room'         => $unit?->unit?->name ?? 'Unassigned',
                'evacuated_count'   => (int) ($record->evacuated_count ?? 0),
                'status'            => $statusLabel,
                'method'            => $record->method ?? 'manual',
                'contact_number'    => $hh?->contact_number ?? '',
                'home_address'      => $hh?->address ? $hh->address->full_address : '',
                'verified_by'       => $record->verifier?->name ?? '',
                'date_admitted'     => $record->verified_at?->format('Y-m-d H:i')
                                        ?? $record->created_at?->format('Y-m-d H:i')
                                        ?? '',
                'date_updated'      => $record->updated_at?->format('Y-m-d H:i') ?? '',
            ];
        })->values()->all();
    }

    /**
     * Return individual resource request records matching the active filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getResourceRequestRecords(Request $request): array
    {
        $query = ResourceRequest::with(['center', 'requester', 'handler', 'status']);
        $this->applyCenterScopedFilter($request, $query);
        $this->applyDateWindow($request, $query, 'created_at', true);

        return $query->latest()->get()->map(function ($item) {
            return [
                'request_id'        => $item->request_id,
                'evacuation_center' => $item->center?->name ?? '',
                'resource_type'     => $item->resource_type ?? '',
                'quantity'          => (int) ($item->quantity ?? 0),
                'description'       => $item->description ?? '',
                'status'            => $item->status?->status_label ?? 'Pending',
                'requested_by'      => $item->requester?->name ?? '',
                'handled_by'        => $item->handler?->name ?? '',
                'date_requested'    => $item->created_at?->format('Y-m-d H:i') ?? '',
                'date_updated'      => $item->updated_at?->format('Y-m-d H:i') ?? '',
            ];
        })->values()->all();
    }

    /**
     * Return individual center issue report records matching the active filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCenterIssueRecords(Request $request): array
    {
        $query = CenterIssueReport::with(['center', 'reporter', 'handler', 'category', 'severityLevel', 'status']);
        $this->applyCenterScopedFilter($request, $query);
        $this->applyDateWindow($request, $query, 'created_at', true);

        return $query->latest()->get()->map(function ($item) {
            $severityFallback = match ((int) $item->severity_id) {
                1       => 'Low',
                2       => 'Medium',
                3       => 'High',
                4       => 'Critical',
                default => 'Unspecified',
            };

            return [
                'report_id'         => $item->report_id,
                'evacuation_center' => $item->center?->name ?? '',
                'category'          => $item->category?->category_label ?? '',
                'title'             => $item->title ?? '',
                'description'       => $item->description ?? '',
                'severity'          => $item->severityLevel?->severity_label ?? $severityFallback,
                'status'            => $item->status?->status_label ?? '',
                'reported_by'       => $item->reporter?->name ?? '',
                'handled_by'        => $item->handler?->name ?? '',
                'date_reported'     => $item->created_at?->format('Y-m-d H:i') ?? '',
                'date_updated'      => $item->updated_at?->format('Y-m-d H:i') ?? '',
            ];
        })->values()->all();
    }
    public function buildReport(string $reportType, Request $request): ExportReportPayload
    {
        return match (strtolower($reportType)) {
            'dromic'       => $this->buildDromicMasterList($request),
            'demographics' => $this->buildDemographicSummary($request),
            'utilization'  => $this->buildCenterUtilization($request),
            'vulnerable'   => $this->buildVulnerableGroups($request),
            'resources'    => $this->buildResourceRequests($request),
            'issues'       => $this->buildCenterIssues($request),
            'daily-intake' => $this->buildDailyIntake($request),
            default        => throw new \InvalidArgumentException("Unsupported export report type: {$reportType}"),
        };
    }

    public function getFilterMeta(Request $request, $records = null): array
    {
        $selectedEvent = null;
        $eventName     = null;
        if ($request->filled('event_id') && $request->event_id !== 'all') {
            $selectedEvent = DisasterEvent::find($request->event_id);
            $eventName     = $selectedEvent?->name ?? $request->event_id;
        }

        if (!$eventName && $records && $records->isNotEmpty()) {
            $eventNames = $records->pluck('event.name')->filter()->unique();
            if ($eventNames->count() === 1) {
                $eventName = $eventNames->first();
            } elseif ($eventNames->count() > 1) {
                $eventName = $eventNames->implode(', ');
            }
        }

        if (!$eventName) {
            $activeEvent = DisasterEvent::whereNull('ended_at')->latest('started_at')->first();
            $eventName   = $activeEvent?->name ?? 'Typhoon Klint';
        }

        $centerName = 'All Centers';
        $user       = Auth::user();
        if ($user && $user->isEvacPersonnel() && $user->assigned_center_id) {
            $center     = EvacuationCenter::find($user->assigned_center_id);
            $centerName = $center?->name ?? 'Assigned Center';
        } elseif ($request->filled('center_id') && $request->center_id !== 'all') {
            $center     = EvacuationCenter::find($request->center_id);
            $centerName = $center?->name ?? $request->center_id;
        }

        [$windowStart, $windowEnd] = AnalyticsDateRange::fromRequest($request, $selectedEvent);
        $rangeLabel                = AnalyticsDateRange::label($request->input('range'), $selectedEvent);

        if (!$windowStart && !$windowEnd && $selectedEvent) {
            $windowStart = $selectedEvent->started_at?->format('Y-m-d H:i:s');
            $windowEnd   = $selectedEvent->ended_at?->format('Y-m-d H:i:s') ?? 'Ongoing';
        }

        return [
            'event'        => $eventName,
            'center'       => $centerName,
            'range'        => $rangeLabel,
            'start_date'   => $windowStart ?? 'N/A',
            'end_date'     => $windowEnd ?? 'N/A',
            'generated_at' => now()->toIso8601String(),
            'generated_by' => Auth::user()?->name ?? 'External System API',
        ];
    }

    public function buildDromicMasterList(Request $request): ExportReportPayload
    {
        $query = EvacuationRecord::with([
            'household.address.barangay.city.province',
            'household.address.purok', 'household.address.sitio',
            'household.members.gender',
            'household.members.relationship',
            'household.members.vulnerableGroupDetails',
            'evacuatedMembers.member.gender',
            'evacuatedMembers.member.relationship',
            'evacuatedMembers.member.vulnerableGroupDetails',
            'unitAllocations.unit.type',
            'event', 'verifier', 'center',
        ])->where('household_status_id', 2);

        $this->applyFilters($request, $query);
        $records = $query->latest('verified_at')->get();
        $meta    = $this->getFilterMeta($request, $records);

        $headers = [
            'No.',
            'Disaster Event',
            'Household ID',
            'Family Name',
            'Member Full Name',
            'Relationship to Head',
            'Sex',
            'Age',
            'Birthdate',
            'Special Needs / Vulnerable Sector',
            'Evacuation Center',
            'Unit / Room',
            'Home Address',
            'Contact No.',
            'Date Admitted',
        ];

        $rows                 = [];
        $no                   = 1;
        $totalHouseholdsCount = $records->count();
        $male = $female = $children = $youth = $adults = $elderly = $pwd = $pregnant = $indigenous = 0;

        foreach ($records as $record) {
            $hh           = $record->household;
            $unit         = $record->unitAllocations->first();
            $roomName     = $unit?->unit?->name ?? 'Unassigned';
            $admittedDate = $record->verified_at ? Carbon::parse($record->verified_at)->format('Y-m-d H:i') : '';
            $contactNo    = $hh?->contact_number ?? '';
            $homeAddress  = $hh?->address ? $hh->address->full_address : '';
            $centerName   = $record->center?->name ?? '';
            $eventName    = $record->event?->name ?? $meta['event'];

            $evacuatedMemberIds = $record->evacuatedMembers->pluck('member_id')->filter()->toArray();
            if (!empty($evacuatedMemberIds)) {
                $members = $hh?->members?->filter(fn ($m) => in_array($m->member_id, $evacuatedMemberIds)) ?? collect();
            } else {
                $members = $hh?->members ?? collect();
            }

            if ($members->isNotEmpty()) {
                foreach ($members as $m) {
                    $gk = $this->getGenderKey($m);
                    if ($gk === 'male') $male++;
                    elseif ($gk === 'female') $female++;

                    $age = $m->birth_date ? Carbon::parse($m->birth_date)->age : null;
                    if ($age !== null) {
                        if ($age <= 12) $children++;
                        elseif ($age <= 17) $youth++;
                        elseif ($age <= 59) $adults++;
                        else $elderly++;
                    }

                    $vgDetails = $m->vulnerableGroupDetails;
                    $vgKeys    = $vgDetails->pluck('vulnerable_group_key')->toArray();
                    if (in_array('pwd', $vgKeys)) $pwd++;
                    if (in_array('pregnant', $vgKeys)) $pregnant++;
                    if (in_array('indigenous', $vgKeys)) $indigenous++;

                    $vulnLabels = $vgDetails->pluck('vulnerable_group_label')->filter()->values();
                    $vulnText   = $vulnLabels->isNotEmpty() ? $vulnLabels->implode(', ') : 'None';

                    $rel = $m->relationship?->relationship_label
                        ?? $m->relationshipDetail?->relationship_label
                        ?? ($m->relationship_id == 1 ? 'Head' : 'Member');

                    $fullName = trim($m->last_name . ', ' . $m->first_name . ($m->middle_name ? ' ' . $m->middle_name : ''));

                    $rows[] = [
                        $no++,
                        $eventName,
                        $record->household_id,
                        $hh?->household_name ?? '',
                        $fullName,
                        $rel,
                        $this->getGenderLabel($m) ?: '—',
                        $age !== null ? (string) $age : '—',
                        $m->birth_date ? Carbon::parse($m->birth_date)->format('Y-m-d') : '—',
                        $vulnText,
                        $centerName,
                        $roomName,
                        $homeAddress,
                        $contactNo,
                        $admittedDate,
                    ];
                }
            } else {
                $rows[] = [
                    $no++,
                    $eventName,
                    $record->household_id,
                    $hh?->household_name ?? 'Family Head',
                    $hh?->household_name ? $hh->household_name . ' (Head)' : 'Head of Household',
                    'Head',
                    '—',
                    '—',
                    '—',
                    'None',
                    $centerName,
                    $roomName,
                    $homeAddress,
                    $contactNo,
                    $admittedDate,
                ];
            }
        }

        $totalIndividuals = count($rows);

        $summaryStats = [
            'totalHouseholds'  => $totalHouseholdsCount,
            'totalIndividuals' => $totalIndividuals,
            'totalMale'        => $male,
            'totalFemale'      => $female,
            'totalChildren'    => $children,
            'totalYouth'       => $youth,
            'totalAdults'      => $adults,
            'totalSenior'      => $elderly,
            'totalPwd'         => $pwd,
            'totalPregnant'    => $pregnant,
            'totalIndigenous'  => $indigenous,
        ];

        $totalsRows = [
            ['EXECUTIVE EVACUATION STATISTICAL SUMMARY (TEXT ONLY):'],
            ['* Total Evacuated Families', $totalHouseholdsCount . ' households'],
            ['* Total Evacuated Individuals', $totalIndividuals . ' registered members'],
            ['* Sex Breakdown', "Male: {$male} | Female: {$female}"],
            ['* Age Demographics', "Children (0-12): {$children} | Youth (13-17): {$youth} | Adults (18-59): {$adults} | Senior Citizens (60+): {$elderly}"],
            ['* Vulnerable Sectors', "PWD: {$pwd} | Pregnant: {$pregnant} | Indigenous: {$indigenous}"],
        ];

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'DROMIC_MasterList',
            pdfView: 'exports.dromic',
            pdfData: [
                'meta'         => $meta,
                'headers'      => $headers,
                'rows'         => $rows,
                'title'        => 'DROMIC Master List of Evacuees',
                'summaryStats' => $summaryStats,
            ],
            totalsRows: $totalsRows,
        );
    }

    public function buildDemographicSummary(Request $request): ExportReportPayload
    {
        $meta  = $this->getFilterMeta($request);
        $query = EvacuationRecord::where('household_status_id', 2);
        $this->applyFilters($request, $query);
        $evacuationIds = $query->pluck('evacuation_id');

        $members = EvacuatedMember::with(['member.gender', 'member.vulnerableGroupDetails'])
            ->whereIn('evacuation_id', $evacuationIds)
            ->get();

        $totalHouseholds  = $query->distinct('household_id')->count('household_id');
        $totalIndividuals = $members->count();
        $male = $female = $children = $youth = $adults = $elderly = 0;
        $vulnCounts = [];

        foreach ($members as $em) {
            $m = $em->member;
            if (!$m) {
                continue;
            }
            $gk = $this->getGenderKey($m);
            if ($gk === 'male') $male++;
            elseif ($gk === 'female') $female++;

            $age = $m->birth_date ? Carbon::parse($m->birth_date)->age : null;
            if ($age !== null) {
                if ($age <= 12) $children++;
                elseif ($age <= 17) $youth++;
                elseif ($age <= 59) $adults++;
                else $elderly++;
            }
            foreach ($m->vulnerableGroupDetails as $vg) {
                $vulnCounts[$vg->vulnerable_group_label] = ($vulnCounts[$vg->vulnerable_group_label] ?? 0) + 1;
            }
        }

        $pct = fn (int $n): string => $totalIndividuals > 0 ? round(($n / $totalIndividuals) * 100, 1) . '%' : '0%';

        $headers = ['Metric', 'Count', 'Percentage'];
        $rows    = [
            ['POPULATION SUMMARY', '', ''],
            ['Total Households', $totalHouseholds, ''],
            ['Total Individuals', $totalIndividuals, '100%'],
            ['', '', ''],
            ['GENDER BREAKDOWN', '', ''],
            ['Male', $male, $pct($male)],
            ['Female', $female, $pct($female)],
            ['', '', ''],
            ['AGE DISTRIBUTION', '', ''],
            ['Children (0-12)', $children, $pct($children)],
            ['Youth (13-17)', $youth, $pct($youth)],
            ['Adults (18-59)', $adults, $pct($adults)],
            ['Senior Citizens (60+)', $elderly, $pct($elderly)],
            ['', '', ''],
            ['VULNERABLE GROUPS', '', ''],
        ];
        foreach ($vulnCounts as $label => $count) {
            $rows[] = [$label, $count, $pct($count)];
        }

        $pdfData          = compact('meta', 'totalHouseholds', 'totalIndividuals', 'male', 'female', 'children', 'youth', 'adults', 'elderly', 'vulnCounts');
        $pdfData['title'] = 'Demographic Summary Report';

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Demographic_Summary',
            pdfView: 'exports.demographic',
            pdfData: $pdfData,
        );
    }

    public function buildCenterUtilization(Request $request): ExportReportPayload
    {
        $meta  = $this->getFilterMeta($request);
        $query = EvacuationRecord::where('household_status_id', 2);
        $this->applyFilters($request, $query);

        $records   = $query->get();
        $centerIds = $records->pluck('center_id')->unique();
        $centers   = EvacuationCenter::with('accommodationUnits.unitAllocations')
            ->whereIn('evacuation_center_id', $centerIds)
            ->get();

        $headers = [
            'Evacuation Center', 'Address', 'Total Capacity', 'Current Occupants', 'Available Slots',
            'Utilization %', 'Total Households', 'Total Units', 'Occupied Units', 'Available Units', 'Status',
        ];

        $rows = [];
        foreach ($centers as $center) {
            $centerRecords = $records->where('center_id', $center->evacuation_center_id);
            $occupants     = (int) $centerRecords->sum('evacuated_count');
            $households    = $centerRecords->pluck('household_id')->unique()->count();
            $capacity      = (int) $center->capacity;
            $available     = max(0, $capacity - $occupants);
            $pct           = $capacity > 0 ? round(($occupants / $capacity) * 100, 1) : 0;
            $totalUnits    = $center->accommodationUnits->count();
            $occupiedUnits = $center->accommodationUnits->filter(fn ($u) => $u->unitAllocations->count() > 0)->count();

            $rows[] = [
                $center->name, $center->osm_address, $capacity, $occupants, $available,
                $pct . '%', $households, $totalUnits, $occupiedUnits, $totalUnits - $occupiedUnits,
                $pct >= 90 ? 'Overcapacity' : ($pct >= 70 ? 'Near Capacity' : 'Optimal'),
            ];
        }

        $totalsRows = [
            ['Total Centers',    count($rows)],
            ['Total Capacity',   array_sum(array_column($rows, 2))],
            ['Total Occupants',  array_sum(array_column($rows, 3))],
            ['Available Slots',  array_sum(array_column($rows, 4))],
            ['Total Households', array_sum(array_column($rows, 6))],
            ['Total Units',      array_sum(array_column($rows, 7))],
            ['Occupied Units',   array_sum(array_column($rows, 8))],
        ];

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Center_Utilization',
            pdfView: 'exports.center-utilization',
            pdfData: [
                'meta'    => $meta,
                'headers' => $headers,
                'rows'    => $rows,
                'title'   => 'Center Utilization & Capacity Report',
            ],
            totalsRows: $totalsRows,
        );
    }

    public function buildVulnerableGroups(Request $request): ExportReportPayload
    {
        $meta  = $this->getFilterMeta($request);
        $query = EvacuationRecord::with([
            'household.address.barangay.city.province',
            'household.members.gender', 'household.members.vulnerableGroupDetails',
            'evacuatedMembers', 'unitAllocations.unit', 'center',
        ])->where('household_status_id', 2);

        $this->applyFilters($request, $query);
        $records = $query->get();

        $headers = [
            'Evacuation Center', 'Household Name', 'Member Name', 'Age', 'Gender',
            'Vulnerability Type', 'Contact Number', 'Allocated Unit', 'Home Address',
        ];

        $rows = [];
        foreach ($records as $record) {
            $hh           = $record->household;
            $evacuatedIds = $record->evacuatedMembers->pluck('member_id')->toArray();
            $unit         = $record->unitAllocations->first();

            foreach ($hh?->members ?? [] as $m) {
                if (!in_array($m->member_id, $evacuatedIds)) {
                    continue;
                }
                $vgLabels = $m->vulnerableGroupDetails->pluck('vulnerable_group_label')->toArray();
                if (empty($vgLabels)) {
                    continue;
                }

                $age = $m->birth_date ? Carbon::parse($m->birth_date)->age : null;
                if ($age !== null && $age >= 60 && !in_array('Elderly', $vgLabels)) {
                    $vgLabels[] = 'Elderly';
                }

                $rows[] = [
                    $record->center?->name ?? '',
                    $hh->household_name ?? '',
                    trim(($m->first_name ?? '') . ' ' . ($m->middle_name ?? '') . ' ' . ($m->last_name ?? '')),
                    $age ?? '', $this->getGenderLabel($m),
                    implode(', ', $vgLabels),
                    $hh->contact_number ?? '',
                    $unit?->unit?->name ?? 'Unassigned',
                    $hh->address ? $hh->address->full_address : '',
                ];
            }
        }

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Vulnerable_Groups',
            pdfView: 'exports.vulnerable-groups',
            pdfData: [
                'meta'    => $meta,
                'headers' => $headers,
                'rows'    => $rows,
                'title'   => 'Vulnerable Groups Care List',
            ],
            totalsRows: [['Total Vulnerable Individuals', count($rows)]],
        );
    }

    public function buildResourceRequests(Request $request): ExportReportPayload
    {
        $meta  = $this->getFilterMeta($request);
        $query = ResourceRequest::with(['center', 'requester', 'handler', 'status']);

        $this->applyCenterScopedFilter($request, $query);
        $this->applyDateWindow($request, $query, 'created_at', true);

        $items   = $query->latest()->get();
        $headers = [
            'Request ID', 'Evacuation Center', 'Resource Type', 'Quantity', 'Description',
            'Status', 'Requested By', 'Handled By', 'Date Requested', 'Date Updated',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $item->request_id,
                $item->center?->name ?? '',
                $item->resource_type ?? '',
                $item->quantity ?? '',
                $item->description ?? '',
                $item->status?->status_label ?? '',
                $item->requester?->name ?? '',
                $item->handler?->name ?? '',
                $item->created_at?->format('Y-m-d H:i') ?? '',
                $item->updated_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        $totalsRows = [
            ['Total Requests', count($rows)],
            ['Pending',        count(array_filter($rows, fn ($r) => stripos((string) ($r[5] ?? ''), 'pending') !== false))],
            ['Fulfilled',      count(array_filter($rows, fn ($r) => stripos((string) ($r[5] ?? ''), 'fulfilled') !== false))],
        ];

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Resource_Requests',
            pdfView: 'exports.table-report',
            pdfData: [
                'meta'    => $meta,
                'headers' => $headers,
                'rows'    => $rows,
                'title'   => 'Resource Requests Report',
            ],
            totalsRows: $totalsRows,
        );
    }

    public function buildCenterIssues(Request $request): ExportReportPayload
    {
        $meta  = $this->getFilterMeta($request);
        $query = CenterIssueReport::with(['center', 'reporter', 'handler', 'category', 'severityLevel', 'status']);

        $this->applyCenterScopedFilter($request, $query);
        $this->applyDateWindow($request, $query, 'created_at', true);

        $items   = $query->latest()->get();
        $headers = [
            'Report ID', 'Evacuation Center', 'Category', 'Title', 'Description',
            'Severity', 'Status', 'Reported By', 'Handled By', 'Date Reported', 'Date Updated',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $item->report_id,
                $item->center?->name ?? '',
                $item->category?->category_label ?? '',
                $item->title ?? '',
                $item->description ?? '',
                $item->severityLevel?->severity_label ?? '',
                $item->status?->status_label ?? '',
                $item->reporter?->name ?? '',
                $item->handler?->name ?? '',
                $item->created_at?->format('Y-m-d H:i') ?? '',
                $item->updated_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        $totalsRows = [
            ['Total Reports', count($rows)],
            ['Open',          count(array_filter($rows, fn ($r) => stripos((string) ($r[6] ?? ''), 'open') !== false))],
            ['Resolved',      count(array_filter($rows, fn ($r) => stripos((string) ($r[6] ?? ''), 'resolved') !== false))],
        ];

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Center_Issues',
            pdfView: 'exports.table-report',
            pdfData: [
                'meta'    => $meta,
                'headers' => $headers,
                'rows'    => $rows,
                'title'   => 'Center Issue Reports',
            ],
            totalsRows: $totalsRows,
        );
    }

    public function buildDailyIntake(Request $request): ExportReportPayload
    {
        $query = EvacuationRecord::with('center');
        $this->applyFilters($request, $query);

        $records = $query->orderBy('created_at')->get();
        $headers = ['Date', 'Evacuation Center', 'New Households', 'New Individuals'];
        $rows    = [];

        $grouped = $records->groupBy(fn ($r) => $r->created_at->format('Y-m-d') . '|' . $r->center_id);

        foreach ($grouped as $key => $group) {
            [$date] = explode('|', $key);
            $rows[] = [
                $date,
                $group->first()->center?->name ?? '',
                $group->pluck('household_id')->unique()->count(),
                (int) $group->sum('evacuated_count'),
            ];
        }

        $totalsRows = [
            ['Total New Households (period)',  (int) array_sum(array_column($rows, 2))],
            ['Total New Individuals (period)', (int) array_sum(array_column($rows, 3))],
        ];

        $meta          = $this->getFilterMeta($request);
        $meta['title'] = 'Hourly Intake Trends';

        return new ExportReportPayload(
            headers: $headers,
            rows: $rows,
            filePrefix: 'Daily_Intake',
            pdfView: 'exports.table-report',
            pdfData: [
                'meta'    => $meta,
                'headers' => $headers,
                'rows'    => $rows,
                'title'   => 'Hourly Intake Trends',
            ],
            totalsRows: $totalsRows,
        );
    }

    // ─── SHARED FILTER & MEMBER HELPERS ───

    private function applyFilters(Request $request, $query, string $centerField = 'center_id', string $dateField = 'created_at')
    {
        $user = Auth::user();

        if ($request->filled('event_id') && $request->event_id !== 'all') {
            $query->where('event_id', $request->event_id);
        }

        if ($user && $user->isEvacPersonnel() && $user->assigned_center_id) {
            $query->where($centerField, $user->assigned_center_id);
        } elseif ($request->filled('center_id') && $request->center_id !== 'all') {
            $query->where($centerField, $request->center_id);
        }

        return $this->applyDateWindow($request, $query, $dateField);
    }

    private function applyCenterScopedFilter(Request $request, $query): void
    {
        $user = Auth::user();
        if ($user && $user->isEvacPersonnel() && $user->assigned_center_id) {
            $query->where('evacuation_center_id', $user->assigned_center_id);
        } elseif ($request->filled('center_id') && $request->center_id !== 'all') {
            $query->where('evacuation_center_id', $request->center_id);
        } elseif ($request->filled('event_id') && $request->event_id !== 'all') {
            $centerIds = EvacuationRecord::where('event_id', $request->event_id)
                ->pluck('center_id')
                ->unique()
                ->filter();
            $query->whereIn('evacuation_center_id', $centerIds);
        }
    }

    private function applyDateWindow(Request $request, $query, string $dateField = 'created_at', bool $fallbackToEventTimeline = false)
    {
        [$start, $end] = AnalyticsDateRange::fromRequest($request);

        if ($start) {
            $query->where($dateField, '>=', $start);
        }
        if ($end) {
            $query->where($dateField, '<=', $end);
        }

        if ($fallbackToEventTimeline && !$start && !$end && $request->filled('event_id') && $request->event_id !== 'all') {
            $event = DisasterEvent::find($request->event_id);
            if ($event?->started_at) {
                $query->where($dateField, '>=', $event->started_at);
            }
            if ($event?->ended_at) {
                $query->where($dateField, '<=', $event->ended_at);
            }
        }

        return $query;
    }

    private function getGenderKey($member): string
    {
        $relation = $member->getRelation('gender');
        if ($relation instanceof Gender) {
            return $relation->gender_key;
        }

        $genderVal = $member->gender;
        if ($genderVal instanceof Gender) {
            return $genderVal->gender_key;
        }

        return is_string($genderVal) ? strtolower($genderVal) : '';
    }

    private function getGenderLabel($member): string
    {
        $relation = $member->getRelation('gender');
        if ($relation instanceof Gender) {
            return $relation->gender_label;
        }

        $genderVal = $member->gender;
        if ($genderVal instanceof Gender) {
            return $genderVal->gender_label;
        }

        return is_string($genderVal) ? ucfirst($genderVal) : '';
    }
}
