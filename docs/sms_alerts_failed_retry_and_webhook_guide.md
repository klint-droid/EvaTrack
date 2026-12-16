# EvaTrack SMS Alerts, Manual Retry & Webhook — Full Code Walkthrough (With Sample Values)

This guide walks through **both phases** of the upgraded SMS Emergency Broadcast system in **EvaTrack** (Backend) and **EvaTrackFrontEnd** (Frontend) with **exact code blocks and concrete sample values** traced from the UI click down to MySQL (`shared_db`) and back.

- **Part 1 (Implemented First — Before Webhooks):** TextBee removal, Android SMS Gateway integration, human-readable error handling, failed status marking, persistent manual `retry_count` (`0` → `1` → `2`...), targeted retry, and the **All Dispatches | Delivered Alerts | Failed Alerts** workspace UI.
- **Part 2 (Added Next — Webhooks & Live Tracking):** Pending-first SMS queuing (zero false `"Delivered"`), real-time Android SMS Gateway webhooks (`sms:sent`, `sms:delivered`, `sms:failed`), per-household partial failure (`4 delivered, 1 failed`), fallback `GET /message/{id}` status sync, silent 5-second auto-polling, and in-app bell failure alerts.

---

# PART 1: Core Feature (Before Webhooks) — Failed SMS Handling, Manual Retry & Alerts Lists

## 1.1 Overview of Files Changed in Part 1

| Layer | File | What Changed |
| :--- | :--- | :--- |
| **Migration** | `EvaTrack/database/migrations/2026_12_16_111500_add_retry_count_to_notifications_table.php` | Added `retry_count UNSIGNED INT DEFAULT 0` to `notifications`. |
| **Provider / Config** | `EvaTrack/app/Infrastructure/Providers/RepositoryServiceProvider.php`, `config/services.php`, `AssignCenterAction.php`, `BroadcastMetricsCalculator.php` | Deleted legacy **TextBee** (`TextBeeService.php`, `TestTextBee.php`) and bound `SmsGatewayInterface` exclusively to `SmsGateService`. |
| **Backend Gateway** | `EvaTrack/app/Domains/Notifications/Services/SmsGateService.php` | Added `formatFriendlyError()` and tight HTTP timeouts (`connectTimeout(3)`, `timeout(4–8s)`). |
| **Backend Model** | `EvaTrack/app/Domains/Notifications/Models/Notification.php` | Added `retry_count` fillable/cast and `sms_delivery` JSON accessor. |
| **Backend Service** | `EvaTrack/app/Domains/Notifications/Services/NotificationService.php` | Batching (20/request), circuit breaker, failure marking (`status = 'failed'`), and `retryFailedSms()` (increments `retry_count` + cleans stale failed logs). |
| **Backend API** | `EvaTrack/app/Domains/Notifications/Controllers/NotificationController.php`, `routes/api.php` | Added `GET /api/notifications/failed`, `POST /api/notifications/{notification}/retry`, `?status=delivered\|failed` filters, and `tabCounts()`. |
| **Frontend API** | `EvaTrackFrontEnd/src/api/alerts/sendAlert.ts`, `getAlerts.ts` | Added `SmsDeliveryMeta`, `retry_count`, `getFailedAlerts()`, `retryFailedAlert()`, `45000ms` timeout. |
| **Frontend UI** | `CreateAlertForm.jsx`, `WorkspaceTabs.jsx`, `EvacuationAlerts.jsx`, `AlertDetailModal.jsx` | Added **All Dispatches | Delivered Alerts | Failed Alerts** tabs, `Retries` column (`0`, `1`, `2`...), friendly error messages, and `Retry Failed SMS` in the `...` row menu + details panel. |

---

## 1.2 Walkthrough 1A: Sending an SMS When the Gateway Is Unreachable (Failure Flow)

Suppose an Evacuation Admin (`user_id = "USR-2026-0001"`) sends an SMS broadcast **`"Evacuate Now!"`** to **5 non-evacuated households**, while the phone's SMS Gateway Local Server is **turned OFF**.

### Step 1 — Frontend Form Submits Payload (`CreateAlertForm.jsx` → `sendAlert.ts`)

**File:** `EvaTrackFrontEnd/src/components/alerts/CreateAlertForm.jsx`
```jsx
const payload = {
    message: finalMessage,          // "Evacuate Now!"
    channel: channelVal,            // "sms"
    target_filter: targetFilter,    // "not_evacuated"
    evacuation_center_id: centerId, // undefined
};
return sendAlert(payload);

// After Promise.all resolves, pass full API results back to EvacuationAlerts.jsx:
const results = await Promise.all(promises);
clearDraft();
onSent(results);
onClose();
```

**File:** `EvaTrackFrontEnd/src/api/alerts/sendAlert.ts`
```ts
export const sendAlert = async (data: SendAlertPayload): Promise<SendAlertResponse> => {
    const res = await API.post<SendAlertResponse>('/api/notifications', data, {
        timeout: 45000,
    });
    return res.data;
};
```

**Sample HTTP Request:**
```json
POST /api/notifications
{
  "message": "Evacuate Now!",
  "channel": "sms",
  "target_filter": "not_evacuated"
}
```

---

### Step 2 — Backend Resolves Recipients & Calls SMS Gateway (`NotificationController.php` → `NotificationService.php`)

**File:** `EvaTrack/app/Domains/Notifications/Controllers/NotificationController.php`
```php
public function send(SendNotificationRequest $request): JsonResponse
{
    $user = Auth::user(); // user_id = "USR-2026-0001"

    $payload = array_merge($request->validated(), [
        'sent_by' => $user->user_id,
    ]);

    $notification = $this->service->dispatch($payload);
    // ...
}
```

Inside **`NotificationService::dispatch()`**:
1. Inserts a row into `shared_db.notifications` (e.g., `notif_id = 47`, `status = 'pending'`, `retry_count = 0`).
2. Calls `resolveRecipients('not_evacuated', null, null)` → returns:
   ```php
   $householdIds = ['HH-2026-0001', 'HH-2026-0002', 'HH-2026-0003', 'HH-2026-0004', 'HH-2026-0005'];
   ```
3. Inserts 5 rows into `notification_recipients` and calls `sendToChannels($notification, $householdIds, ['sms'])`.

Inside **`NotificationService::dispatchSms()`**:
- Fetches households with non-empty `contact_number`:
  ```php
  // Sample rows from shared_db.households:
  // HH-2026-0001 => "09553710861"
  // HH-2026-0002 => "09171234502"
  // HH-2026-0003 => "09171234503"
  // HH-2026-0004 => "09171234504"
  // HH-2026-0005 => "99363488084"
  ```
- Chunks into batches of **20** (`batch_size = 20` → 1 batch of 5 phones) and calls `$this->sms->send($phones, $details['message'])`.

---

### Step 3 — `SmsGateService::send()` Catches Gateway Error & Translates It

**File:** `EvaTrack/app/Domains/Notifications/Services/SmsGateService.php`
```php
// 1. Normalize phone numbers to E.164:
// ["+639553710861", "+639171234502", "+639171234503", "+639171234504", "+99363488084"]
$payload = [
    'textMessage'  => ['text' => $message],
    'phoneNumbers' => $normalized,
    'simNumber'    => 2,
];

$response = Http::withBasicAuth($this->username, $this->password)
    ->acceptJson()
    ->asJson()
    ->connectTimeout(3)
    ->timeout($this->timeout) // clamped 4–8s
    ->post($endpoint, $payload); // http://100.90.122.73:3000/message
```

Because the phone's Local Server is OFF, cURL throws:
> `cURL error 7: Failed to connect to 100.90.122.73 port 3000 after 2532 ms: Could not connect to server (see https://curl.se/libcurl/c/libcurl-errors.html) for http://100.90.122.73:3000/message`

`SmsGateService::formatFriendlyError()` translates that raw exception into a clean message:
```php
if (str_contains($lower, 'curl error 7') || str_contains($lower, 'failed to connect') || str_contains($lower, 'connection refused')) {
    return 'SMS gateway is unreachable. Make sure the SMS Gateway server is online.';
}
```

**Sample Return Value of `SmsGateService::send()`:**
```php
[
    'success'    => false,
    'message_id' => null,
    'error'      => 'SMS gateway is unreachable. Make sure the SMS Gateway server is online.',
]
```

*(Other error translations handled by `formatFriendlyError()`: `cURL error 6` → `"Unable to reach SMS gateway. Please check internet connection."`, `cURL error 28` → `"SMS gateway timed out. The server took too long to respond."`, `HTTP 401` → `"SMS gateway authentication failed. Please check gateway credentials."`, `HTTP 429` → rate limit, `HTTP 5xx` → service unavailable.)*

---

### Step 4 — Logging Failed Rows & Marking `notifications.status = 'failed'`

Back in **`NotificationService::dispatchSms()`**:
- Sets `$gatewayDown = true` (circuit breaker so if there were 100 households / 5 batches, batches 2–5 fail immediately instead of timing out 4 more times).
- Bulk-inserts **5 rows** into `notification_logs`:

| `notification_id` | `household_id` | `channel_id` | `status_id` | `sent_at` | `external_message_id` |
| :---: | :--- | :---: | :---: | :---: | :---: |
| `47` | `HH-2026-0001` | `1` (`sms`) | `2` (`failed`) | `NULL` | `NULL` |
| `47` | `HH-2026-0002` | `1` (`sms`) | `2` (`failed`) | `NULL` | `NULL` |
| `47` | `HH-2026-0003` | `1` (`sms`) | `2` (`failed`) | `NULL` | `NULL` |
| `47` | `HH-2026-0004` | `1` (`sms`) | `2` (`failed`) | `NULL` | `NULL` |
| `47` | `HH-2026-0005` | `1` (`sms`) | `2` (`failed`) | `NULL` | `NULL` |

Back in **`NotificationService::sendToChannels()`**:
- Computes `$smsFailedCompletely = true` → `$finalStatus = 'failed'`.
- Updates `shared_db.notifications` (`notif_id = 47`):
  ```sql
  UPDATE notifications
  SET status = 'failed',
      retry_count = 0,
      last_sent_at = '2026-12-16 04:37:52',
      feed_payload_json = '{
        "sms_delivery": {
          "manual_retries": 0,
          "sent_count": 0,
          "pending_count": 0,
          "failed_count": 5,
          "last_error": "SMS gateway is unreachable. Make sure the SMS Gateway server is online.",
          "failed_at": "2026-12-16T04:37:52+00:00"
        }
      }'
  WHERE notif_id = 47;
  ```

**Sample HTTP `201` JSON Response from `POST /api/notifications`:**
```json
{
  "message": "SMS delivery failed: SMS gateway is unreachable. Make sure the SMS Gateway server is online.",
  "notif_id": 47,
  "status": "failed",
  "retry_count": 0,
  "recipient_count": 5,
  "sms_delivery": {
    "manual_retries": 0,
    "sent_count": 0,
    "pending_count": 0,
    "failed_count": 5,
    "last_error": "SMS gateway is unreachable. Make sure the SMS Gateway server is online.",
    "failed_at": "2026-12-16T04:37:52+00:00"
  }
}
```

---

### Step 5 — Frontend Switches Automatically to the **Failed Alerts** Tab

**File:** `EvaTrackFrontEnd/src/pages/EvacuationAlerts.jsx`
```jsx
onSent={(results = []) => {
    alertsCache = null;
    const failedResults = results.filter((r) => r?.status === 'failed');
    if (failedResults.length > 0) {
        showAlert(
            failedResults[0]?.message, // "SMS delivery failed: SMS gateway is unreachable..."
            'SMS Delivery Failed',
            'danger'
        );
        setActiveTab('failed');         // Automatically switches to Failed Alerts tab
        fetchAlerts(1, true, 'failed'); // Calls GET /api/notifications/failed
    }
}}
```

**Sample JSON Response from `GET /api/notifications/failed`:**
```json
{
  "current_page": 1,
  "total": 2,
  "all_total": 16,
  "delivered_total": 14,
  "failed_total": 2,
  "data": [
    {
      "notif_id": 47,
      "message": "Evacuate Now!",
      "channel": "sms",
      "status": "failed",
      "retry_count": 0,
      "recipients_count": 5,
      "failed_logs_count": 5,
      "pending_logs_count": 0,
      "sent_logs_count": 0,
      "sms_delivery": {
        "manual_retries": 0,
        "sent_count": 0,
        "pending_count": 0,
        "failed_count": 5,
        "last_error": "SMS gateway is unreachable. Make sure the SMS Gateway server is online.",
        "failed_at": "2026-12-16T04:37:52+00:00"
      }
    }
  ]
}
```

**What Renders on Screen (`EvacuationAlerts.jsx`):**
- **Tabs:** `All Dispatches [16]` | `Delivered Alerts [14]` *(emerald)* | **`Failed Alerts [2]`** *(rose)*
- **Delivery Status cell:** Red `✕ Failed (5 failed)` + `"SMS gateway is unreachable. Make sure the SMS Gateway server is online."`
- **`Retries` column:** Neutral badge **`0`**
- **Actions cell:** `...` ellipsis `RowMenu` containing **View Details**, **Retry Failed SMS**, and **Delete**.

---

## 1.3 Walkthrough 1B: Manual Retry (`retry_count`: `0` → `1` → `2`...)

Now the admin clicks **`...` → Retry Failed SMS** on Notification `#47` (or opens the alert drawer and clicks **Retry SMS Delivery**).

### Step 1 — Frontend Calls `POST /api/notifications/47/retry`

**File:** `EvaTrackFrontEnd/src/api/alerts/getAlerts.ts`
```ts
export const retryFailedAlert = async (notifId: string | number): Promise<RetryAlertResponse> => {
    const res = await API.post<RetryAlertResponse>(
        `/api/notifications/${notifId}/retry`,
        {},
        { timeout: 45000 }
    );
    return res.data;
};
```

### Step 2 — Backend Finds Only Failed Households, Clears Stale Failed Logs, & Increments `retry_count`

**File:** `EvaTrack/app/Domains/Notifications/Services/NotificationService.php`
```php
public function retryFailedSms(Notification $notification): array
{
    $smsChannelId = $this->channelId('sms'); // 1
    $failedId     = $this->statusId('failed'); // 2
    $sentIds      = NotificationStatus::whereIn('status_key', ['sent', 'delivered'])
        ->pluck('status_id')->all(); // [1, 6]

    // 1. Exclude households that ALREADY succeeded (never spam them again)
    $sentHouseholdIds = NotificationLog::where('notification_id', $notification->notif_id)
        ->where('channel_id', $smsChannelId)
        ->whereIn('status_id', $sentIds)
        ->pluck('household_id')->filter()->unique()->all();
    // Sample for #47 (all 5 failed): []

    // 2. Collect ONLY households that failed
    $failedHouseholdIds = NotificationLog::where('notification_id', $notification->notif_id)
        ->where('channel_id', $smsChannelId)
        ->where('status_id', $failedId)
        ->pluck('household_id')->filter()->unique()
        ->diff($sentHouseholdIds)->values()->all();
    // Sample for #47: ['HH-2026-0001', 'HH-2026-0002', 'HH-2026-0003', 'HH-2026-0004', 'HH-2026-0005']

    // 3. Delete stale 'failed' rows for these households so failed counts stay 5 (not 10, 15, ...)
    NotificationLog::where('notification_id', $notification->notif_id)
        ->where('channel_id', $smsChannelId)
        ->where('status_id', $failedId)
        ->whereIn('household_id', $failedHouseholdIds)
        ->delete();

    // 4. Re-dispatch SMS to ONLY $failedHouseholdIds
    $smsStats       = $this->dispatchSms($notification, $failedHouseholdIds);
    $nextRetryCount = ((int) ($notification->retry_count ?? 0)) + 1; // 0 + 1 = 1

    // 5. Persist updated retry_count, status, and sms_delivery
    $notification->update([
        'status'            => $finalStatus,    // 'failed' if still offline, 'pending' if queued on phone
        'retry_count'       => $nextRetryCount, // 1 (next click becomes 2, then 3...)
        'last_sent_at'      => now(),
        'feed_payload_json' => $feedPayload,
    ]);
}
```

**Sample Outcome A (Phone Still Offline):**
- `retry_count` increments **`0` → `1`**
- `notification_logs` still has exactly **5** `failed` rows (not 10!)
- JSON response:
  ```json
  {
    "message": "Retry #1 failed: SMS gateway is unreachable. Make sure the SMS Gateway server is online.",
    "notif_id": 47,
    "status": "failed",
    "retry_count": 1
  }
  ```
- UI shows red toast `"Retry #1 Failed"` and the **`Retries`** badge turns amber **`1`**.

**Sample Outcome B (Phone Back Online):**
- `retry_count` increments **`1` → `2`**
- Phone accepts the batch and delivers to all 5 households → `failed_count = 0` → Alert leaves **Failed Alerts** and moves into **Delivered Alerts**!

---

## 1.4 Walkthrough 1C: How the 3 Tabs Filter & Count (`NotificationController.php`)

**File:** `EvaTrack/app/Domains/Notifications/Controllers/NotificationController.php`
```php
protected function tabCounts(mixed $eventId = null): array
{
    $base = fn () => Notification::query()
        ->when($eventId, fn ($q) => $q->where('evacuation_event_id', $eventId));

    // Tab 1: All Dispatches -> 16
    $allTotal = $base()->count();

    // Tab 3: Failed Alerts -> status='failed' OR has >= 1 failed SMS log -> 2
    $failedTotal = $base()->where(function ($q) {
        $q->where('status', 'failed')
          ->orWhereHas('logs', fn ($lq) => $lq
              ->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
              ->whereHas('status', fn ($sq) => $sq->where('status_key', 'failed'))
          );
    })->count();

    // Tab 2: Delivered Alerts -> status='sent' AND 0 failed AND 0 pending SMS logs -> 14
    $deliveredTotal = $base()
        ->where('status', 'sent')
        ->whereDoesntHave('logs', fn ($lq) => $lq
            ->whereHas('channel', fn ($cq) => $cq->where('channel_key', 'sms'))
            ->whereHas('status', fn ($sq) => $sq->whereIn('status_key', ['failed', 'pending']))
        )
        ->count();

    return [
        'all_total'       => $allTotal,       // 16
        'delivered_total' => $deliveredTotal, // 14
        'failed_total'    => $failedTotal,    // 2
    ];
}
```

---

## 1.5 TextBee Removal Summary

| File | Before | After |
| :--- | :--- | :--- |
| `RepositoryServiceProvider.php` | Switched between `SmsGateService` and `TextBeeService` | `$this->app->bind(SmsGatewayInterface::class, SmsGateService::class);` |
| `AssignCenterAction.php` | Injected `TextBeeService` | Injects `SmsGatewayInterface` |
| `BroadcastMetricsCalculator.php` | Checked `services.sms.driver` for `'SMS (TextBee)'` | Always `'SMS (SMS Gateway)'` |
| `config/services.php` | Had `'textbee' => [...]` and default `'textbee'` | Removed `'textbee'`; default `'smsgate'` |
| Deleted files | `TextBeeService.php`, `TestTextBee.php` | Deleted |

---

# PART 2: Webhooks, Pending-First Status, Partial Failure (`4 Delivered, 1 Failed`) & Bell Alerts

## 2.1 Why Part 2 Was Needed

In Part 1, when your phone's Local Server accepted a batch of 5 numbers (`HTTP 202`), EvaTrack didn't know yet whether each individual SIM SMS succeeded or failed at the carrier level — so:
1. All 5 numbers were prematurely marked `sent` (`Delivered`), creating false confidence while the phone was still transmitting for 1–2 minutes.
2. If **4 valid numbers** (`09553710861`, `09171234502`, `09171234503`, `09171234504`) succeeded and **1 invalid number** (`99363488084`) failed at the carrier (`RESULT_RIL_MODEM_ERR`), EvaTrack had no way to know which 1 household failed.

Part 2 solves this with **5 connected pieces**:
1. **Pending-first queuing** (`status = 'pending'` until confirmed)
2. **Real-time webhook receiver** (`POST /api/webhooks/sms-gateway`)
3. **Fallback gateway sync** (`GET /message/{id}`)
4. **Silent 5-second auto-polling** on both the main table and Alert Details drawer
5. **In-app Bell Notification** (`user_notifications`) with one-click deep-link to the failed alert

---

## 2.2 Complete Walkthrough 2: Real 5-Household Partial Failure (`4 Delivered, 1 Failed`)

Using real sample data (`notif_id = 49`, message `"21"`, gateway `messageId = "wsOw1twJNxzx5gXhCAXZJ"`):
- `HH-2026-0001` (`09553710861`) → valid PH number
- `HH-2026-0002` (`09171234502`) → valid PH number
- `HH-2026-0003` (`09171234503`) → valid PH number
- `HH-2026-0004` (`09171234504`) → valid PH number
- `HH-2026-0005` (`99363488084`) → invalid/foreign number (SIM rejects after ~2 min)

---

### Step 1 — Phone Accepts Batch → EvaTrack Marks Alert as `pending` (`Sending...`), NOT `Delivered`

1. `SmsGateService::send()` posts to `http://100.90.122.73:3000/message` and receives:
   ```json
   {
     "id": "wsOw1twJNxzx5gXhCAXZJ",
     "state": "Pending"
   }
   ```
2. **`NotificationService::dispatchSms()`** sees `$isQueued = true` (has `message_id`) and inserts **5 rows** into `notification_logs` with **`status_id = 3 (pending)`** and **`external_message_id = 'wsOw1twJNxzx5gXhCAXZJ'`**.
3. **`NotificationService::sendToChannels()`** updates `notifications`:
   ```json
   {
     "notif_id": 49,
     "status": "pending",
     "retry_count": 0,
     "sms_delivery": {
       "manual_retries": 0,
       "sent_count": 0,
       "pending_count": 5,
       "failed_count": 0,
       "last_error": null
     }
   }
   ```
4. **Frontend (`EvacuationAlerts.jsx`):**
   - Shows toast `"Alert Queued (Sending)"` (NOT `"Alert Sent"`).
   - Row renders spinning blue **`Sending...`** + `0/5 confirmed`.
   - `hasPendingAlerts === true` automatically starts **silent 5-second background polling** (`silent = true` → no loading skeleton flicker!):
     ```jsx
     useEffect(() => {
         if (!hasPendingAlerts) return undefined;
         const timer = setInterval(() => {
             fetchAlerts(pagination.current_page || 1, false, activeTab, true);
         }, 5000);
         return () => clearInterval(timer);
     }, [hasPendingAlerts, pagination.current_page, activeTab, selectedEvent]);
     ```
   - `Delivered Alerts` tab **excludes** `#49` while it is `pending`.

---

### Step 2 — 4 Valid Numbers Deliver (`sms:delivered` Webhooks Arrive)

Your phone sends 4 HTTPS `POST` callbacks to `https://laptop-i5c516mh.tail1e9a11.ts.net:8443/api/webhooks/sms-gateway`:

**Sample Incoming Webhook Payload #1:**
```json
{
  "deviceId": "ffffffff81951cfb0000019cd7fed15d",
  "event": "sms:delivered",
  "payload": {
    "messageId": "wsOw1twJNxzx5gXhCAXZJ",
    "recipient": "+639553710861",
    "simNumber": 2,
    "deliveredAt": "2026-12-16T12:41:28+08:00"
  }
}
```

**Inside `SmsGatewayWebhookController::handle()`:**
1. Optional HMAC check (`X-Signature` vs `hash_hmac('sha256', $rawBody . $timestamp, $secret)` if `SMS_GATEWAY_WEBHOOK_SECRET` is set).
2. **`findMatchingLog()`** converts `+639553710861` via `PhoneNumber::variants()`:
   ```php
   PhoneNumber::variants('+639553710861');
   // Returns: ["+639553710861", "639553710861", "09553710861", "9553710861"]
   ```
   Matches `households.contact_number = '09553710861'` → `HH-2026-0001`!
3. Finds the exact row where `external_message_id = 'wsOw1twJNxzx5gXhCAXZJ'` AND `household_id = 'HH-2026-0001'` → updates **ONLY `LOG #387`** to `status_id = 6 (delivered)`.
4. After all 4 valid numbers deliver, **`recalculateNotificationSummary()`** computes:
   - `sent_count = 4`, **`pending_count = 1`** (`HH-2026-0005` still waiting!), `failed_count = 0`.
   - Because `pending_count > 0`, `notifications.status` **STAYS `'pending'`**!
   - On the next 5-second poll, the UI shows spinning blue **`Sending... (4/5 confirmed)`** — still zero false `"Delivered"`!

---

### Step 3 — 5th Number (`99363488084`) Fails on SIM (`sms:failed` Webhook Arrives)

Android's SIM modem rejects `+99363488084` and fires:

**Sample Incoming `sms:failed` Webhook Payload:**
```json
{
  "deviceId": "ffffffff81951cfb0000019cd7fed15d",
  "event": "sms:failed",
  "payload": {
    "messageId": "wsOw1twJNxzx5gXhCAXZJ",
    "recipient": "+99363488084",
    "simNumber": 2,
    "reason": "Send result: RESULT_RIL_MODEM_ERR (The vendor RIL received an unexpected or incorrect response)",
    "failedAt": "2026-12-16T12:43:45+08:00"
  }
}
```

**What `SmsGatewayWebhookController` Does Step-by-Step:**
1. `PhoneNumber::variants('+99363488084')` → `["+99363488084", "99363488084"]` → matches **`HH-2026-0005`** (`LOG #391`).
2. Updates **ONLY `LOG #391`** to `status_id = 2 (failed)`, `sent_at = NULL`.
3. `SmsGateService::formatFriendlyError("Send result: RESULT_RIL_MODEM_ERR ...")` returns:
   > **`"Carrier/SIM rejected the SMS (invalid recipient number or unsupported network)."`**
4. `recalculateNotificationSummary()` tallies the 5 household logs:
   - `sent_count = 4` (`HH-0001`–`0004` are `delivered`), `pending_count = 0`, `failed_count = 1` (`HH-0005` is `failed`).
   - Since `pending_count === 0` and `sent_count > 0`, sets `notifications.status = 'sent'` and saves:
     ```json
     "sms_delivery": {
       "manual_retries": 0,
       "sent_count": 4,
       "pending_count": 0,
       "failed_count": 1,
       "last_error": "Carrier/SIM rejected the SMS (invalid recipient number or unsupported network).",
       "failed_at": "2026-12-16T04:43:45+00:00",
       "last_webhook_event": "sms:failed",
       "webhook_updated_at": "2026-12-16T04:43:45+00:00"
     }
     ```
5. Calls **`NotificationService::notifySenderOfSmsFailure($notification, 1, 5, $friendlyError)`** → inserts **1** unread row into `user_notifications`:
   ```json
   {
     "user_id": "USR-2026-0001",
     "type": "sms_delivery_failed",
     "title": "SMS Broadcast Partially Failed",
     "message": "\"21\" — 1 of 5 household SMS failed. Carrier/SIM rejected the SMS (invalid recipient number or unsupported network).",
     "data": { "notif_id": 49, "failed_count": 1, "total_count": 5, "retry_count": 0 }
   }
   ```

**What Happens Automatically on the Frontend (Zero Manual Refresh):**
- Within 5 seconds, `EvacuationAlerts.jsx` auto-poll receives the updated row:
  - Row flips from spinning blue `Sending...` → amber **`⚠ Partially Delivered`** with **`4/5 sent · 1 failed`**!
  - `Failed Alerts` tab badge increments (`2 → 3`).
  - Auto-polling stops automatically because `hasPendingAlerts` is now `false`.
- `AlertDetailModal.jsx` shows:
  - Amber **`PARTIALLY DELIVERED`** header badge
  - Red **SMS Delivery Failed** card (`Retries: 0`, `"Failed to deliver SMS to 1 recipient."`, friendly error, **Retry SMS Delivery** button)
  - Delivery Logs: **4 green `DELIVERED`** (`HH-2026-0001`–`0004`) + **1 red `FAILED`** (`HH-2026-0005`) + amber 80% progress bar!
- `NotificationBell.jsx` lights up with a red unread badge — clicking the notification jumps straight to `/evacuation-alerts?tab=failed&notif=49`, opening **Failed Alerts** and Notification `#49`'s detail drawer!

---

### Step 4 — Fallback Status Sync (If a Webhook Is Ever Dropped)

If the phone temporarily sleeps or loses Tailscale while sending, EvaTrack still recovers the exact statuses automatically via **`SmsGateService::getMessageStatus()`** + **`NotificationService::syncSmsDeliveryStatus()`** (triggered on `GET /api/notifications/{id}`, `GET /api/notifications`, and `GET /api/notifications/failed` for the last 3 in-flight SMS alerts):

**Sample Real JSON Returned by `GET http://100.90.122.73:3000/message/MmkET3CZN9KuJOPaD1Wpk`:**
```json
{
  "id": "MmkET3CZN9KuJOPaD1Wpk",
  "state": "Sent",
  "recipients": [
    { "phoneNumber": "+639171234502", "state": "Delivered" },
    { "phoneNumber": "+639171234503", "state": "Delivered" },
    { "phoneNumber": "+639171234504", "state": "Delivered" },
    { "phoneNumber": "+639553710861", "state": "Delivered" },
    {
      "phoneNumber": "+99363488084",
      "state": "Failed",
      "error": "Send result: RESULT_RIL_MODEM_ERR (The vendor RIL received an unexpected or incorrect response)"
    }
  ]
}
```
`syncSmsDeliveryStatus()` maps each recipient back to its `NotificationLog` via `PhoneNumber::variants()`, updates `delivered`/`failed`, translates `RESULT_RIL_MODEM_ERR`, recalculates `sms_delivery`, and creates the bell alert if any household newly failed.

---

### Step 5 — Targeted Retry of ONLY the 1 Failed Household (`HH-2026-0005`)

1. Admin updates `HH-2026-0005`'s phone number to a valid PH number (e.g. `09171234505`) and clicks **Retry SMS Delivery** (or `...` → **Retry Failed SMS**).
2. `NotificationService::retryFailedSms()` computes:
   - `$sentHouseholdIds = ['HH-2026-0001', 'HH-2026-0002', 'HH-2026-0003', 'HH-2026-0004']` *(skipped!)*
   - `$failedHouseholdIds = ['HH-2026-0005']` *(ONLY this 1 household!)*
3. Deletes stale failed `LOG #391`, sends **1** SMS to `+639171234505`, inserts new `pending` log (`external_message_id = 'queue-retry-2'`), increments `retry_count` **`0` → `1`**, and sets `status = 'pending'` (`sent_count = 4, pending_count = 1, failed_count = 0`).
4. Phone sends `sms:delivered` webhook for `+639171234505` (`queue-retry-2`):
   - `LOG` updates to `delivered (6)`
   - `sent_count = 5, pending_count = 0, failed_count = 0`, `last_error = null`, `status = 'sent'`
   - Notification `#49` automatically flips to green **`✓ Delivered`**, disappears from **Failed Alerts**, and moves into **Delivered Alerts** with **`Retries: 1`**!

---

## 2.3 Webhook Registration & Live Phone Setup Commands

**File:** `EvaTrack/app/Console/Commands/RegisterSmsGateWebhooks.php`

```powershell
# 1. Configure .env with phone's permanent Tailscale IP (http://100.90.122.73:3000) & clear config
cd C:\CAPSTONE\EvaTrack
php artisan config:clear
php artisan serve --host=0.0.0.0 --port=9000

# 2. Expose HTTPS webhook endpoint via Tailscale Serve (sms-gate.app requires https://)
tailscale serve --bg --https=8443 http://127.0.0.1:9000
tailscale serve status

# 3. Register the 3 webhooks on the phone (sms:sent, sms:delivered, sms:failed)
php artisan smsgate:register-webhooks https://laptop-i5c516mh.tail1e9a11.ts.net:8443/api/webhooks/sms-gateway
php artisan smsgate:register-webhooks --list
```

*(On Vivo / Android devices, set **Settings → Apps → SMS Gateway → Battery → Unrestricted** so the OS keeps Local Server alive in the background.)*
