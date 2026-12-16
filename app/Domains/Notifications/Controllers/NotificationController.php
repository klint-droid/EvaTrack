<?php

namespace App\Domains\Notifications\Controllers;

use App\Domains\Notifications\Requests\SendNotificationRequest;
use App\Domains\Households\Models\Household;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\NotificationLog;
use App\Domains\Notifications\Models\NotificationRecipient;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Evacuations\Models\EvacuationRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use OpenApi\Attributes as OA;

class NotificationController extends Controller
{
    public function __construct(protected NotificationService $service) {}

    #[OA\Post(
        path: '/notifications',
        summary: 'Send or schedule notification alert',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['title', 'message', 'target_filter'],
            properties: [
                new OA\Property(property: 'title', type: 'string'),
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'target_filter', type: 'string', enum: ['all', 'evacuated', 'not_evacuated']),
                new OA\Property(property: 'evacuation_center_id', type: 'integer', nullable: true),
                new OA\Property(property: 'evacuation_event_id', type: 'integer', nullable: true),
                new OA\Property(property: 'channels', type: 'array', items: new OA\Items(type: 'string', enum: ['sms', 'in_app', 'web_push'])),
                new OA\Property(property: 'scheduled_at', type: 'string', format: 'date-time', nullable: true),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Sent or scheduled successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 422, description: 'Validation errors')]
    public function send(SendNotificationRequest $request): JsonResponse
    {
        $user = Auth::user();

        $payload = array_merge($request->validated(), [
            'sent_by' => $user->user_id,
        ]);

        $notification = $this->service->dispatch($payload);

        $smsError = $notification->sms_delivery['last_error'] ?? null;
        $message = match ($notification->status) {
            'scheduled' => 'Alert scheduled successfully.',
            'pending'   => 'SMS alert queued on gateway. Tracking live per-household delivery...',
            'failed'    => $smsError
                ? "SMS delivery failed: {$smsError}"
                : 'SMS alert failed and has been moved to Failed Alerts.',
            default     => 'Alert sent successfully.',
        };

        return response()->json([
            'message'         => $message,
            'notif_id'        => $notification->notif_id,
            'status'          => $notification->status,
            'retry_count'     => (int) ($notification->retry_count ?? 0),
            'recipient_count' => $notification->recipients()->count(),
            'sms_delivery'    => $notification->sms_delivery,
        ], 201);
    }

    #[OA\Get(
        path: '/notifications',
        summary: 'List sent/scheduled notifications',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function index(Request $request): JsonResponse
    {
        $this->syncRecentInFlightSms();

        $query = Notification::with(['sender', 'event', 'center'])
            ->withCount([
                'recipients',
                'logs as failed_logs_count'  => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed')),
                'logs as pending_logs_count' => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->where('status_key', 'pending')),
                'logs as sent_logs_count'    => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['sent', 'delivered'])),
            ])
            ->orderByDesc('created_at');

        if ($request->filled('event_id')) {
            $query->where('evacuation_event_id', $request->input('event_id'));
        }

        if ($request->input('status') === 'failed') {
            $query->where(function ($q) {
                $q->where('status', 'failed')
                  ->orWhereHas('logs', function ($lq) {
                      $lq->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                         ->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed'));
                  });
            });
        } elseif ($request->input('status') === 'delivered') {
            $query->where('status', 'sent')
                ->whereDoesntHave('logs', function ($lq) {
                    $lq->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                       ->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['failed', 'pending']));
                });
        }

        $counts = $this->tabCounts($request->filled('event_id') ? $request->input('event_id') : null);

        $notifications = $query->paginate(20)->toArray();
        $notifications['all_total']       = $counts['all_total'];
        $notifications['delivered_total'] = $counts['delivered_total'];
        $notifications['failed_total']    = $counts['failed_total'];

        return response()->json($notifications);
    }

    /**
     * List all failed alerts (fully failed or partially delivered with failed SMS logs).
     */
    public function failed(Request $request): JsonResponse
    {
        $this->syncRecentInFlightSms();

        $query = Notification::with(['sender', 'event', 'center'])
            ->withCount([
                'recipients',
                'logs as failed_logs_count'  => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed')),
                'logs as pending_logs_count' => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->where('status_key', 'pending')),
                'logs as sent_logs_count'    => fn ($q) => $q->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['sent', 'delivered'])),
            ])
            ->where(function ($q) {
                $q->where('status', 'failed')
                  ->orWhereHas('logs', function ($lq) {
                      $lq->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                         ->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed'));
                  });
            })
            ->orderByDesc('created_at');

        if ($request->filled('event_id')) {
            $query->where('evacuation_event_id', $request->input('event_id'));
        }

        $counts = $this->tabCounts($request->filled('event_id') ? $request->input('event_id') : null);
        $failedAlerts = $query->paginate(20)->toArray();
        $failedAlerts['all_total']       = $counts['all_total'];
        $failedAlerts['delivered_total'] = $counts['delivered_total'];
        $failedAlerts['failed_total']    = $counts['failed_total'];

        return response()->json($failedAlerts);
    }

    /**
     * Compute tab totals (All Dispatches, Delivered Alerts, Failed Alerts) scoped to optional event_id.
     *
     * @return array{all_total: int, delivered_total: int, failed_total: int}
     */
    protected function tabCounts(mixed $eventId = null): array
    {
        $base = fn () => Notification::query()->when($eventId, fn ($q) => $q->where('evacuation_event_id', $eventId));

        $allTotal = $base()->count();

        $failedTotal = $base()->where(function ($q) {
            $q->where('status', 'failed')
              ->orWhereHas('logs', function ($lq) {
                  $lq->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                     ->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed'));
              });
        })->count();

        $deliveredTotal = $base()
            ->where('status', 'sent')
            ->whereDoesntHave('logs', function ($lq) {
                $lq->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                   ->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['failed', 'pending']));
            })
            ->count();

        return [
            'all_total'       => $allTotal,
            'delivered_total' => $deliveredTotal,
            'failed_total'    => $failedTotal,
        ];
    }

    /**
     * Sync up to 3 recent SMS notifications (last 30 mins) that still have logs in 'pending' or 'sent' state
     * so newly delivered or failed recipients automatically surface in All Dispatches, Delivered & Failed Alerts.
     */
    protected function syncRecentInFlightSms(): void
    {
        try {
            $recent = Notification::whereIn('channel', ['sms', 'both'])
                ->where('created_at', '>=', now()->subMinutes(30))
                ->whereHas('logs', function ($q) {
                    $q->whereNotNull('external_message_id')
                      ->where('external_message_id', '!=', '')
                      ->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
                      ->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['pending', 'sent']));
                })
                ->orderByDesc('notif_id')
                ->limit(3)
                ->get();

            foreach ($recent as $notif) {
                $this->service->syncSmsDeliveryStatus($notif);
            }
        } catch (\Throwable) {
            // Never block listing if the phone gateway is offline
        }
    }

    /**
     * Manually retry failed SMS deliveries for an alert (increments retry_count and runs up to 3 automatic retries).
     */
    public function retry(string $id): JsonResponse
    {
        $notification = Notification::where('notif_id', $id)->first();

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.',
            ], 404);
        }

        try {
            $result = $this->service->retryFailedSms($notification);
            $retryCount = (int) ($result['retry_count'] ?? $result['notification']?->retry_count ?? 0);
            $lastError = $result['notification']?->sms_delivery['last_error'] ?? null;

            return response()->json([
                'message'      => match ($result['status']) {
                    'pending' => "Retry #{$retryCount} queued on SMS gateway. Waiting for carrier confirmation...",
                    'sent'    => "Retry #{$retryCount} succeeded! Failed SMS alert delivered.",
                    default   => $lastError
                        ? "Retry #{$retryCount} failed: {$lastError}"
                        : "Retry #{$retryCount} failed. Alert remains marked as failed.",
                },
                'notif_id'     => $notification->notif_id,
                'status'       => $result['status'],
                'retry_count'  => $retryCount,
                'sms_delivery' => $result['notification']?->sms_delivery,
                'data'         => $result['notification'],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[NotificationController] Manual retry failed unexpectedly: ' . $e->getMessage(), [
                'notif_id' => $id,
            ]);

            return response()->json([
                'message' => \App\Domains\Notifications\Services\SmsGateService::formatFriendlyError($e->getMessage()),
            ], 500);
        }
    }

    #[OA\Get(
        path: '/notifications/{notification}',
        summary: 'Get notification details',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Parameter(name: 'notification', in: 'path', description: 'Notification ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 404, description: 'Notification not found')]
    public function show(string $id): JsonResponse
    {
        $notification = Notification::find($id);

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.'
            ], 404);
        }

        // Sync any pending SMS delivery statuses directly from Android SMS Gateway (fallback if webhook was missed)
        if (in_array($notification->channel, ['sms', 'both'], true)) {
            $this->service->syncSmsDeliveryStatus($notification);
        }

        $notification = Notification::with([
            'sender',
            'event',
            'center',
            'recipients.household',
            'logs.channel',
            'logs.status',
        ])->find($id);

        return response()->json($notification);
    }

    #[OA\Get(
        path: '/notifications/{notification}/logs',
        summary: 'Get logs/delivery statuses of a notification',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Parameter(name: 'notification', in: 'path', description: 'Notification ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 404, description: 'Notification not found')]
    public function logs(string $id): JsonResponse
    {
        // First check if notification exists
        $notification = Notification::find($id);
        
        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.'
            ], 404);
        }

        $logs = NotificationLog::with(['household', 'channel', 'status'])
            ->where('notification_id', $id)
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($logs);
    }

    #[OA\Post(
        path: '/notifications/{notification}/acknowledge',
        summary: 'Acknowledge receipt of a notification',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Parameter(name: 'notification', in: 'path', description: 'Notification ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['household_id'],
            properties: [
                new OA\Property(property: 'household_id', type: 'string'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Acknowledged successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 404, description: 'Notification or recipient household not found')]
    public function acknowledge(Request $request, string $id): JsonResponse
    {
        // Validate household_id is provided
        $request->validate([
            'household_id' => 'required|exists:households,household_id'
        ]);

        // Check if notification exists
        $notification = Notification::find($id);
        
        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.'
            ], 404);
        }

        $updated = NotificationRecipient::where('notification_id', $id)
            ->where('household_id', $request->input('household_id'))
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_at' => now(),
            ]);

        if ($updated === 0) {
            return response()->json([
                'message' => 'No pending acknowledgement found for this household.',
                'acknowledged' => false
            ], 404);
        }

        return response()->json([
            'message' => 'Notification acknowledged successfully.',
            'acknowledged' => true
        ]);
    }

    #[OA\Delete(
        path: '/notifications/{notification}',
        summary: 'Cancel scheduled notification',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Parameter(name: 'notification', in: 'path', description: 'Notification ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Cancelled successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 404, description: 'Notification not found')]
    #[OA\Response(response: 422, description: 'Only scheduled notifications can be cancelled')]
    public function cancel(string $id): JsonResponse
    {
        $notification = Notification::where('notif_id', $id)->first();

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.'
            ], 404);
        }

        // Clean up linked logs and recipients
        $notification->logs()->delete();
        $notification->recipients()->delete();

        $notification->delete();

        return response()->json([
            'message' => 'Notification alert deleted successfully.',
            'notif_id' => $id
        ]);
    }


    #[OA\Get(
        path: '/notifications/preview',
        summary: 'Count potential recipients for a filter',
        security: [['bearerAuth' => []]],
        tags: ['Notifications']
    )]
    #[OA\Parameter(name: 'target_filter', in: 'query', description: 'Filter target (all, evacuated, not_evacuated)', required: true, schema: new OA\Schema(type: 'string', enum: ['all', 'evacuated', 'not_evacuated']))]
    #[OA\Parameter(name: 'evacuation_center_id', in: 'query', description: 'Filter by evacuation center ID', required: false, schema: new OA\Schema(type: 'integer'))]
    #[OA\Parameter(name: 'evacuation_event_id', in: 'query', description: 'Filter by evacuation event ID', required: false, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 422, description: 'Validation errors')]
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'target_filter'        => 'required|in:all,evacuated,not_evacuated',
            'evacuation_center_id' => 'nullable|exists:evacuation_centers,evacuation_center_id',
            'evacuation_event_id'  => 'nullable|exists:evacuation_events,event_id',
        ]);

        $query = Household::on('mysql_v2');

        if ($request->target_filter === 'evacuated') {
            $query->whereHas('currentEvacuation');
        } elseif ($request->target_filter === 'not_evacuated') {
            $query->whereDoesntHave('currentEvacuation');
        }

        if ($request->evacuation_center_id) {
            $query->whereHas('currentEvacuation', fn($q) =>
                $q->where('center_id', $request->evacuation_center_id)
            );
        }

        if ($request->evacuation_event_id) {
            $query->whereHas('currentEvacuation', fn($q) =>
                $q->where('event_id', $request->evacuation_event_id)
            );
        }

        return response()->json([
            'recipient_count' => $query->count(),
        ]);
    }
}