# EvaTrack – Data Flow Diagrams (DFD)

**Project Title:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Proponents:** Klint M. Ruales, Danica Gelbolingo, Anna Rhea Villadolid, Vhenz Cernal  
**Date:** December 2026 (Version 3.0 – Strict DFD Rules Compliant & Verified Against Production Codebase)

Render these diagrams using [Mermaid Live Editor](https://mermaid.live), GitHub Markdown viewer, or your IDE's Markdown preview.

---

## 1. DFD Notation & Strict Rule Compliance

All diagrams in this document adhere strictly to standard **Data Flow Diagram (DFD)** modeling rules:

### 1.1 Standard DFD Components

| Component | Standard DFD Symbol | Mermaid Representation | Naming Convention & Role |
| :--- | :--- | :--- | :--- |
| **1. Process** | Circle or Rounded Rectangle | `("1.0 Verb + Noun")` | Numbered imperative transformation converting inputs to outputs (e.g., `"1.0 Authenticate User"`). |
| **2. Data Flow** | Unidirectional Arrow (`→`) | `-->\|"Single Data Item"\|` | Shows movement of **one specific type of data** per arrow between valid nodes. No bidirectional (`↔`) arrows. |
| **3. Data Store (Warehouse)** | Two Horizontal Parallel Lines | `[("D1 \| Store Name")]` | Persistent repository where data is stored for later retrieval (`shared_db` tables, file attachments, or cache). |
| **4. External Entity (Terminator)** | Rectangle | `["Entity Name"]` | People, roles, or external systems outside EvaTrack's boundary that send inputs to or receive outputs from processes. |

### 1.2 Enforced Flow Rules

- **Allowed Data Flows (Strictly Enforced):**
  1. `External Entity → Process`
  2. `Process → External Entity`
  3. `Process → Data Store`
  4. `Data Store → Process`
  5. `Process → Process`
- **Forbidden Data Flows (Zero Violations Across All Levels):**
  - ❌ `External Entity → External Entity` (eliminated: e.g., SMS/Push gateways and Residents only interact through EvaTrack processes; Residents and Staff interact through Intake processes)
  - ❌ `External Entity → Data Store` (eliminated: SafeTrack census sync and ResQperation event/logistics sync flow strictly through EvaTrack synchronization processes)
  - ❌ `Data Store → External Entity` (eliminated: all external reads go through a numbered Process)
  - ❌ `Data Store → Data Store` (eliminated: all cross-store updates pass through a Process)

---

## 2. Level 0: Context Diagram

The **Level 0 Context Diagram** models EvaTrack as a single top-level process (`0.0`) interacting exclusively with **External Entities (Terminators)**. No Data Stores appear at Level 0, every arrow is unidirectional with a single named data flow, and every flow balances directly into the Level 1 DFD.

```mermaid
flowchart LR

    %% ── External Entities (Terminators) ──
    SA["Super Admin"]:::extNode
    EA["Evacuation Admin"]:::extNode
    EP["Evacuation Personnel"]:::extNode
    HH["Household / Resident"]:::extNode
    ST["SafeTrack System"]:::extNode
    RQ["ResQperation System"]:::extNode
    SMS["SMS Gateway\n(sms-gate.app / TextBee)"]:::extNode
    OS["OneSignal Push Gateway"]:::extNode
    MAIL["SMTP Email Service"]:::extNode

    %% ── Single Central Process (0.0) ──
    SYS("0.0\nEvaTrack Evacuation\nManagement System"):::procNode

    %% ── Super Admin <-> 0.0 ──
    SA -->|"Login Credentials"| SYS
    SA -->|"New Staff Registration Data"| SYS
    SA -->|"User Archive / Restore Request"| SYS
    SYS -->|"Session Token & Staff Roster"| SA

    %% ── Evacuation Admin <-> 0.0 ──
    EA -->|"Login & OTP Reset Request"| SYS
    EA -->|"Center & Unit Configuration"| SYS
    EA -->|"Personnel Assignment Order"| SYS
    EA -->|"Emergency Alert Broadcast"| SYS
    EA -->|"Report Filter & Export Request"| SYS
    EA -->|"Issue Status & Mention Comment"| SYS
    SYS -->|"Dashboard KPIs & Exported Reports"| EA
    SYS -->|"In-App Staff & Mention Alerts"| EA

    %% ── Evacuation Personnel <-> 0.0 ──
    EP -->|"Login & OTP Reset Request"| SYS
    EP -->|"Household QR / Walk-In Intake Data"| SYS
    EP -->|"Room Allocation & Checkout Record"| SYS
    EP -->|"Normalized Resource Request"| SYS
    EP -->|"Center Issue Report & Media"| SYS
    EP -->|"Ticket Comment & @Mention"| SYS
    SYS -->|"Verified Household & Room Status"| EP
    SYS -->|"In-App Mention & Assignment Alerts"| EP

    %% ── Household / Resident <-> 0.0 ──
    HH -->|"Public Shelter Availability Query"| SYS
    SYS -->|"Active Shelter Map & Live Vacancies"| HH

    %% ── SafeTrack System <-> 0.0 ──
    ST -->|"Resident Census & Household Profiles"| SYS
    ST -->|"External Report API Request"| SYS
    SYS -->|"General Report JSON & Signed PDF URL"| ST

    %% ── ResQperation System <-> 0.0 ──
    RQ -->|"Disaster Event Lifecycle Data"| SYS
    RQ -->|"Resource Fulfillment Status Update"| SYS
    SYS -->|"Normalized Resource Requisition"| RQ

    %% ── Messaging & Recovery Gateways <-> 0.0 ──
    SYS -->|"Emergency SMS & OTP Payload"| SMS
    SMS -->|"SMS Delivery Receipt"| SYS
    SYS -->|"Mobile Push Alert Payload"| OS
    OS -->|"Push Delivery Receipt"| SYS
    SYS -->|"Email OTP Recovery Message"| MAIL

    classDef extNode fill:#1e3a8a,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#0f766e,stroke:#0d9488,stroke-width:3px,color:#ffffff,font-weight:bold
```

---

## 3. Level 1: Data Flow Diagram (Core Processes & Data Stores)

The **Level 1 DFD** decomposes `0.0` into **10 core numbered processes (`1.0`–`10.0`)** and **8 persistent data stores (`D1`–`D8`)**. Every external flow from Level 0 connects to its owning process, and every Data Store connects exclusively to Processes via single-direction, single-data-type arrows.

```mermaid
flowchart TB

    %% ── External Entities (Terminators) ──
    SA["Super Admin"]:::extNode
    EA["Evacuation Admin"]:::extNode
    EP["Evacuation Personnel"]:::extNode
    HH["Household / Resident"]:::extNode
    ST["SafeTrack System"]:::extNode
    RQ["ResQperation System"]:::extNode
    SMS["SMS Gateway"]:::extNode
    OS["OneSignal Gateway"]:::extNode
    MAIL["SMTP Email Service"]:::extNode

    %% ── Core Processes (Rounded Rectangles) ──
    P1("1.0 Authenticate User &\nRecover Password"):::procNode
    P2("2.0 Manage Staff Accounts &\nCenter Assignments"):::procNode
    P3("3.0 Manage Evacuation Centers &\nAccommodation Units"):::procNode
    P4("4.0 Sync Census, Verify &\nAdmit Households"):::procNode
    P5("5.0 Allocate Rooms &\nProcess Checkout"):::procNode
    P6("6.0 Manage Resource Requests &\nCoordination Comments"):::procNode
    P7("7.0 Manage Center Issues &\nDiscussion Comments"):::procNode
    P8("8.0 Broadcast Emergency\nSMS & Push Alerts"):::procNode
    P9("9.0 Generate Analytics &\nServe External Reports"):::procNode
    P10("10.0 Publish Live Active\nShelter Feed"):::procNode

    %% ── Data Stores (Warehouses — shared_db) ──
    D1[("D1 | Users, Roles, Tokens &\nUser Notifications")]:::storeNode
    D2[("D2 | Evacuation Centers,\nUnits & Allocations")]:::storeNode
    D3[("D3 | Disaster Events &\nEvent-Center History")]:::storeNode
    D4[("D4 | Households, Members &\nVulnerability Profiles")]:::storeNode
    D5[("D5 | Evacuation Records &\nEvacuated Members")]:::storeNode
    D6[("D6 | Resource Requests,\nTypes & Comments")]:::storeNode
    D7[("D7 | Center Issue Reports,\nMedia & Comments")]:::storeNode
    D8[("D8 | Alert Broadcasts, Logs &\nDevice Tokens")]:::storeNode

    %% ── 1.0 Authenticate User & Recover Password ──
    SA -->|"Login Credentials"| P1
    EA -->|"Login / OTP Request"| P1
    EP -->|"Login / OTP Request"| P1
    D1 -->|"User Credentials & Active Status"| P1
    P1 -->|"Session Token / Updated Password"| D1
    P1 -->|"SMS OTP Code"| SMS
    P1 -->|"Email OTP Code"| MAIL
    P1 -->|"Auth Session Cookie"| SA
    P1 -->|"Auth Session Cookie"| EA
    P1 -->|"Auth Session Cookie"| EP

    %% ── 2.0 Manage Staff Accounts & Center Assignments ──
    SA -->|"New Staff Registration Data"| P2
    SA -->|"Archive / Restore Command"| P2
    EA -->|"Personnel Assignment Order"| P2
    D2 -->|"Active Center Directory"| P2
    D1 -->|"Active & Archived Staff Records"| P2
    P2 -->|"Staff Account & Assignment Record"| D1
    P2 -->|"Assignment Notification"| D1
    P2 -->|"Updated Staff Roster"| SA
    P2 -->|"Personnel Assignment Confirmation"| EA

    %% ── 3.0 Manage Evacuation Centers & Units ──
    EA -->|"Center & Unit Setup / Toggle"| P3
    EP -->|"Assigned Center Unit Update"| P3
    D3 -->|"Active Disaster Event Reference"| P3
    P3 -->|"Center Profile, Status & Units"| D2
    P3 -->|"Event-Center Activation Record"| D3
    P3 -->|"Center & Audit Confirmation"| D1
    D2 -->|"Center & Room Configuration"| P3
    P3 -->|"Updated Center Details"| EA

    %% ── 4.0 Sync Census, Verify & Admit Households ──
    ST -->|"Resident Census Profiles"| P4
    RQ -->|"Disaster Event Lifecycle Data"| P4
    EP -->|"QR Code / Manual / Walk-In Data"| P4
    P4 -->|"Disaster Event Record"| D3
    D3 -->|"Active Disaster Event"| P4
    D4 -->|"Household & Member Roster"| P4
    P4 -->|"Walk-In Household & Vulnerability Tags"| D4
    P4 -->|"Admission Record & Evacuated Members"| D5
    P4 -->|"Updated Center Occupancy Count"| D2
    P4 -->|"Verified Admission Confirmation"| EP

    %% ── 5.0 Allocate Rooms & Process Checkout ──
    EP -->|"Room Assignment / Checkout Command"| P5
    D5 -->|"Active Household Admission"| P5
    D2 -->|"Available Unit Capacity"| P5
    P5 -->|"Unit Allocation / Slot Release"| D2
    P5 -->|"Returned Status & Checkout Timestamp"| D5
    P5 -->|"Room & Checkout Confirmation"| EP

    %% ── 6.0 Manage Resource Requests & Comments ──
    EP -->|"Normalized Resource Requisition"| P6
    EP -->|"Request Comment & @Mention"| P6
    EA -->|"Request Monitoring & @Mention"| P6
    RQ -->|"Fulfillment Status Update"| P6
    D6 -->|"Resource Types, Requests & Comments"| P6
    P6 -->|"Saved Requisition & Comment"| D6
    P6 -->|"Mention & Request Alert"| D1
    P6 -->|"Normalized Resource Requisition"| RQ
    P6 -->|"Resource Request Board & Thread"| EA
    P6 -->|"Resource Request Status & Thread"| EP

    %% ── 7.0 Manage Center Issues & Comments ──
    EP -->|"Issue Report, Media & Comment"| P7
    EA -->|"Issue Status Update & Comment"| P7
    D7 -->|"Issue Tickets, Media & Comments"| P7
    P7 -->|"Saved Issue, Status & Comment"| D7
    P7 -->|"Mention & Issue Alert"| D1
    P7 -->|"Issue Board & Comment Thread"| EA
    P7 -->|"Issue Status & Comment Thread"| EP

    %% ── 8.0 Broadcast Emergency SMS & Push Alerts ──
    EA -->|"Emergency Alert & Schedule"| P8
    D4 -->|"Resident Contact Numbers"| P8
    D5 -->|"Evacuated / Non-Evacuated Roster"| P8
    D8 -->|"Registered Device Tokens"| P8
    P8 -->|"Notification & Recipient Records"| D8
    P8 -->|"SMS Alert Payload"| SMS
    SMS -->|"SMS Delivery Receipt"| P8
    P8 -->|"Push Alert Payload"| OS
    OS -->|"Push Delivery Receipt"| P8
    P8 -->|"Gateway Delivery Logs"| D8
    P8 -->|"Broadcast Delivery Summary"| EA

    %% ── 9.0 Generate Analytics & Serve External Reports ──
    EA -->|"Analytics Filter & Export Request"| P9
    ST -->|"External Report API Request"| P9
    D2 -->|"Center Capacity & Occupancy Data"| P9
    D3 -->|"Disaster Event Metadata"| P9
    D4 -->|"Demographic & Vulnerability Data"| P9
    D5 -->|"Evacuation Operations Data"| P9
    D6 -->|"Resource Request Records"| P9
    D7 -->|"Center Issue Records"| P9
    D8 -->|"Broadcast Delivery Metrics"| P9
    P9 -->|"Dashboard KPIs & Exported PDF"| EA
    P9 -->|"General Report JSON & Signed PDF URL"| ST

    %% ── 10.0 Publish Live Active Shelter Feed ──
    HH -->|"Public Shelter Availability Query"| P10
    D2 -->|"Active-Only Centers & Occupancy"| P10
    D3 -->|"Active Disaster Banners"| P10
    P10 -->|"Live Shelter Map & Vacancies"| HH

    classDef extNode fill:#1e3a8a,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#b45309,stroke:#d97706,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef storeNode fill:#0f766e,stroke:#0d9488,stroke-width:2px,color:#ffffff,font-weight:bold
```

---

## 4. Level 2: Detailed Process Decompositions

To illustrate internal process-to-process transformations in key workflows, the following Level 2 DFDs decompose Processes **4.0**, **7.0**, and **8.0** while remaining balanced with Level 1.

### 4.1 Level 2A – Decomposition of Process 4.0 (Verify & Admit Households)

```mermaid
flowchart LR

    EP["Evacuation Personnel"]:::extNode
    ST["SafeTrack System"]:::extNode
    RQ["ResQperation System"]:::extNode

    P41("4.1 Sync Census &\nLookup Household"):::procNode
    P42("4.2 Register Walk-In &\nClassify Vulnerabilities"):::procNode
    P43("4.3 Verify Active Event &\nAdmit Household"):::procNode
    P44("4.4 Synchronize Center\nOccupancy Count"):::procNode

    D2[("D2 | Evacuation Centers")]:::storeNode
    D3[("D3 | Disaster Events")]:::storeNode
    D4[("D4 | Households & Members")]:::storeNode
    D5[("D5 | Evacuation Records")]:::storeNode

    ST -->|"Resident Census Profiles"| P41
    P41 -->|"Synced Census Records"| D4
    EP -->|"QR Scan / Manual Query"| P41
    D4 -->|"Matched Household Roster"| P41
    P41 -->|"Verified Household Roster"| P43

    EP -->|"Walk-In Family Details"| P42
    P42 -->|"Auto-Tagged Household & Members"| D4
    P42 -->|"Newly Registered Household"| P43

    RQ -->|"Disaster Event Lifecycle Data"| P43
    P43 -->|"Saved Disaster Event"| D3
    D3 -->|"Active Event Scope"| P43
    EP -->|"Confirmed Arriving Members"| P43
    P43 -->|"Admission & Evacuated Members"| D5
    P43 -->|"Headcount Delta"| P44

    D5 -->|"Active Evacuee Headcount"| P44
    P44 -->|"Updated Center Occupancy"| D2
    P44 -->|"Admission Confirmation"| EP

    classDef extNode fill:#1e3a8a,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#b45309,stroke:#d97706,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef storeNode fill:#0f766e,stroke:#0d9488,stroke-width:2px,color:#ffffff,font-weight:bold
```

### 4.2 Level 2B – Decomposition of Process 7.0 (Manage Center Issues & Comments)

```mermaid
flowchart LR

    EP["Evacuation Personnel"]:::extNode
    EA["Evacuation Admin"]:::extNode

    P71("7.1 Create / Edit Issue &\nStore Media"):::procNode
    P72("7.2 Update Issue\nTriage Status"):::procNode
    P73("7.3 Post Comment &\nResolve @Mentions"):::procNode
    P74("7.4 Dispatch In-App\nUser Notifications"):::procNode

    D1[("D1 | Users & User Notifications")]:::storeNode
    D7[("D7 | Center Issues, Media & Comments")]:::storeNode

    EP -->|"New Issue & Media Files"| P71
    P71 -->|"Issue Ticket & Media Paths"| D7
    P71 -->|"New Issue Alert Trigger"| P74

    EA -->|"Status Transition Command"| P72
    D7 -->|"Existing Issue Ticket"| P72
    P72 -->|"Updated Status Record"| D7
    P72 -->|"Status Change Alert Trigger"| P74
    P72 -->|"Updated Issue Board"| EA

    EP -->|"Comment & @Mention IDs"| P73
    EA -->|"Comment & @Mention IDs"| P73
    D1 -->|"Active Mentionable Staff List"| P73
    P73 -->|"Saved Comment Record"| D7
    P73 -->|"Mention Notification Payload"| P74
    D7 -->|"Chronological Comment Thread"| P73
    P73 -->|"Updated Comment Thread"| EP
    P73 -->|"Updated Comment Thread"| EA

    P74 -->|"In-App Notification Record"| D1
    D1 -->|"Unread Notification Bell Feed"| P74
    P74 -->|"In-App Alert & Deep Link"| EA
    P74 -->|"In-App Alert & Deep Link"| EP

    classDef extNode fill:#1e3a8a,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#b45309,stroke:#d97706,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef storeNode fill:#0f766e,stroke:#0d9488,stroke-width:2px,color:#ffffff,font-weight:bold
```

### 4.3 Level 2C – Decomposition of Process 8.0 (Broadcast Emergency Alerts)

```mermaid
flowchart LR

    EA["Evacuation Admin"]:::extNode
    SMS["SMS Gateway"]:::extNode
    OS["OneSignal Gateway"]:::extNode

    P81("8.1 Resolve Target\nHousehold Audience"):::procNode
    P82("8.2 Schedule / Queue\nAlert Campaign"):::procNode
    P83("8.3 Dispatch SMS &\nPush Payloads"):::procNode
    P84("8.4 Record Gateway\nDelivery Logs"):::procNode

    D4[("D4 | Households & Contacts")]:::storeNode
    D5[("D5 | Evacuation Records")]:::storeNode
    D8[("D8 | Notifications, Logs & Device Tokens")]:::storeNode

    EA -->|"Alert Message, Filter & Schedule"| P81
    D4 -->|"Household Contact Numbers"| P81
    D5 -->|"Evacuated Status Filter"| P81
    P81 -->|"Resolved Recipient List"| P82

    P82 -->|"Notification & Recipient Records"| D8
    P82 -->|"Due Broadcast Job"| P83

    D8 -->|"Active OneSignal Player IDs"| P83
    P83 -->|"SMS Dispatch Payload"| SMS
    P83 -->|"Push Dispatch Payload"| OS
    SMS -->|"SMS Message ID & Status"| P84
    OS -->|"OneSignal Notification ID"| P84
    P83 -->|"Attempt Metadata"| P84

    P84 -->|"Per-Channel Delivery Logs"| D8
    P84 -->|"Broadcast Delivery Summary"| EA

    classDef extNode fill:#1e3a8a,stroke:#1d4ed8,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef procNode fill:#b45309,stroke:#d97706,stroke-width:2px,color:#ffffff,font-weight:bold
    classDef storeNode fill:#0f766e,stroke:#0d9488,stroke-width:2px,color:#ffffff,font-weight:bold
```

---

## 5. Sub-Process Functional Specifications

### 1.0 Authenticate User & Recover Password
- **Backend Components:** `AuthController`, `ForgotPasswordController`, `PasswordResetOtpService`, `PhoneNumber`, `SmsGatewayInterface`.
- **Purpose:** Authenticates staff via rate-limited `POST /api/login` (`throttle:6,1`) using Sanctum `HttpOnly` cookies, blocks archived (`deleted_at IS NOT NULL`) accounts, and executes 4-step OTP password recovery over SMS or Email.
- **Data Stores:** `D1`.

### 2.0 Manage Staff Accounts & Center Assignments
- **Backend Components:** `UserController`, `UserService`, `AssignCenterAction`, `EloquentUserRepository`.
- **Purpose:** Restricts staff account creation (`POST /api/users`) exclusively to `super_admin`. Allows `super_admin` and `evac_admin` to manage active and archived accounts, assign personnel to active evacuation centers (`center_personnel_assignments`), and serve the `/api/users/mentionable` staff directory for comment `@mentions`.
- **Data Stores:** `D1`, `D2`.

### 3.0 Manage Evacuation Centers & Accommodation Units
- **Backend Components:** `EvacuationCenterController`, `AccommodationUnitController`, `DeleteEvacuationCenterAction`.
- **Purpose:** Manages shelter profiles (name, GPS coordinates, OSM address, capacity), active/disabled (`active` / `inactive`) visibility controls, accommodation units/rooms, event-center activation history (`event_center_history`), and immutable `audit_logs`.
- **Data Stores:** `D1`, `D2`, `D3`.

### 4.0 Sync Census, Verify & Admit Households
- **Backend Components:** `EvacuationController`, `EvacuationService`, `HouseholdController`, `HouseholdMemberController`.
- **Purpose:** Verifies arriving families against SafeTrack records via **QR Code Scan** or **Manual Lookup**, or registers walk-in families with automatic **Child (`< 18`)** / **Senior (`60+`)** tagging and **Male → Pregnant disabled** validation. Creates event-scoped `evacuation_records` (`household_status_id = 2`) and updates `evacuation_centers.current_occupancy`.
- **Data Stores:** `D2`, `D3`, `D4`, `D5`.

### 5.0 Allocate Rooms & Process Checkout
- **Backend Components:** `UnitAllocationController`, `EvacuationController::checkout`, `EvacuationService`.
- **Purpose:** Assigns admitted households to interior rooms/units respecting `max_capacity`, tracks member statuses, and processes checkout (`household_status_id = 6`), releasing unit allocations and syncing center occupancy.
- **Data Stores:** `D2`, `D5`.

### 6.0 Manage Resource Requests & Coordination Comments
- **Backend Components:** `ResourceRequestController`, `ResourceRequestCommentController`, `ResourceRequestService`, `ResourceRequestType`, `CommentMentionNotificationService`.
- **Purpose:** Creates and tracks normalized requisitions (`REQ-YYYY-XXXXXX`) backed by `resource_request_types` across Kanban modal and List drawer views, synchronizes fulfillment status with ResQperation, and supports staff comment threads (`resource_request_comments`) with `@mention` in-app `user_notifications` and deep-link navigation.
- **Data Stores:** `D1`, `D6`.

### 7.0 Manage Center Issues & Discussion Comments
- **Backend Components:** `CenterIssueReportController`, `CenterIssueReportCommentController`, `CenterIssueReportService`, `CommentMentionNotificationService`.
- **Purpose:** Logs facility, health, safety, and incident reports (`CIR-YYYY-XXXXXX`) with photo/video attachments, Kanban Board modal + List drawer triage transitions (`open`, `in_progress`, `resolved`, `closed`), and staff comment threads (`center_issue_report_comments`) with `@mention` notifications.
- **Data Stores:** `D1`, `D7`.

### 8.0 Broadcast Emergency SMS & Push Alerts
- **Backend Components:** `NotificationController`, `NotificationService`, `SmsGateService` / `TextBeeService` (`SmsGatewayInterface`), `OneSignalService` (`PushGatewayInterface`), `ProcessRecurringAlerts`.
- **Purpose:** Sends immediate, scheduled, or recurring emergency advisories targeted to All Households, Non-Evacuated Households, or specific shelters over SMS (`sms-gate.app` / TextBee) and OneSignal Push, recording per-recipient logs and acknowledgments.
- **Data Stores:** `D4`, `D5`, `D8`.

### 9.0 Generate Analytics & Serve External Reports
- **Backend Components:** `AnalyticsController`, `AnalyticsExportController`, `ExternalReportController`, `LiveAnalyticsService`, `AnalyticsExportService`, `ExportResponseRenderer`.
- **Purpose:** Computes event-, center-, and rolling-window-scoped (`24h` / `3d` / `7d` / `Full Duration`) live KPIs, exports in-app JSON/PDF reports, and serves SafeTrack's External Report API (`GET /api/v1/external/reports` & `POST /api/v1/external/reports/generate`) with 30-minute signed PDF URLs (`download_url` inline + `attachment_url` download).
- **Data Stores:** `D2`, `D3`, `D4`, `D5`, `D6`, `D7`, `D8`.

### 10.0 Publish Live Active Shelter Feed
- **Backend & Frontend Components:** `EvacuationCenterController::publicIndex`, `GetPublicCenterStatsAction`, `EvacuationEventController::activePublic`, `usePublicEvacuationFeed.ts`, `Landing.jsx`, `PublicPortal.jsx`.
- **Purpose:** Serves unauthenticated residents live active disaster banners, active-only evacuation centers (excluding `inactive` centers), real-time vacancies, and OSRM road directions refreshed silently every **5 seconds**.
- **Data Stores:** `D2`, `D3`.

---

## 6. System Data Store Dictionary (`shared_db`)

| Data Store | Primary Tables (Verified Against `current_db_schema.sql`) | Key Fields | Functional Purpose |
| :--- | :--- | :--- | :--- |
| **D1 \| Users, Roles, Tokens & Notifications** | `users`, `roles`, `personal_access_tokens`, `center_personnel_assignments`, `user_notifications`, `audit_logs` | `user_id` (PK), `role_id` (FK), `assigned_center_id` (FK), `deleted_at` | Stores staff credentials, RBAC tiers, Sanctum tokens, assignment history, in-app `@mention`/system alerts, and audit logs. |
| **D2 \| Evacuation Centers, Units & Allocations** | `evacuation_centers`, `accommodation_units`, `accommodation_types`, `unit_allocations` | `evacuation_center_id` (PK), `status`, `capacity`, `current_occupancy`, `unit_id` (PK), `allocation_id` (PK) | Maintains shelter locations, active/disabled flags, synchronized live occupancy, interior units, and family room assignments. |
| **D3 \| Disaster Events & History** | `disaster_events`, `disaster_types`, `disaster_event_types`, `severity_levels`, `event_center_history` | `event_id` (PK), `type_id` (FK), `started_at`, `ended_at` | Stores active/historical disaster operations, multi-hazard links, and permanent event-center activation records. |
| **D4 \| Households, Members & Vulnerabilities** | `households`, `household_members`, `addresses`, `regions`, `provinces`, `cities`, `barangays`, `sitios`, `puroks`, `zipcodes`, `genders`, `civil_statuses`, `relationships`, `vulnerable_groups`, `member_vulnerable_groups` | `household_id` (PK), `member_id` (PK), `birth_date`, `gender_id`, `contact_number` | Master SafeTrack demographic census records plus walk-in households registered on-site in EvaTrack. |
| **D5 \| Evacuation Records & Evacuated Members** | `evacuation_records`, `evacuated_members`, `household_statuses` | `evacuation_id` (PK), `event_id` (FK), `household_id` (FK), `center_id` (FK), `household_status_id` | Tracks per-event admissions, verified headcounts, physically present members, and checkout completions. |
| **D6 \| Resource Requests, Types & Comments** | `resource_requests`, `resource_request_types`, `resource_request_status`, `resource_request_comments` | `request_id` (PK), `resource_type_id` (FK), `quantity`, `status_id` (FK), `comment_id` (PK) | Stores normalized center supply/personnel requisitions synced with ResQperation plus staff coordination comments. |
| **D7 \| Center Issue Reports, Media & Comments** | `center_issue_reports`, `center_issue_categories`, `center_issue_report_statuses`, `center_issue_report_comments` | `report_id` (PK), `evacuation_center_id` (FK), `category_id` (FK), `status_id` (FK), `attachment_path`, `comment_id` (PK) | Logs shelter incidents, uploaded photo/video proof, triage statuses, and staff discussion threads. |
| **D8 \| Alert Broadcasts, Logs & Device Tokens** | `notifications`, `notification_recipients`, `notification_logs`, `notification_channels`, `notification_statuses`, `recurrence_types`, `device_tokens`, `analytics`, `analytics_job_logs`, `analytics_job_status` | `notif_id` (PK), `channel`, `target_filter`, `external_message_id`, `player_id`, `analytic_id` (PK) | Stores emergency alert campaigns, schedules, per-channel gateway delivery logs, OneSignal device tokens, and analytics snapshots. |

---

## 7. External Entities & Interface Protocols

| External Entity (Terminator) | Classification | Direction | Data Transferred | Protocol / Mechanism |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin** | System Operator | In / Out | In: Credentials, new staff accounts, archive/restore commands.<br>Out: Auth session, active & archived staff rosters. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Evacuation Admin** | System Operator | In / Out | In: Center/unit setup, personnel assignments, alert broadcasts, issue/request comments & `@mentions`, report filters.<br>Out: Dashboard KPIs, boards, `@mention` notifications, JSON/PDF reports. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Evacuation Personnel** | System Operator | In / Out | In: QR/manual/walk-in intake, room allocations, checkouts, resource requests, center issues, comments & `@mentions`.<br>Out: Verified rosters, room slots, ticket threads, `@mention` alerts. | HTTPS REST API (Sanctum `HttpOnly` Cookie) |
| **Household / Resident** | Public Beneficiary | In / Out | In: Public portal queries.<br>Out: Live active shelter map, occupancy vacancies (5s silent polling), OSRM route guidance. | Public HTTPS REST API + OSRM |
| **SafeTrack System** | External Partner System | In / Out | In: Household census profiles, External Report API requests.<br>Out: General report JSON & 30-min signed PDF URLs. | Shared MySQL (`shared_db`) + REST API (`X-API-KEY`) |
| **ResQperation System** | External Partner System | In / Out | In: Disaster event lifecycle data, resource fulfillment updates.<br>Out: Normalized resource requisitions. | Shared MySQL (`shared_db`) |
| **SMS Gateway (`sms-gate.app` / TextBee)** | External Messaging Service | Out / In | Out: E.164 phone numbers, emergency SMS or 6-digit OTP.<br>In: Gateway message ID & delivery receipt. | HTTPS REST API (`SMS_DRIVER=smsgate` / `textbee`) |
| **OneSignal Push Gateway** | External Messaging Service | Out / In | Out: Subscription/player IDs, alert title/body & link.<br>In: Notification UUID & delivery receipt. | HTTPS REST API v1 |
| **SMTP Email Service** | External Messaging Service | Out | Out: 6-digit password recovery OTP emails. | SMTP / TLS |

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
