<?php

namespace App\Domains\Analytics\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Evacuations\Models\EvacuatedMember;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\Households\Models\HouseholdStatus;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use App\Domains\ResourceRequests\Models\ResourceRequestStatus;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\CenterIssueReports\Models\CenterIssueReportStatus;
use App\Domains\EvacuationEvents\Models\SeverityLevel;
use App\Domains\CenterIssueReports\Models\CenterIssueCategory;
use App\Domains\Analytics\Support\AnalyticsDateRange;
use App\Domains\Households\Models\Household;
use App\Domains\Notifications\Models\DeviceToken;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\NotificationChannel;
use App\Domains\Notifications\Models\NotificationLog;
use App\Domains\Notifications\Models\NotificationRecipient;
use App\Domains\Notifications\Models\NotificationStatus;

class LiveAnalyticsService
{
    /*
    |--------------------------------------------------------------------------
    | EVENTS LIST (for dropdown)
    |--------------------------------------------------------------------------
    */

    public function getEventsList()
    {
        return DisasterEvent::withCount('evacuationRecords')
            ->with('primaryType:type_id,type_name')
            ->orderByDesc('started_at')
            ->get()
            ->map(function ($event) {
                return [
                    'event_id'      => $event->event_id,
                    'name'          => $event->name,
                    'type'          => $event->primaryType?->type_name ?? 'Unknown',
                    'started_at'    => $event->started_at?->toDateTimeString(),
                    'ended_at'      => $event->ended_at?->toDateTimeString(),
                    'is_active'     => is_null($event->ended_at),
                    'record_count'  => $event->evacuation_records_count,
                ];
            });
    }

    /*
    |--------------------------------------------------------------------------
    | MASTER DASHBOARD
    |--------------------------------------------------------------------------
    */

    public function getDashboardAnalytics($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        // Normalize to full datetime bounds so rolling windows (24h / 3d / 7d)
        // and legacy date-only filters are both handled precisely.
        [$startDate, $endDate] = AnalyticsDateRange::normalize($startDate, $endDate);

        return [
            'summary'             => $this->getSummaryKPIs($eventId, $centerId, $startDate, $endDate),
            'evacuation_trends'   => $this->getEvacuationTrends($eventId, $centerId, $startDate, $endDate),
            'status_distribution' => $this->getStatusDistribution($eventId, $centerId, $startDate, $endDate),
            'demographics'        => $this->getDemographics($eventId, $centerId, $startDate, $endDate),
            'center_performance'  => $this->getCenterPerformance($eventId, $centerId, $startDate, $endDate),
            'resource_requests'   => $this->getResourceRequestMetrics($eventId, $centerId, $startDate, $endDate),
            'center_issues'       => $this->getCenterIssueMetrics($eventId, $centerId, $startDate, $endDate),
            'broadcasts'          => $this->getBroadcastMetrics($eventId, $centerId, $startDate, $endDate),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | SUMMARY KPIs
    |--------------------------------------------------------------------------
    */

    protected function applyEvacuationDateFilter($query, $startDate = null, $endDate = null)
    {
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

    protected function getSummaryKPIs($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        HouseholdStatus::ensureSeeded();

        $query = EvacuationRecord::query()
            ->where('household_status_id', HouseholdStatus::EVACUATED);

        if ($eventId !== 'all') {
            $query->where(function ($q) use ($eventId) {
                $q->where('event_id', $eventId)
                  ->orWhereNull('event_id');
            });
        }

        if ($centerId) {
            $query->where('center_id', $centerId);
        }

        $this->applyEvacuationDateFilter($query, $startDate, $endDate);

        $records = $query->get();

        $totalHouseholds  = $records->pluck('household_id')->unique()->count();
        $totalIndividuals = $records->sum('evacuated_count');

        $centerIds = $records->pluck('center_id')->unique()->filter();

        $centers = $centerId
            ? EvacuationCenter::where('evacuation_center_id', $centerId)->get()
            : ($centerIds->isNotEmpty()
                ? EvacuationCenter::whereIn('evacuation_center_id', $centerIds)->get()
                : EvacuationCenter::all());
        $totalCenters = $centerIds->isNotEmpty() ? $centerIds->count() : $centers->count();

        $totalCapacity   = $centers->sum('capacity');
        $totalOccupancy  = $totalIndividuals;
        $avgOccupancyPct = $totalCapacity > 0
            ? round(($totalOccupancy / $totalCapacity) * 100, 1)
            : 0;

        return [
            'total_households'    => $totalHouseholds,
            'total_individuals'   => (int) $totalIndividuals,
            'active_centers'      => $totalCenters,
            'avg_occupancy_pct'   => $avgOccupancyPct,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | EVACUATION TRENDS (hourly intake)
    |--------------------------------------------------------------------------
    */

    protected function getEvacuationTrends($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $hourBucketExpr = "DATE_FORMAT(COALESCE(verified_at, updated_at, created_at), '%Y-%m-%d %H:00:00')";

        $query = EvacuationRecord::select(
            DB::raw("{$hourBucketExpr} as hour_bucket"),
            DB::raw('COUNT(*) as households'),
            DB::raw('SUM(evacuated_count) as individuals')
        )->whereRaw('COALESCE(verified_at, updated_at, created_at) IS NOT NULL');

        if ($eventId !== 'all') {
            $query->where(function ($q) use ($eventId) {
                $q->where('event_id', $eventId)
                  ->orWhereNull('event_id');
            });
        }

        if ($centerId) {
            $query->where('center_id', $centerId);
        }

        $this->applyEvacuationDateFilter($query, $startDate, $endDate);

        $rows = $query
            ->groupBy(DB::raw($hourBucketExpr))
            ->orderBy('hour_bucket')
            ->get();

        $uniqueDays = $rows
            ->map(fn($row) => substr((string) $row->hour_bucket, 0, 10))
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

    /*
    |--------------------------------------------------------------------------
    | STATUS DISTRIBUTION
    |--------------------------------------------------------------------------
    */

    protected function getStatusDistribution($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        HouseholdStatus::ensureSeeded();

        $query = EvacuationRecord::select(
            'household_status_id',
            DB::raw('COUNT(*) as count')
        );

        if ($eventId !== 'all') {
            $query->where(function ($q) use ($eventId) {
                $q->where('event_id', $eventId)
                  ->orWhereNull('event_id');
            });
        }

        if ($centerId) {
            $query->where('center_id', $centerId);
        }

        $this->applyEvacuationDateFilter($query, $startDate, $endDate);

        $distribution = $query
            ->groupBy('household_status_id')
            ->get();

        $statuses = HouseholdStatus::all()->keyBy('status_id');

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

    /*
    |--------------------------------------------------------------------------
    | DEMOGRAPHICS
    |--------------------------------------------------------------------------
    */

    protected function getDemographics($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $evacuationQuery = EvacuationRecord::query()
            ->where('household_status_id', HouseholdStatus::EVACUATED)
            ->when($eventId !== 'all', function ($q) use ($eventId) {
                $q->where(function ($sq) use ($eventId) {
                    $sq->where('event_id', $eventId)
                       ->orWhereNull('event_id');
                });
            })
            ->when($centerId, fn($q) => $q->where('center_id', $centerId));

        $this->applyEvacuationDateFilter($evacuationQuery, $startDate, $endDate);

        $evacuationRecords = $evacuationQuery->get();

        $evacuationIds = $evacuationRecords->pluck('evacuation_id');
        $householdIds = $evacuationRecords->pluck('household_id')->unique()->filter();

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
            $memberList = \App\Domains\Households\Models\HouseholdMember::with([
                'gender',
                'vulnerableGroupDetails',
            ])
            ->whereIn('household_id', $householdIds)
            ->get();
        }

        // Age groups
        $children = 0;
        $youth    = 0;
        $adults   = 0;
        $elderly  = 0;

        // Gender
        $male   = 0;
        $female = 0;

        // Vulnerable groups
        $vulnerableCounts = [];

        foreach ($memberList as $member) {
            if (!$member) continue;

            // Age
            if ($member->birth_date) {
                $age = Carbon::parse($member->birth_date)->age;
                if ($age <= 12) $children++;
                elseif ($age >= 13 && $age <= 17) $youth++;
                elseif ($age >= 18 && $age <= 59) $adults++;
                elseif ($age >= 60) $elderly++;
            }

            // Gender
            $genderModel = $member->getRelation('gender') ?? $member->gender;
            $genderKey = strtolower($genderModel?->gender_key ?? '');
            if ($genderKey === 'male') $male++;
            elseif ($genderKey === 'female') $female++;

            // Vulnerable groups
            $vgroups = $member->getRelation('vulnerableGroupDetails') ?? $member->vulnerableGroupDetails;
            if ($vgroups) {
                foreach ($vgroups as $vg) {
                    $key = $vg->vulnerable_group_key;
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

    /*
    |--------------------------------------------------------------------------
    | CENTER PERFORMANCE
    |--------------------------------------------------------------------------
    */

    protected function getCenterPerformance($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $query = EvacuationRecord::select(
            'center_id',
            DB::raw('COUNT(DISTINCT household_id) as household_count'),
            DB::raw('SUM(evacuated_count) as individual_count')
        )->where('household_status_id', HouseholdStatus::EVACUATED);

        if ($eventId !== 'all') {
            $query->where(function ($q) use ($eventId) {
                $q->where('event_id', $eventId)
                  ->orWhereNull('event_id');
            });
        }

        if ($centerId) {
            $query->where('center_id', $centerId);
        }

        $this->applyEvacuationDateFilter($query, $startDate, $endDate);

        $recordsByCenter = $query
            ->groupBy('center_id')
            ->get()
            ->keyBy('center_id');

        $centerIds = $recordsByCenter->keys();

        $centers = EvacuationCenter::whereIn('evacuation_center_id', $centerIds)->get();

        return $centers->map(function ($center) use ($recordsByCenter) {
            $stats = $recordsByCenter->get($center->evacuation_center_id);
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

    /*
    |--------------------------------------------------------------------------
    | LEGACY METHODS (preserved for backward compatibility)
    |--------------------------------------------------------------------------
    */

    public function getEventAnalytics($eventId)
    {
        $evacuationIds = EvacuationRecord::where(
            'event_id',
            $eventId
        )->pluck('evacuation_id');

        $members = EvacuatedMember::with([

            'member.gender',
            'member.vulnerableGroupDetails',
            'evacuationRecord',

        ])
        ->whereIn(
            'evacuation_id',
            $evacuationIds
        )
        ->get();

        return $this->buildLegacyAnalytics($members);
    }

    public function getCenterAnalytics(
        $eventId,
        $centerId
    ) {

        $evacuationIds = EvacuationRecord::where(
            'event_id',
            $eventId
        )
        ->where(
            'center_id',
            $centerId
        )
        ->pluck('evacuation_id');

        $members = EvacuatedMember::with([

            'member.gender',
            'member.vulnerableGroupDetails',
            'evacuationRecord',

        ])
        ->whereIn(
            'evacuation_id',
            $evacuationIds
        )
        ->get();

        return $this->buildLegacyAnalytics($members);
    }

    protected function buildLegacyAnalytics($members)
    {
        return [

            'total_population' =>

                $members->count(),

            'total_households' =>

                $members
                    ->pluck(
                        'evacuationRecord.household_id'
                    )
                    ->unique()
                    ->count(),

            'male_count' =>

                $members->filter(function ($m) {

                    $member = $m->member;
                    if(!$member) return false;
                    $genderModel = $member->getRelation('gender');
                    return $genderModel?->gender_key === 'male';

                })->count(),

            'female_count' =>

                $members->filter(function ($m) {

                    $member = $m->member;
                    if(!$member) return false;
                    $genderModel = $member->getRelation('gender');
                    return $genderModel?->gender_key === 'female';

                })->count(),

            'children_count' =>

                $members->filter(function ($m) {

                    $birthDate =
                        optional($m->member)->birth_date;

                    if (!$birthDate) {
                        return false;
                    }

                    $age = Carbon::parse(
                        $birthDate
                    )->age;

                    return $age <= 12;

                })->count(),

            'adult_count' =>

                $members->filter(function ($m) {

                    $birthDate =
                        optional($m->member)->birth_date;

                    if (!$birthDate) {
                        return false;
                    }

                    $age = Carbon::parse(
                        $birthDate
                    )->age;

                    return $age >= 18
                        && $age <= 59;

                })->count(),

            'elderly_count' =>

                $members->filter(function ($m) {

                    $birthDate =
                        optional($m->member)->birth_date;

                    if (!$birthDate) {
                        return false;
                    }

                    $age = Carbon::parse(
                        $birthDate
                    )->age;

                    return $age >= 60;

                })->count(),

            'pwd_count' =>

                $members->filter(function ($m) {

                    return optional($m->member)
                        ->vulnerableGroupDetails
                        ->contains(
                            'vulnerable_group_key',
                            'pwd'
                        );

                })->count(),

            'pregnant_count' =>

                $members->filter(function ($m) {

                    return optional($m->member)
                        ->vulnerableGroupDetails
                        ->contains(
                            'vulnerable_group_key',
                            'pregnant'
                        );

                })->count(),
        ];
    }

    protected function getScopedQuery($modelClass, $eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $query = $modelClass::query();

        if ($centerId) {
            $query->where('evacuation_center_id', $centerId);
        } elseif ($eventId !== 'all') {
            $centerIds = EvacuationRecord::where('event_id', $eventId)->pluck('center_id')->unique()->filter();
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

    protected function getResourceRequestMetrics($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $query = $this->getScopedQuery(ResourceRequest::class, $eventId, $centerId, $startDate, $endDate);

        // Status counts
        $statusCounts = $query->clone()
            ->select('status_id', DB::raw('COUNT(*) as count'))
            ->groupBy('status_id')
            ->get();

        $statuses = ResourceRequestStatus::all()->keyBy('status_id');
        $statusData = $statusCounts->map(function ($row) use ($statuses) {
            $s = $statuses->get($row->status_id);
            return [
                'status_key'   => $s?->status_key ?? 'unknown',
                'status_label' => $s?->status_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        // Top requested types
        $typeCounts = $query->clone()
            ->select('resource_type', DB::raw('COUNT(*) as count'), DB::raw('SUM(quantity) as total_qty'))
            ->groupBy('resource_type')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                return [
                    'type'           => $row->resource_type,
                    'count'          => (int) $row->count,
                    'total_quantity' => (int) $row->total_qty,
                ];
            });

        return [
            'status_distribution'  => $statusData,
            'top_types'            => $typeCounts,
        ];
    }

    protected function getCenterIssueMetrics($eventId, $centerId = null, $startDate = null, $endDate = null)
    {
        $query = $this->getScopedQuery(CenterIssueReport::class, $eventId, $centerId, $startDate, $endDate);

        // Status counts
        $statusCounts = $query->clone()
            ->select('status_id', DB::raw('COUNT(*) as count'))
            ->groupBy('status_id')
            ->get();

        $statuses = CenterIssueReportStatus::all()->keyBy('status_id');
        $statusData = $statusCounts->map(function ($row) use ($statuses) {
            $s = $statuses->get($row->status_id);
            return [
                'status_key'   => $s?->status_key ?? 'unknown',
                'status_label' => $s?->status_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        // Severity counts
        $severityCounts = $query->clone()
            ->select('severity_id', DB::raw('COUNT(*) as count'))
            ->groupBy('severity_id')
            ->get();

        $severities = SeverityLevel::all()->keyBy('severity_id');
        $severityData = $severityCounts->map(function ($row) use ($severities) {
            $s = $severities->get($row->severity_id);
            return [
                'severity_key'   => $s?->severity_key ?? 'unknown',
                'severity_label' => $s?->severity_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        // Category counts
        $categoryCounts = $query->clone()
            ->select('category_id', DB::raw('COUNT(*) as count'))
            ->groupBy('category_id')
            ->get();

        $categories = CenterIssueCategory::all()->keyBy('category_id');
        $categoryData = $categoryCounts->map(function ($row) use ($categories) {
            $c = $categories->get($row->category_id);
            return [
                'category_key'   => $c?->category_key ?? 'unknown',
                'category_label' => $c?->category_label ?? 'Unknown',
                'count'        => (int) $row->count,
            ];
        })->values();

        return [
            'status_distribution'   => $statusData,
            'severity_distribution' => $severityData,
            'category_distribution' => $categoryData,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | EMERGENCY BROADCASTS & ALERT DELIVERY ANALYTICS
    |--------------------------------------------------------------------------
    */

    protected function getBroadcastMetrics($eventId, $centerId = null, $startDate = null, $endDate = null): array
    {
        $notifQuery = Notification::query();

        if ($eventId !== 'all') {
            $notifQuery->where('evacuation_event_id', $eventId);
        }

        if ($centerId) {
            $notifQuery->where('evacuation_center_id', $centerId);
        }

        if ($startDate) {
            $notifQuery->whereRaw('COALESCE(last_sent_at, scheduled_at, created_at) >= ?', [$startDate]);
        }

        if ($endDate) {
            $notifQuery->whereRaw('COALESCE(last_sent_at, scheduled_at, created_at) <= ?', [$endDate]);
        }

        $notifications = $notifQuery
            ->orderByDesc(DB::raw('COALESCE(last_sent_at, scheduled_at, created_at)'))
            ->get();

        $notifIds = $notifications->pluck('notif_id');

        $totalBroadcasts     = $notifications->count();
        $recurringBroadcasts = $notifications->where('is_recurring', true)->count();
        $scheduledBroadcasts = $notifications->filter(fn ($n) => strtolower((string) $n->status) === 'scheduled')->count();

        $channelsById = NotificationChannel::all()->keyBy('channel_id');
        $statusesById = NotificationStatus::all()->keyBy('status_id');

        $logs = $notifIds->isNotEmpty()
            ? NotificationLog::whereIn('notification_id', $notifIds)->get()
            : collect();

        $recipients = $notifIds->isNotEmpty()
            ? NotificationRecipient::whereIn('notification_id', $notifIds)->get()
            : collect();

        $householdsReached = $recipients->pluck('household_id')->filter()->unique()->count();
        if ($householdsReached === 0 && $logs->isNotEmpty()) {
            $householdsReached = $logs->pluck('household_id')->filter()->unique()->count();
        }

        $readCount         = $recipients->whereNotNull('read_at')->count();
        $acknowledgedCount = $recipients->whereNotNull('acknowledged_at')->count();

        $sentCount    = 0;
        $failedCount  = 0;
        $pendingCount = 0;

        $channelStats = [
            'sms'  => ['channel_key' => 'sms',  'channel_label' => 'SMS (TextBee)',        'total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0],
            'push' => ['channel_key' => 'push', 'channel_label' => 'Push (OneSignal)',     'total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0],
        ];

        $statusBuckets = [];

        foreach ($logs as $log) {
            $statusObj   = $statusesById->get($log->status_id);
            $statusKey   = strtolower((string) ($statusObj?->status_key ?? 'unknown'));
            $statusLabel = $statusObj?->status_label ?? ucfirst($statusKey);

            if (!isset($statusBuckets[$statusKey])) {
                $statusBuckets[$statusKey] = [
                    'status_key'   => $statusKey,
                    'status_label' => $statusLabel,
                    'count'        => 0,
                ];
            }
            $statusBuckets[$statusKey]['count']++;

            $isSent    = in_array($statusKey, ['sent', 'delivered'], true);
            $isFailed  = $statusKey === 'failed';
            $isPending = in_array($statusKey, ['pending', 'scheduled'], true);

            if ($isSent) $sentCount++;
            elseif ($isFailed) $failedCount++;
            elseif ($isPending) $pendingCount++;

            $channelKey = strtolower((string) ($channelsById->get($log->channel_id)?->channel_key ?? ''));
            if (isset($channelStats[$channelKey])) {
                $channelStats[$channelKey]['total']++;
                if ($isSent) $channelStats[$channelKey]['sent']++;
                elseif ($isFailed) $channelStats[$channelKey]['failed']++;
                elseif ($isPending) $channelStats[$channelKey]['pending']++;
            }
        }

        $completedAttempts = $sentCount + $failedCount;
        $deliveryRatePct   = $completedAttempts > 0 ? round(($sentCount / $completedAttempts) * 100, 1) : 0;

        $channelPerformance = collect($channelStats)->map(function ($row) {
            $completed = $row['sent'] + $row['failed'];
            $row['success_rate_pct'] = $completed > 0 ? round(($row['sent'] / $completed) * 100, 1) : 0;
            return $row;
        })->values();

        // Target audience distribution
        $audienceLabels = [
            'all'           => 'All Households',
            'evacuated'     => 'Evacuated Households',
            'not_evacuated' => 'Not Yet Evacuated',
            'center'        => 'Specific Center',
        ];
        $audienceDistribution = $notifications
            ->groupBy(fn ($n) => strtolower((string) ($n->target_filter ?: 'all')))
            ->map(function ($group, $key) use ($audienceLabels) {
                return [
                    'target_key'   => $key,
                    'target_label' => $audienceLabels[$key] ?? ucwords(str_replace('_', ' ', $key)),
                    'count'        => $group->count(),
                ];
            })
            ->sortByDesc('count')
            ->values();

        // Household reachability coverage
        $totalRegisteredHouseholds = Household::count();
        $smsReachable = Household::whereNotNull('contact_number')
            ->where('contact_number', '!=', '')
            ->count();
        $pushReachable = DeviceToken::whereNotNull('household_id')
            ->distinct('household_id')
            ->count('household_id');

        $coverage = [
            'total_households'  => $totalRegisteredHouseholds,
            'sms_reachable'     => $smsReachable,
            'push_reachable'    => $pushReachable,
            'sms_coverage_pct'  => $totalRegisteredHouseholds > 0 ? round(($smsReachable / $totalRegisteredHouseholds) * 100, 1) : 0,
            'push_coverage_pct' => $totalRegisteredHouseholds > 0 ? round(($pushReachable / $totalRegisteredHouseholds) * 100, 1) : 0,
        ];

        // Top 5 recent broadcasts with delivery stats
        $logsByNotif       = $logs->groupBy('notification_id');
        $recipientsByNotif = $recipients->groupBy('notification_id');

        $recentBroadcasts = $notifications->take(5)->map(function ($n) use ($logsByNotif, $recipientsByNotif, $statusesById, $audienceLabels) {
            $nLogs = $logsByNotif->get($n->notif_id, collect());
            $nRecs = $recipientsByNotif->get($n->notif_id, collect());

            $sent = $nLogs->filter(function ($l) use ($statusesById) {
                $k = strtolower((string) ($statusesById->get($l->status_id)?->status_key ?? ''));
                return in_array($k, ['sent', 'delivered'], true);
            })->count();

            $failed = $nLogs->filter(function ($l) use ($statusesById) {
                return strtolower((string) ($statusesById->get($l->status_id)?->status_key ?? '')) === 'failed';
            })->count();

            $targetKey = strtolower((string) ($n->target_filter ?: 'all'));
            $ts = $n->last_sent_at ?? $n->scheduled_at ?? $n->created_at;

            return [
                'notif_id'         => $n->notif_id,
                'message'          => mb_strimwidth((string) $n->message, 0, 95, '…'),
                'channel'          => strtolower((string) ($n->channel ?: 'both')),
                'target_filter'    => $targetKey,
                'target_label'     => $audienceLabels[$targetKey] ?? ucwords(str_replace('_', ' ', $targetKey)),
                'status'           => strtolower((string) ($n->status ?: 'sent')),
                'is_recurring'     => (bool) $n->is_recurring,
                'recipients_count' => $nRecs->count() ?: $nLogs->pluck('household_id')->unique()->count(),
                'sent_count'       => $sent,
                'failed_count'     => $failed,
                'sent_at'          => $ts?->toDateTimeString(),
            ];
        })->values();

        return [
            'summary' => [
                'total_broadcasts'     => $totalBroadcasts,
                'recurring_broadcasts' => $recurringBroadcasts,
                'scheduled_broadcasts' => $scheduledBroadcasts,
                'households_reached'   => $householdsReached,
                'total_dispatches'     => $logs->count(),
                'sent_count'           => $sentCount,
                'failed_count'         => $failedCount,
                'pending_count'        => $pendingCount,
                'delivery_rate_pct'    => $deliveryRatePct,
                'read_count'           => $readCount,
                'acknowledged_count'   => $acknowledgedCount,
            ],
            'channel_performance'   => $channelPerformance,
            'status_distribution'   => array_values($statusBuckets),
            'audience_distribution' => $audienceDistribution,
            'coverage'              => $coverage,
            'recent_broadcasts'     => $recentBroadcasts,
        ];
    }
}