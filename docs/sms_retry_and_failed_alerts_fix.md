# SMS 3x Automatic Retry, Failure Marking & Failed Alerts List — Fix Documentation

## 1. Overview & What Problem This Solves

Previously, when an Evacuation Admin broadcasted an SMS alert in **EvaTrack**:

1. **No automatic retry on failure:** If the SMS gateway (`sms-gate.app`) timed out or returned an error, EvaTrack only tried once and gave up.
2. **Misleading `"Delivered"` status:** `NotificationService::sendToChannels()` always saved `notifications.status = 'sent'` even when 100% of SMS dispatches failed, and the frontend always showed a green `"Alert Sent"` toast.
3. **30-second PHP timeout crashes:** Sending SMS one-by-one synchronously caused `Maximum execution time of 30 seconds exceeded` whenever the SMS gateway was slow or unreachable.
4. **No Failed Alerts list or Retry button:** Staff had no dedicated list to review failed SMS broadcasts, see why they failed, or retry sending them.

### What the Fix Implements

- **Automatic 3x Retry:** When an SMS batch fails, the backend automatically retries up to **3 times** (1 initial attempt + 3 retries = **4 total calls**) with short progressive delays (`250ms`, `500ms`, `750ms`).
- **Accurate Failure Marking:** If SMS still fails after all 3 retries, the alert is marked `status = 'failed'`, each failed household is logged in `notification_logs`, and retry metadata (`attempts`, `retries`, `max_retries`, `failed_count`, `last_error`, `failed_at`) is saved inside `notifications.feed_payload_json`.
- **Dedicated Failed Alerts List & Manual Retry:** Added `GET /api/notifications/failed` and `POST /api/notifications/{notification}/retry`, plus a **Failed Alerts** tab (with a red count badge) and one-click **Retry** buttons in the EvaTrack web UI.

---

## 2. End-to-End Flow

```mermaid
flowchart TD
    A["Admin clicks Confirm & Broadcast (SMS / Both)"] --> B["POST /api/notifications"]
    B --> C["NotificationService::sendToChannels()"]
    C --> D["Dispatch Push first (OneSignal)"]
    D --> E["Dispatch SMS in batches of 20"]
    E --> F["sendSmsWithRetry() — Attempt #1"]
    F -->|Success| G["Log 'sent' in notification_logs"]
    F -->|Fail| H["Wait 250ms -> Retry 1/3"]
    H -->|Fail| I["Wait 500ms -> Retry 2/3"]
    I -->|Fail| J["Wait 750ms -> Retry 3/3"]
    H -->|Success| G
    I -->|Success| G
    J -->|Success| G
    J -->|Still Failed| K["Log 'failed' in notification_logs"]
    K --> L["Set notifications.status = 'failed' & save sms_delivery metadata"]
    G --> M["Set notifications.status = 'sent'"]
    L --> N["Frontend shows error toast & opens Failed Alerts tab"]
    N --> O["Admin clicks Retry -> POST /api/notifications/{id}/retry"]
    O --> E
```

---

## 3. Backend Changes (`C:\CAPSTONE\EvaTrack`)

### 3.1 Automatic 3x Retry & Failure Marking — `NotificationService.php`

**File:** `app/Domains/Notifications/Services/NotificationService.php`

#### A. Retry Loop with Progressive Backoff (`sendSmsWithRetry`)

A constant `public const SMS_MAX_RETRIES = 3;` controls the maximum retry count. `sendSmsWithRetry()` executes the initial send (`$attempt = 0`) plus up to 3 retries (`$attempt = 1, 2, 3`):

```php
protected function sendSmsWithRetry(array $phones, string $message, mixed $notifId = null): array
{
    $maxRetries = self::SMS_MAX_RETRIES; // 3
    $backoffMs  = [250, 500, 750];       // Short wait before each retry
    $result     = ['success' => false, 'message_id' => null, 'error' => 'Unknown SMS error'];

    for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
        $attempts = $attempt + 1;
        $retries  = $attempt;

        if ($attempt > 0) {
            $delayMs = $backoffMs[$attempt - 1] ?? 750;
            Log::warning("[NotificationService] Retrying failed SMS broadcast (retry {$attempt}/{$maxRetries})", [
                'notif_id'   => $notifId,
                'last_error' => $result['error'] ?? null,
                'delay_ms'   => $delayMs,
            ]);
            usleep($delayMs * 1000);
        }

        $result = $this->sms->send($phones, $message);
        if (!empty($result['success'])) {
            return [
                'success'    => true,
                'message_id' => $result['message_id'] ?? null,
                'error'      => null,
                'attempts'   => $attempts,
                'retries'    => $retries,
            ];
        }
    }

    Log::error("[NotificationService] SMS broadcast failed permanently after {$maxRetries} retries", [
        'notif_id' => $notifId,
        'error'    => $result['error'] ?? null,
    ]);

    return [
        'success'    => false,
        'message_id' => null,
        'error'      => $result['error'] ?? 'SMS delivery failed after 3 retries.',
        'attempts'   => $attempts,
        'retries'    => $retries,
    ];
}
```

**Why this works cleanly:**
- If the SMS succeeds on the 1st try, it returns immediately (`attempts: 1, retries: 0`).
- If it fails temporarily (e.g., brief network hiccup) and succeeds on retry #2, it succeeds without failing the alert (`attempts: 3, retries: 2`).
- If all 3 retries fail (`attempts: 4, retries: 3`), it logs the permanent failure and returns the last gateway error message.

#### B. Batching, Circuit Breaker & Logging (`dispatchSms`)

- Households with valid `contact_number` values are grouped into batches of **20** (`services.sms_gateway.batch_size`).
- Each batch calls `sendSmsWithRetry()`.
- **Circuit Breaker:** If a batch fails due to a connection/timeout error (`timed out`, `could not resolve`, `failed to connect`) after all 3 retries, `$gatewayDown = true` prevents wasting time retrying subsequent chunks and marks them failed immediately.
- Every household in the batch is bulk-inserted into `notification_logs` with `status_id = sent` or `status_id = failed`.

#### C. Marking the Notification as `failed` (`sendToChannels`)

- Runs **Push first**, then **SMS**, with `@set_time_limit(120)` so a slow SMS gateway never blocks mobile push delivery or crashes PHP.
- Computes the final status:
  ```php
  $smsFailedCompletely  = $smsRequested && $smsStats['failed'] > 0 && $smsStats['sent'] === 0;
  $pushFailedCompletely = !$smsRequested && $pushRequested && $pushStats['failed'] > 0 && $pushStats['sent'] === 0;
  $finalStatus = ($smsFailedCompletely || $pushFailedCompletely) ? 'failed' : 'sent';
  ```
- Saves retry diagnostics inside `notifications.feed_payload_json['sms_delivery']` (without overwriting existing recurrence settings):
  ```json
  {
    "sms_delivery": {
      "attempts": 4,
      "retries": 3,
      "max_retries": 3,
      "sent_count": 0,
      "failed_count": 13,
      "last_error": "cURL error 28: Connection timed out",
      "failed_at": "2026-12-16T02:46:25+00:00"
    }
  }
  ```

#### D. Manual Retry for Failed Alerts (`retryFailedSms`)

When an admin clicks **Retry** on a failed alert:
1. Looks up `notification_logs` to find only the households whose SMS previously failed (and excludes any households that already received it).
2. Falls back to `notification_recipients` if no failed log rows exist yet.
3. Calls `dispatchSms()` (which again performs 1 initial attempt + up to 3 automatic retries).
4. Updates `notifications.status` back to `'sent'` if delivery succeeds (or keeps it `'failed'` if it fails again) and records `retried_at`.

---

### 3.2 Gateway Timeout Tuning — `SmsGateService.php`

**File:** `app/Domains/Notifications/Services/SmsGateService.php`

- Added `->connectTimeout(3)` and clamped `->timeout($this->timeout)` between **4 and 8 seconds** (default `6s`) on both the primary and fallback HTTP calls.
- **Why:** If the gateway is offline, 4 attempts (1 initial + 3 retries) will finish in ~12–15 seconds instead of hanging for 40+ seconds and crashing PHP.

---

### 3.3 Exposing Retry Details on the Model — `Notification.php`

**File:** `app/Domains/Notifications/Models/Notification.php`

- Added `'sms_delivery'` to `$appends` and implemented `getSmsDeliveryAttribute()`, returning `$this->feed_payload_json['sms_delivery'] ?? null`.
- This makes `alert.sms_delivery` automatically available in every alert API response without extra queries.

---

### 3.4 Failed Alerts & Retry API Endpoints — `NotificationController.php` & `routes/api.php`

**Files:**
- `app/Domains/Notifications/Controllers/NotificationController.php`
- `routes/api.php`

| Method & Endpoint | Controller Method | Purpose |
| :--- | :--- | :--- |
| `POST /api/notifications` | `send()` | Dispatches the alert. If `status === 'failed'`, returns `"SMS alert failed after 3 retry attempts and has been marked as failed."` plus `sms_delivery`. |
| `GET /api/notifications` | `index()` | Lists alerts with `failed_logs_count`, `sent_logs_count`, optional `?status=failed` filter, and a `failed_total` count for the UI tab badge. |
| `GET /api/notifications/failed` | `failed()` | Dedicated paginated endpoint returning all alerts where `status = 'failed'` OR where any SMS row in `notification_logs` has status `'failed'`. Registered **before** `GET /notifications/{notification}` so Laravel does not treat `"failed"` as a notification ID. |
| `POST /api/notifications/{notification}/retry` | `retry()` | Calls `NotificationService::retryFailedSms()` and returns updated `status`, `message`, and `sms_delivery`. |

---

## 4. Frontend Changes (`C:\CAPSTONE\EvaTrackFrontEnd`)

### 4.1 API Client Functions & Timeouts

**Files:**
- `src/api/alerts/sendAlert.ts`
- `src/api/alerts/getAlerts.ts`

- Added `SmsDeliveryMeta` TypeScript interface and `sms_delivery` field to `SendAlertResponse`.
- Increased Axios request timeout to **`45000ms` (45 seconds)** on `sendAlert()` and `retryFailedAlert()` so the browser waits cleanly while the backend executes 1 initial attempt + 3 retries.
- Added two new API functions in `getAlerts.ts`:
  - `getFailedAlerts(page, eventId)` → `GET /api/notifications/failed`
  - `retryFailedAlert(notifId)` → `POST /api/notifications/{notifId}/retry`

### 4.2 Failed Alerts Tab & Inline Retry — `EvacuationAlerts.jsx`

**File:** `src/pages/EvacuationAlerts.jsx`

- **Two Workspace Tabs (`WorkspaceTabs`):**
  - **All Dispatches** — fetches from `GET /api/notifications`.
  - **Failed Alerts** — fetches from `GET /api/notifications/failed` and displays a **red badge** with `failedTotal` whenever there are failed alerts.
- **3-State Delivery Status:** Displays green **Delivered** (all succeeded), amber **Partially Delivered** (`4/5 sent · 1 failed` with error tooltip), or red **Failed** (all failed + readable error reason) consistently across both the table and the Alert Details panel.
- **One-Click Retry Action:** Failed and partially failed rows expose **Retry Failed SMS** inside the `...` row actions menu (and **Retry SMS Delivery** inside the Alert Details panel), incrementing the **`Retries`** column (`0` → `1` → `2`...).
- **Accurate Post-Send Feedback:** Updated `CreateAlertForm.jsx` (`onSent(results)`) and `EvacuationAlerts.jsx` so if a newly broadcasted SMS fails after 3 retries:
  - It shows a red **"SMS Delivery Failed"** notification instead of `"Alert Sent"`.
  - It automatically switches to the **Failed Alerts** tab so the admin sees the failed alert immediately.

### 4.3 Failure Details & Delivery Log Fix — `AlertDetailModal.jsx`

**File:** `src/components/alerts/AlertDetailModal.jsx`

- Added a red **SMS Delivery Failed** callout card inside the Alert Details side panel showing:
  - How many retries were attempted (`Retried 3 / 3 times`)
  - Number of failed recipients
  - Exact gateway error message (`sms_delivery.last_error`)
  - A **Retry SMS Delivery** button
- Fixed `logStats` and log row rendering to normalize both `'sent'` and `'delivered'` statuses safely.

### 4.4 Custom Tab Badge Styling — `WorkspaceTabs.jsx`

**File:** `src/components/ui/WorkspaceTabs.jsx`

- Added optional `tab.badgeClassName` support (100% backwards-compatible with all other pages) so the **Failed Alerts** tab count can render in rose/red when `failedTotal > 0`.

---

## 5. Database Impact (No Migrations Required)

This fix reuses existing tables and columns in `shared_db`:

| Table | Column(s) Used | How It's Used |
| :--- | :--- | :--- |
| `notifications` | `status` | Updated to `'failed'` when SMS fails after 3 retries, or `'sent'` once delivered. |
| `notifications` | `retry_count` | Added via migration (`UNSIGNED INT DEFAULT 0`). Starts at `0` on initial broadcast and increments by `+1` (`1`, `2`, `3`, ...) each time an admin clicks **Retry**. |
| `notifications` | `feed_payload_json` | Stores the `sms_delivery` JSON object (`attempts`, `retries`, `max_retries`, `manual_retries`, `sent_count`, `failed_count`, `last_error`, `failed_at`, `retried_at`). Technical cURL/HTTP errors are translated into clean, human-readable messages via `SmsGateService::formatFriendlyError()`. |
| `notification_logs` | `channel_id`, `status_id`, `household_id`, `sent_at` | Tracks per-household SMS delivery (`sent` vs `failed`). Stale failed SMS log rows for retried households are replaced on manual retry so failed recipient counts stay accurate. |

---

## 6. Android SMS Gateway Webhooks (Per-Household Live Status)

To support real per-household partial delivery (e.g., **4 delivered, 1 failed** inside a 5-household broadcast), EvaTrack exposes a webhook endpoint for **Android SMS Gateway (`sms-gate.app`)**:

- **Endpoint:** `POST /api/webhooks/sms-gateway` (`SmsGatewayWebhookController::handle()`)
- **Supported Events:**
  - `sms:sent` → marks that specific household's `notification_logs` row as `sent`
  - `sms:delivered` → marks that specific household's `notification_logs` row as `delivered`
  - `sms:failed` → marks **only that specific household's** `notification_logs` row as `failed`, translates Android SIM/carrier errors (`No service`, `Radio off`, `Generic failure`, etc.) into human-readable text, and automatically surfaces the alert in the **Failed Alerts** tab
- **Targeted Manual Retry:** When an admin clicks **Retry Failed SMS** on a partially failed alert, `NotificationService::retryFailedSms()` skips households already marked `sent` or `delivered` and resends **only** to the failed household(s).
- **Optional HMAC Verification:** Set `SMS_GATEWAY_WEBHOOK_SECRET` in `.env` (matching the Signing Key in the SMS Gateway app) to enforce `X-Signature` + `X-Timestamp` HMAC-SHA256 verification.

### Registering Webhooks on Your Phone (Local Server Mode)

Run the Artisan command using your PC's LAN IP and Laravel port (make sure `php artisan serve --host=0.0.0.0 --port=9000` is listening on all interfaces so your phone can reach it):

```powershell
cd C:\CAPSTONE\EvaTrack
php artisan smsgate:register-webhooks http://<your-pc-lan-ip>:9000/api/webhooks/sms-gateway
```

Manage registered webhooks anytime:
```powershell
php artisan smsgate:register-webhooks --list
php artisan smsgate:register-webhooks --clear
```

---

## 7. Verification Results

1. **PHP Syntax Check (`php -l`)**: Passed with 0 syntax errors across all 5 modified backend PHP files.
2. **Automated Retry & API Test (against `shared_db` with mocked SMS gateways)**:
   - **Always-failing SMS gateway:** Verified **4 total gateway calls** (1 initial + 3 retries), `notifications.status = 'failed'`, `sms_delivery.retries = 3`, `13` failed `notification_logs` recorded, and the alert returned by `GET /api/notifications/failed`.
   - **Manual retry with flaky gateway (fails 2x, succeeds on retry #2):** Verified **3 gateway calls** (1 initial + 2 retries) and alert status updated from `'failed'` to `'sent'` with `retries = 2`.
3. **Frontend Production Build (`npm run build`)**: Passed cleanly with Vite (`dist/` compiled with zero errors).
