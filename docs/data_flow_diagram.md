# EvaTrack – Data Flow Diagrams & External Systems Integration

**Project Title:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Proponents:** Klint M. Ruales, Danica Gelbolingo, Anna Rhea Villadolid, Vhenz Cernal  
**Date:** December 2026 (Version 2.0 – Verified Against Production Codebase)

Render these diagrams using [Mermaid Live Editor](https://mermaid.live), GitHub Markdown viewer, or your IDE's Markdown preview.

---

## 1. Architectural System Context & Scope

**EvaTrack** is a web-based barangay evacuation management platform (Barangay Mambaling, Cebu City) built with a **React** frontend and **Laravel REST API** backend. It operates within a tri-platform barangay disaster management ecosystem connected via a **shared MySQL database (`shared_db`)**, **inter-system Report APIs**, and **SMS/Push messaging gateways**:

1. **EvaTrack (Central System):** Authentication & OTP password recovery, non-destructive user archiving & restoration, evacuation center & unit/room management (with active/disabled status controls), QR/manual/walk-in household admission & checkout, normalized resource requests, center issue tracking with media attachments, immediate/scheduled/recurring SMS & Push alert broadcasting, live public evacuation portal (5-second silent polling of active centers), and event-scoped JSON/PDF analytics.
2. **SafeTrack (External Partner System – Demographics & External Reporting):** Maintains pre-registered resident census profiles (`households`, `household_members`, `addresses`, `vulnerable_groups`) in `shared_db` for EvaTrack intake verification, and consumes EvaTrack's External Report API (`GET /api/v1/external/reports` & `POST /api/v1/external/reports/generate`) for structured JSON summaries and signed PDF reports.
3. **ResQperation (External Partner System – Disaster Lifecycle & Logistics):** Manages the authoritative `disaster_events` lifecycle (`started_at`, `ended_at`) in `shared_db`, validates and updates fulfillment status on EvaTrack's `resource_requests`, and complements emergency alert broadcasting.
4. **SMS Gateway (`SmsGatewayInterface` — Android SMS Gateway `sms-gate.app` / TextBee):** Switchable SMS dispatch layer (`SMS_DRIVER=smsgate` or `textbee`) delivering emergency SMS broadcasts and 6-digit password reset OTPs directly to resident and staff mobile phones.
5. **OneSignal Push Gateway (`PushGatewayInterface` — `OneSignalService`):** Mobile push notification gateway delivering alerts to registered household `device_tokens` (`player_id` / subscription IDs).
6. **Household / Resident (End Beneficiaries):** Accesses the **Public Evacuation Center Portal** & **Landing** (without login) to view live active center vacancies and OSRM road directions, presents SafeTrack QR codes or registers as walk-ins during intake, and receives SMS & Push advisories.
7. **System Operators:**
   - **Super Admin (`super_admin`):** Exclusively registers new staff accounts (`POST /api/users`), manages user roles, and archives/restores accounts (`Active Personnel` / `Archived` tabs).
   - **Evacuation Admin (`evac_admin`):** Accesses the operational dashboard, manages personnel assignments and account archiving/restoration, creates/updates/enables/disables evacuation centers and units, monitors resource requests and center issues, broadcasts SMS & Push alerts, and views/exports reports & analytics.
   - **Evacuation Personnel (`evac_personnel`):** Stationed at an assigned active center; accesses the dashboard, performs household admission (QR scan, manual lookup, on-site walk-in registration), allocates units/rooms, processes checkout, creates & views normalized resource requests, and creates/updates/deletes center issue reports.

> **Operational Scope Note:** EvaTrack operates strictly at the **Barangay level** (Barangay Mambaling BDRRMC, Cebu City).

---

## 2. Level 0: Context Diagram

The Level 0 Context Diagram illustrates EvaTrack (`0.0`) as a single central system interacting with all internal operators, public residents, external partner systems, and messaging gateways.

```mermaid
flowchart LR

    %% ── Internal Operators (Left) ──
    subgraph GRP_INTERNAL["System Operators"]
        SA["Super Admin\n(User Governance)"]
        EA["Evacuation Admin\n(Barangay Camp Operations Lead)"]
        EP["Evacuation Personnel\n(Assigned Center Desk Staff)"]
    end

    %% ── Central System ──
    SYS(["0.0 EvaTrack System\n(Barangay Evacuation Management Platform)"])

    %% ── External Systems & Gateways (Right) ──
    subgraph GRP_EXTERNAL["Integrated Platforms & Gateways"]
        ST["SafeTrack Platform\n(Household Census & External Reports Consumer)"]
        RQ["ResQperation Platform\n(Disaster Events & Resource Fulfillment)"]
        SMS["SMS Gateway\n(Android SMS Gateway / TextBee)"]
        OS["OneSignal Gateway\n(Mobile Push Notification API)"]
        MAIL["SMTP Mail Service\n(Email OTP Recovery)"]
    end

    HH["Household / Resident\n(Public Beneficiaries)"]

    %% ── Super Admin Flows ──
    SA -->|"Login, create staff accounts,\narchive & restore users"| SYS
    SYS -->|"Session cookie, active & archived\nuser rosters"| SA

    %% ── Evacuation Admin Flows ──
    EA -->|"Login, assign personnel, manage centers\n& units (enable/disable), broadcast alerts,\nfilter & export reports"| SYS
    SYS -->|"Dashboard KPIs, occupancy alerts,\nresource & issue tracking, broadcast\nmetrics, JSON/PDF reports"| EA

    %% ── Evacuation Personnel Flows ──
    EP -->|"Login, QR scan / manual lookup / walk-in\nregistration, admit & checkout, assign rooms,\ncreate resource requests, manage center issues"| SYS
    SYS -->|"Verified household rosters, auto Child/Senior\nvulnerability flags, unit availability,\nrequest & issue statuses"| EP

    %% ── SafeTrack Integration Flows ──
    ST -->|"Shared DB household census, addresses,\nmember rosters & vulnerability tags"| SYS
    ST -->|"External Report API request\n(X-API-KEY: JSON or PDF)"| SYS
    SYS -->|"Evacuation operations, resource requests,\ncenter issues JSON & signed PDF URLs"| ST

    %% ── ResQperation Integration Flows ──
    RQ -->|"Active/ended disaster events (shared_db),\nresource request status updates"| SYS
    SYS -->|"Normalized resource requests\n(shared_db: resource_requests)"| RQ

    %% ── Alert & OTP Gateways ──
    SYS -->|"Emergency SMS alerts & 6-digit OTPs"| SMS
    SMS -->|"Cellular SMS delivery"| HH
    SYS -->|"Push payloads & device subscription IDs"| OS
    OS -->|"Mobile push alert delivery"| HH
    SYS -->|"6-digit Email OTP recovery codes"| MAIL

    %% ── Household / Resident Flows ──
    HH -->|"Open Public Portal (5s auto-refresh),\npresent SafeTrack QR / ID or walk-in info"| SYS
    SYS -->|"Active shelter map, live occupancy,\nOSRM route guidance, admission confirmation"| HH

    %% ── Styling ──
    classDef operatorNode fill:#1e40af,stroke:#1d4ed8,stroke-width:2px,color:#fff,font-weight:bold
    classDef systemNode   fill:#0f766e,stroke:#0d9488,stroke-width:3px,color:#fff,font-weight:bold
    classDef partnerNode  fill:#7c3aed,stroke:#6d28d9,stroke-width:2px,color:#fff,font-weight:bold
    classDef recipNode    fill:#b45309,stroke:#d97706,stroke-width:2px,color:#fff,font-weight:bold

    class SA,EA,EP operatorNode
    class SYS systemNode
    class ST,RQ,SMS,OS,MAIL partnerNode
    class HH recipNode
```

---

## 3. Level 1: Data Flow Diagram (Core Processes & Data Stores)

The Level 1 DFD decomposes EvaTrack into its **10 core functional processes** (`1.0`–`10.0`), aligned directly with the system's domain services, controllers, and shared MySQL data stores (`D1`–`D9`).

```mermaid
flowchart TB

    %% ── External Entities ──
    SA["Super Admin"]:::extNode
    EA["Evacuation Admin"]:::extNode
    EP["Evacuation Personnel"]:::extNode
    HH["Household / Resident"]:::extNode
    ST["SafeTrack System"]:::extNode
    RQ["ResQperation System"]:::extNode
    GW["SMS Gateway & OneSignal\n(+ Email OTP)"]:::extNode

    %% ── Core Processes ──
    P1(("1.0 Authenticate &\nOTP Recovery")):::procNode
    P2(("2.0 User Management,\nArchive & Assignment")):::procNode
    P3(("3.0 Evacuation Center &\nUnit Management")):::procNode
    P4(("4.0 Household Verification,\nWalk-In & Admission")):::procNode
    P5(("5.0 Room Allocation &\nEvacuee Checkout")):::procNode
    P6(("6.0 Normalized Resource\nRequests")):::procNode
    P7(("7.0 Center Issue\nReporting & Triage")):::procNode
    P8(("8.0 SMS & Push\nAlert Broadcasting")):::procNode
    P9(("9.0 Reports, Analytics &\nExternal Report API")):::procNode
    P10(("10.0 Public Portal\nLive Shelter Feed")):::procNode

    %% ── Data Stores (Shared MySQL: shared_db) ──
    D1[("D1: Users, Roles &\nCenter Assignments")]:::storeNode
    D2[("D2: Evacuation Centers,\nUnits & Allocations")]:::storeNode
    D3[("D3: Disaster Events")]:::storeNode
    D4[("D4: Households, Members\n& Vulnerability Tags")]:::storeNode
    D5[("D5: Evacuation Records &\nEvacuated Members")]:::storeNode
    D6[("D6: Resource Requests &\nRequest Types")]:::storeNode
    D7[("D7: Center Issue Reports\n& Media Attachments")]:::storeNode
    D8[("D8: Notifications, Recipients,\nLogs & Device Tokens")]:::storeNode

    %% ── 1.0 Authentication & OTP ──
    SA & EA & EP -->|"Login / Forgot Password OTP"| P1
    P1 <-->|"Verify active user / reset password"| D1
    P1 -->|"Send SMS / Email OTP"| GW

    %% ── 2.0 User Management ──
    SA -->|"Create user, archive & restore"| P2
    EA -->|"Assign personnel, archive & restore"| P2
    P2 <-->|"Update users, soft deletes & assignments"| D1
    D2 -.->|"Active centers list"| P2

    %% ── 3.0 Centers & Units ──
    EA -->|"Create/edit/enable-disable centers & units"| P3
    EP -->|"Manage assigned center units"| P3
    P3 <-->|"Persist centers, units & status"| D2

    %% ── 4.0 Household Verification, Walk-In & Admission ──
    ST -->|"Master census & demographics"| D4
    RQ -->|"Active/ended disaster events"| D3
    HH -->|"Present QR / ID or walk-in info"| EP
    EP -->|"QR scan, manual lookup, or walk-in intake"| P4
    D4 <-->|"Lookup / create walk-in household & members"| P4
    D3 -.->|"Active disaster event scope"| P4
    P4 -->|"Record admission & evacuees"| D5
    P4 -->|"Increment center occupancy"| D2

    %% ── 5.0 Room Allocation & Checkout ──
    EP -->|"Assign unit/room or process checkout"| P5
    P5 <-->|"Allocate / release unit slots"| D2
    P5 <-->|"Update household status (Evacuated / Returned)"| D5

    %% ── 6.0 Resource Requests ──
    EP -->|"Submit normalized resource request"| P6
    EA -->|"Monitor resource requests"| P6
    P6 <-->|"Save / query requests & types"| D6
    P6 <-->|"Sync fulfillment status"| RQ

    %% ── 7.0 Center Issues ──
    EP & EA -->|"Create, update status, or delete issue"| P7
    P7 <-->|"Store issues, statuses & uploads"| D7

    %% ── 8.0 SMS & Push Broadcasts ──
    EA -->|"Compose immediate / scheduled / recurring alert"| P8
    D4 & D5 -.->|"Resolve target households"| P8
    P8 <-->|"Store notifications, recipients & logs"| D8
    P8 -->|"Dispatch SMS & Push payloads"| GW
    GW -->|"Deliver SMS & Push alerts"| HH

    %% ── 9.0 Reports, Analytics & External API ──
    EA -->|"Filter by Event, Center & Time Range;\nExport PDF/JSON"| P9
    ST -->|"External Report API (X-API-KEY)"| P9
    D2 & D3 & D4 & D5 & D6 & D7 & D8 -.->|"Aggregate KPIs, demographics,\noperations, issues & broadcasts"| P9
    P9 -->|"Dashboard analytics & PDF downloads"| EA
    P9 -->|"Structured JSON & signed PDF URLs"| ST

    %% ── 10.0 Public Portal Live Feed ──
    HH -->|"View Landing & Public Portal (5s polling)"| P10
    D2 & D3 -.->|"Read active centers only (exclude disabled)\n& active disaster events"| P10
    P10 -->|"Live shelter vacancies, map pins & routes"| HH

    classDef extNode fill:#1e40af,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#d97706,stroke:#b45309,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef storeNode fill:#0f766e,stroke:#0d9488,stroke-width:2px,color:#ffffff,font-weight:bold
```

---

## 4. Sub-Process Functional Specifications

### 1.0 Authenticate & OTP Password Recovery
- **Backend Components:** `AuthController`, `ForgotPasswordController`, `PasswordResetOtpService`, `PhoneNumber`, `SmsGatewayInterface`.
- **Purpose:** Authenticates staff via `POST /api/login` using rate-limited (`throttle:6,1`) Bcrypt verification and `HttpOnly` Sanctum session cookies, blocks archived (`deleted_at IS NOT NULL`) accounts, and handles 4-step Forgot Password recovery (account lookup → 6-digit SMS/Email OTP → OTP verification → password reset + token revocation).
- **Data Stores:** `D1`.

### 2.0 User Management, Archiving & Personnel Assignment
- **Backend Components:** `UserController`, `UserService`, `EloquentUserRepository`.
- **Purpose:** Restricts account creation (`POST /api/users`) exclusively to `super_admin`. Allows `super_admin` and `evac_admin` to view **Active Personnel** and **Archived** tabs, assign personnel to active evacuation centers, archive accounts non-destructively (soft delete, active assignment relief, token revocation), and restore archived accounts.
- **Data Stores:** `D1`, `D2`.

### 3.0 Evacuation Center & Unit / Room Management
- **Backend Components:** `EvacuationCenterController`, `AccommodationUnitController`, `DeleteEvacuationCenterAction`.
- **Purpose:** Manages barangay shelter profiles (name, GPS coordinates, OSM address, capacity) and accommodation units/rooms. Supports non-destructive **Active / Disabled** (`active` / `inactive`) toggles—preventing disabling while active evacuations exist and locking center detail views while disabled.
- **Data Stores:** `D2`.

### 4.0 Household Verification, Walk-In Registration & Admission
- **Backend Components:** `EvacuationController`, `EvacuationService`, `HouseholdController`, `HouseholdMemberController`.
- **Purpose:** Verifies arriving families against SafeTrack records in `shared_db` via **QR Code Scan** or **Manual Lookup**, or registers unregistered walk-in families via the **On-Site Walk-In Registration** modal (with automatic **Child `< 18`** and **Senior `60+`** vulnerability tagging and **Male → Pregnant disabled** validation). Records event-scoped admission (`household_status_id = 2`, Evacuated) and updates occupancy.
- **Data Stores:** `D2`, `D3`, `D4`, `D5`.

### 5.0 Room Allocation & Evacuee Checkout
- **Backend Components:** `UnitAllocationController`, `EvacuationController::checkout`, `EvacuationService`.
- **Purpose:** Assigns admitted households to available rooms/units, tracks individual member statuses, and processes departure checkouts (`household_status_id = 6`, Returned), releasing room slots and decrementing center occupancy automatically.
- **Data Stores:** `D2`, `D5`.

### 6.0 Normalized Resource Requests
- **Backend Components:** `ResourceRequestController`, `ResourceRequestService`, `ResourceRequestType`.
- **Purpose:** Standardizes supply and personnel requisitions (`REQ-YYYY-XXXXXX`) backed by `resource_request_types` (`type_key`, `type_label`, `category`, `resource_type` plus `"Other"` custom specification) and exposes them in `shared_db` for ResQperation validation and fulfillment tracking.
- **Data Stores:** `D6`.

### 7.0 Center Issue Reporting & Triage
- **Backend Components:** `CenterIssueReportController`, `CenterIssueReportService`.
- **Purpose:** Logs facility, health, safety, and incident reports (`CIR-YYYY-XXXXXX`) with severity levels (`low`, `medium`, `high`, `critical`), multi-file photo/video uploads, Board/List status transitions (`open`, `in_progress`, `resolved`, `closed`), and issue deletion.
- **Data Stores:** `D7`, `D1`.

### 8.0 SMS & Push Alert Broadcasting
- **Backend Components:** `NotificationController`, `NotificationService`, `SmsGateService` / `TextBeeService` (`SmsGatewayInterface`), `OneSignalService` (`PushGatewayInterface`), `SendScheduledNotification` job.
- **Purpose:** Dispatches immediate, scheduled, or recurring (hourly, daily, weekly, custom interval) emergency advisories targeted to All Households, Non-Evacuated Households, or specific evacuation centers over SMS and Push channels, recording per-recipient logs and acknowledgments.
- **Data Stores:** `D4`, `D5`, `D8`.

### 9.0 Reports, Analytics & External Report API
- **Backend Components:** `AnalyticsController`, `AnalyticsExportController`, `ExternalReportController`, `LiveAnalyticsService` (delegating to `EvacuationMetricsCalculator`, `DemographicMetricsCalculator`, `OperationsMetricsCalculator`, `BroadcastMetricsCalculator`), `AnalyticsExportService`, `ExportResponseRenderer`.
- **Purpose:** Computes event-, center-, and rolling-window-scoped (`24h` / `3d` / `7d` / `Full Duration`) analytics including **Emergency Broadcasts & Alert Delivery**, exports 7 in-app PDF/JSON reports, and serves SafeTrack's External Report API (`GET /api/v1/external/reports` & `POST /api/v1/external/reports/generate`) with structured operational records (household evacuation operations, resource requests, center issues) and 30-minute cryptographically signed PDF URLs (`download_url` inline preview + `attachment_url` attachment download).
- **Data Stores:** `D2`, `D3`, `D4`, `D5`, `D6`, `D7`, `D8`.

### 10.0 Public Portal Live Shelter Feed
- **Backend & Frontend Components:** `EvacuationCenterController::publicIndex`, `GetPublicCenterStatsAction`, `EvacuationEventController::activePublic`, `usePublicEvacuationFeed.ts`, `Landing.jsx`, `PublicPortal.jsx`.
- **Purpose:** Provides unauthenticated residents with live active disaster banners, active-only evacuation centers (excluding `inactive`/disabled centers), real-time occupancy status, and OSRM driving/walking road routes refreshed silently every **5 seconds** via React Query polling.
- **Data Stores:** `D2`, `D3`.

---

## 5. System Data Store Dictionary (`shared_db`)

| Data Store | Primary Tables | Key Fields | Functional Purpose |
| :--- | :--- | :--- | :--- |
| **D1: Users, Roles & Center Assignments** | `users`, `roles`, `center_personnel_assignments`, `user_notifications` | `user_id` (PK), `role_id` (FK), `assigned_center_id` (FK), `deleted_at` | Stores staff credentials, RBAC roles, active/archived state, station assignment history, and in-app staff notifications. |
| **D2: Evacuation Centers, Units & Allocations** | `evacuation_centers`, `center_occupancies`, `accommodation_units`, `accommodation_types`, `unit_allocations` | `evacuation_center_id` (PK), `status` (`active`/`inactive`), `capacity`, `unit_id` (PK), `allocation_id` (PK) | Maintains shelter locations, active/disabled status, live occupancy counters, room inventory, and family room allocations. |
| **D3: Disaster Events** | `disaster_events`, `disaster_types`, `severity_levels`, `disaster_event_types` | `event_id` (PK), `started_at`, `ended_at`, `severity_id` (FK) | Authoritative disaster lifecycle records managed by ResQperation and consumed by EvaTrack for event-scoped intake and analytics. |
| **D4: Households, Members & Vulnerability Tags** | `households`, `household_members`, `addresses`, `barangays`, `sitios`, `puroks`, `member_vulnerable_groups`, `vulnerable_groups` | `household_id` (PK), `member_id` (PK), `birth_date`, `gender_id`, `contact_number` | Master SafeTrack demographic records plus walk-in households registered on-site in EvaTrack. |
| **D5: Evacuation Records & Evacuated Members** | `evacuation_records`, `evacuated_members`, `household_statuses` | `evacuation_id` (PK), `event_id` (FK), `household_id` (FK), `center_id` (FK), `household_status_id` (`2`=Evacuated, `6`=Returned) | Tracks per-event admissions, verified headcounts, individual evacuated members, and checkout completions. |
| **D6: Resource Requests & Request Types** | `resource_requests`, `resource_request_types`, `resource_request_status`, `urgency_levels` | `request_id` (PK), `type_key`, `type_label`, `category`, `resource_type`, `quantity`, `status_id` (FK) | Stores normalized center supply/personnel requests synchronized with ResQperation. |
| **D7: Center Issue Reports & Attachments** | `center_issue_reports`, `center_issue_categories`, `center_issue_report_statuses` | `report_id` (PK), `evacuation_center_id` (FK), `category_id` (FK), `severity_id` (FK), `status_id` (FK), `attachment_path` | Logs in-center facility, health, and safety incidents with photo/video evidence and resolution statuses. |
| **D8: Notifications, Logs & Device Tokens** | `notifications`, `notification_recipients`, `notification_logs`, `notification_channels`, `notification_statuses`, `recurrence_types`, `device_tokens` | `notif_id` (PK), `channel`, `target_filter`, `is_recurring`, `external_message_id`, `player_id` | Stores broadcast messages, schedules, target recipients, per-channel delivery outcomes, and OneSignal device tokens. |

---

## 6. External Entities & Interface Protocols

| Entity Name | Classification | Direction | Data Transferred | Protocol / Mechanism |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin** | Internal Operator | In / Out | In: Staff account creation, archive/restore.<br>Out: Active & archived personnel lists. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Evacuation Admin** | Internal Operator | In / Out | In: Center/unit setup, enable/disable toggles, personnel assignments, alert broadcasts, report export filters.<br>Out: Live dashboard KPIs, operational tracking, broadcast analytics, PDF/JSON reports. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Evacuation Personnel** | Internal Operator | In / Out | In: QR/manual/walk-in intake, admissions, room allocations, checkouts, resource requests, center issues.<br>Out: Household rosters, unit slots, request/issue statuses. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Household / Resident** | Public Beneficiary | In / Out | In: Public portal queries, QR/ID presentation.<br>Out: Active shelter availability (5s polling), OSRM directions, SMS & Push alerts. | Public HTTPS REST API + Cellular SMS + Mobile Push |
| **SafeTrack Platform** | Partner System | Bidirectional | Shared DB: Household census & demographics.<br>API: External report requests → JSON records & signed PDF preview/download URLs. | Shared MySQL (`shared_db`) + REST API (`X-API-KEY` + Signed URLs) |
| **ResQperation Platform** | Partner System | Bidirectional | Shared DB: Disaster events lifecycle (inbound) & normalized resource requests / fulfillment statuses (bidirectional). | Shared MySQL (`shared_db`) |
| **SMS Gateway (`sms-gate.app` / TextBee)** | Delivery Service | Outbound | Out: E.164 phone numbers, alert text or 6-digit OTP.<br>In: Gateway message ID & acceptance status. | REST API (Basic Auth for `sms-gate.app` / `x-api-key` for TextBee) |
| **OneSignal Gateway** | Delivery Service | Outbound | Out: App ID, player/subscription IDs, alert title/body & portal link.<br>In: Notification ID & delivery response. | REST API v1 (`Basic API Key`) |

---

## 7. Key System Sequence Workflows

### 7.1 Household Verification, Walk-In Intake & Room Assignment

```mermaid
sequenceDiagram
    autonumber
    actor Resident as Household / Resident
    actor Staff as Evacuation Personnel
    participant UI as EvaTrack React Frontend
    participant API as EvaTrack Laravel API
    participant DB as Shared MySQL (shared_db)

    Resident->>Staff: Presents SafeTrack QR code, name/ID, or arrives as walk-in
    Staff->>UI: Scans QR, searches manually, or opens On-Site Walk-In modal
    alt Registered SafeTrack Household
        UI->>API: POST /api/evacuations/process-scan or verify-manual
        API->>DB: Query households, household_members, vulnerable_groups
        DB-->>API: Household roster & vulnerability profile
        API-->>UI: Display roster with arrival checkboxes
    else Unregistered Walk-In Household
        UI->>UI: Auto-tag Child (<18) & Senior (60+), disable Male->Pregnant
        UI->>API: POST /api/households (create walk-in household & members)
        API->>DB: Insert households, household_members, member_vulnerable_groups
    end
    Staff->>UI: Confirm arriving members & click Admit Household
    UI->>API: POST /api/evacuations/admit
    API->>DB: Insert evacuation_records (status=2), evacuated_members, increment occupancy
    API-->>UI: 201 Created (Admitted)
    Staff->>UI: Assign household to an available room/unit
    UI->>API: POST /api/units/{unitId}/allocations
    API->>DB: Insert unit_allocations
    API-->>UI: Allocation confirmed
```

### 7.2 Multi-Channel Emergency Broadcast (`SmsGatewayInterface` + `PushGatewayInterface`)

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Evacuation Admin
    participant API as NotificationService
    participant DB as Shared MySQL (shared_db)
    participant SMS as SmsGateService / TextBeeService
    participant OS as OneSignalService
    actor Resident as Households / Residents

    Admin->>API: POST /api/notifications (message, channel, target_filter, schedule/recurrence)
    API->>DB: Insert notifications & notification_recipients
    alt Scheduled for Later
        API->>DB: Queue SendScheduledNotification job
    else Immediate Dispatch
        par SMS Channel (SMS_DRIVER=smsgate or textbee)
            API->>SMS: send(contact_number, formattedMessage)
            SMS->>Resident: Cellular SMS delivery
            SMS-->>API: { success, message_id, error }
            API->>DB: Insert notification_logs (SMS status)
        and Push Channel
            API->>OS: sendToPlayers(playerIds, title, formattedMessage, data)
            OS->>Resident: Mobile Push notification
            OS-->>API: { success, notification_id, error }
            API->>DB: Insert notification_logs (Push status)
        end
        API->>DB: Update notification status = "sent"
    end
    API-->>Admin: Broadcast confirmation & delivery logs
```

### 7.3 SafeTrack External Report API (JSON & Signed PDF Preview/Download)

```mermaid
sequenceDiagram
    autonumber
    participant SafeTrack as SafeTrack (ExternalReportsService)
    participant MW as ValidateExternalApiKey
    participant Ctrl as ExternalReportController
    participant Svc as AnalyticsExportService & Renderer
    participant DB as Shared MySQL (shared_db)

    SafeTrack->>MW: POST /api/v1/external/reports/generate (X-API-KEY, report_type="general", format="pdf")
    MW->>Ctrl: Authorized
    Ctrl->>Svc: buildExternalGeneralReport()
    Svc->>DB: Query KPIs, demographics, center_performance, evacuation_operations, resource_requests, center_issues
    Svc->>Svc: Render exports.general DomPDF binary & store on REPORT_DISK
    Ctrl-->>SafeTrack: 200 OK ({ file_name, download_url [inline], attachment_url [attachment], expires_in_minutes: 30 })
    SafeTrack->>Ctrl: GET /api/v1/external/reports/download/{filename} (signed URL inside View Report iframe)
    Ctrl-->>SafeTrack: application/pdf (Content-Disposition: inline)
```

---

## 8. Sample External API Payloads

### 8.1 External General Report Request (`POST /api/v1/external/reports/generate`)
```json
{
  "report_type": "general",
  "format": "pdf",
  "event_id": "all",
  "center_id": "all",
  "range": "all"
}
```

### 8.2 External General Report PDF Response
```json
{
  "status": "success",
  "message": "Report generated successfully.",
  "report_type": "general",
  "format": "pdf",
  "file_name": "evatrack_general_20261206_095401_xR66Yq1H.pdf",
  "download_url": "http://100.73.14.100:9000/api/v1/external/reports/download/evatrack_general_20261206_095401_xR66Yq1H.pdf?expires=1796552641&signature=...",
  "attachment_url": "http://100.73.14.100:9000/api/v1/external/reports/download/evatrack_general_20261206_095401_xR66Yq1H.pdf?download=1&expires=1796552641&signature=...",
  "expires_at": "2026-12-06T10:24:01+00:00",
  "expires_in_minutes": 30
}
```

### 8.3 Android SMS Gateway Dispatch Payload (`POST https://api.sms-gate.app/3rdparty/v1/messages`)
```json
{
  "textMessage": {
    "text": "[EvaTrack] Evacuation Advisory: Mambaling Elementary School is open and accepting evacuees."
  },
  "phoneNumbers": [
    "+639553710861"
  ],
  "simNumber": 2
}
```
