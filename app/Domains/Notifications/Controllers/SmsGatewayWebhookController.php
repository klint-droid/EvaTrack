<?php

namespace App\Domains\Notifications\Controllers;

use App\Domains\Households\Models\Household;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\NotificationChannel;
use App\Domains\Notifications\Models\NotificationLog;
use App\Domains\Notifications\Models\NotificationStatus;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Services\SmsGateService;
use App\Http\Controllers\Controller;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Receives real-time per-recipient SMS delivery status callbacks from Android SMS Gateway (sms-gate.app):
 *   - sms:sent
 *   - sms:delivered
 *   - sms:failed
 */
class SmsGatewayWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        // Optional HMAC-SHA256 verification when SMS_GATEWAY_WEBHOOK_SECRET is configured
        $secret = trim((string) config('services.sms_gateway.webhook_secret', ''));
        if ($secret !== '') {
            $signature = (string) $request->header('X-Signature', '');
            $timestamp = (string) $request->header('X-Timestamp', '');
            $rawBody   = $request->getContent();
            $expected  = hash_hmac('sha256', $rawBody . $timestamp, $secret);

            if ($signature === '' || !hash_equals($expected, strtolower($signature))) {
                Log::warning('[SmsGateWebhook] Invalid webhook signature', [
                    'ip' => $request->ip(),
                ]);
                return response()->json(['message' => 'Invalid webhook signature.'], 401);
            }
        }

        $event   = strtolower(trim((string) $request->input('event', '')));
        $payload = $request->input('payload', []);
        if (!is_array($payload)) {
            $payload = [];
        }

        if (!in_array($event, ['sms:sent', 'sms:delivered', 'sms:failed'], true)) {
            return response()->json([
                'ok'      => true,
                'ignored' => true,
                'event'   => $event,
            ]);
        }

        $messageId = trim((string) ($payload['messageId'] ?? $request->input('messageId', '')));
        $recipient = trim((string) ($payload['recipient'] ?? $payload['phoneNumber'] ?? $request->input('phoneNumber', '')));
        $reason    = isset($payload['reason']) ? trim((string) $payload['reason']) : null;

        Log::info('[SmsGateWebhook] Event received', [
            'event'      => $event,
            'message_id' => $messageId,
            'recipient'  => $recipient,
            'reason'     => $reason,
        ]);

        $smsChannelId = $this->channelId('sms');
        $log = $this->findMatchingLog($smsChannelId, $messageId, $recipient);

        if (!$log) {
            Log::warning('[SmsGateWebhook] No matching notification_log found', [
                'event'      => $event,
                'message_id' => $messageId,
                'recipient'  => $recipient,
            ]);

            return response()->json([
                'ok'      => true,
                'matched' => false,
                'event'   => $event,
            ]);
        }

        $targetStatusKey = match ($event) {
            'sms:delivered' => 'delivered',
            'sms:sent'      => 'sent',
            'sms:failed'    => 'failed',
        };

        $statusId = $this->statusId($targetStatusKey);
        $eventTime = $this->parseTimestamp(
            $payload['deliveredAt'] ?? $payload['sentAt'] ?? $payload['failedAt'] ?? null
        );

        $log->update([
            'status_id' => $statusId,
            'sent_at'   => $event === 'sms:failed' ? null : ($eventTime ?? now()),
        ]);

        // Recompute parent notification SMS summary so Failed Alerts list & Detail Modal reflect live state
        $notification = Notification::where('notif_id', $log->notification_id)->first();
        if ($notification) {
            $this->recalculateNotificationSummary($notification, $smsChannelId, $event, $reason);
        }

        return response()->json([
            'ok'              => true,
            'matched'         => true,
            'event'           => $event,
            'notification_id' => $log->notification_id,
            'household_id'    => $log->household_id,
            'log_id'          => $log->log_id,
            'status'          => $targetStatusKey,
        ]);
    }

    protected function findMatchingLog(int $smsChannelId, string $messageId, string $recipient): ?NotificationLog
    {
        $householdIds = [];
        if ($recipient !== '') {
            $variants = PhoneNumber::variants($recipient);
            $householdIds = Household::on('mysql_v2')
                ->whereIn('contact_number', $variants)
                ->pluck('household_id')
                ->all();
        }

        // 1. Exact match: external_message_id + recipient household (handles multi-recipient batches accurately)
        if ($messageId !== '' && !empty($householdIds)) {
            $log = NotificationLog::where('channel_id', $smsChannelId)
                ->where('external_message_id', $messageId)
                ->whereIn('household_id', $householdIds)
                ->orderByDesc('log_id')
                ->first();

            if ($log) {
                return $log;
            }
        }

        // 2. Fallback: single-recipient message matched by external_message_id only
        if ($messageId !== '') {
            $matches = NotificationLog::where('channel_id', $smsChannelId)
                ->where('external_message_id', $messageId)
                ->orderByDesc('log_id')
                ->get();

            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        // 3. Fallback: latest SMS log for this household within the past 24 hours
        if (!empty($householdIds)) {
            return NotificationLog::where('channel_id', $smsChannelId)
                ->whereIn('household_id', $householdIds)
                ->orderByDesc('log_id')
                ->first();
        }

        return null;
    }

    protected function recalculateNotificationSummary(
        Notification $notification,
        int $smsChannelId,
        string $event,
        ?string $reason
    ): void {
        $sentIds = NotificationStatus::whereIn('status_key', ['sent', 'delivered'])
            ->pluck('status_id')
            ->all();
        $pendingId = $this->statusId('pending');
        $failedId  = $this->statusId('failed');

        $smsLogs = NotificationLog::where('notification_id', $notification->notif_id)
            ->where('channel_id', $smsChannelId)
            ->orderBy('log_id')
            ->get();

        // Keep latest log status per household
        $latestByHousehold = [];
        foreach ($smsLogs as $entry) {
            $latestByHousehold[$entry->household_id] = (int) $entry->status_id;
        }

        $sentCount    = 0;
        $pendingCount = 0;
        $failedCount  = 0;
        foreach ($latestByHousehold as $stId) {
            if (in_array($stId, $sentIds, true)) {
                $sentCount++;
            } elseif ($stId === $pendingId) {
                $pendingCount++;
            } elseif ($stId === $failedId) {
                $failedCount++;
            }
        }

        $feedPayload = is_array($notification->feed_payload_json) ? $notification->feed_payload_json : [];
        $existing    = is_array($feedPayload['sms_delivery'] ?? null) ? $feedPayload['sms_delivery'] : [];

        $friendlyError = $existing['last_error'] ?? null;
        if ($event === 'sms:failed') {
            $friendlyError = SmsGateService::formatFriendlyError(
                $reason ?: 'Carrier failed to deliver SMS to recipient.'
            );
        } elseif ($failedCount === 0) {
            $friendlyError = null;
        }

        $feedPayload['sms_delivery'] = array_merge($existing, [
            'manual_retries'     => (int) ($notification->retry_count ?? $existing['manual_retries'] ?? 0),
            'sent_count'         => $sentCount,
            'pending_count'      => $pendingCount,
            'failed_count'       => $failedCount,
            'last_error'         => $friendlyError,
            'failed_at'          => $failedCount > 0 ? ($existing['failed_at'] ?? now()->toIso8601String()) : null,
            'last_webhook_event' => $event,
            'webhook_updated_at' => now()->toIso8601String(),
        ]);

        // Keep alert 'pending' while any household is still awaiting carrier confirmation
        $finalStatus = $notification->status;
        if ($pendingCount > 0) {
            $finalStatus = 'pending';
        } elseif ($failedCount > 0 && $sentCount === 0) {
            $finalStatus = 'failed';
        } elseif ($sentCount > 0) {
            // Partial delivery (e.g. 4 sent, 1 failed) or full delivery -> status 'sent';
            // failed_logs_count > 0 keeps partial failures visible in the Failed Alerts tab.
            $finalStatus = 'sent';
        }

        $notification->update([
            'status'            => $finalStatus,
            'feed_payload_json' => $feedPayload,
        ]);

        if ($event === 'sms:failed' && $failedCount > 0) {
            NotificationService::notifySenderOfSmsFailure(
                $notification,
                $failedCount,
                max(1, $sentCount + $pendingCount + $failedCount),
                $friendlyError
            );
        }
    }

    protected function channelId(string $key): int
    {
        $existing = NotificationChannel::where('channel_key', $key)->value('channel_id');
        if ($existing !== null) {
            return (int) $existing;
        }

        $defaults = [
            'sms'  => ['channel_id' => 1, 'channel_label' => 'SMS'],
            'push' => ['channel_id' => 2, 'channel_label' => 'Push Notification'],
            'both' => ['channel_id' => 3, 'channel_label' => 'SMS & Push'],
        ];
        $nextId = $defaults[$key]['channel_id'] ?? (((int) NotificationChannel::max('channel_id')) + 1);
        $label  = $defaults[$key]['channel_label'] ?? strtoupper($key);

        NotificationChannel::upsert(
            [['channel_id' => $nextId, 'channel_key' => $key, 'channel_label' => $label]],
            ['channel_id'],
            ['channel_key', 'channel_label']
        );

        return (int) NotificationChannel::where('channel_key', $key)->value('channel_id');
    }

    protected function statusId(string $key): int
    {
        $existing = NotificationStatus::where('status_key', $key)->value('status_id');
        if ($existing !== null) {
            return (int) $existing;
        }

        $defaults = [
            'sent'      => ['status_id' => 1, 'status_label' => 'Sent'],
            'failed'    => ['status_id' => 2, 'status_label' => 'Failed'],
            'pending'   => ['status_id' => 3, 'status_label' => 'Pending'],
            'scheduled' => ['status_id' => 4, 'status_label' => 'Scheduled'],
            'cancelled' => ['status_id' => 5, 'status_label' => 'Cancelled'],
            'delivered' => ['status_id' => 6, 'status_label' => 'Delivered'],
        ];
        $nextId = $defaults[$key]['status_id'] ?? (((int) NotificationStatus::max('status_id')) + 1);
        $label  = $defaults[$key]['status_label'] ?? ucfirst($key);

        NotificationStatus::upsert(
            [['status_id' => $nextId, 'status_key' => $key, 'status_label' => $label]],
            ['status_id'],
            ['status_key', 'status_label']
        );

        return (int) NotificationStatus::where('status_key', $key)->value('status_id');
    }

    protected function parseTimestamp(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
