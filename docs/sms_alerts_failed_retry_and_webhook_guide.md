# EvaTrack SMS Alerts, Manual Retry, Partial Failure & Webhook — Complete Code & Change Documentation

This document is the complete technical reference for all **Backend (`EvaTrack`)** and **Frontend (`EvaTrackFrontEnd`)** changes implemented for EvaTrack's upgraded SMS Emergency Broadcast system — including Android SMS Gateway (`sms-gate.app`) integration, pending-first delivery tracking (zero false `"Delivered"` states), real-time per-household webhooks, fallback gateway status sync, targeted manual retry with a persistent `retry_count` counter, human-readable error handling, in-app bell failure notifications, and the 3-tab / 4-state UI.

---

## 1. Complete Inventory of Changed Files

### Backend (`C:\CAPSTONE\EvaTrack`)

| Action | File | Purpose |
| :--- | :--- | :--- |
| **Created** | `database/migrations/2026_12_16_111500_add_retry_count_to_notifications_table.php` | Adds `retry_count` (`UNSIGNED INT DEFAULT 0`) to `shared_db.notifications`. |
| **Created** | `app/Domains/Notifications/Controllers/SmsGatewayWebhookController.php` | Receives `sms:sent`, `sms:delivered`, and `sms:failed` callbacks from Android SMS Gateway per recipient phone number. |
| **Created** | `app/Console/Commands/RegisterSmsGateWebhooks.php` | Artisan CLI command (`php artisan smsgate:register-webhooks`) to register, list, and clear webhooks on the phone. |
| **Modified** | `app/Domains/Notifications/Services/SmsGateService.php` | Added `formatFriendlyError()` (network, HTTP, and Android SIM/carrier errors), tuned timeouts, and added `getMessageStatus()` (`GET /message/{id}`) fallback polling. |
| **Modified** | `app/Domains/Notifications/Services/NotificationService.php` | Pending-first SMS queuing, removed automatic 3x retry loop, added targeted `retryFailedSms()`, fallback `syncSmsDeliveryStatus()`, seeded `delivered` (`status_id = 6`), and deduplicated `notifySenderOfSmsFailure()` bell alerts. |
| **Modified** | `app/Domains/Notifications/Models/Notification.php` | Added `retry_count` to `$fillable` and `$casts`, appended `sms_delivery` accessor with friendly error formatting. |
| **Modified** | `app/Domains/Notifications/Controllers/NotificationController.php` | Added `GET /notifications/failed`, `POST /notifications/{id}/retry`, `?status=delivered\|failed` filters, `tabCounts()` (`all_total`, `delivered_total`, `failed_total`), `syncRecentInFlightSms()`, and `show()` status sync. |
| **Modified** | `routes/api.php` | Registered `/notifications/failed`, `/notifications/{notification}/retry`, and public `POST /webhooks/sms-gateway`. |
| **Modified** | `app/Infrastructure/Providers/RepositoryServiceProvider.php` | Bound `SmsGatewayInterface` directly to `SmsGateService` (removed TextBee switch). |
| **Modified** | `app/Domains/Authentication/Actions/AssignCenterAction.php` | Replaced `TextBeeService` dependency with `SmsGatewayInterface`. |
| **Modified** | `app/Domains/Analytics/Calculators/BroadcastMetricsCalculator.php` | Unified SMS channel metric label to `'SMS (SMS Gateway)'`. |
| **Modified** | `config/services.php` | Removed `textbee` config block, defaulted `sms.driver` to `'smsgate'`, added `sms_gateway.webhook_secret`. |
| **Deleted** | `app/Domains/Notifications/Services/TextBeeService.php` | Removed legacy TextBee driver. |
| **Deleted** | `app/Console/Commands/TestTextBee.php` | Removed legacy TextBee Artisan command. |

### Frontend (`C:\CAPSTONE\EvaTrackFrontEnd`)

| Action | File | Purpose |
| :--- | :--- | :--- |
| **Modified** | `src/api/alerts/sendAlert.ts` | Added `SmsDeliveryMeta` (`manual_retries`, `sent_count`, `pending_count`, `failed_count`, `last_error`, timestamps), `retry_count` on `SendAlertResponse`, and `45000ms` Axios timeout. |
| **Modified** | `src/api/alerts/getAlerts.ts` | Added `?status=` support to `getAlerts()`, typed `all_total` / `delivered_total` / `failed_total`, added `getFailedAlerts()` and `retryFailedAlert()`. |
| **Modified** | `src/components/alerts/CreateAlertForm.jsx` | Passes `results` array to `onSent(results)` so the parent knows if an alert is `pending`, `sent`, or `failed`. |
| **Modified** | `src/components/ui/WorkspaceTabs.jsx` | Added optional `tab.badgeClassName` for emerald (`Delivered Alerts`) and rose (`Failed Alerts`) tab counters. |
| **Modified** | `src/pages/EvacuationAlerts.jsx` | Added 3 workspace tabs, 4-state Delivery Status (`Sending...`, `Delivered`, `Partially Delivered`, `Failed`), `Retries` column (`0`, `1`, `2`...), silent 5-second auto-polling while `pending`, `Retry Failed SMS` inside `...` menu, friendly error formatter, and `?tab=&notif=` deep-linking. |
| **Modified** | `src/components/alerts/AlertDetailModal.jsx` | Added 5-second auto-polling while SMS is in-flight, `pending` count/badges (`SENDING`), amber `Partially Delivered` header pill, and red `SMS Delivery Failed` callout card with `Retry SMS Delivery` button. |
| **Modified** | `src/components/notifications/NotificationBell.jsx` | Added rose `AlertTriangle` icon for `sms_delivery_failed` and click routing straight to `/evacuation-alerts?tab=failed&notif=<id>`. |

---

## 2. End-to-End Architecture & Process Flow

```mermaid
flowchart TD
    A["Admin clicks Confirm & Broadcast (SMS)"] --> B["POST /api/notifications"]
    B --> C["NotificationService::sendToChannels()"]
    C --> D["Dispatch Push first (OneSignal)"]
    D --> E["Dispatch SMS in batches of 20 via SmsGateService"]

    E -->|Gateway Offline / Auth / Timeout| F["Log batch households as 'failed' (status_id = 2)"]
    F --> G["notifications.status = 'failed', retry_count = 0, save friendly last_error"]
    G --> H["Create UserNotification bell alert -> UI opens Failed Alerts tab"]

    E -->|Phone Accepts Batch (HTTP 202 + messageId)| I["Log households as 'pending' (status_id = 3) & alert status = 'pending'"]
    I --> J["UI displays spinning 'Sending... (0/5 confirmed)' & auto-polls every 5s"]
    J --> K["Phone SIM transmits SMS to each household"]

    K --> L1["Webhook: sms:delivered (4 valid PH numbers -> still Sending 4/5)"]
    K --> L2["Webhook: sms:failed (1 invalid number -> RESULT_RIL_MODEM_ERR)"]
    K -.->|Backup if webhook missed| L3["Fallback Sync: GET /message/{id} on Alert View or Table Poll"]

    L1 --> M1["Update ONLY matched household log -> 'delivered' (status_id = 6)"]
    L2 --> M2["Update ONLY matched household log -> 'failed' (status_id = 2) + Bell Alert"]
    L3 --> M2

    M1 --> N["Recalculate sms_delivery: sent=4, pending=0, failed=1"]
    M2 --> N
    N --> O["Table auto-flips to Amber 'Partially Delivered (4/5 sent · 1 failed)' & Bell lights up"]

    O --> P["Admin clicks '...' -> Retry Failed SMS (or clicks Bell -> Retry SMS Delivery)"]
    P --> Q["POST /api/notifications/{id}/retry"]
    Q --> R["retryFailedSms(): skips 4 delivered households, sends ONLY to 1 failed household"]
    R --> S["Increment retry_count (0 -> 1), replace stale failed log, status = 'pending'"]
    S -->|Webhook confirms delivered| T["sent=5, pending=0, failed=0 -> moves to Delivered Alerts tab"]
    S -->|Fails again| U["Stays in Failed Alerts with retry_count = 1 & updated friendly error"]
```

---

## 3. Database Schema & Storage

### 3.1 Migration (`retry_count`)
**File:** `EvaTrack/database/migrations/2026_12_16_111500_add_retry_count_to_notifications_table.php`

```php
public function up(): void
{
    if (!Schema::connection('mysql_v2')->hasColumn('notifications', 'retry_count')) {
        Schema::connection('mysql_v2')->table('notifications', function (Blueprint $table) {
            $table->unsignedInteger('retry_count')->default(0)->after('status');
        });
    }
}
```

### 3.2 Tables & Fields in `shared_db`

| Table | Columns Used | Description |
| :--- | :--- | :--- |
| `notifications` | `status`, `retry_count`, `feed_payload_json`, `last_sent_at` | `status` transitions `pending` → `sent` / `failed`. `retry_count` starts at `0` and increments `+1` on each manual retry. `feed_payload_json['sms_delivery']` holds `manual_retries`, `sent_count`, `pending_count`, `failed_count`, `last_error`, `failed_at`, `retried_at`, `last_webhook_event`, `webhook_updated_at`, and `synced_at`. |
| `notification_logs` | `notification_id`, `household_id`, `channel_id`, `status_id`, `external_message_id`, `sent_at` | Tracks delivery status **per household**. Stores the phone gateway's `external_message_id` so webhooks and fallback sync match the exact household inside a multi-recipient batch. |
| `notification_statuses` | `status_id`, `status_key`, `status_label` | Lookup values: `1 = sent`, `2 = failed`, `3 = pending`, `4 = scheduled`, `5 = cancelled`, **`6 = delivered`**. |
| `user_notifications` | `user_id`, `type`, `title`, `message`, `data`, `read_at` | Stores deduplicated `type = 'sms_delivery_failed'` bell notifications for the sender (`sent_by`) with `data = { notif_id, failed_count, total_count, retry_count, error }`. |

---

## 4. Backend Code Documentation (`C:\CAPSTONE\EvaTrack`)

### 4.1 Gateway Binding & TextBee Removal

**`app/Infrastructure/Providers/RepositoryServiceProvider.php`**
```php
$this->app->bind(SmsGatewayInterface::class, SmsGateService::class);
$this->app->bind(PushGatewayInterface::class, OneSignalService::class);
```

**`app/Domains/Authentication/Actions/AssignCenterAction.php`**
```php
public function __construct(
    private readonly UserRepositoryInterface $userRepository,
    private readonly SmsGatewayInterface $smsGateway
) {}
// Calls $this->smsGateway->send($recipientPhone, $smsMessage) for center assignment/unassignment SMS.
```

**`config/services.php`**
```php
'sms' => [
    'driver' => env('SMS_DRIVER', 'smsgate'),
],
'sms_gateway' => [
    'base_url'       => env('SMS_GATEWAY_BASE_URL', 'https://api.sms-gate.app/3rdparty/v1'),
    'message_path'   => env('SMS_GATEWAY_MESSAGE_PATH', '/messages'),
    'username'       => env('SMS_GATEWAY_USERNAME'),
    'password'       => env('SMS_GATEWAY_PASSWORD'),
    'sim_number'     => env('SMS_GATEWAY_SIM_NUMBER'),
    'timeout'        => (int) env('SMS_GATEWAY_TIMEOUT', 20),
    'webhook_secret' => env('SMS_GATEWAY_WEBHOOK_SECRET'),
],
```

---

### 4.2 `SmsGateService.php` — Friendly Errors, Sending & Status Query

**File:** `app/Domains/Notifications/Services/SmsGateService.php`

#### A. Human-Readable Error Translation (`formatFriendlyError`)
Converts low-level cURL, HTTP, and Android SMS Manager/RIL errors into readable messages (while logging raw technical errors to `storage/logs/laravel.log`):

```php
public static function formatFriendlyError(?string $rawError, ?int $statusCode = null): string
{
    $raw   = trim((string) $rawError);
    $lower = strtolower($raw);

    if ($statusCode === 401 || str_contains($lower, 'http 401') || str_contains($lower, 'unauthorized')) {
        return 'SMS gateway authentication failed. Please check gateway credentials.';
    }
    if ($statusCode === 403 || str_contains($lower, 'http 403') || str_contains($lower, 'forbidden')) {
        return 'SMS gateway denied access. Please check gateway permissions.';
    }
    if ($statusCode === 404 || str_contains($lower, 'http 404')) {
        return 'SMS gateway endpoint not found. Please verify gateway URL settings.';
    }
    if ($statusCode === 429 || str_contains($lower, 'http 429') || str_contains($lower, 'too many requests')) {
        return 'SMS gateway rate limit reached. Please wait a moment and try again.';
    }
    if (($statusCode !== null && $statusCode >= 500) || preg_match('/\bhttp 5\d\d\b/', $lower)) {
        return 'SMS gateway service is temporarily unavailable. Please retry shortly.';
    }
    if (str_contains($lower, 'curl error 6') || str_contains($lower, 'could not resolve host')) {
        return 'Unable to reach SMS gateway. Please check internet connection.';
    }
    if (str_contains($lower, 'curl error 7') || str_contains($lower, 'failed to connect') || str_contains($lower, 'connection refused')) {
        return 'SMS gateway is unreachable. Make sure the SMS Gateway server is online.';
    }
    if (str_contains($lower, 'curl error 28') || str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
        return 'SMS gateway timed out. The server took too long to respond.';
    }
    if (str_contains($lower, 'radio off') || str_contains($lower, 'radio_off')) {
        return 'SMS gateway phone cellular radio is off (check Airplane Mode or SIM state).';
    }
    if (str_contains($lower, 'no service') || str_contains($lower, 'no_service')) {
        return 'No cellular network signal on the SMS gateway phone.';
    }
    if (str_contains($lower, 'generic failure') || str_contains($lower, 'generic_failure')) {
        return 'Carrier/SIM failed to send SMS (check SIM load/promo or recipient number).';
    }
    if (str_contains($lower, 'result_ril_modem_err') || str_contains($lower, 'ril_modem') || str_contains($lower, 'modem_err')) {
        return 'Carrier/SIM rejected the SMS (invalid recipient number or unsupported network).';
    }
    // Strip libcurl docs links & URL noise from any other technical message
    $cleaned = preg_replace('/\s*\(see https?:\/\/[^)]+\)/i', '', $raw);
    $cleaned = preg_replace('/\s+for https?:\/\/\S+/i', '', (string) $cleaned);
    return trim((string) $cleaned) ?: 'SMS delivery failed. Please try again.';
}
```

#### B. Direct Gateway Status Fallback (`getMessageStatus`)
Calls `GET {base_url}{message_path}/{messageId}` with short timeouts (`connectTimeout(2)`, `timeout(3)`) so EvaTrack can pull per-recipient `Delivered` / `Sent` / `Failed` states directly from the phone whenever a webhook was missed:

```php
public function getMessageStatus(string $messageId): array
{
    $endpoint = $this->baseUrl . $this->messagePath . '/' . urlencode(trim($messageId));

    $response = Http::withBasicAuth($this->username, $this->password)
        ->acceptJson()
        ->connectTimeout(2)
        ->timeout(3)
        ->get($endpoint);
    // Returns ['success' => true, 'recipients' => [['phoneNumber' => ..., 'state' => ..., 'error' => ...]], 'state' => ...]
}
```

---

### 4.3 `Notification.php` — Model Attributes & Friendly Formatting

**File:** `app/Domains/Notifications/Models/Notification.php`

```php
protected $fillable = [
    // ...
    'status',
    'retry_count',
    'target_filter',
    'feed_payload_json',
];

protected $casts = [
    // ...
    'retry_count' => 'integer',
    'feed_payload_json' => 'array',
];

protected $appends = [
    'recurrence_type',
    'recurrence_interval_minutes',
    'recurrence_interval_value',
    'recurrence_interval_unit',
    'sms_delivery',
];

public function getSmsDeliveryAttribute()
{
    $feed = $this->feed_payload_json;
    if (is_string($feed)) {
        $feed = json_decode($feed, true);
    }
    $delivery = is_array($feed['sms_delivery'] ?? null) ? $feed['sms_delivery'] : null;
    if ($delivery && !empty($delivery['last_error'])) {
        $delivery['last_error'] = SmsGateService::formatFriendlyError((string) $delivery['last_error']);
    }
    return $delivery;
}
```

---

### 4.4 `NotificationService.php` — Pending-First Dispatch, Targeted Retry, Fallback Sync & Bell Alerts

**File:** `app/Domains/Notifications/Services/NotificationService.php`

#### A. Pending-First Dispatch (`dispatchSms` & `sendToChannels`)
- Push notifications dispatch **first** so an offline SMS gateway never blocks mobile push.
- `dispatchSms()` chunks households into batches of **20**. When the gateway responds with `success: true` and a `message_id`, logs are inserted with `status_id = pending (3)` instead of prematurely marking them `sent`:

```php
$isQueued = !empty($result['success']) && $extId !== null && trim((string) $extId) !== '';
$statusId = $isQueued ? $pendingId : (!empty($result['success']) ? $sentId : $failedId);
$sentAt   = (!$isQueued && !empty($result['success'])) ? $now : null;
```

- `sendToChannels()` sets `notifications.status`:
  - `'pending'` if any SMS batch was queued on the phone (`pending_count > 0`)
  - `'failed'` if the gateway failed immediately (`failed > 0 && sent === 0 && pending === 0`) — and immediately creates a bell alert via `self::notifySenderOfSmsFailure(...)`
  - `'sent'` otherwise (e.g., Push-only broadcast)

#### B. Targeted Manual Retry (`retryFailedSms`)
1. Queries `notification_logs` for households already marked `sent` or `delivered` and **excludes** them (no duplicate SMS spam).
2. Finds only households with `failed` SMS logs (falling back to recipients if no logs exist).
3. Deletes stale `failed` SMS rows for those households before re-sending so a 5-household alert never inflates to `10` or `15` failed logs.
4. Dispatches only those failed households, increments `retry_count = ($notification->retry_count ?? 0) + 1`, saves `status = 'pending'` (if queued) or `'failed'` (if gateway rejected immediately), and triggers a bell alert if it failed immediately.

#### C. Fallback Status Sync (`syncSmsDeliveryStatus`)
Queries SMS `notification_logs` still in `pending (3)` or `sent (1)` state, fetches `SmsGateService::getMessageStatus($extId)`, matches phone numbers using `PhoneNumber::variants()`, updates individual logs to `sent (1)`, `delivered (6)`, or `failed (2)`, recalculates `sent_count` / `pending_count` / `failed_count`, updates `notifications.status`, and triggers `notifySenderOfSmsFailure()` if any household newly failed.

#### D. Deduplicated Bell Alert (`notifySenderOfSmsFailure`)
Creates or updates one unread `UserNotification` (`type = 'sms_delivery_failed'`) per `(user_id, notif_id, retry_count)` so multiple failing recipients don't flood the admin's bell inbox:

```php
UserNotification::create([
    'user_id' => $notification->sent_by,
    'type'    => 'sms_delivery_failed',
    'title'   => $failedCount >= $totalCount ? 'SMS Broadcast Failed' : 'SMS Broadcast Partially Failed',
    'message' => "\"{$preview}\" — {$failedCount} of {$totalCount} household SMS failed. {$friendlyErr}",
    'data'    => [
        'notif_id'     => $notification->notif_id,
        'failed_count' => $failedCount,
        'total_count'  => $totalCount,
        'retry_count'  => $retryCycle,
        'error'        => $friendlyErr,
    ],
]);
```

---

### 4.5 `SmsGatewayWebhookController.php` — Real-Time Per-Household Callbacks

**File:** `app/Domains/Notifications/Controllers/SmsGatewayWebhookController.php`
**Route:** `POST /api/webhooks/sms-gateway` (public route in `routes/api.php`)

1. **Optional HMAC-SHA256 Check:** If `SMS_GATEWAY_WEBHOOK_SECRET` is set in `.env`, verifies `X-Signature === hash_hmac('sha256', $rawBody . $timestamp, $secret)`.
2. **Event Handling:** Accepts `sms:sent`, `sms:delivered`, and `sms:failed`.
3. **Exact Household Matching (`findMatchingLog`):**
   - Resolves `payload.recipient` (or `payload.phoneNumber`) via `PhoneNumber::variants()` (`+639553710861` ↔ `09553710861`, `+99363488084` ↔ `99363488084`).
   - Matches `external_message_id = payload.messageId` **AND** `household_id` so only that 1 recipient's log row is updated.
   - Falls back to single-recipient `messageId` match or latest SMS log for that household.
4. **Live Summary Recalculation (`recalculateNotificationSummary`):**
   - Counts `sent` (`sent` + `delivered`), `pending`, and `failed` across the latest log per household.
   - Keeps `notifications.status = 'pending'` while `pendingCount > 0`.
   - Transitions to `'failed'` if all failed (`failed > 0 && sent === 0`), or `'sent'` once all finish with at least 1 sent (where `failed_count > 0` renders as amber **Partially Delivered**).
   - Calls `NotificationService::notifySenderOfSmsFailure()` whenever `sms:failed` arrives.

---

### 4.6 `NotificationController.php` & `routes/api.php`

**File:** `app/Domains/Notifications/Controllers/NotificationController.php`

| Route | Method | What It Does |
| :--- | :--- | :--- |
| `POST /api/notifications` | `send()` | Dispatches alert; returns `status` (`pending` / `sent` / `failed` / `scheduled`), `retry_count`, `sms_delivery`, and accurate message. |
| `GET /api/notifications` | `index()` | Runs `syncRecentInFlightSms()`, loads `failed_logs_count`, `pending_logs_count`, `sent_logs_count`, filters `?status=delivered` (`status='sent'` with 0 `failed` and 0 `pending` SMS logs) or `?status=failed`, and appends `all_total`, `delivered_total`, `failed_total`. |
| `GET /api/notifications/failed` | `failed()` | Runs `syncRecentInFlightSms()` and lists all alerts with `status='failed'` OR any failed SMS log, plus all 3 tab counts. Registered **before** `/{notification}` in `routes/api.php`. |
| `GET /api/notifications/{notification}` | `show()` | Calls `syncSmsDeliveryStatus()` for SMS/both alerts before returning alert details + eager-loaded `logs`. |
| `POST /api/notifications/{notification}/retry` | `retry()` | Calls `retryFailedSms()` inside a `try/catch`, returning numbered status feedback (`"Retry #1 queued on SMS gateway..."` / `"Retry #1 failed: ..."`), updated `retry_count`, and `sms_delivery`. |

---

### 4.7 `RegisterSmsGateWebhooks.php` — Webhook CLI Command

**File:** `app/Console/Commands/RegisterSmsGateWebhooks.php`

Registers `evatrack-sms-sent` (`sms:sent`), `evatrack-sms-delivered` (`sms:delivered`), and `evatrack-sms-failed` (`sms:failed`) on Android SMS Gateway's `POST /webhooks` endpoint:

```powershell
php artisan smsgate:register-webhooks https://<your-https-host>/api/webhooks/sms-gateway
php artisan smsgate:register-webhooks --list
php artisan smsgate:register-webhooks --clear
```

---

## 5. Frontend Code Documentation (`C:\CAPSTONE\EvaTrackFrontEnd`)

### 5.1 API Layer (`sendAlert.ts` & `getAlerts.ts`)

**`src/api/alerts/sendAlert.ts`**
```ts
export interface SmsDeliveryMeta {
    attempts?: number;
    retries?: number;
    max_retries?: number;
    manual_retries?: number;
    sent_count?: number;
    pending_count?: number;
    failed_count?: number;
    last_error?: string | null;
    failed_at?: string | null;
    retried_at?: string | null;
}

export const sendAlert = async (data: SendAlertPayload): Promise<SendAlertResponse> => {
    const res = await API.post<SendAlertResponse>('/api/notifications', data, { timeout: 45000 });
    return res.data;
};
```

**`src/api/alerts/getAlerts.ts`**
```ts
export type AlertsListResponse = PaginatedResponse<NotificationItem> & {
    all_total?: number;
    delivered_total?: number;
    failed_total?: number;
};

export const getAlerts = async (page = 1, eventId?: string | number, status?: string) => { /* GET /api/notifications */ };
export const getFailedAlerts = async (page = 1, eventId?: string | number) => { /* GET /api/notifications/failed */ };
export const retryFailedAlert = async (notifId: string | number) => { /* POST /api/notifications/{id}/retry, timeout: 45000 */ };
```

---

### 5.2 Alerts Workspace (`EvacuationAlerts.jsx` & `WorkspaceTabs.jsx` & `CreateAlertForm.jsx`)

**`src/pages/EvacuationAlerts.jsx`**

1. **3 Workspace Tabs (`WorkspaceTabs`):**
   - **All Dispatches** (`allTotal`)
   - **Delivered Alerts** (`deliveredTotal`, emerald badge when `> 0`)
   - **Failed Alerts** (`failedTotal`, rose badge when `> 0`)

2. **Silent 5-Second Auto-Polling While Pending:**
   ```jsx
   const hasPendingAlerts = alerts.some(
       (a) => a.status === 'pending' || (a.pending_logs_count || 0) > 0 || (a.sms_delivery?.pending_count || 0) > 0
   );

   useEffect(() => {
       if (!hasPendingAlerts) return undefined;
       const timer = setInterval(() => {
           fetchAlerts(pagination.current_page || 1, false, activeTab, true); // silent=true (no skeleton flash)
       }, 5000);
       return () => clearInterval(timer);
   }, [hasPendingAlerts, pagination.current_page, activeTab, selectedEvent]);
   ```

3. **4-State Delivery Status Cell:**
   - **`Sending...`** (`status === 'pending'`): Spinning blue `RefreshCw` + live progress (`4/5 confirmed · 1 failed`)
   - **`Delivered`** (`status === 'sent'` and `failed === 0`): Green `CheckCircle2`
   - **`Partially Delivered`** (`status === 'sent'` and `failed > 0`): Amber `AlertTriangle` + `4/5 sent · 1 failed` + readable error tooltip
   - **`Failed`** (`status === 'failed'`): Red `XCircle` + `Failed (5 failed)` + truncated human-friendly error

4. **Dedicated `Retries` Column & Clean `...` Actions Menu:**
   - Displays `alert.retry_count ?? 0` (neutral slate at `0`, highlighted amber when `> 0`).
   - **`Retry Failed SMS`** is placed cleanly inside the `...` `RowMenu` (no duplicate inline button).

5. **Deep-Linking from Bell Notifications & Accurate Post-Send Feedback:**
   - Reads `?tab=failed&notif=<id>` via `useSearchParams()` to open the **Failed Alerts** tab and the exact alert drawer automatically.
   - `CreateAlertForm.jsx` passes `results` to `onSent(results)`: shows `'Alert Queued (Sending)'` for `pending`, `'SMS Delivery Failed'` + switches to **Failed Alerts** for `failed`, or `'Alert Sent'` for immediate `sent`.

---

### 5.3 Alert Details Drawer (`AlertDetailModal.jsx`)

**File:** `src/components/alerts/AlertDetailModal.jsx`

- **5-Second Auto-Polling:** React Query `refetchInterval` refreshes every `5000ms` while `alert.status === 'pending'` or any SMS log is `pending` / `sent`, stopping automatically once finalized.
- **Accurate Log Counters (`logStats`):** Separates `sent` (`sent` + `delivered`), `pending`, and `failed` so `pending` rows are never counted as failures.
- **3-State Header Badge:** Displays green `Delivered`, amber `Partially Delivered`, blue `Sending...`, or red `Failed`.
- **SMS Delivery Failed Callout:** Shows `Retries: N`, failed recipient count, friendly error message, and a one-click **`Retry SMS Delivery`** button.
- **Per-Household Log Rows:** Renders green `SENT` / `DELIVERED`, spinning blue `SENDING`, or red `FAILED` pills per household (`HH-2026-0001` ... `HH-2026-0005`).

---

### 5.4 Bell Notification Integration (`NotificationBell.jsx`)

**File:** `src/components/notifications/NotificationBell.jsx`

```jsx
// Click routing inside handleNotificationClick():
if (notif.type === 'sms_delivery_failed' || notif.data?.notif_id) {
    const notifParam = notif.data?.notif_id ? `&notif=${encodeURIComponent(notif.data.notif_id)}` : '';
    navigate(`/evacuation-alerts?tab=failed${notifParam}`);
}

// Icon mapping inside getIconForType():
case 'sms_delivery_failed':
case 'center_issue_created':
    return (
        <div className="w-8 h-8 rounded-full bg-rose-100 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center flex-shrink-0">
            <AlertTriangle size={16} />
        </div>
    );
```

---

## 6. Live Phone Setup & Verification (Local Server + Tailscale)

### 6.1 `.env` Configuration (Static Tailscale Phone IP)
```env
SMS_DRIVER=smsgate
SMS_GATEWAY_BASE_URL=http://<phone-tailscale-ip>:3000
SMS_GATEWAY_MESSAGE_PATH=/message
SMS_GATEWAY_USERNAME=sms
SMS_GATEWAY_PASSWORD=<local_server_password>
SMS_GATEWAY_SIM_NUMBER=2
```

### 6.2 Start Server, Expose HTTPS & Register Webhooks
```powershell
# 1. Clear config & start Laravel on all interfaces
cd C:\CAPSTONE\EvaTrack
php artisan config:clear
php artisan serve --host=0.0.0.0 --port=9000

# 2. Expose HTTPS endpoint over Tailscale (Android SMS Gateway requires https://)
tailscale serve --bg --https=8443 http://127.0.0.1:9000
tailscale serve status

# 3. Register the 3 webhooks on the phone
php artisan smsgate:register-webhooks https://<your-pc>.<your-tailnet>.ts.net:8443/api/webhooks/sms-gateway
php artisan smsgate:register-webhooks --list
```

*(On Vivo / Android phones, set **Settings → Apps → SMS Gateway → Battery → Unrestricted** so the OS does not sleep Local Server in the background.)*

### 6.3 Verified Test Matrix
- **Total Failure (Phone Local Server OFF):** Broadcast fails immediately → `status = 'failed'`, `retry_count = 0`, friendly error `"SMS gateway is unreachable..."`, bell alert created, alert enters **Failed Alerts**. Turning Local Server ON and clicking **`...` → Retry Failed SMS** increments `retry_count` to `1`, queues as `Sending...`, and flips to `Delivered` once confirmed.
- **Partial Failure (4 Valid PH Numbers + 1 Invalid Number e.g. `99363488084`):**
  1. Initial broadcast starts as **`Sending... (0/5 confirmed)`** (zero false `Delivered`).
  2. Valid 4 numbers confirm `DELIVERED` → row stays **`Sending... (4/5 confirmed)`**.
  3. Invalid 5th number fails (`RESULT_RIL_MODEM_ERR`) → row auto-flips to amber **`Partially Delivered (4/5 sent · 1 failed)`** (`Carrier/SIM rejected the SMS...`), enters **Failed Alerts**, and lights up the top-right **Notification Bell**.
  4. Fixing the 5th number and clicking **Retry Failed SMS** resends **only** to that 1 household, increments `Retries` from `0 → 1`, and once confirmed moves the alert cleanly into **Delivered Alerts**.
- **Production Frontend Build:** `npm run build` (`vite build`) passed cleanly with zero errors.
