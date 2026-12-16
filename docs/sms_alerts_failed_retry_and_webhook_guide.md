# EvaTrack SMS Alerts, Manual Retry, Partial Failure & Webhook Guide

This document explains every backend, database, and frontend change made for the upgraded **SMS Emergency Broadcast** feature in **EvaTrack** — covering Android SMS Gateway integration, human-readable error handling, per-household webhooks, fallback status syncing, manual retry tracking, and the 3-tab / 3-state frontend UI.

---

## 1. Summary of All Features Added & Adjusted

| Area | What Changed | Why |
| :--- | :--- | :--- |
| **SMS Provider Cleanup** | Removed legacy **TextBee** (`TextBeeService`, `TestTextBee`, config keys) and bound `SmsGatewayInterface` exclusively to **`SmsGateService`** (Android SMS Gateway / `sms-gate.app`). | Eliminates dual-provider confusion and routes both emergency broadcasts and staff center assignment SMS through one reliable gateway. |
| **Manual Retry Workflow** | Removed automatic 3x background retries. Initial sends start at `retry_count = 0`; each manual retry increments `retry_count` (`0` → `1` → `2`...). | Gives admins explicit control over retries without delaying broadcast responses, with clear visibility of retry counts. |
| **Database Column** | Added `notifications.retry_count` (`UNSIGNED INT DEFAULT 0`) via migration + seeded `delivered` (`status_id = 6`) in `notification_statuses`. | Persists manual retry count cleanly and supports true carrier `DELIVERED` receipts per household. |
| **Human-Friendly Error Handling** | Added `SmsGateService::formatFriendlyError()` (backend) and `formatFriendlySmsError()` (frontend) to translate raw cURL/HTTP/SIM errors (`cURL error 6/7/28`, `HTTP 401/403/5xx`, `No service`, `Radio off`, `RESULT_RIL_MODEM_ERR`) into plain English. | Replaces raw stack traces / libcurl URLs with actionable messages admins can understand immediately. |
| **Real-Time Webhooks** | Added `POST /api/webhooks/sms-gateway` (`SmsGatewayWebhookController`) for `sms:sent`, `sms:delivered`, and `sms:failed`, plus `php artisan smsgate:register-webhooks` CLI helper. | Tracks true per-household delivery results (e.g., **4 delivered, 1 failed**) straight from the gateway phone's SIM/carrier. |
| **Fallback Status Sync** | Added `SmsGateService::getMessageStatus()` + `NotificationService::syncSmsDeliveryStatus()` called automatically when viewing alerts or refreshing tabs. | Guarantees per-household `DELIVERED` / `FAILED` statuses stay accurate even if a webhook is dropped during a brief phone sleep or network switch. |
| **Targeted Manual Retry** | `NotificationService::retryFailedSms()` skips households already marked `sent` or `delivered`, replaces stale failed log rows, and resends **only** to failed household(s). | Prevents spamming residents who already received the alert and keeps failed recipient counts exact (`5 failed`, not `10`/`15`). |
| **3-Tab Alerts Workspace** | Added **All Dispatches**, **Delivered Alerts**, and **Failed Alerts** tabs with synced `all_total`, `delivered_total`, and `failed_total` count badges. | Lets admins quickly filter fully delivered alerts vs. alerts requiring retry attention. |
| **Zero False "Delivered" State (Pending-First)** | When Android SMS Gateway accepts a batch (`HTTP 202` + `messageId`), EvaTrack saves `notifications.status = 'pending'` and `notification_logs` as `pending` (`Sending...`) until webhooks or status sync confirm every household. | Prevents showing a misleading green `Delivered` badge during the 1–2 minute SIM transmission window. |
| **Silent Auto-Polling on Table** | `EvacuationAlerts.jsx` silently re-fetches every **5 seconds** while any alert on screen is still `pending`, stopping automatically once all alerts settle. | Rows flip live from `Sending...` → `Delivered` / `Partially Delivered` / `Failed` and tab badges update automatically without manual refresh. |
| **In-App Bell Failure Alerts** | `NotificationService::notifySenderOfSmsFailure()` creates a deduplicated `user_notifications` entry (`type = 'sms_delivery_failed'`) whenever an SMS fails; clicking it in `NotificationBell.jsx` jumps straight to `/evacuation-alerts?tab=failed&notif=<id>`. | Notifies the admin immediately via the top-right bell even if they navigated away from the SMS & Push page. |
| **3-State Status & Retries UI** | Added blue **`Sending...`** (`X/5 confirmed`), green **`Delivered`**, amber **`Partially Delivered`** (`4/5 sent · 1 failed`), and red **`Failed`** states; added **`Retries`** column (`0`, `1`, `2`...); placed **`Retry Failed SMS`** inside the `...` row actions menu; added 5-second auto-polling in Alert Details while SMS is in-flight. | Removes contradictory "Delivered + 1 failed" wording and updates statuses live as the phone finishes sending. |

---

## 2. End-to-End Process Flow

```mermaid
flowchart TD
    A["Admin broadcasts SMS in EvaTrack UI"] --> B["POST /api/notifications"]
    B --> C["NotificationService::sendToChannels()"]
    C --> D["Dispatch Push first (OneSignal)"]
    D --> E["Dispatch SMS in batches of 20 via SmsGateService"]

    E -->|Gateway Unreachable / Auth Error| F["Log all batch households as 'failed' in notification_logs"]
    F --> G["Set notifications.status = 'failed', retry_count = 0, save friendly last_error"]
    G --> H["UI shows error toast & switches to Failed Alerts tab"]

    E -->|Gateway Accepts Batch (HTTP 202 + messageId)| I["Log batch households as 'pending' & alert status = 'pending' (Sending...)"]
    I --> J["Phone SIM sends SMS to each household (UI auto-polls every 5s)"]

    J --> K1["Webhook: sms:delivered (4 valid numbers -> still Sending 4/5)"]
    J --> K2["Webhook: sms:failed (1 invalid number, e.g. RESULT_RIL_MODEM_ERR)"]
    J -.->|Backup if webhook missed| K3["Fallback Sync: GET /message/{id} on Alert View / Poll"]

    K1 --> L["SmsGatewayWebhookController updates ONLY matched household log -> 'delivered'"]
    K2 --> M["SmsGatewayWebhookController updates ONLY matched household log -> 'failed' & sends Bell Alert"]
    K3 --> M

    L --> N["Recalculate sms_delivery (sent_count=4, pending_count=0, failed_count=1)"]
    M --> N
    N --> O["Table auto-updates to Amber 'Partially Delivered (4/5 sent · 1 failed)' & Bell lights up"]

    O --> P["Admin clicks '...' -> Retry Failed SMS (or Retry in Detail Panel)"]
    P --> Q["POST /api/notifications/{id}/retry"]
    Q --> R["retryFailedSms(): skips 4 delivered households, sends ONLY to 1 failed household"]
    R --> S["Increment retry_count (0 -> 1) & replace stale failed log"]
    S -->|Delivered| T["sent_count=5, failed_count=0 -> Alert moves to Delivered Alerts tab"]
    S -->|Still Failed| U["Stays in Failed Alerts with updated friendly error & retry_count=1"]
```

---

## 3. Database Changes

### 3.1 Migration: `retry_count` on `notifications`
**File:** `EvaTrack/database/migrations/2026_12_16_111500_add_retry_count_to_notifications_table.php`

```php
Schema::connection('mysql_v2')->table('notifications', function (Blueprint $table) {
    $table->unsignedInteger('retry_count')->default(0)->after('status');
});
```

### 3.2 Tables & Columns Used (`shared_db`)

| Table | Column(s) | Role |
| :--- | :--- | :--- |
| `notifications` | `status` | `'sent'` (fully or partially sent), `'failed'` (all SMS failed), `'scheduled'`, `'cancelled'`. |
| `notifications` | `retry_count` | Starts at `0` on initial broadcast; increments by `+1` on every manual retry (`0` → `1` → `2`...). |
| `notifications` | `feed_payload_json` | Stores `sms_delivery` metadata (`manual_retries`, `sent_count`, `failed_count`, `last_error`, `failed_at`, `retried_at`, `last_webhook_event`, `webhook_updated_at`, `synced_at`). |
| `notification_logs` | `notification_id`, `household_id`, `channel_id`, `status_id`, `external_message_id`, `sent_at` | Stores per-household delivery status (`sent = 1`, `failed = 2`, `delivered = 6`) linked by `external_message_id` from Android SMS Gateway. |
| `notification_statuses` | `status_id = 6` (`delivered`) | Added alongside `sent`, `failed`, `pending`, `scheduled`, `cancelled` for carrier delivery confirmation. |

---

## 4. Backend Code Walkthrough (`C:\CAPSTONE\EvaTrack`)

### 4.1 Removing TextBee & Binding `SmsGateService`
- Deleted `app/Domains/Notifications/Services/TextBeeService.php` and `app/Console/Commands/TestTextBee.php`.
- **`app/Infrastructure/Providers/RepositoryServiceProvider.php`**:
  ```php
  $this->app->bind(SmsGatewayInterface::class, SmsGateService::class);
  ```
- **`app/Domains/Authentication/Actions/AssignCenterAction.php`**: Switched constructor injection from `TextBeeService` to `SmsGatewayInterface` so personnel assignment SMS also uses Android SMS Gateway.
- **`app/Domains/Analytics/Calculators/BroadcastMetricsCalculator.php`**: Always labels SMS channel metrics as `'SMS (SMS Gateway)'`.
- **`config/services.php`**: Removed `textbee` config block and added `sms_gateway.webhook_secret`.

---

### 4.2 Friendly Error Formatting & Message Status Sync — `SmsGateService.php`
**File:** `app/Domains/Notifications/Services/SmsGateService.php`

1. **`formatFriendlyError(?string $rawError, ?int $statusCode = null): string`**
   Translates technical network, HTTP, and Android modem/SIM errors into clean human-readable messages while keeping the full raw error inside `storage/logs/laravel.log`:
   - `cURL error 6` / `Could not resolve host` → *"Unable to reach SMS gateway. Please check internet connection."*
   - `cURL error 7` / `Failed to connect` → *"SMS gateway is unreachable. Make sure the SMS Gateway server is online."*
   - `cURL error 28` / `timed out` → *"SMS gateway timed out. The server took too long to respond."*
   - `HTTP 401` → *"SMS gateway authentication failed. Please check gateway credentials."*
   - `No service` → *"No cellular network signal on the SMS gateway phone."*
   - `Radio off` → *"SMS gateway phone cellular radio is off (check Airplane Mode or SIM state)."*
   - `RESULT_RIL_MODEM_ERR` → *"Carrier/SIM rejected the SMS (invalid recipient number or unsupported network)."*
   - `Generic failure` → *"Carrier/SIM failed to send SMS (check SIM load/promo or recipient number)."*

2. **`getMessageStatus(string $messageId): array`**
   Calls `GET {base_url}{message_path}/{messageId}` (with a fast `connectTimeout(2)`, `timeout(3)`) to retrieve per-recipient states (`Delivered`, `Sent`, `Failed`, plus `error`) directly from the phone when webhooks were missed.

---

### 4.3 Dispatch, Targeted Retry & Fallback Sync — `NotificationService.php`
**File:** `app/Domains/Notifications/Services/NotificationService.php`

- **`sendToChannels()`**:
  - Dispatches **Push first**, then **SMS** (`@set_time_limit(120)`), so an offline SMS gateway never blocks OneSignal push notifications.
  - Marks `status = 'failed'` if all SMS recipients fail; initializes `retry_count = 0` and stores `feed_payload_json['sms_delivery']`.
- **`dispatchSms()`**:
  - Sends households in batches of 20 (single direct request per batch — no automatic background retry loop).
  - Includes a **circuit breaker** (`$gatewayDown = true`) so if batch 1 fails due to unreachable/timeout error, remaining batches immediately log `failed` without extra waiting.
  - Bulk-inserts `notification_logs` with the gateway's `external_message_id`.
- **`retryFailedSms(Notification $notification)`**:
  1. Queries `notification_logs` for households already marked `sent` or `delivered` and **excludes** them.
  2. Finds only the households with `failed` SMS logs (falling back to recipients if no logs exist).
  3. Deletes stale `failed` SMS log rows for those households before re-dispatching so a 5-household alert never inflates to `10` or `15` failed logs on repeated retries.
  4. Calls `dispatchSms()` for only the failed households, increments `retry_count` (`0` → `1` → `2`...), recalculates combined `sent_count` and `failed_count`, and updates `notifications.status`.
- **`syncSmsDeliveryStatus(Notification $notification)`**:
  - Looks up any SMS `notification_logs` still in `'sent'` state that have an `external_message_id`.
  - Queries `SmsGateService::getMessageStatus()`, matches recipients using `PhoneNumber::variants()`, updates individual logs to `delivered` (`6`) or `failed` (`2`), and recalculates `feed_payload_json['sms_delivery']`.

---

### 4.4 Real-Time Webhook Receiver — `SmsGatewayWebhookController.php`
**File:** `app/Domains/Notifications/Controllers/SmsGatewayWebhookController.php`
**Route:** `POST /api/webhooks/sms-gateway` (registered in `routes/api.php` outside `auth:sanctum`)

How an incoming webhook from `sms-gate.app` is processed:
1. **Optional HMAC-SHA256 verification:** If `SMS_GATEWAY_WEBHOOK_SECRET` is configured in `.env`, validates `X-Signature` against `hash_hmac('sha256', $rawBody . $timestamp, $secret)`.
2. **Event filtering:** Processes `sms:sent`, `sms:delivered`, and `sms:failed`.
3. **Exact household matching (`findMatchingLog`):**
   - Uses `PhoneNumber::variants($recipient)` (converting e.g. `+639553710861` ↔ `09553710861`, `+99363488084` ↔ `99363488084`) to match `households.contact_number`.
   - Matches `external_message_id = payload.messageId` **AND** `household_id` so inside a 5-household batch, **only that 1 specific household's log** is updated.
4. **Summary recalculation (`recalculateNotificationSummary`):**
   - Tallies the latest SMS status per household across the notification (`sent_count` vs `failed_count`).
   - Formats `payload.reason` via `SmsGateService::formatFriendlyError()`.
   - Updates `notifications.status` and `feed_payload_json['sms_delivery']`.

---

### 4.5 Webhook Registration CLI Command — `RegisterSmsGateWebhooks.php`
**File:** `app/Console/Commands/RegisterSmsGateWebhooks.php`

Registers, lists, or removes the 3 EvaTrack webhooks (`evatrack-sms-sent`, `evatrack-sms-delivered`, `evatrack-sms-failed`) on Android SMS Gateway:

```powershell
# Register all 3 webhooks
php artisan smsgate:register-webhooks https://<your-https-host>/api/webhooks/sms-gateway

# List active webhooks on the phone
php artisan smsgate:register-webhooks --list

# Remove EvaTrack webhooks from the phone
php artisan smsgate:register-webhooks --clear
```

---

### 4.6 API Endpoints & Tab Counters — `NotificationController.php`
**File:** `app/Domains/Notifications/Controllers/NotificationController.php`

| Endpoint | Method | Behavior |
| :--- | :--- | :--- |
| `POST /api/notifications` | `send()` | Sends alert; returns `status`, `retry_count` (`0`), `sms_delivery`, and readable failure message if SMS failed. |
| `GET /api/notifications` | `index()` | Syncs up to 3 recent in-flight SMS alerts (`syncRecentInFlightSms()`), supports `?status=delivered` (sent with 0 failed SMS logs) and `?status=failed`, and returns `all_total`, `delivered_total`, and `failed_total`. |
| `GET /api/notifications/failed` | `failed()` | Syncs recent in-flight SMS alerts and returns all fully failed or partially delivered alerts (plus all 3 tab totals). |
| `GET /api/notifications/{id}` | `show()` | Calls `syncSmsDeliveryStatus()` for SMS/both alerts before returning full details and per-household `logs`. |
| `POST /api/notifications/{id}/retry` | `retry()` | Calls `retryFailedSms()` inside a `try/catch`, returning numbered feedback (`"Retry #1 succeeded!"` or `"Retry #1 failed: ..."`), updated `retry_count`, and `sms_delivery`. |

---

## 5. Frontend Code Walkthrough (`C:\CAPSTONE\EvaTrackFrontEnd`)

### 5.1 API Helpers (`sendAlert.ts` & `getAlerts.ts`)
- **`src/api/alerts/sendAlert.ts`**: Added `SmsDeliveryMeta` (`manual_retries`, `sent_count`, `failed_count`, `last_error`, `failed_at`, `retried_at`) and `retry_count` to `SendAlertResponse`, with `{ timeout: 45000 }`.
- **`src/api/alerts/getAlerts.ts`**:
  - Extended `getAlerts(page, eventId, status)` to support `status = 'delivered'` or `'failed'` and typed `all_total`, `delivered_total`, `failed_total`.
  - Added `getFailedAlerts(page, eventId)` → `GET /api/notifications/failed`.
  - Added `retryFailedAlert(notifId)` → `POST /api/notifications/{notifId}/retry` (`timeout: 45000`).

### 5.2 Alerts Workspace Page (`EvacuationAlerts.jsx`)
**File:** `src/pages/EvacuationAlerts.jsx`

- **3 Workspace Tabs (`WorkspaceTabs`):**
  1. **All Dispatches** (`allTotal`)
  2. **Delivered Alerts** (`deliveredTotal` — emerald count badge; excludes `pending` and `failed` SMS alerts)
  3. **Failed Alerts** (`failedTotal` — rose count badge when `> 0`)
- **4-State Delivery Status Column:**
  - **Sending... (blue, spinning):** `status === 'pending'`, showing live progress (`0/5 confirmed`, `4/5 confirmed · 1 failed`) while silently auto-polling every 5 seconds
  - **Delivered (green):** `status === 'sent'` and `failed === 0` and `pending === 0`
  - **Partially Delivered (amber):** `status === 'sent'` and `failed > 0`, showing `4/5 sent · 1 failed` with readable error tooltip
  - **Failed (red):** `status === 'failed'`, showing `Failed (5 failed)` + truncated human-friendly error reason
- **Bell Notification Deep-Link (`NotificationBell.jsx` + `EvacuationAlerts.jsx`):** Clicking an **`SMS Broadcast Failed`** / **`SMS Broadcast Partially Failed`** bell notification navigates straight to `/evacuation-alerts?tab=failed&notif=<id>`, automatically switching to **Failed Alerts** and opening that alert's detail panel.
- **`Retries` Column:** Displays `alert.retry_count ?? 0` (neutral slate at `0`, highlighted amber when `> 0`), incrementing `0` → `1` → `2`... each time Retry is triggered.
- **Clean Actions Menu (`...`):** Removed duplicate inline Retry button; **`Retry Failed SMS`** lives cleanly inside the `...` ellipsis `RowMenu` for any failed or partially delivered alert.
- **Post-Send Feedback (`CreateAlertForm.jsx` + `EvacuationAlerts.jsx`):** `CreateAlertForm` passes `results` to `onSent(results)`. If an SMS broadcast fails immediately, EvaTrack shows a red **"SMS Delivery Failed"** alert with the readable error and switches to the **Failed Alerts** tab.

### 5.3 Alert Details Side Panel (`AlertDetailModal.jsx`)
**File:** `src/components/alerts/AlertDetailModal.jsx`

- **Auto-Polling While In-Flight:** Uses React Query `refetchInterval` (`5000ms`) automatically whenever an open SMS alert still has logs in `'sent'`/`'pending'` state — stopping automatically once all logs finalize to `delivered` or `failed`.
- **3-State Header Pill:** Shows amber **`Partially Delivered`** when an alert has both succeeded and failed logs.
- **SMS Delivery Failed Card:** Displays `Retries: N`, failed recipient count, formatted readable error message, and a one-click **Retry SMS Delivery** button.
- **Per-Household Delivery Logs:** Shows green `SENT` / `DELIVERED` badges and red `FAILED` badges per household (`HH-2026-0001` ... `HH-2026-0005`) with an emerald/amber progress bar.

---

## 6. Live Phone Setup & Testing Guide (Local Server + Tailscale)

### Step 1: Configure `.env` (Phone Local Server over Tailscale)
Use your phone's static Tailscale IP so Wi-Fi IP changes never break connectivity:

```env
SMS_DRIVER=smsgate
SMS_GATEWAY_BASE_URL=http://<phone-tailscale-ip>:3000
SMS_GATEWAY_MESSAGE_PATH=/message
SMS_GATEWAY_USERNAME=sms
SMS_GATEWAY_PASSWORD=<your_local_server_password>
SMS_GATEWAY_SIM_NUMBER=2
```

Clear config cache and start Laravel on all interfaces:
```powershell
cd C:\CAPSTONE\EvaTrack
php artisan config:clear
php artisan serve --host=0.0.0.0 --port=9000
```

### Step 2: Expose HTTPS Callback via Tailscale Serve
Android SMS Gateway (`v1.79+`) requires `https://` for webhook URLs:
```powershell
tailscale serve --bg --https=8443 http://127.0.0.1:9000
tailscale serve status
```

### Step 3: Register the 3 Webhooks on Your Phone
```powershell
cd C:\CAPSTONE\EvaTrack
php artisan smsgate:register-webhooks https://<your-pc>.<your-tailnet>.ts.net:8443/api/webhooks/sms-gateway
php artisan smsgate:register-webhooks --list
```

*(On Vivo / Android devices, set **Settings → Apps → SMS Gateway → Battery → Unrestricted** so the OS does not sleep the Local Server in the background.)*

### Step 4: Verify Both Failure Scenarios
1. **Total Failure (Gateway Offline):** Toggle **Local Server OFF** on your phone → send an SMS alert → immediately marked **Failed** (`Retries: 0`, `"SMS gateway is unreachable..."`) in **Failed Alerts**. Turn **Local Server ON** → click **`...` → Retry Failed SMS** → `Retries` becomes **`1`** and status flips to **Delivered**.
2. **Partial Failure (e.g., 4 Delivered / 1 Failed):** Keep 4 valid PH numbers + 1 invalid/foreign number → send an SMS alert → valid numbers upgrade to **`DELIVERED`** while the invalid number flips to red **`FAILED`** (`Carrier/SIM rejected the SMS...`), alert displays amber **`Partially Delivered (4/5 sent · 1 failed)`** and enters **Failed Alerts**. Fix the invalid number → click **`...` → Retry Failed SMS** → EvaTrack resends **only** to that 1 household, increments `Retries` to **`1`**, and moves the alert to **Delivered Alerts**.
