<?php

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\PushGatewayInterface;
use App\Domains\Notifications\Contracts\SmsGatewayInterface;
use App\Domains\Notifications\Models\DeviceToken;
use App\Domains\Households\Models\Household;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\NotificationLog;
use App\Domains\Notifications\Models\NotificationRecipient;
use App\Domains\Notifications\Models\NotificationChannel;
use App\Domains\Notifications\Models\NotificationStatus;
use App\Domains\Notifications\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public const SMS_MAX_RETRIES = 3;

    public function __construct(
        protected SmsGatewayInterface  $sms,
        protected PushGatewayInterface $push,
    ) {}

    private function ensureLookupsSeeded(): void
    {
        NotificationChannel::upsert([
            ['channel_id' => 1, 'channel_key' => 'sms',  'channel_label' => 'SMS'],
            ['channel_id' => 2, 'channel_key' => 'push', 'channel_label' => 'Push Notification'],
            ['channel_id' => 3, 'channel_key' => 'both', 'channel_label' => 'SMS & Push'],
        ], ['channel_id'], ['channel_key', 'channel_label']);

        NotificationStatus::upsert([
            ['status_id' => 1, 'status_key' => 'sent',      'status_label' => 'Sent'],
            ['status_id' => 2, 'status_key' => 'failed',    'status_label' => 'Failed'],
            ['status_id' => 3, 'status_key' => 'pending',   'status_label' => 'Pending'],
            ['status_id' => 4, 'status_key' => 'scheduled', 'status_label' => 'Scheduled'],
            ['status_id' => 5, 'status_key' => 'cancelled', 'status_label' => 'Cancelled'],
            ['status_id' => 6, 'status_key' => 'delivered', 'status_label' => 'Delivered'],
        ], ['status_id'], ['status_key', 'status_label']);

        \App\Domains\Notifications\Models\RecurrenceType::upsert([
            ['type_id' => 1, 'type_key' => 'hourly', 'type_label' => 'Hourly'],
            ['type_id' => 2, 'type_key' => 'daily',  'type_label' => 'Daily'],
            ['type_id' => 3, 'type_key' => 'weekly', 'type_label' => 'Weekly'],
            ['type_id' => 4, 'type_key' => 'custom', 'type_label' => 'Custom Interval'],
        ], ['type_id'], ['type_key', 'type_label']);
    }

    private function channelId(string $key): int
    {
        $id = NotificationChannel::where('channel_key', $key)->value('channel_id');
        if ($id === null) {
            $this->ensureLookupsSeeded();
            $id = NotificationChannel::where('channel_key', $key)->value('channel_id');
        }
        return (int) ($id ?? match ($key) {
            'sms'  => 1,
            'push' => 2,
            'both' => 3,
            default => 1,
        });
    }

    private function statusId(string $key): int
    {
        $id = NotificationStatus::where('status_key', $key)->value('status_id');
        if ($id === null) {
            $this->ensureLookupsSeeded();
            $id = NotificationStatus::where('status_key', $key)->value('status_id');
        }
        return (int) ($id ?? match ($key) {
            'sent'      => 1,
            'failed'    => 2,
            'pending'   => 3,
            'scheduled' => 4,
            'cancelled' => 5,
            default     => 1,
        });
    }
    public function dispatch(array $payload): Notification
    {
        // Auto-resolve active disaster event if not explicitly provided
        if (empty($payload['evacuation_event_id'])) {
            if (!empty($payload['evacuation_center_id'])) {
                $center = \App\Domains\EvacuationCenters\Models\EvacuationCenter::find($payload['evacuation_center_id']);
                $payload['evacuation_event_id'] = $center?->current_event_id;
            }
            if (empty($payload['evacuation_event_id'])) {
                $activeEvent = \App\Domains\EvacuationEvents\Models\DisasterEvent::whereNull('ended_at')->latest()->first();
                $payload['evacuation_event_id'] = $activeEvent?->event_id;
            }
        }

        $targetFilter = $payload['target_filter'] ?? 'all';
        $householdIds = $this->resolveRecipients(
            $targetFilter,
            $payload['evacuation_center_id'] ?? null,
            $payload['evacuation_event_id']  ?? null,
        );

        $channel = $payload['channel'] ?? 'both';
        $channels = match($channel) {
            'sms'  => ['sms'],
            'push' => ['push'],
            'both' => ['sms', 'push'],
        };

        $isScheduled  = !empty($payload['scheduled_at']);
        $isRecurring  = !empty($payload['is_recurring']) && $payload['is_recurring'];
        $status       = ($isScheduled || $isRecurring) ? 'scheduled' : 'pending';

        $recurrenceTypeId = null;
        $feedPayload = null;
        if ($isRecurring && !empty($payload['recurrence_type'])) {
            $this->ensureLookupsSeeded();
            $recurrenceTypeId = \App\Domains\Notifications\Models\RecurrenceType::where('type_key', $payload['recurrence_type'])->value('type_id');

            if ($payload['recurrence_type'] === 'custom') {
                $intervalVal = !empty($payload['recurrence_interval_value']) ? (int)$payload['recurrence_interval_value'] : 1;
                $intervalUnit = $payload['recurrence_interval_unit'] ?? 'hours';
                $minutes = match($intervalUnit) {
                    'minutes' => $intervalVal,
                    'hours'   => $intervalVal * 60,
                    'days'    => $intervalVal * 1440,
                    'weeks'   => $intervalVal * 10080,
                    default   => $intervalVal * 60,
                };
                if (!empty($payload['recurrence_interval_minutes'])) {
                    $minutes = (int)$payload['recurrence_interval_minutes'];
                }

                $feedPayload = [
                    'recurrence_type'             => 'custom',
                    'recurrence_interval_value'   => $intervalVal,
                    'recurrence_interval_unit'    => $intervalUnit,
                    'recurrence_interval_minutes' => max(1, $minutes),
                ];
            }
        }

        $notification = DB::connection('mysql_v2')->transaction(function () use ($payload, $householdIds, $channel, $status, $isRecurring, $recurrenceTypeId, $feedPayload) {

            $notification = Notification::create([
                'message'              => $payload['message'],
                'sent_by'              => $payload['sent_by'],
                'evacuation_event_id'  => $payload['evacuation_event_id']  ?? null,
                'evacuation_center_id' => $payload['evacuation_center_id'] ?? null,
                'scheduled_at'         => $payload['scheduled_at']         ?? null,
                'channel'              => $channel,
                'status'               => $status,
                'target_filter'        => $payload['target_filter'] ?? 'all',
                'is_recurring'         => $isRecurring,
                'recurrence_type_id'   => $recurrenceTypeId,
                'recurrence_end_at'    => $payload['recurrence_end_at'] ?? null,
                'feed_payload_json'    => $feedPayload,
            ]);

            $rows = array_map(fn ($hid) => [
                'notification_id' => $notification->notif_id,
                'household_id'    => $hid,
                'acknowledged_at' => null,
            ], $householdIds);

            if (!empty($rows)) {
                NotificationRecipient::insert($rows);
            }

            return $notification;
        });

        // if scheduled, queue it for the future date
        if ($isScheduled) {
            $sendAt = now()->parse($payload['scheduled_at']);

            \App\Jobs\SendScheduledNotification::dispatch($notification->notif_id)
                ->delay($sendAt);

            return $notification;
        }

        // send immediately
        $this->sendToChannels($notification, $householdIds, $channels);

        // if recurring, schedule the next run
        if ($isRecurring) {
            $notification->update(['last_sent_at' => now()]);

            $recurrenceType = $payload['recurrence_type'] ?? 'daily';
            $customMinutes = $notification->recurrence_interval_minutes ?: ($feedPayload['recurrence_interval_minutes'] ?? 60);
            $nextRun = match($recurrenceType) {
                'hourly' => now()->addHour(),
                'daily'  => now()->addDay(),
                'weekly' => now()->addWeek(),
                'custom' => now()->addMinutes(max(1, (int)$customMinutes)),
                default  => now()->addDay(),
            };

            $recurrenceEndAt = !empty($payload['recurrence_end_at'])
                ? now()->parse($payload['recurrence_end_at'])
                : null;

            // only schedule next if before end date
            if (!$recurrenceEndAt || now()->parse($nextRun)->isBefore($recurrenceEndAt)) {
                // reset status to scheduled for the next run (since sendToChannels sets it to 'sent')
                $notification->update([
                    'status' => 'scheduled',
                    'scheduled_at' => $nextRun,
                ]);

                \App\Jobs\SendScheduledNotification::dispatch($notification->notif_id)->delay($nextRun);
            }
        }

        return $notification;
    }

    public function sendToChannels(Notification $notification, array $householdIds, array $channels): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $pushStats = ['attempted' => 0, 'sent' => 0, 'failed' => 0];
        $smsStats  = ['attempted' => 0, 'sent' => 0, 'pending' => 0, 'failed' => 0, 'last_error' => null];

        // Dispatch Push first (fast single batch API call) so an unreachable/slow SMS gateway never blocks Push
        if (in_array('push', $channels)) {
            try {
                $pushStats = $this->dispatchPush($notification, $householdIds);
            } catch (\Throwable $e) {
                $pushStats['failed'] = count($householdIds);
                Log::error('[NotificationService] Push dispatch exception: ' . $e->getMessage(), [
                    'notif_id' => $notification->notif_id,
                ]);
            }
        }
        if (in_array('sms', $channels)) {
            try {
                $smsStats = $this->dispatchSms($notification, $householdIds);
            } catch (\Throwable $e) {
                $smsStats['failed'] = count($householdIds);
                $smsStats['last_error'] = SmsGateService::formatFriendlyError($e->getMessage());
                Log::error('[NotificationService] SMS dispatch exception: ' . $e->getMessage(), [
                    'notif_id' => $notification->notif_id,
                ]);
            }
        }

        $smsRequested  = in_array('sms', $channels);
        $pushRequested = in_array('push', $channels);

        // Never falsely report 'sent'/'Delivered' while SMS messages are still queued on the gateway phone
        $smsPending           = $smsRequested && ($smsStats['pending'] ?? 0) > 0;
        $smsFailedCompletely  = $smsRequested && $smsStats['failed'] > 0 && $smsStats['sent'] === 0 && ($smsStats['pending'] ?? 0) === 0;
        $pushFailedCompletely = !$smsRequested && $pushRequested && $pushStats['failed'] > 0 && $pushStats['sent'] === 0;
        $finalStatus = $smsPending
            ? 'pending'
            : (($smsFailedCompletely || $pushFailedCompletely) ? 'failed' : 'sent');

        $feedPayload = is_array($notification->feed_payload_json) ? $notification->feed_payload_json : [];
        if ($smsRequested) {
            $feedPayload['sms_delivery'] = [
                'manual_retries' => (int) ($notification->retry_count ?? 0),
                'sent_count'     => $smsStats['sent'],
                'pending_count'  => (int) ($smsStats['pending'] ?? 0),
                'failed_count'   => $smsStats['failed'],
                'last_error'     => $smsStats['last_error'] ? SmsGateService::formatFriendlyError($smsStats['last_error']) : null,
                'failed_at'      => $smsStats['failed'] > 0 ? now()->toIso8601String() : null,
            ];
        }

        $notification->update([
            'status'            => $finalStatus,
            'retry_count'       => (int) ($notification->retry_count ?? 0),
            'last_sent_at'      => now(),
            'feed_payload_json' => !empty($feedPayload) ? $feedPayload : $notification->feed_payload_json,
        ]);

        if ($smsRequested && $smsStats['failed'] > 0) {
            self::notifySenderOfSmsFailure(
                $notification,
                $smsStats['failed'],
                max(1, $smsStats['attempted']),
                $smsStats['last_error']
            );
        }
    }

    /**
     * Manually retry failed SMS deliveries for a specific notification.
     *
     * @return array{status: string, sms_stats: array<string, mixed>, notification: Notification}
     */
    public function retryFailedSms(Notification $notification): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $smsChannelId = $this->channelId('sms');
        $failedId     = $this->statusId('failed');
        $sentIds      = NotificationStatus::whereIn('status_key', ['sent', 'delivered'])
            ->pluck('status_id')
            ->all();

        // Find households that failed SMS and haven't succeeded on a later attempt
        $sentHouseholdIds = NotificationLog::where('notification_id', $notification->notif_id)
            ->where('channel_id', $smsChannelId)
            ->whereIn('status_id', $sentIds)
            ->pluck('household_id')
            ->filter()
            ->unique()
            ->all();

        $failedHouseholdIds = NotificationLog::where('notification_id', $notification->notif_id)
            ->where('channel_id', $smsChannelId)
            ->where('status_id', $failedId)
            ->pluck('household_id')
            ->filter()
            ->unique()
            ->diff($sentHouseholdIds)
            ->values()
            ->all();

        // Fallback to notification recipients if no failed logs were recorded yet
        if (empty($failedHouseholdIds)) {
            $failedHouseholdIds = $notification->recipients()
                ->pluck('household_id')
                ->filter()
                ->unique()
                ->diff($sentHouseholdIds)
                ->values()
                ->all();
        }

        // Remove stale failed SMS log rows for these households so each manual retry
        // keeps per-household failed counts accurate instead of multiplying (5 -> 10 -> 15)
        if (!empty($failedHouseholdIds)) {
            NotificationLog::where('notification_id', $notification->notif_id)
                ->where('channel_id', $smsChannelId)
                ->where('status_id', $failedId)
                ->whereIn('household_id', $failedHouseholdIds)
                ->delete();
        }

        $smsStats = $this->dispatchSms($notification, $failedHouseholdIds);
        $totalSentAfter    = count($sentHouseholdIds) + $smsStats['sent'];
        $totalPendingAfter = (int) ($smsStats['pending'] ?? 0);
        $totalFailedAfter  = $smsStats['failed'];
        $finalStatus       = $totalPendingAfter > 0
            ? 'pending'
            : (($totalFailedAfter > 0 && $totalSentAfter === 0) ? 'failed' : 'sent');
        $nextRetryCount    = ((int) ($notification->retry_count ?? 0)) + 1;

        $feedPayload = is_array($notification->feed_payload_json) ? $notification->feed_payload_json : [];
        $feedPayload['sms_delivery'] = [
            'manual_retries' => $nextRetryCount,
            'sent_count'     => $totalSentAfter,
            'pending_count'  => $totalPendingAfter,
            'failed_count'   => $totalFailedAfter,
            'last_error'     => $totalFailedAfter > 0 && $smsStats['last_error']
                ? SmsGateService::formatFriendlyError($smsStats['last_error'])
                : null,
            'failed_at'      => $totalFailedAfter > 0 ? now()->toIso8601String() : null,
            'retried_at'     => now()->toIso8601String(),
        ];

        $notification->update([
            'status'            => $finalStatus,
            'retry_count'       => $nextRetryCount,
            'last_sent_at'      => now(),
            'feed_payload_json' => $feedPayload,
        ]);

        if ($totalFailedAfter > 0) {
            self::notifySenderOfSmsFailure(
                $notification,
                $totalFailedAfter,
                max(1, $totalSentAfter + $totalPendingAfter + $totalFailedAfter),
                $smsStats['last_error']
            );
        }

        return [
            'status'       => $finalStatus,
            'retry_count'  => $nextRetryCount,
            'sms_stats'    => $smsStats,
            'notification' => $notification->fresh(['sender', 'event', 'center']),
        ];
    }

    /**
     * Pull per-recipient SMS status directly from Android SMS Gateway for any logs still in 'sent'/'pending'
     * state, ensuring partial failures (e.g. 4 delivered, 1 failed) are reflected even if a webhook was missed.
     */
    public function syncSmsDeliveryStatus(Notification $notification): bool
    {
        if (!($this->sms instanceof SmsGateService)) {
            return false;
        }

        $smsChannelId = $this->channelId('sms');
        $sentId       = $this->statusId('sent');
        $pendingId    = $this->statusId('pending');
        $deliveredId  = $this->statusId('delivered');
        $failedId     = $this->statusId('failed');

        // Sync any logs that still need final confirmation ('pending' or 'sent')
        $pendingLogs = NotificationLog::where('notification_id', $notification->notif_id)
            ->where('channel_id', $smsChannelId)
            ->whereNotNull('external_message_id')
            ->where('external_message_id', '!=', '')
            ->whereIn('status_id', [$pendingId, $sentId])
            ->get();

        if ($pendingLogs->isEmpty()) {
            return false;
        }

        $messageIds = $pendingLogs->pluck('external_message_id')->unique()->values()->all();
        $householdsById = Household::on('mysql_v2')
            ->whereIn('household_id', $pendingLogs->pluck('household_id')->unique()->all())
            ->pluck('contact_number', 'household_id');

        $changed = false;
        $newlyFailed = false;
        $lastFailError = null;

        foreach ($messageIds as $extId) {
            $statusResp = $this->sms->getMessageStatus((string) $extId);
            if (!$statusResp['success'] || empty($statusResp['recipients'])) {
                continue;
            }

            // Build lookup map of normalized phone variants -> gateway recipient state
            $stateByVariant = [];
            foreach ($statusResp['recipients'] as $rec) {
                foreach (\App\Support\PhoneNumber::variants($rec['phoneNumber']) as $variant) {
                    $stateByVariant[$variant] = $rec;
                }
            }

            foreach ($pendingLogs->where('external_message_id', $extId) as $log) {
                $phone = (string) ($householdsById[$log->household_id] ?? '');
                if ($phone === '') {
                    continue;
                }
                $matchedRec = null;
                foreach (\App\Support\PhoneNumber::variants($phone) as $variant) {
                    if (isset($stateByVariant[$variant])) {
                        $matchedRec = $stateByVariant[$variant];
                        break;
                    }
                }
                if (!$matchedRec) {
                    continue;
                }

                if ($matchedRec['state'] === 'delivered') {
                    $log->update([
                        'status_id' => $deliveredId,
                        'sent_at'   => $log->sent_at ?? now(),
                    ]);
                    $changed = true;
                } elseif ($matchedRec['state'] === 'sent' && (int) $log->status_id !== $sentId) {
                    $log->update([
                        'status_id' => $sentId,
                        'sent_at'   => $log->sent_at ?? now(),
                    ]);
                    $changed = true;
                } elseif ($matchedRec['state'] === 'failed') {
                    $log->update(['status_id' => $failedId, 'sent_at' => null]);
                    $lastFailError = SmsGateService::formatFriendlyError($matchedRec['error'] ?? null);
                    $changed = true;
                    $newlyFailed = true;
                }
            }
        }

        if (!$changed) {
            return false;
        }

        // Recalculate notification summary
        $allSmsLogs = NotificationLog::where('notification_id', $notification->notif_id)
            ->where('channel_id', $smsChannelId)
            ->orderBy('log_id')
            ->get();

        $latestByHousehold = [];
        foreach ($allSmsLogs as $entry) {
            $latestByHousehold[$entry->household_id] = (int) $entry->status_id;
        }

        $sentCount    = 0;
        $pendingCount = 0;
        $failedCount  = 0;
        foreach ($latestByHousehold as $stId) {
            if (in_array($stId, [$sentId, $deliveredId], true)) {
                $sentCount++;
            } elseif ($stId === $pendingId) {
                $pendingCount++;
            } elseif ($stId === $failedId) {
                $failedCount++;
            }
        }

        $feedPayload = is_array($notification->feed_payload_json) ? $notification->feed_payload_json : [];
        $existing    = is_array($feedPayload['sms_delivery'] ?? null) ? $feedPayload['sms_delivery'] : [];

        $friendlyErr = $failedCount > 0 ? ($lastFailError ?? ($existing['last_error'] ?? null)) : null;

        $feedPayload['sms_delivery'] = array_merge($existing, [
            'manual_retries' => (int) ($notification->retry_count ?? $existing['manual_retries'] ?? 0),
            'sent_count'     => $sentCount,
            'pending_count'  => $pendingCount,
            'failed_count'   => $failedCount,
            'last_error'     => $friendlyErr,
            'failed_at'      => $failedCount > 0 ? ($existing['failed_at'] ?? now()->toIso8601String()) : null,
            'synced_at'      => now()->toIso8601String(),
        ]);

        $finalStatus = $pendingCount > 0
            ? 'pending'
            : (($failedCount > 0 && $sentCount === 0) ? 'failed' : 'sent');
        $notification->update([
            'status'            => $finalStatus,
            'feed_payload_json' => $feedPayload,
        ]);

        if ($newlyFailed && $failedCount > 0) {
            self::notifySenderOfSmsFailure(
                $notification,
                $failedCount,
                max(1, $sentCount + $pendingCount + $failedCount),
                $friendlyErr
            );
        }

        return true;
    }

    /**
     * Send (or update) a deduplicated in-app bell alert to the admin who dispatched an SMS broadcast
     * whenever one or more SMS recipients fail, so they are alerted immediately even on other pages.
     */
    public static function notifySenderOfSmsFailure(
        Notification $notification,
        int $failedCount,
        int $totalCount,
        ?string $error = null
    ): void {
        if (empty($notification->sent_by) || $failedCount <= 0) {
            return;
        }

        try {
            $retryCycle  = (int) ($notification->retry_count ?? 0);
            $friendlyErr = SmsGateService::formatFriendlyError($error);
            $preview     = trim(explode("\n", (string) $notification->message)[0] ?? '');
            if (mb_strlen($preview) > 55) {
                $preview = mb_substr($preview, 0, 52) . '...';
            }

            $title = $failedCount >= $totalCount
                ? 'SMS Broadcast Failed'
                : 'SMS Broadcast Partially Failed';

            $summary = $preview !== ''
                ? "\"{$preview}\" — {$failedCount} of {$totalCount} household SMS failed. {$friendlyErr}"
                : "{$failedCount} of {$totalCount} household SMS failed. {$friendlyErr}";

            // Deduplicate per notification + retry attempt while unread so multiple failing recipients
            // update one clean bell alert instead of flooding the admin's inbox.
            $existing = UserNotification::where('user_id', $notification->sent_by)
                ->where('type', 'sms_delivery_failed')
                ->whereNull('read_at')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->first(function (UserNotification $n) use ($notification, $retryCycle) {
                    $d = is_array($n->data) ? $n->data : [];
                    return (string) ($d['notif_id'] ?? '') === (string) $notification->notif_id
                        && (int) ($d['retry_count'] ?? 0) === $retryCycle;
                });

            $payloadData = [
                'notif_id'     => $notification->notif_id,
                'failed_count' => $failedCount,
                'total_count'  => $totalCount,
                'retry_count'  => $retryCycle,
                'error'        => $friendlyErr,
            ];

            if ($existing) {
                $existing->update([
                    'title'   => $title,
                    'message' => $summary,
                    'data'    => $payloadData,
                ]);
            } else {
                UserNotification::create([
                    'user_id' => $notification->sent_by,
                    'type'    => 'sms_delivery_failed',
                    'title'   => $title,
                    'message' => $summary,
                    'data'    => $payloadData,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[NotificationService] Failed to create bell alert for SMS failure: ' . $e->getMessage(), [
                'notif_id' => $notification->notif_id,
            ]);
        }
    }

    public function resolveRecipients(string $targetFilter, ?string $centerId, ?string $eventId): array
    {
        $query = Household::on('mysql_v2');

        if ($centerId) {
            // Target specific evacuation center
            $query->whereHas('currentEvacuation', fn($q) =>
                $q->where('center_id', $centerId)
            );
        } elseif ($targetFilter === 'not_evacuated') {
            // Only households that are NOT currently evacuated
            $query->whereDoesntHave('currentEvacuation');
        } elseif ($targetFilter === 'evacuated') {
            // Only households that are currently evacuated
            $query->whereHas('currentEvacuation', function ($q) use ($eventId) {
                if ($eventId) {
                    $q->where('event_id', $eventId);
                }
            });
        }
        // If $targetFilter === 'all' and no $centerId, no conditions applied -> all registered households

        return $query->pluck('household_id')->toArray();
    }

    protected function formatDetailedMessage(Notification $notification): array
    {
        $notification->loadMissing(['event', 'center']);

        $rawMessage = trim($notification->message);
        
        // Extract clean base message directive
        $cleanMessage = explode("\n\nEvent:", $rawMessage)[0];
        $cleanMessage = explode("\n\nCenter:", $cleanMessage)[0];
        $cleanMessage = explode("\n\nCenters:", $cleanMessage)[0];
        $cleanMessage = explode("\n\nLink:", $cleanMessage)[0];
        $cleanMessage = explode("\n\nhttp", $cleanMessage)[0];
        $cleanMessage = trim($cleanMessage);

        $event = $notification->event;
        if (!$event && $notification->center?->current_event_id) {
            $event = \App\Domains\EvacuationEvents\Models\DisasterEvent::find($notification->center->current_event_id);
        }
        if (!$event) {
            $event = \App\Domains\EvacuationEvents\Models\DisasterEvent::whereNull('ended_at')->latest()->first();
        }

        $eventName = $event?->name ?? 'General Emergency Alert';

        if ($notification->center) {
            $centerName  = $notification->center->name;
            $url         = "http://100.73.14.100:5173/evacuation-centers/{$notification->center->evacuation_center_id}";
            $centerLabel = "Center: {$centerName}";
        } else {
            $url         = "http://100.73.14.100:5173/public";
            $centerLabel = "Centers: All Evacuation Centers";
        }

        $asOfTime   = ($notification->created_at ?? now())->format('M j, Y, g:i A');
        $asOfHeader = "As of {$asOfTime} Announcement";

        $structuredDetails = [];
        $structuredDetails[] = $asOfHeader;
        $structuredDetails[] = "Event: {$eventName}";
        $structuredDetails[] = $centerLabel;
        $structuredDetails[] = $url;

        $finalMessage = $cleanMessage . "\n\n" . implode("\n", $structuredDetails);

        return [
            'message' => $finalMessage,
            'url'     => $url,
        ];
    }

    protected function dispatchSms(Notification $notification, array $householdIds): array
    {
        $households = Household::on('mysql_v2')
            ->whereIn('household_id', $householdIds)
            ->whereNotNull('contact_number')
            ->where('contact_number', '!=', '')
            ->get(['household_id', 'contact_number']);

        if ($households->isEmpty()) {
            Log::warning('[NotificationService] No households with contact_number found', [
                'notif_id' => $notification->notif_id,
            ]);
            return [
                'attempted'  => 0,
                'sent'       => 0,
                'pending'    => 0,
                'failed'     => 0,
                'last_error' => 'No households with valid mobile numbers found.',
            ];
        }

        $details      = $this->formatDetailedMessage($notification);
        $batchSize    = max(1, (int) config('services.sms_gateway.batch_size', 20));
        $channelId    = $this->channelId('sms');
        $sentId       = $this->statusId('sent');
        $pendingId    = $this->statusId('pending');
        $failedId     = $this->statusId('failed');
        $gatewayDown  = false;
        $lastError    = null;
        $sentCount    = 0;
        $pendingCount = 0;
        $failedCount  = 0;

        foreach ($households->chunk($batchSize) as $batch) {
            if ($gatewayDown) {
                $result = [
                    'success'    => false,
                    'message_id' => null,
                    'error'      => $lastError ?: 'SMS gateway is unreachable. Make sure the SMS Gateway server is online.',
                ];
            } else {
                $phones = $batch->pluck('contact_number')
                    ->map(static fn ($p) => trim((string) $p))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $result = $this->sms->send($phones, $details['message']);

                if (!$result['success']) {
                    $lastError = SmsGateService::formatFriendlyError($result['error'] ?? null);
                    Log::error('[NotificationService] SMS broadcast failed', [
                        'notif_id' => $notification->notif_id,
                        'error'    => $lastError,
                    ]);
                    $errStr = strtolower((string) ($result['error'] ?? ''));
                    if (
                        str_contains($errStr, 'timed out') ||
                        str_contains($errStr, 'could not resolve') ||
                        str_contains($errStr, 'failed to connect') ||
                        str_contains($errStr, 'unable to reach') ||
                        str_contains($errStr, 'unreachable')
                    ) {
                        $gatewayDown = true;
                    }
                }
            }

            $now    = now();
            $extId  = $result['message_id'] ?? null;
            // When the phone SMS gateway accepts a batch (returns message_id), mark as 'pending'
            // until carrier webhooks (sms:sent / sms:delivered / sms:failed) or status sync confirm it.
            $isQueued = !empty($result['success']) && $extId !== null && trim((string) $extId) !== '';
            $statusId = $isQueued ? $pendingId : (!empty($result['success']) ? $sentId : $failedId);
            $sentAt   = (!$isQueued && !empty($result['success'])) ? $now : null;

            $logRows = [];
            foreach ($batch as $household) {
                if ($isQueued) {
                    $pendingCount++;
                } elseif (!empty($result['success'])) {
                    $sentCount++;
                } else {
                    $failedCount++;
                }
                $logRows[] = [
                    'notification_id'     => $notification->notif_id,
                    'household_id'        => $household->household_id,
                    'channel_id'          => $channelId,
                    'status_id'           => $statusId,
                    'sent_at'             => $sentAt,
                    'external_message_id' => $extId,
                ];
            }

            if (!empty($logRows)) {
                NotificationLog::insert($logRows);
            }
        }

        return [
            'attempted'  => $sentCount + $pendingCount + $failedCount,
            'sent'       => $sentCount,
            'pending'    => $pendingCount,
            'failed'     => $failedCount,
            'last_error' => $lastError,
        ];
    }

    protected function dispatchPush(Notification $notification, array $householdIds): array
    {
        $tokens = DeviceToken::on('mysql_v2')
            ->whereIn('household_id', $householdIds)
            ->where('is_active', 1)
            ->whereNotNull('player_id')
            ->where('player_id', '!=', '')
            ->where('player_id', 'not like', 'unavailable:%')
            ->get(['household_id', 'player_id']);

        if ($tokens->isEmpty()) {
            Log::warning('[NotificationService] No active device tokens found', [
                'notif_id' => $notification->notif_id,
            ]);
            return ['attempted' => 0, 'sent' => 0, 'failed' => 0];
        }

        $playerIds = $tokens->pluck('player_id')->unique()->values()->toArray();
        $details = $this->formatDetailedMessage($notification);

        $result = $this->push->sendToPlayers(
            $playerIds,
            'Disaster Alert',
            $details['message'],
            [
                'notif_id'  => $notification->notif_id,
                'url'       => $details['url'],
                'center_id' => $notification->evacuation_center_id,
                'event_id'  => $notification->evacuation_event_id,
            ],
        );

        $channelId = $this->channelId('push');
        $statusId  = $this->statusId($result['success'] ? 'sent' : 'failed');

        $grouped = $tokens->groupBy('household_id');
        $grouped->each(function ($group, $householdId) use ($channelId, $notification, $result, $statusId) {
            NotificationLog::create([
                'notification_id'     => $notification->notif_id,
                'household_id'        => $householdId,
                'channel_id'          => $channelId,
                'status_id'           => $statusId,
                'sent_at'             => $result['success'] ? now() : null,
                'external_message_id' => $result['notification_id'] ?? null,
            ]);
        });

        $count = $grouped->count();
        return [
            'attempted' => $count,
            'sent'      => $result['success'] ? $count : 0,
            'failed'    => $result['success'] ? 0 : $count,
        ];
    }
}