# EvaTrack Assigned Modules — Deep Technical Walkthrough & Defense Guide

This comprehensive guide walks through **all 4 of your assigned modules** in full technical depth — covering exact **Frontend React logic**, **Backend Laravel architecture**, **mathematical formulas & edge cases**, **Eloquent/SQL queries**, and **cross-system API communication**.

---

## Table of Contents
1. [Household Verification (Complete Lifecycle & Code)](#1-household-verification-complete-lifecycle--code)
2. [Analytics & All Calculations (Formulas, Scoping & SQL)](#2-analytics--all-calculations-formulas-scoping--sql)
3. [SMS & Push Notifications (Dispatch, Gateways, Queue & Logs)](#3-sms--push-notifications-dispatch-gateways-queue--logs)
4. [Reports Export & Cross-System API Communication (EvaTrack ↔ SafeTrack)](#4-reports-export--cross-system-api-communication-evatrack--safetrack)
5. [Capstone Defense Q&A Cheat Sheet](#5-capstone-defense-qa-cheat-sheet)

---

## 1. Household Verification (Complete Lifecycle & Code)

Household Verification controls **how evacuee families physically enter, stay inside, update member presence, and check out of an evacuation center**, while enforcing strict data integrity across `shared_db`.

### Complete End-to-End Flow

```mermaid
flowchart TD
    Start["Personnel opens VerifyHousehold.jsx"] --> RoleCheck["Center Scope Locked to assigned_center_id\n(Admins can pick any active center)"]
    RoleCheck --> Path1["Path 1: QR Code Scan\n(QrScannerModal + QRScanner.jsx)"]
    RoleCheck --> Path2["Path 2: Registry Search\n(RegistrySearch.jsx)"]
    RoleCheck --> Path3["Path 3: Walk-In Provisional\n(ManualEntry.jsx + AutoSave + ExitGuard)"]

    Path1 -->|"Decode JSON or HH-/NHH- ID\nGET /api/households/search"| Modal["AdmissionModal.jsx\n- Select arriving members\n- Pick optional room/tent (unit_id)"]
    Path2 -->|"Click Verify\n(Blocks if already 100% evacuated)"| Modal
    Path3 -->|"Validate head + members\nBuilds tempHousehold"| Modal

    Modal -->|"If Walk-In (isManualNew)"| CreateHH["POST /api/households\nCreateHouseholdAction\n- Generates NHH-YYYY-XXXXXX\n- Computes is_senior / is_child\n- Syncs member_vulnerable_groups"]
    CreateHH --> AdmitMan["POST /api/evacuations/verify-manual\nVerifyManualEvacuationAction"]
    Modal -->|"If QR Scan (isQR)"| AdmitQR["POST /api/evacuations/process-scan\nScanQREvacuationAction"]
    Modal -->|"If Manual Search"| AdmitMan

    AdmitQR & AdmitMan --> Tx["DB::connection('mysql_v2')->transaction()"]
    Tx --> G1["1. Guard: Center not inactive (422)"]
    Tx --> G2["2. Guard: Members not evacuated at ANOTHER center"]
    Tx --> G3["3. Resolve Active Disaster Event (ended_at IS NULL)"]
    Tx --> G4{"Existing active record\nat THIS center?"}
    G4 -->|"Yes (Staggered Arrival)"| Append["Append new evacuated_members\nRecalculate evacuated_count\nUpdate verified_by & verified_at"]
    G4 -->|"No (First Arrival)"| CreateRec["INSERT evacuation_records (status=4)\nBulk INSERT evacuated_members"]
    Append & CreateRec --> UnitOpt{"unit_id selected?"}
    UnitOpt -->|"Yes"| Alloc["INSERT unit_allocations\n(Enforces room max_capacity)"]
    UnitOpt -->|"No"| CacheInv["Cache::forget('all_centers_occupancy')\nFrontend clears Dashboard/Households/Analytics caches"]
    Alloc --> CacheInv
```

---

### Stage 1: Frontend Intake Paths ([useVerifyHousehold.ts](file:///c:/CAPSTONE/EvaTrackFrontEnd/src/hooks/useVerifyHousehold.ts))

1. **QR Code Decoding (`handleQRScan`):**
   - `QRScanner.jsx` scans a resident's QR code (supports either JSON `{"household_id": "HH-2026-0001"}` or a plain string `HH-2026-0001`).
   - Calls `GET /api/households/search?q=<householdId>` to load the family and its members.
   - Pre-selects only members who are **not already actively evacuated**:
     ```typescript
     const memberIds = Array.isArray(household?.members)
       ? household.members.filter((m: any) => !getActiveEvacuation(m)).map((m: any) => m.member_id)
       : [];
     setSelectedMembers(memberIds);
     setAssignmentModal(true);
     ```
2. **Manual Registry Search (`handleSearch` → `handleVerify`):**
   - Searches by household ID/name or individual member name (`searchType = 'household' | 'member'`).
   - Before opening `AdmissionModal`, checks whether `evacuated >= total` for the active event; if already 100% evacuated, blocks with `"This household is already 100% evacuated."`
3. **Provisional Walk-In Registration (`handleCreate` → `handleConfirmAdmission`):**
   - Uses `useAutoSaveForm` (`localStorage` key `walkin_household_registration`) so staff never lose partially typed family info on refresh, plus a **Discard Changes confirmation modal** (`useFormExitGuard`).
   - On confirm, calls `POST /api/households` first (`CreateHouseholdAction`), which creates an **`NHH-`** provisional household (distinguishing EvaTrack-registered families from SafeTrack census **`HH-`** households, which are strictly read-only in EvaTrack).
   - Immediately takes the returned `finalHouseholdId` + `createdMemberIds` and passes them into `POST /api/evacuations/verify-manual`.
4. **Post-Admission Cache Invalidation:**
   - Clears `clearDashboardCache()`, `clearHouseholdsCache()`, `clearAnalyticsCache()`, and React Query keys so every screen immediately reflects the updated occupancy without manual page refresh.

---

### Stage 2: Backend Role & Center Validation ([EvacuationController.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Controllers/EvacuationController.php#L25-L50))

```php
protected function resolveUserCenterId(Request $request, bool $required = true): ?string
{
    $user = Auth::user();
    if ($user->isEvacPersonnel()) {
        if (!$user->assigned_center_id) abort(403, 'No center assigned.');
        $centerId = (string) $user->assigned_center_id;
    } else {
        $centerId = $request->input('center_id') ?? $request->query('center_id') ?? $user->assigned_center_id;
        if (!$centerId && $required) abort(400, 'center_id is required for admins.');
    }

    // Prevent admitting families into a disabled/inactive evacuation center
    if ($required && $centerId) {
        $center = EvacuationCenter::find($centerId);
        if ($center && strtolower((string) $center->status) === 'inactive') {
            abort(422, 'This evacuation center is currently disabled and cannot admit new evacuees.');
        }
    }
    return $centerId;
}
```

---

### Stage 3: Atomic Admission Transaction ([ScanQREvacuationAction.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Actions/ScanQREvacuationAction.php#L22-L113) & [VerifyManualEvacuationAction.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Actions/VerifyManualEvacuationAction.php#L22-L131))

Both actions execute inside `DB::connection('mysql_v2')->transaction(...)` so **either all writes succeed together (`evacuation_records` + `evacuated_members` + `unit_allocations`) or everything rolls back cleanly**:

1. **Cross-Center Double-Evacuation Check (`getEvacuatedCenterIdsForMembers`):**
   - First cleans up stale `unit_allocations` belonging to already-ended disaster events.
   - Queries `evacuation_records` joined to `evacuated_members` where `household_status_id = 4` (`EVACUATED`) AND the event is still active (`ended_at IS NULL`).
   - If any selected member is currently inside a **different** `center_id`:
     ```php
     $evacuatedElsewhere = array_values(array_diff($evacuatedCenterIds, [$dto->centerId]));
     if (!empty($evacuatedElsewhere)) {
         throw new MembersAlreadyEvacuatedException(
             "Some members are already evacuated in center ID(s): " . implode(', ', $evacuatedElsewhere)
         );
     }
     ```
2. **Active Event Resolution ([EloquentEvacuationRepository.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Repositories/EloquentEvacuationRepository.php#L203-L232)):**
   - Priority order: (a) explicit active `event_id` in request → (b) active event already linked to the center via `event_center_history` → (c) latest global active `disaster_events` row (`ended_at IS NULL`, automatically linking the center via `syncWithoutDetaching`).
   - If no active disaster event exists at all → throws an exception blocking admission.
3. **Staggered Arrival Merge vs. New Admission Record:**
   - Checks if this `(household_id, center_id)` already has an active `evacuation_records` row (`household_status_id = 4`).
   - **If yes (half the family arrived earlier):** inserts only the newly arriving `evacuated_members`, counts total verified members, and updates `evacuated_count`, `verified_by`, and `verified_at` on the same record!
   - **If no:** inserts a new `evacuation_records` row (`method = 'qr'` or `'manual'`, `household_status_id = 4`) and bulk-inserts `evacuated_members`.
4. **Automatic Demographic Tagging on Walk-In Creation ([CreateHouseholdAction.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Households/Actions/CreateHouseholdAction.php#L33-L93)):**
   - Computes exact age from `birth_date`: `is_senior = ($age >= 60)`, `is_child = ($age < 18)`.
   - Automatically syncs pivot table `member_vulnerable_groups`: `1 = Elderly`, `2 = Children`, `3 = PWD`, `4 = Pregnant Women`, `5 = Indigenous People`.

---

### Stage 4: Member-Level Toggle & Full Household Check-Out

1. **Individual Member Check-In / Check-Out ([UpdateEvacuatedMemberStatusAction.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Actions/UpdateEvacuatedMemberStatusAction.php#L15-L85)):**
   - Inside a DB transaction:
     - Checking a member **in** (`Inside Center` / `evacuated`): creates an `evacuated_members` row (and consumes any anonymous `member_id = NULL` placeholder if present).
     - Checking a member **out** (`Checked Out` / `Transferred` / `not_verified`): deletes that member's row from `evacuated_members`.
   - Recalculates `$newCount = EvacuatedMember::where('evacuation_id', $evacuationId)->count()`:
     - If **`$newCount === 0`** (last member left): automatically marks the parent `evacuation_records` as `CHECKED_OUT` (`status_id = 6`) AND deletes `unit_allocations` to free the room!
     - If **`$newCount > 0`**: updates `evacuated_count = $newCount` and keeps status `EVACUATED` (`status_id = 4`).
2. **Full Household Check-Out ([CheckoutEvacuationAction.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Evacuations/Actions/CheckoutEvacuationAction.php#L17-L35)):**
   - Marks `evacuation_records.household_status_id = 6` (`CHECKED_OUT`), deletes `unit_allocations` for that `evacuation_id`, and clears `Cache::forget('all_centers_occupancy')`.

---

## 2. Analytics & All Calculations (Formulas, Scoping & SQL)

All analytics are computed **live from `shared_db`** through `AnalyticsController` → `LiveAnalyticsService` → 4 calculators + 2 shared helpers (`AnalyticsDateRange` & `AnalyticsQueryScope`).

### A. Time Window Resolution ([AnalyticsDateRange.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Support/AnalyticsDateRange.php#L50-L82))

Supports `range = 24h | 3d | 7d | all` (or explicit `start_date` / `end_date`):
- **Active Event (`ended_at IS NULL`):**
  $$\text{end} = \text{now()}, \quad \text{start} = \max\big(\text{end} - \text{hours},\; \text{event.started\_at}\big)$$
- **Ended Historical Event (`ended_at IS NOT NULL`):**
  $$\text{end} = \text{event.ended\_at}, \quad \text{start} = \max\big(\text{event.ended\_at} - \text{hours},\; \text{event.started\_at}\big)$$
  *(Smart design: viewing "Last 24 Hours" of a past typhoon automatically shows the **Final 24 Hours of that Event**, not an empty last 24 hours from today!)*
- **`range = all`:** returns `[null, null]` (full duration of the event).

### B. Event-Aware Status Scoping ([AnalyticsQueryScope.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/AnalyticsQueryScope.php#L69-L87))

| Selected Scope | `household_status_id` Included | Why |
| :--- | :--- | :--- |
| **Active Event** (`ended_at IS NULL`) | `4` (`EVACUATED`) only | Shows **real-time headcount currently inside shelters** (checked-out families are excluded). |
| **Ended Event** (`ended_at IS NOT NULL`) | `4` (`EVACUATED`) **and** `6` (`CHECKED_OUT`) | Closing an event transitions families to Checked Out; including both preserves accurate historical totals. |
| **All Events** (`event_id = 'all'`) | `4` (`EVACUATED`) **and** `6` (`CHECKED_OUT`) | Consolidated historical totals across all disasters. |

---

### C. Every Metric & Exact Formula

#### 1. Summary KPIs ([EvacuationMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/EvacuationMetricsCalculator.php#L17-L50))
- **Total Evacuated Households:**
  $$\text{Total Households} = \text{COUNT}(\text{DISTINCT } \text{household\_id})$$
- **Total Physical Evacuees:**
  $$\text{Total Individuals} = \sum \text{evacuated\_count}$$
- **Active Centers:** Number of unique `center_id`s with evacuation records (or total centers if none yet).
- **Average Occupancy Rate (%):**
  $$\text{Avg Occupancy \%} = \begin{cases} \text{round}\!\left(\dfrac{\text{Total Individuals}}{\sum \text{center.capacity}} \times 100,\; 1\right) & \text{if } \sum \text{capacity} > 0 \\ 0 & \text{otherwise} \end{cases}$$

#### 2. Hourly Evacuation Intake Trends ([EvacuationMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/EvacuationMetricsCalculator.php#L52-L85))
Groups admissions into 1-hour buckets using `COALESCE(verified_at, updated_at, created_at)`:
```sql
SELECT DATE_FORMAT(COALESCE(verified_at, updated_at, created_at), '%Y-%m-%d %H:00:00') AS hour_bucket,
       COUNT(*) AS households,
       SUM(evacuated_count) AS individuals
FROM evacuation_records
WHERE event_id = ? AND COALESCE(verified_at, updated_at, created_at) IS NOT NULL
GROUP BY hour_bucket
ORDER BY hour_bucket ASC;
```
- If records span multiple days (`$uniqueDays > 1`), X-axis labels show `"Dec 14, 2:00 PM"`; if single day, `"2:00 PM"`.

#### 3. Center Performance & Alert Thresholds ([EvacuationMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/EvacuationMetricsCalculator.php#L113-L146))
For each center:
$$\text{Utilization \%} = \text{round}\!\left(\dfrac{\text{occupancy}}{\text{capacity}} \times 100,\; 1\right)$$
- **`critical`**: $\text{Utilization \%} \ge 90$
- **`warning`**: $70 \le \text{Utilization \%} < 90$
- **`normal`**: $\text{Utilization \%} < 70$
- Sorted descending by `utilization_pct` so overcrowded shelters appear at the top.

#### 4. Evacuee Demographics & Vulnerability Breakdown ([DemographicMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/DemographicMetricsCalculator.php#L17-L104))
- Loads `EvacuatedMember::with(['member.gender', 'member.vulnerableGroupDetails'])->whereIn('evacuation_id', $evacuationIds)->get()`.
- **Fallback safety:** If an admission has no `evacuated_members` rows (legacy/count-only), falls back to `HouseholdMember::whereIn('household_id', $householdIds)`.
- **Dynamic Age Classification** (`Carbon::parse($member->birth_date)->age`):
  - **Children:** `0–12`
  - **Youth:** `13–17`
  - **Adults:** `18–59`
  - **Elderly:** `60+`
- **Gender:** Counts `male` vs `female` from `genders.gender_key`.
- **Vulnerable Groups:** Iterates each member's pivot records in `member_vulnerable_groups` → `vulnerable_groups` (`elderly`, `children`, `pwd`, `pregnant`, `indigenous`). A single member can belong to multiple groups (e.g., Elderly + PWD).

#### 5. Resource Requests & Center Issues ([OperationsMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/OperationsMetricsCalculator.php#L17-L116))
- **Scoped by Center & Event:** `AnalyticsQueryScope::scopedCenterModelQuery()` filters by `evacuation_center_id` and `created_at` date bounds.
- **Status Distribution:** `GROUP BY status_id` mapped via `resource_request_status` / `center_issue_report_statuses`.
- **Top 5 Requested Resource Types:**
  ```sql
  SELECT
    CASE
      WHEN rrt.type_key = 'other' AND resource_requests.item_name IS NOT NULL AND resource_requests.item_name <> ''
        THEN resource_requests.item_name
      ELSE COALESCE(rrt.type_label, resource_requests.item_name, 'Other')
    END AS resolved_resource_type,
    COUNT(*) AS count,
    SUM(resource_requests.quantity) AS total_qty
  FROM resource_requests
  LEFT JOIN resource_request_types AS rrt ON rrt.type_id = resource_requests.resource_type_id
  GROUP BY resolved_resource_type
  ORDER BY count DESC
  LIMIT 5;
  ```
- **Issue Categories:** `GROUP BY category_id` mapped via `center_issue_categories`.

#### 6. Broadcast & Alert Delivery Metrics ([BroadcastMetricsCalculator.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Analytics/Calculators/BroadcastMetricsCalculator.php#L19-L215))
- **Overall Delivery Rate (%):**
  $$\text{Delivery Rate \%} = \text{round}\!\left(\dfrac{\text{sent} + \text{delivered}}{(\text{sent} + \text{delivered}) + \text{failed}} \times 100,\; 1\right)$$
  *(Excludes still-`pending` / `scheduled` dispatches from the denominator so scheduled future alerts don't artificially drag down delivery rate!)*
- **Per-Channel Success Rate (%):** Same formula computed separately for `sms` (`SmsGate`/`TextBee`) and `push` (`OneSignal`).
- **Channel Reachability Coverage (%):**
  $$\text{SMS Coverage \%} = \text{round}\!\left(\dfrac{\text{Households with non-empty contact\_number}}{\text{Total Registered Households}} \times 100,\; 1\right)$$
  $$\text{Push Coverage \%} = \text{round}\!\left(\dfrac{\text{COUNT(DISTINCT household\_id in device\_tokens)}}{\text{Total Registered Households}} \times 100,\; 1\right)$$
- **Acknowledged Count:** `notification_recipients` where `acknowledged_at IS NOT NULL`.

---

## 3. SMS & Push Notifications (Dispatch, Gateways, Queue & Logs)

### Complete Architecture & Lifecycle

```mermaid
sequenceDiagram
    actor Admin
    participant UI as CreateAlertForm.jsx
    participant Ctrl as NotificationController
    participant Svc as NotificationService
    participant DB as shared_db (MySQL)
    participant Queue as Laravel Queue (jobs)
    participant SMS as SmsGateService (sms-gate.app)
    participant Push as OneSignalService (onesignal.com)

    Admin->>UI: Compose message, audience, channel(s), optional schedule/recurrence
    UI->>Ctrl: POST /api/notifications
    Ctrl->>Svc: dispatch($payload)
    Svc->>DB: Resolve active disaster_event & target household_ids
    Svc->>DB: Transaction: INSERT notifications + bulk INSERT notification_recipients
    alt Scheduled for Future (scheduled_at set)
        Svc->>Queue: SendScheduledNotification::dispatch($notifId)->delay($sendAt)
        Ctrl-->>UI: 201 Created ("Alert scheduled successfully.")
    else Immediate Send
        Svc->>SMS: POST /messages (Basic Auth, E.164 +639... phone)
        SMS-->>Svc: { success, message_id }
        Svc->>DB: INSERT notification_logs (channel=1, status=1/2, external_message_id)
        Svc->>Push: POST /notifications (batch player_ids from device_tokens)
        Push-->>Svc: { success, notification_id }
        Svc->>DB: INSERT notification_logs (channel=2, status=1/2, external_message_id)
        Svc->>DB: UPDATE notifications SET status='sent', last_sent_at=NOW()
        opt Recurring (hourly / daily / weekly / custom)
            Svc->>DB: UPDATE status='scheduled', scheduled_at=$nextRun
            Svc->>Queue: Dispatch next delayed SendScheduledNotification job
        end
        Ctrl-->>UI: 201 Created ("Alert sent successfully.")
    end
```

---

### Key Implementation Details & Code

#### 1. Target Audience Resolution ([NotificationService.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Notifications/Services/NotificationService.php#L232-L255))
- **Specific Evacuation Center:** `Household::whereHas('currentEvacuation', fn($q) => $q->where('center_id', $centerId))`
- **Not Yet Evacuated (`not_evacuated`):** `Household::whereDoesntHave('currentEvacuation')` — ideal for warning families still at home to evacuate!
- **Currently Evacuated (`evacuated`):** `Household::whereHas('currentEvacuation', fn($q) => $q->where('event_id', $eventId))`
- **All Registered Households (`all`):** All non-deleted rows in `households`.

#### 2. Dynamic Message Formatting ([NotificationService.php](file:///c:/CAPSTONE/EvaTrack/app/Domains/Notifications/Services/NotificationService.php#L257-L305))
Automatically appends a structured metadata block to every SMS/Push message:
```text
<Admin's alert directive>

As of Dec 15, 2026, 2:30 PM Announcement
Event: Typhoon Clara
Center: Mambaling Elementary School
http://100.73.14.100:5173/evacuation-centers/EC-2026-9M2PAG
```

#### 3. Philippine Phone Normalization ([PhoneNumber.php](file:///c:/CAPSTONE/EvaTrack/app/Support/PhoneNumber.php#L47-L61))
Before calling any SMS gateway, `PhoneNumber::toE164()` normalizes `09171234567`, `639171234567`, or `9171234567` into strict E.164 format **`+639171234567`**.

#### 4. Swappable Gateways (SOLID Dependency Inversion)
`NotificationService` depends on `SmsGatewayInterface` and `PushGatewayInterface` (bound in `AppServiceProvider`):
- **SMS (`SmsGateService.php`):**
  ```php
  $response = Http::withBasicAuth($this->username, $this->password)
      ->acceptJson()->asJson()->timeout($this->timeout)
      ->post("{$this->baseUrl}{$this->messagePath}", [
          'textMessage'  => ['text' => $message],
          'phoneNumbers' => $normalized, // E.164 array
      ]);
  ```
  *(Includes automatic backward-compatibility retry using `'message'` key if an older Android SMS Gateway APK rejects `'textMessage'`. Also supports `TextBeeService` via config driver switch!)*
- **Push (`OneSignalService.php`):**
  - Fetches all `player_id`s from `device_tokens` for the target `household_id`s in **one query** and sends a **single batched API request** to `POST https://onesignal.com/api/v1/notifications` with `include_subscription_ids` + `include_aliases` (falling back automatically to legacy `include_player_ids` if needed).
  - Groups tokens by `household_id` and records 1 audit row per household in `notification_logs`.

#### 5. Scheduled & Recurring Job Execution ([SendScheduledNotification.php](file:///c:/CAPSTONE/EvaTrack/app/Jobs/SendScheduledNotification.php#L20-L94))
- Checks `status === 'scheduled'` (so cancelled broadcasts are skipped immediately).
- Checks if `now()->isAfter($notification->recurrence_end_at)` → marks `status = 'completed'` and stops.
- **Re-evaluates `resolveRecipients()` live** on every scheduled run so households that evacuated or registered *after* the schedule was created still receive the alert, and inserts any new rows into `notification_recipients`.
- Chains the next delayed job (`+1 hour`, `+1 day`, `+1 week`, or `+N minutes` for `custom` intervals stored in `feed_payload_json`).

---

## 4. Reports Export & Cross-System API Communication (EvaTrack ↔ SafeTrack)

EvaTrack supports **two report channels** powered by the exact same `AnalyticsExportService` and `ExportResponseRenderer`:
1. **Internal EvaTrack Staff Downloads** (`/api/analytics/export/*` — authenticated via Laravel Sanctum cookie/bearer token; streams PDF or CSV directly as a `Blob`).
2. **External Partner System API** (`/api/v1/external/reports/*` — used by **SafeTrack** and **ResQperation** to request official BDRRMC Evacuation Operations Reports from EvaTrack over HTTP).

### Cross-System Sequence Diagram (SafeTrack ↔ EvaTrack)

```mermaid
sequenceDiagram
    actor STAdmin as SafeTrack Admin (Browser)
    participant ST as SafeTrack Backend\n(EvaTrackReportService)
    participant MW as EvaTrack Middleware\n(ValidateExternalApiKey + Throttle 30/min)
    participant Ext as EvaTrack ExternalReportController
    participant Svc as AnalyticsExportService + DomPDF/CSV
    participant Disk as Storage Disk (local / s3)

    Note over STAdmin,Ext: Phase 1 — Populate Modal Dropdowns Dynamically
    STAdmin->>ST: Open "Request EvaTrack Report" Modal
    ST->>MW: GET /api/v1/external/reports/options\nHeader: X-API-KEY: evatrack_live_sec_...
    MW->>Ext: hash_equals() valid ✓
    Ext-->>ST: 200 JSON { events[], centers[], sitios[], sections[I..VII], formats[] }
    ST-->>STAdmin: Render Event, Center, Sitio & 7 Findings checkboxes

    Note over STAdmin,Disk: Phase 2 — Generate Report & Return Expiring Signed URL
    STAdmin->>ST: Submit { event_id, center_id, sitio_id, sections[], format: "pdf", partner_reference }
    ST->>MW: POST /api/v1/external/reports/generate\nHeader: X-API-KEY: evatrack_live_sec_...
    MW->>Ext: Validated ✓
    Ext->>Svc: buildExternalGeneralReport() -> DomPDF render (A4 Landscape)
    Ext->>Disk: Save reports/evatrack_general_YYYYMMDD_HHMMSS_xxxx.pdf
    Ext-->>ST: 200 JSON { download_url (inline, signed 30m), attachment_url (download=1, signed 30m), file_name }
    ST-->>STAdmin: Show Preview (iframe / new tab) & Download buttons

    Note over STAdmin,Disk: Phase 3 — Direct Signed Browser Download (Zero API Key Exposure!)
    STAdmin->>Ext: GET /api/v1/external/reports/download/{filename}?expires=...&signature=...
    Ext->>Ext: Laravel 'signed' middleware verifies HMAC signature & expiry + basename() check
    Ext->>Disk: Stream file (inline PDF preview or attachment download)
    Ext-->>STAdmin: application/pdf or text/csv (Cache-Control: private, max-age=1800)
```

---

### Why This Cross-System API Design Is Secure & Production-Grade

1. **Timing-Attack-Safe API Key Authentication ([ValidateExternalApiKey.php](file:///c:/CAPSTONE/EvaTrack/app/Http/Middleware/ValidateExternalApiKey.php#L14-L28)):**
   ```php
   $providedKey = $request->header('X-API-KEY');
   $validKey    = env('EXTERNAL_SYSTEM_API_KEY');

   if (!$providedKey || !hash_equals((string) $validKey, (string) $providedKey)) {
       return response()->json([
           'status'  => 'error',
           'message' => 'Unauthorized: Invalid or missing X-API-KEY header.',
       ], 401);
   }
   ```
   - Protected by **`throttle:30,1`** (max 30 requests/minute per client) in [routes/api.php](file:///c:/CAPSTONE/EvaTrack/routes/api.php#L299-L312).
2. **Server-to-Server Key Isolation + 30-Minute Signed URLs ([ExternalReportController.php](file:///c:/CAPSTONE/EvaTrack/app/Http/Controllers/API/External/ExternalReportController.php#L156-L190)):**
   - SafeTrack's browser **never sees `EVATRACK_API_KEY`**! Only SafeTrack's Laravel backend (`EvaTrackReportService`) attaches `X-API-KEY` when calling `POST /api/v1/external/reports/generate`.
   - EvaTrack renders the PDF or CSV, saves it to `Storage::disk($disk)` (`local` or `s3`), and returns two **30-minute cryptographically signed URLs**:
     - `download_url`: serves `Content-Disposition: inline` (browser PDF preview / iframe)
     - `attachment_url`: includes `download=1` → serves `Content-Disposition: attachment` (forced file save)
   - The download route (`GET /api/v1/external/reports/download/{filename}`) uses Laravel's built-in `signed` middleware (verifies HMAC signature + expiration timestamp) AND sanitizes `$safeName = basename($filename)` to block directory traversal (`../`) attacks.
3. **3 Delivery Formats on One Endpoint (`ExternalReportController::generate`):**
   - `format=json` *(default)*: Returns structured analytics JSON directly in the HTTP 200 body.
   - `format=pdf`: Renders the 7-section official BDRRMC Evacuation Operations Report (`exports.general` Blade template via DomPDF, A4 Landscape, Barangay Mambaling header + RA 10173 Data Privacy footer) and returns signed URLs.
   - `format=csv`: Streams UTF-8 BOM (`\xEF\xBB\xBF`) CSV via `fputcsv`, stores to disk, and returns a signed download URL.

### Exact Partner API Endpoints & Example Payloads

| Method | Endpoint | Auth Middleware | Purpose |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/external/reports/options` | `external.api.key`, `throttle:30,1` | Dynamic events, centers, sitios, and sections (`I–VII`) for SafeTrack's modal |
| `GET` / `POST` | `/api/v1/external/reports` or `/reports/generate` | `external.api.key`, `throttle:30,1` | Generates JSON data or signed PDF/CSV download links |
| `GET` | `/api/v1/external/reports/download/{filename}` | `signed` *(no API key needed)* | Streams the generated PDF/CSV cleanly to the user's browser for 30 minutes |

**Example Request (SafeTrack `EvaTrackReportService::generateGeneralPdfReport()` → EvaTrack):**
```http
POST /api/v1/external/reports/generate HTTP/1.1
Host: 127.0.0.1:9000
Accept: application/json
Content-Type: application/json
X-API-KEY: evatrack_live_sec_9a87f12bc34de56f

{
  "report_type": "general",
  "format": "pdf",
  "event_id": "EVT-20261213-PP4G2E",
  "center_id": "all",
  "sitio_id": "all",
  "sections": ["overview", "centers", "demographics", "dromic", "resources", "issues", "broadcasts"],
  "partner_reference": "ST-2026-001"
}
```

**Example Response (EvaTrack → SafeTrack):**
```json
{
  "status": "success",
  "message": "Report generated successfully.",
  "report_type": "general",
  "format": "pdf",
  "file_name": "evatrack_general_20261215_143012_aBcDeFgH.pdf",
  "download_url": "http://127.0.0.1:9000/api/v1/external/reports/download/evatrack_general_20261215_143012_aBcDeFgH.pdf?expires=1797318012&signature=...",
  "attachment_url": "http://127.0.0.1:9000/api/v1/external/reports/download/evatrack_general_20261215_143012_aBcDeFgH.pdf?download=1&expires=1797318012&signature=...",
  "expires_at": "2026-12-15T15:00:12+08:00",
  "expires_in_minutes": 30
}
```

**SafeTrack Calling Code ([EvaTrackReportService.php](file:///c:/CAPSTONE/CapstoneProject.2/app/Services/EvaTrackReportService.php#L128-L171)):**
```php
$response = Http::acceptJson()
    ->connectTimeout(3)
    ->timeout(20)
    ->withHeaders(['X-API-KEY' => $apiKey])
    ->post($endpoint, $payload);

return [
    'download_url'   => $this->resolveDownloadUrl($response->json('download_url'), $baseUrl),
    'attachment_url' => $this->resolveDownloadUrl($response->json('attachment_url'), $baseUrl),
    'format'         => strtoupper($format),
    'file_name'      => $response->json('file_name'),
];
```

---

## 5. Capstone Defense Q&A Cheat Sheet

| Question | Crisp Answer |
| :--- | :--- |
| **"How do you prevent duplicate admissions or a person checking into two shelters at once?"** | Both QR and Manual actions run inside a `DB::transaction()`. `getEvacuatedCenterIdsForMembers()` queries active `evacuation_records` (`status = 4`, `ended_at IS NULL`) joined to `evacuated_members`. If any member is at another center, it throws `MembersAlreadyEvacuatedException`. If the household is already at the *same* center (staggered arrival), it appends only new members and updates `evacuated_count`. |
| **"How do you protect SafeTrack census data from being accidentally edited in EvaTrack?"** | Census households from SafeTrack carry the `HH-` prefix, while EvaTrack provisional walk-ins get `NHH-`. Both the backend (`HouseholdController` / `HouseholdMemberController` returning `403`) and frontend hide edit/delete/add-member actions for `HH-` households while still allowing check-in/check-out. |
| **"Why don't analytics numbers drop to 0 when a disaster event ends?"** | `AnalyticsQueryScope::applyAnalyticsStatusFilter()` checks `event.ended_at`. Active events count only `EVACUATED (4)` for live headcounts; ended events automatically include both `EVACUATED (4)` and `CHECKED_OUT (6)`, and `AnalyticsDateRange` anchors `24h/3d/7d` windows to `event.ended_at`. |
| **"How are SMS and Push failures tracked and how does recurring scheduling work?"** | Every SMS attempt (`SmsGateService`) and Push batch (`OneSignalService`) writes a row to `notification_logs` with `channel_id`, `status_id` (`sent` vs `failed`), and `external_message_id`. Scheduled/recurring alerts run via Laravel's `SendScheduledNotification` queued job, which re-queries live recipients each run and chains the next delayed job until `recurrence_end_at`. |
| **"Why does SafeTrack get a signed `download_url` instead of calling EvaTrack directly from the browser with the API key?"** | Keeping `X-API-KEY` strictly server-to-server (`EvaTrackReportService` → `ValidateExternalApiKey` using `hash_equals()`) prevents leaking the API key in browser DevTools. Returning a 30-minute HMAC-signed URL lets SafeTrack embed/download the PDF directly in the user's browser securely without exposing credentials. |
