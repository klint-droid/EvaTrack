<?php

namespace App\Domains\Analytics\Calculators;

use App\Domains\Households\Models\Household;
use App\Domains\Notifications\Models\DeviceToken;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\NotificationChannel;
use App\Domains\Notifications\Models\NotificationLog;
use App\Domains\Notifications\Models\NotificationRecipient;
use App\Domains\Notifications\Models\NotificationStatus;
use Illuminate\Support\Facades\DB;

/**
 * Computes Emergency Broadcasts & Alert Delivery analytics (SMS/Push performance, coverage, recent history).
 */
class BroadcastMetricsCalculator
{
    public function getBroadcastMetrics(mixed $eventId, ?string $centerId = null, ?string $startDate = null, ?string $endDate = null): array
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

        $smsDriver = strtolower((string) config('services.sms.driver', 'textbee'));
        $smsLabel  = in_array($smsDriver, ['smsgate', 'sms_gateway', 'android'], true)
            ? 'SMS (SMS Gateway)'
            : 'SMS (TextBee)';

        $channelStats = [
            'sms'  => ['channel_key' => 'sms',  'channel_label' => $smsLabel,          'total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0],
            'push' => ['channel_key' => 'push', 'channel_label' => 'Push (OneSignal)', 'total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0],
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
            $ts        = $n->last_sent_at ?? $n->scheduled_at ?? $n->created_at;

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
