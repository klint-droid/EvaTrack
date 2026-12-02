# EvaTrack – Use Case Diagram & Detailed Use Cases

**Project Title:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Proponents:** Klint M. Ruales, Danica Gelbolingo, Anna Rhea Villadolid, Vhenz Cernal  
**Institution:** School of Computer Studies, University of San Jose-Recoletos (USJ-R)  
**Adviser:** Mr. Stefan A.D. Flores | **Project Coordinator:** Mr. Roderick A. Bandalan  
**Date:** December 2026 (Version 1.2 - Verified Against Production Architecture)

---

## 1. System Overview & Must-Haves Alignment

EvaTrack streamlines barangay evacuation operations, real-time center occupancy tracking, demographic analytics, in-center incident triage, and multi-agency response coordination by integrating with:
1. **SafeTrack System:** Provides pre-registered household demographic records solely for on-site personnel identity verification, demographic breakdown, and needs prioritization (strictly isolated from public/household view), and consumes EvaTrack's External Reporting API (raw structured JSON for live dashboards plus expiring cryptographically signed official EvaTrack PDF reports for preview and download).
2. **ResQperation System:** Serves as the authoritative source for disaster event lifecycle state (`disaster_events`) in the shared database, coordinates relief logistics validation/fulfillment (`resource_requests`), and acts as the push notification delivery gateway for smartphone alerts.

### Core Must-Have System Capabilities:
1. **SafeTrack Demographics Integration:** Rapid ingestion and verification of family rosters via QR code and manual fallback without exposing data to residents.
2. **Event-Scoped Real-Time Evacuation Status Tracking:** Discrete tracking of households and individuals (`Evacuated` [Status ID: 2] vs. `Returned` [Status ID: 6] vs. default `Not Evacuated`) strictly scoped to active ongoing disaster events (`ended_at IS NULL`), automatically resetting live displays upon event closure while preserving immutable historical logs.
3. **Automated Shelter Capacity, Non-Destructive Status Toggle & Room Allocation:** Automatic real-time increments/decrements of shelter and unit occupancy upon admission and checkout, plus non-destructive Enable/Disable (`active` / `inactive`) controls for centers and accommodation units to preserve audit history.
4. **Demographic Intelligence, Exports & External M2M Reporting:** Automated aggregation of children (0–12), youth (13–17), adults (18–59), senior citizens (60+), pregnant women, Persons with Disabilities (PWD), gender ratios, and center utilization — exportable as JSON and official EvaTrack PDFs both in-app and via API key–authenticated M2M endpoints.
5. **In-Center Incident & Health Condition Reporting:** Real-time triage, normalized category and severity assessment (`low`, `medium`, `high`, `critical`), multi-file photo/video evidence uploads, confirmation safeguards when moving resolved issues backward, and Jira-style Kanban/List monitoring.
6. **Normalized Resource Logistics & ResQperation Routing:** Standardized supply and personnel requisitioning backed by `resource_request_types` (`resource_type_id` FK + custom `"Other"` support) with live status tracking synchronized from external response operations.
7. **Multi-Channel Emergency Alerts:** Scheduled, instant, and recurring broadcast dispatch through cellular SMS (TextBee for offline residents) and mobile push notifications (OneSignal / ResQperation), plus in-app staff notifications (`user_notifications`).

---

## 2. System Actors

| Actor | Role Type | Description & System Scope |
|-------|-----------|-----------------------------|
| **Super Admin** | Primary System Actor | Dedicated to system-level user account administration and governance (Barangay IT / System Administrator). **Exclusively authorized to register new user accounts** (`POST /api/users`), assign roles, activate/deactivate accounts, and oversee system-wide analytics and operations. |
| **Evacuation Admin** | Primary System Actor | Coordinates center operations and emergency directives (Barangay Camp Commander / BDRRMC Operations Lead). Monitors active/historical disaster events, creates/updates/enables/disables evacuation centers, assigns personnel to centers, broadcasts emergency SMS and push alerts, monitors resource logistics and center issues, and exports JSON/PDF analytics reports. |
| **Evacuation Personnel** | Primary System Actor | Stationed at an assigned evacuation center. Performs on-site intake verification via QR scanning or demographic search during active disaster events, admits households, configures/enables/disables accommodation units, allocates living spaces, tracks member stay and departure checkout, reports facility issues, submits normalized resource requests, and exports center-scoped analytics. |
| **Resident / Household** | System Actor | Displaced citizens and community members. Possess no administrative login credentials. Interacts with public-facing evacuation services: views real-time shelter availability and vacancies on the public map portal, and receives emergency alerts via cellular SMS and mobile push notifications. |
| **SafeTrack System** | External System Integration | Authoritative demographic repository & barangay reporting consumer. Supplies household rosters, addresses, and vulnerability tags for intake verification, and requests live raw JSON data and official signed PDF reports from EvaTrack's External Reporting API. |
| **ResQperation System** | External System Integration | Emergency response & disaster lifecycle platform. Manages active/ended `disaster_events` state in the shared database, validates and updates status on EvaTrack `resource_requests`, and delivers smartphone push notifications. |

---

## 3. Core Use Case Diagram (UML Standard: Stick Figure Actors & System Boundary)

> **UML Standard Compliance Note:**  
> In accordance with UML 2.5 standards, human actors are represented as stick figures standing outside the system boundary. Actors are **not enclosed within bounding boxes or subgraph frames**. The rectangular boundary belongs solely to the **EvaTrack Platform**. All actor-to-use-case connections are **solid undirected association lines** (`---`). External systems are modeled outside on the right with directed, labeled integration flows.  
> 
> A publication-quality vector graphic is available at [`use_case_diagram.svg`](file:///c:/CAPSTONE/EvaTrack/docs/use_case_diagram.svg).

```mermaid
flowchart LR

    %% ==========================================
    %% 1. SYSTEM ACTORS (UML Stick Figures — Unenclosed / No Bounding Boxes)
    %% ==========================================
    SA["🧍<br/><b>Super Admin</b>"]:::actorNode
    EA["🧍<br/><b>Evacuation Admin</b>"]:::actorNode
    EP["🧍<br/><b>Evacuation Personnel</b>"]:::actorNode
    HH["🧍<br/><b>Resident / Household</b>"]:::actorNode

    %% ==========================================
    %% 2. SYSTEM BOUNDARY (The Only Enclosed Rectangle)
    %% ==========================================
    subgraph EVATRACK ["EVATRACK PLATFORM"]
        direction TB
        
        %% Super Admin Use Case
        UC_USERS(["Manage User Accounts"]):::bwUC
        
        %% Evacuation Admin Use Cases
        UC_EVENTS(["Monitor Events & Assign Shelters"]):::bwUC
        UC_CENTERS(["Manage Centers & Assign Personnel"]):::bwUC
        UC_ALERTS(["Broadcast Emergency Alerts (SMS & Push)"]):::bwUC
        UC_ANALYTICS(["View & Export Reports (JSON & PDF)"]):::bwUC

        %% Shared Collaborative Operations (Admin & Personnel)
        UC_ISSUES(["Report & Monitor Center Issues"]):::bwUC
        UC_RESOURCES(["Submit & Track Normalized Resource Requests"]):::bwUC

        %% Evacuation Personnel Use Cases
        UC_VERIFY(["Verify & Admit Households (QR / Manual)"]):::bwUC
        UC_UNITS(["Configure Units & Allocate Families"]):::bwUC
        UC_CHECKOUT(["Track Member Stay & Process Checkout"]):::bwUC

        %% Resident Public View & Interaction Use Cases
        UC_PORTAL(["View Public Evacuation Map"]):::bwUC
        UC_RCV_ALERTS(["Receive Emergency Alerts"]):::bwUC
    end

    %% ==========================================
    %% 3. EXTERNAL SYSTEMS (Unenclosed Secondary Systems on Right)
    %% ==========================================
    ST["«external system»<br/><b>SafeTrack System</b>"]:::extNode
    RQ["«external system»<br/><b>ResQperation Platform</b>"]:::extNode

    %% ==========================================
    %% 4. ACTOR-TO-USE-CASE ASSOCIATIONS
    %% (Solid Association Lines Without Arrowheads per UML Standard)
    %% ==========================================

    %% Super Admin Associations (Purple)
    SA --- UC_USERS

    %% Evacuation Admin Associations (Blue)
    EA --- UC_EVENTS
    EA --- UC_CENTERS
    EA --- UC_ALERTS
    EA --- UC_ANALYTICS
    EA --- UC_ISSUES
    EA --- UC_RESOURCES

    %% Evacuation Personnel Associations (Green)
    EP --- UC_VERIFY
    EP --- UC_UNITS
    EP --- UC_CHECKOUT
    EP --- UC_ISSUES
    EP --- UC_RESOURCES
    EP --- UC_ANALYTICS

    %% Resident / Household Associations (Teal)
    HH --- UC_PORTAL
    HH --- UC_RCV_ALERTS

    %% ==========================================
    %% 5. EXTERNAL SYSTEM INTEGRATIONS
    %% (Directed Labeled Flows to Distinguish from Actor Associations)
    %% ==========================================
    UC_VERIFY -->|"Demographics Query"| ST
    UC_ANALYTICS -->|"Raw JSON & Signed PDF Reports"| ST
    RQ -->|"Disaster Event State"| UC_EVENTS
    UC_RESOURCES -->|"Logistics Demand & Status Sync"| RQ
    UC_ALERTS -->|"Push Notification Dispatch"| RQ

    %% ==========================================
    %% STYLING CLASSES (Pure Unenclosed Actors & High-Contrast Boundary)
    %% ==========================================
    %% Unenclosed Actor Nodes (No fill, no stroke, no box)
    classDef actorNode fill:transparent,stroke:none,color:#0f172a,font-size:12px;
    classDef extNode fill:#f8fafc,stroke:#475569,stroke-width:1.8px,color:#0f172a,font-size:11px;
    classDef bwUC fill:#ffffff,stroke:#334155,stroke-width:1.8px,color:#0f172a,font-weight:600;

    style EVATRACK fill:#ffffff,stroke:#0f172a,stroke-width:2.5px;

    %% Color-Coded Associations (linkStyle)
    %% Link 0: Super Admin (Purple)
    linkStyle 0 stroke:#9333ea,stroke-width:2.5px;

    %% Links 1-6: Evacuation Admin (Blue)
    linkStyle 1 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 2 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 3 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 4 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 5 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 6 stroke:#2563eb,stroke-width:2.5px;

    %% Links 7-12: Evacuation Personnel (Green)
    linkStyle 7 stroke:#059669,stroke-width:2.5px;
    linkStyle 8 stroke:#059669,stroke-width:2.5px;
    linkStyle 9 stroke:#059669,stroke-width:2.5px;
    linkStyle 10 stroke:#059669,stroke-width:2.5px;
    linkStyle 11 stroke:#059669,stroke-width:2.5px;
    linkStyle 12 stroke:#059669,stroke-width:2.5px;

    %% Links 13-14: Resident / Household (Teal)
    linkStyle 13 stroke:#0891b2,stroke-width:2.5px;
    linkStyle 14 stroke:#0891b2,stroke-width:2.5px;

    %% Links 15-19: External Systems (SafeTrack Indigo & ResQperation Rose)
    linkStyle 15 stroke:#4f46e5,stroke-width:2.5px;
    linkStyle 16 stroke:#4f46e5,stroke-width:2.5px;
    linkStyle 17 stroke:#e11d48,stroke-width:2.5px;
    linkStyle 18 stroke:#e11d48,stroke-width:2.5px;
    linkStyle 19 stroke:#e11d48,stroke-width:2.5px;
```

---

## 4. Detailed Use Case Narratives

### Package 1: Authentication & Account Security

#### UC-01: User Login & Session Establishment
* **Actors:** Super Admin, Evacuation Admin, Evacuation Personnel
* **Description:** User authenticates into EvaTrack using registered credentials (User ID or Email) and password, establishing an encrypted session secured by an `HttpOnly` cookie and protected by brute-force rate-limiting.
* **Preconditions:** Account exists and has `is_active = 1`.
* **Postconditions:** Active token generated in `personal_access_tokens`; `HttpOnly`, `SameSite=Lax` `access_token` cookie attached to HTTP response (with Bearer token fallback for native mobile apps); user redirected to role-tailored dashboard.
* **Main Flow:**
  1. User navigates to `/login` and provides identifier (e.g., `EPE-2026-PERS1` or email) and password.
  2. System evaluates rate limiter (`throttle:6,1` on `/api/login`).
  3. System validates input against Bcrypt hash in `users.password`.
  4. System invalidates any prior tokens (`$user->tokens()->delete()`) to guarantee single-session integrity.
  5. System generates personal access token, issues `access_token` in an `HttpOnly`, `SameSite=Lax` cookie with 7-day sliding expiration, loads assigned role (`roles`), cached center pointer (`assigned_center_id`), and current assignment record.
  6. Frontend receives sanitized user profile and navigates to the authorized workspace without storing the auth token in `localStorage`.
* **Alternative Flows:**
  * Rate limit exceeded (more than 6 attempts in 1 min) → HTTP 429 Too Many Requests lockout.
  * Invalid credentials → Rejection prompt with failed attempt warning.
  * Inactive account (`is_active = 0`) → Displays "Account deactivated. Contact Administrator."
* **API Endpoint & DB Tables:** `POST /api/login` | `users`, `roles`, `personal_access_tokens`.

#### UC-02: User Logout
* **Actors:** All Authenticated Users
* **Description:** User terminates their current operational session; the system revokes the active token from the database, expires the `HttpOnly` `access_token` cookie in the client browser, and cleans up client-side memory stores.
* **API Endpoint & DB Tables:** `POST /api/logout` | `personal_access_tokens`.

#### UC-03: View & Update Profile
* **Actors:** All Authenticated Users
* **Description:** Operator updates their personal information (name, contact phone number, profile avatar).
* **API Endpoint & DB Tables:** `GET /api/user`, `PUT /api/user/profile` | `users`.

#### UC-04: Password Change & Security Reset
* **Actors:** All Authenticated Users
* **Description:** Operator updates password by validating their old password or through OTP SMS verification.
* **API Endpoint & DB Tables:** `PUT /api/user/password`, `POST /api/forgot-password/*` | `users`.

---

### Package 2: User & Personnel Management

#### UC-05: List System Users
* **Actors:** Super Admin, Evacuation Admin
* **Description:** Displays a paginated roster of system accounts with role filters, station assignments, and contact details.
* **API Endpoint & DB Tables:** `GET /api/users` | `users`, `roles`, `evacuation_centers`.

#### UC-06: Register User Account (Super Admin Exclusive)
* **Actors:** Super Admin
* **Description:** Super Admin creates new Evacuation Admin or Evacuation Personnel accounts. The system enforces business rules, hashes passwords, maps roles, and generates standard UIDs (`SUP-`, `EAD-`, `EPE-`).
* **Preconditions:** Authenticated user is `super_admin`.
* **Main Flow:**
  1. Super Admin opens User Management modal and inputs First Name, Last Name, Password, Role, Contact Number, and optional Email.
  2. Frontend sends payload to `POST /api/users`.
  3. Backend validates uniqueness of contact/email via `StoreUserRequest`.
  4. `CreateUserAction` resolves role, hashes password, and creates row in `users`.
  5. `User::boot()` assigns prefixed UID (e.g., `EPE-2026-XXXXXX`).
* **API Endpoint & DB Tables:** `POST /api/users` | `users`, `roles`.

#### UC-07: Update User Profile & Role
* **Actors:** Super Admin, Evacuation Admin (for Personnel only)
* **Description:** Modifies official user parameters, contact numbers, or role designations.
* **API Endpoint & DB Tables:** `PUT /api/users/{id}` | `users`, `roles`.

#### UC-08: Deactivate / Delete User Account
* **Actors:** Super Admin, Evacuation Admin (Personnel only)
* **Description:** Executes a soft-delete (`deleted_at`) or flips `is_active = 0` to immediately block login access.
* **API Endpoint & DB Tables:** `DELETE /api/users/{id}` | `users`.

#### UC-09: Assign / Transfer Personnel to Center Station & Audit History
* **Actors:** Super Admin, Evacuation Admin
* **Description:** Station an Evacuation Personnel operator at a specific physical shelter facility, execute staff transfers, or relieve assignments with full audit tracking.
* **Preconditions:** Caller is Super Admin or Evacuation Admin; target user exists and has role `evac_personnel`. Target evacuation center exists in `evacuation_centers`.
* **Postconditions:** 
  - Previous active assignment for user in `center_personnel_assignments` marked `status = 'transferred'` with `relieved_at = now()`.
  - New assignment record inserted in `center_personnel_assignments` with `status = 'active'`, `assigned_by`, `assigned_at = now()`, and `event_id` (if disaster event active).
  - High-speed cached pointer `users.assigned_center_id` synchronized in the same atomic database transaction.
  - In-app notification (`user_notifications`) and TextBee SMS alert dispatched to personnel's contact number.
* **Main Flow:**
  1. Admin opens User Management panel, selects personnel, and opens the Station Assignment selector.
  2. Admin selects the target Evacuation Center and submits.
  3. System prompts confirmation modal with target center name: *"Are you sure you want to assign [Personnel Name] to [Evacuation Center Name]?"*.
  4. Upon confirmation, system executes atomic transaction:
     - Relieves active assignment (sets `relieved_at = now()`, `status = 'transferred'`).
     - Inserts new active record into `center_personnel_assignments`.
     - Updates cached pointer `users.assigned_center_id`.
  5. System generates in-app notification and sends SMS alert via TextBee.
  6. Frontend table and side-details drawer instantly update station badge.
* **Alternative Flows:**
  * Unassign / Relieve personnel → Sets active assignment in `center_personnel_assignments` to `status = 'completed'`, `relieved_at = now()`, sets `users.assigned_center_id = NULL`, and sends unassignment SMS.
  * Idempotent assignment (already stationed at selected center) → Returns no-op confirmation without creating duplicate rows.
  * Target center does not exist → HTTP 404 error returned.
* **API Endpoint & DB Tables:** `POST /api/users/{user}/assign-center` | `center_personnel_assignments`, `users`, `evacuation_centers`, `user_notifications`.

#### UC-09A: View Personnel Assignment History
* **Actors:** Super Admin, Evacuation Admin
* **Description:** Retrieves the complete historical and active station assignment audit log for a personnel user, showing assigned shelters, dates, relieving timestamps, assigned by admin names, and transfer remarks.
* **API Endpoint & DB Tables:** `GET /api/users/{user}/assignments` | `center_personnel_assignments`, `evacuation_centers`, `users`.

#### UC-09B: View Center Assigned Personnel Roster
* **Actors:** Super Admin, Evacuation Admin, Evacuation Personnel
* **Description:** Retrieves the active personnel roster and historical staff assignments for a given evacuation center facility.
* **API Endpoint & DB Tables:** `GET /api/evacuation-centers/{center}/personnel` | `center_personnel_assignments`, `users`, `roles`.

---

### Package 3: Evacuation Center & Room Configuration

#### UC-10: Create Evacuation Center
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Registers a new shelter facility with official name, capacity, GPS coordinates, and OpenStreetMap address.
* **API Endpoint & DB Tables:** `POST /api/evacuation-centers` | `evacuation_centers`.

#### UC-11: Configure & Toggle Accommodation Units (Rooms / Spaces)
* **Actors:** Evacuation Admin, Evacuation Personnel (Assigned Center), Super Admin
* **Description:** Subdivides a center into discrete accommodation units (e.g. Room 101, Gym Sector A) classified by `accommodation_types` with individual capacities, and supports non-destructive Enable/Disable (`active` / `inactive`) toggling (blocked while active unit allocations exist) so historical room records are never deleted.
* **API Endpoint & DB Tables:** `POST /api/centers/{centerId}/units`, `PUT /api/centers/{centerId}/units/{unitId}`, `PATCH /api/centers/{centerId}/units/{unitId}/status` | `accommodation_units`, `accommodation_types`.

#### UC-12: Update Center Details & Toggle Operational Status
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Adjusts total shelter capacity, GPS tags, and address details, or non-destructively enables/disables a facility (`active` / `inactive`). Disabling is blocked while active evacuations are admitted at the center; disabled centers render in slate gray on the interactive map and block new admissions while retaining historical logs.
* **API Endpoint & DB Tables:** `PUT /api/evacuation-centers/{center}`, `PATCH /api/evacuation-centers/{center}/status` | `evacuation_centers`.

#### UC-13: Monitor Center Capacity & Occupancy Rates
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Real-time visualization of occupancy metrics, available headcounts, and percentage capacity utilized.
* **API Endpoint & DB Tables:** `GET /api/evacuation-centers/{center}/capacity` | `evacuation_centers`, `evacuation_records`.

#### UC-14: Auto-Update Shelter Capacity Count
* **Actors:** System Automated Trigger
* **Description:** Internal database transaction that increments `current_occupancy` during intake and decrements during checkout.
* **DB Tables:** `evacuation_centers.current_occupancy`.

#### UC-15: Assign Shelters to Disaster Umbrella
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Links multiple operational centers to an active disaster event (e.g., Typhoon Typhoon Carina).
* **API Endpoint & DB Tables:** `PATCH /api/events/{id}/assign-centers` | `evacuation_centers.current_event_id`.

---

### Package 4: Evacuation Operations, Intake & Tracking

#### UC-16: Verify Household via QR Code Scanner
* **Actors:** Evacuation Personnel
* **Description:** Personnel scans the household's official QR code via device camera during an active ongoing disaster event (`ended_at IS NULL`) at an enabled (`active`) evacuation center. The system matches the SafeTrack/shared household registry, verifies members are not already evacuated elsewhere, and admits checked-in members.
* **API Endpoint & DB Tables:** `POST /api/evacuations/process-scan` | `households`, `household_members`, `evacuation_records`, `evacuated_members`, `disaster_events`.

#### UC-17: Verify Household via Demographic Search (Fallback)
* **Actors:** Evacuation Personnel
* **Description:** Fallback when QR is damaged or unavailable. Personnel searches by household head surname, ID, or street and manually verifies arriving members against an active ongoing disaster event.
* **API Endpoint & DB Tables:** `GET /api/evacuations/search-household`, `POST /api/evacuations/verify-manual` | `households`, `household_members`, `evacuation_records`.

#### UC-18: Admit Household & Update Status to Evacuated
* **Actors:** Evacuation Personnel
* **Description:** Personnel checks off arriving members and confirms admission under the active disaster event (`event_id` required; blocked if no active event is ongoing or if the center is `inactive`). Creates an `evacuation_records` entry with `household_status_id = 2` (`Evacuated`), optionally assigns an accommodation unit, and automatically increments center occupancy.
* **API Endpoint & DB Tables:** `POST /api/evacuations/admit` | `evacuation_records`, `evacuated_members`, `evacuation_centers`, `disaster_events`.

#### UC-19: Allocate Accommodation Unit / Room (Direct & Household Drawer)
* **Actors:** Evacuation Personnel, Evacuation Admin
* **Description:** Assigns, transfers, or releases living quarters (classroom, tent, designated space) for an admitted household. Can be executed either from the Accommodation Units management grid or directly inside the Evacuated Household Details side drawer.
* **Preconditions:** Household is verified and in `Evacuated` status (`household_status_id = 2`).
* **Postconditions:** `unit_allocations` record created or updated; unit occupancy count updated; evacuated household drawer updates assigned room badge.
* **Main Flow (Direct from Household Details Drawer):**
  1. Personnel opens Evacuated Households list and clicks a household row to open the side details drawer.
  2. Personnel navigates to the "Assigned Accommodation Unit" section and clicks "Assign Unit" or the unit dropdown.
  3. System lists available rooms with remaining bed/family capacity.
  4. Personnel selects target room/unit and confirms prompt: *"Are you sure you want to assign [Household Name] to [Unit Name]?"*.
  5. System allocates unit in `unit_allocations` and refreshes allocation status.
* **Alternative Flows:**
  * Room is at maximum capacity → Selection disabled with warning: *"Unit at full capacity"*.
  * Release / Unassign Unit → Removes unit allocation without checking out household.
* **API Endpoint & DB Tables:** `POST /api/centers/{centerId}/units`, `POST /api/units/{unitId}/allocations`, `DELETE /api/allocations/{id}` | `unit_allocations`, `accommodation_units`, `evacuation_records`.

#### UC-20: Monitor In-Center Stay Duration
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Tracks length of stay, admission timestamps, and medical/dietary requirements for current shelter occupants.
* **API Endpoint & DB Tables:** `GET /api/evacuations` | `evacuation_records`.

#### UC-21: Update Member-Level Evacuation Status
* **Actors:** Evacuation Personnel, Evacuation Admin
* **Description:** Updates status of individual family members (e.g. transferred to hospital, verified missing, returned home).
* **API Endpoint & DB Tables:** `PATCH /api/evacuations/{evacuationId}/members/{memberId}/status` | `evacuated_members`.

#### UC-22: Process Household Checkout & Release Unit
* **Actors:** Evacuation Personnel, Evacuation Admin
* **Description:** Formally releases a family departing the shelter. Records checkout timestamp, frees up allocated room space, and decrements shelter occupancy.
* **API Endpoint & DB Tables:** `POST /api/evacuations/{evacuationId}/checkout` | `evacuation_records`, `unit_allocations`, `evacuation_centers`.

#### UC-23: View Live & Historical Evacuation Records
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Browse and filter master logs of current evacuees and completed evacuations across centers.
* **API Endpoint & DB Tables:** `GET /api/evacuations` | `evacuation_records`.

---

### Package 5: SafeTrack Demographics & Privacy Isolation

#### UC-24: Sync Master Demographics from SafeTrack
* **Actors:** Super Admin, Evacuation Admin, System
* **Description:** Synchronizes verified household demographic baselines, street locations, and vulnerability flags from SafeTrack.
* **API Endpoint & DB Tables:** `POST /api/households/sync` | `households`, `household_members`, `addresses`.

#### UC-25: Restrict Demographic Data to Personnel Only
* **Actors:** System Security Boundary
* **Description:** Enforces architectural data isolation ensuring resident demographics are strictly consumed by authorized staff during intake and NEVER exposed to public portals or resident screens.
* **Policy Rule:** RBAC middleware filtering on all household demographic endpoints.

---

### Package 6: Evacuation Analytics & Demographic Intelligence

#### UC-26: Compute Real-Time Vulnerability Metrics
* **Actors:** System Automated Analytics Engine
* **Description:** Aggregates verified intake data to compute live demographic totals across active shelters.
* **API Endpoint & DB Tables:** `GET /api/analytics` | `analytics`, `evacuation_records`, `household_members`.

#### UC-27: View Age Cohorts (Children / Adults / Elderly)
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Inspects age breakdowns: Minors/Children (0–17), Productive Adults (18–59), and Senior Citizens (60+).

#### UC-28: View Pregnant & Lactating Women Count
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Visualizes total expectant mothers present across centers to prioritize maternal and pediatric aid.

#### UC-29: View PWD & Special Needs Count
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Visualizes evacuees tagged with physical or mental disabilities requiring accessible shelter amenities.

#### UC-30: View Gender Demographics
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Displays male-to-female ratios to evaluate sanitation and gender-separated quarters requirements.

#### UC-31: View Total Population Affected
* **Actors:** Evacuation Admin, Super Admin
* **Description:** High-level summary of total displaced households vs. total displaced individuals.

#### UC-32: Export Analytics & Official EvaTrack Reports (JSON & PDF)
* **Actors:** Super Admin, Evacuation Admin, Evacuation Personnel (Scoped to Assigned Center)
* **Description:** Exports consolidated real-time evacuation intelligence — including `DROMIC Master List`, `Demographic Summary`, `Center Utilization & Capacity`, `Vulnerable Groups Care List`, `Resource Requests`, `Center Issue Reports`, and `Hourly Intake Trends` — in both structured raw **JSON** and official branded **EvaTrack PDF** formats.
* **API Endpoint & DB Tables:** `GET /api/analytics/export/{reportType}?format=json|pdf` | `evacuation_records`, `evacuated_members`, `evacuation_centers`, `resource_requests`, `center_issue_reports`.

#### UC-32A: Serve External Partner Reports via M2M API (Raw JSON & Expiring Signed PDF)
* **Actors:** SafeTrack System (External API Consumer via `X-API-KEY`)
* **Description:** Machine-to-machine reporting gateway allowing SafeTrack and authorized DRRM partner systems to pull live structured JSON (`GET /api/v1/external/reports`) for dashboard statistics, or request official EvaTrack PDF compilation (`POST /api/v1/external/reports/generate` with `format: "pdf"`), returning 30-minute expiring HMAC-signed `download_url` (`inline` browser/iframe preview) and `attachment_url` (direct file download).
* **Preconditions:** Valid `X-API-KEY` header supplied; rate limit (`30 req/min`) not exceeded.
* **Main Flow:**
  1. SafeTrack sends `GET /api/v1/external/reports` for raw JSON dashboard data, or `POST /api/v1/external/reports/generate` with `{ "report_type": "...", "format": "pdf" }` upon a user's "Request Report" action.
  2. EvaTrack validates `X-API-KEY` (`ValidateExternalApiKey`), queries live database metrics, renders the official EvaTrack Blade template via DomPDF (`exports.general`, `exports.dromic`, `exports.demographic`, etc.), and stores the PDF in `storage/app/private/reports/` (or S3 via `REPORT_DISK`).
  3. EvaTrack returns HTTP 200 JSON containing `status: "success"`, `file_name`, `download_url`, `attachment_url`, and `expires_at`.
  4. SafeTrack previews or downloads the PDF via the signed URL (`GET /api/v1/external/reports/download/{filename}` protected by `signed` middleware, requiring no custom headers in browser iframes/tabs).
* **API Endpoint & DB Tables:** `GET /api/v1/external/reports`, `POST /api/v1/external/reports/generate`, `GET /api/v1/external/reports/download/{filename}` | `evacuation_records`, `evacuated_members`, `evacuation_centers`, `resource_requests`, `center_issue_reports`.

---

### Package 7: Center Incident & Condition Reporting

#### UC-33: Report Facility / Medical / Safety Incident
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** On-site personnel or admin logs an immediate facility issue (water outage, broken latrine), security threat, or medical emergency with an optional detailed description, dispatching real-time in-app notifications (`user_notifications`) to administrators.
* **Input Payload:** `evacuation_center_id`, `category` (`incident`, `facility_issue`, `health_issue`, `safety_issue`, `other`), `title`, optional `description`, `severity` (`low`, `medium`, `high`, `critical`), optional `attachments[]`.
* **API Endpoint & DB Tables:** `POST /api/center-issue-reports` | `center_issue_reports`, `center_issue_categories`, `severity_levels`, `center_issue_report_statuses`, `user_notifications`.

#### UC-34: Upload Multi-File Photo & Video Evidence
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Attaches one or more photographic or video evidence files (`attachments[]`) to document structural damage, safety hazards, or health conditions.
* **API Endpoint & DB Tables:** Handled within `POST /api/center-issue-reports` (`multipart/form-data`) | `center_issue_reports.attachment_path`.

#### UC-35: Monitor Shelter Health via Issues Kanban & List Views
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Visualizes facility problems across an interactive 4-column Kanban board (`Open`, `In Progress`, `Resolved`, `Closed`) and structured List View with inline side-drawer media inspection.
* **API Endpoint & DB Tables:** `GET /api/center-issue-reports` | `center_issue_reports`.

#### UC-36: Triage & Transition Issue Status with Reopen Caution Safeguard
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Advances or adjusts report status across workflow lanes and notifies the reporting staff via `user_notifications`. Moving an issue backward out of `Resolved` or `Closed` into `Open` / `In Progress` requires explicit confirmation via a caution warning prompt to prevent accidental reopening.
* **API Endpoint & DB Tables:** `PATCH /api/center-issue-reports/{id}/status` | `center_issue_reports`, `center_issue_report_statuses`, `user_notifications`.

#### UC-37: Edit or Delete Open Incident Report
* **Actors:** Evacuation Personnel (Own Open Reports), Evacuation Admin, Super Admin
* **Description:** Updates or removes erroneous/duplicate incident reports strictly while in `open` status; once triaged (`in_progress`, `resolved`, `closed`), reports are locked for audit integrity.
* **API Endpoint & DB Tables:** `PATCH /api/center-issue-reports/{id}`, `DELETE /api/center-issue-reports/{id}` | `center_issue_reports`.

---

### Package 8: Normalized Resource Requests & Response Coordination

#### UC-38: Submit Normalized In-Center Resource or Personnel Request
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Logs urgent shelter requisitions for relief supplies or response personnel using the normalized `resource_request_types` catalog (`GET /api/resource-request-types`), recording `resource_type_id` FK, `category` (`resource` / `personnel`), synchronized `resource_type` label (or custom specification when `Other` is selected), `quantity`, and optional notes, while notifying administrators via `user_notifications`.
* **Input Payload:** `evacuation_center_id`, `resource_type_id`, `resource_type`, `category`, `quantity`, `description`.
* **API Endpoint & DB Tables:** `GET /api/resource-request-types`, `POST /api/resource-requests` | `resource_requests`, `resource_request_types`, `resource_request_status`, `user_notifications`.

#### UC-39: Monitor Requests & Status Lifecycle via Kanban / List Board
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Interactive monitoring across a 5-stage Kanban board and List View (`pending` → `acknowledged` → `approved` / `rejected` → `delivered`) with side-drawer inspection. Pending requests can be cancelled/deleted prior to acknowledgment (`DELETE /api/resource-requests/{id}`).
* **API Endpoint & DB Tables:** `GET /api/resource-requests`, `DELETE /api/resource-requests/{id}` | `resource_requests`, `resource_request_types`, `resource_request_status`.

#### UC-40: Synchronize External Logistics Status Updates (ResQperation Managed)
* **Actors:** ResQperation System (Shared DB / Response Coordinator)
* **Description:** Resource request validation, approval, rejection, and delivery status updates are governed externally by the Barangay HQ / ResQperation response system rather than manually overridden by EvaTrack admins, ensuring single-authority logistics accountability while EvaTrack reflects live status changes in real time.
* **DB Tables:** `resource_requests`, `resource_request_status`.

#### UC-41: Expose Shelter Resource & Personnel Demands to ResQperation
* **Actors:** System Shared Database / External Reporting Bridge
* **Description:** Shares normalized `resource_requests` and `resource_request_types` records directly with ResQperation for HQ triage, dispatch coordination, and TrackingAid relief handoff.
* **External Integration:** Shared operational MySQL database (`resource_requests`, `resource_request_types`, `resource_request_status`).

---

### Package 9: SMS & Mobile Push Alerts (Admin Exclusive)

> **Access Control Rule:** Evacuation Personnel are strictly barred from creating or transmitting barangay-wide SMS and Push alerts to prevent decentralized panic, contradictory evacuation directives, and uncoordinated telco gateway expenses. All public warning broadcasts are restricted to Evacuation Admins and Super Admins.

#### UC-42: Broadcast SMS Alerts (Offline Citizens)
* **Actors:** Evacuation Admin, Super Admin *(Evacuation Personnel Restricted)*
* **Description:** Dispatches critical disaster advisories and evacuation orders over GSM cellular networks directly to resident phones.
* **API Endpoint & DB Tables:** `POST /api/notifications` | `notifications`, `notification_logs`.

#### UC-43: Dispatch Mobile Push Alerts (ResQperation)
* **Actors:** Evacuation Admin, Super Admin *(Evacuation Personnel Restricted)*
* **Description:** Sends high-priority push notifications with sound alerts to citizens using the ResQperation mobile app.
* **API Endpoint & DB Tables:** `POST /api/notifications` | `notifications`, `notification_logs`.

#### UC-44: Configure Recurring Broadcast Dispatches
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Automates repeating announcements (e.g. hourly weather updates or daily situationers) with designated intervals (`hourly`, `daily`, `weekly`) and cutoff dates.
* **Input Payload:** `is_recurring = true`, `recurrence_type` (`hourly`, `daily`, `weekly`), `recurrence_end_at`.
* **API Endpoint & DB Tables:** `POST /api/notifications` | `notifications`.

#### UC-45: Filter Target Audience & Recipient Scopes
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Selects explicit delivery scopes (`not_evacuated` for pre-disaster evacuation calls, `all` for public broadcasts, or specific evacuation centers for in-shelter notices) to prevent alert fatigue and optimize SMS delivery.
* **API Endpoint & DB Tables:** `POST /api/notifications` | `notifications`, `households`.

#### UC-46: Auto-Draft Center Status & Redirection Advisory (EVATRACK ADVISORY)
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Computes real-time occupancy and capacity rates across all operational evacuation centers, automatically auto-drafting an official "EVATRACK ADVISORY" that flags near-capacity shelters (≥80% full) to avoid and recommends open shelters with space available for optimal citizen crowd redirection.
* **API Endpoint & DB Tables:** `GET /api/evacuation-centers`, `POST /api/notifications` | `evacuation_centers`, `evacuation_records`, `notifications`.

#### UC-47: Monitor Dispatch Logs & Delivery Success Rates
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Inspects individual recipient delivery statuses (`sent`, `failed`, `pending`) and computes delivery success percentages.
* **API Endpoint & DB Tables:** `GET /api/notifications/{notification}/logs` | `notification_logs`.

#### UC-48: Cancel / Abort Scheduled Broadcast
* **Actors:** Evacuation Admin, Super Admin
* **Description:** Immediately terminates recurring dispatches or cancels scheduled alerts prior to transmission.
* **API Endpoint & DB Tables:** `DELETE /api/notifications/{notification}` | `notifications`.

---

### Package 10: Disaster Event Synchronization & Post-Event Lifecycle

> **Architectural Boundary Note:** Disaster event declaration and closure are authored externally in the shared database (`disaster_events`) by the Barangay HQ / ResQperation platform. EvaTrack listens directly to `disaster_events` (`started_at`, `ended_at`) to govern active admissions and automatically reset live operational displays without destroying historical logs.

#### UC-49: Monitor Active Disaster Events from Shared Database
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin, Resident / Household (Public Banner)
* **Description:** Reads ongoing disaster emergencies (`ended_at IS NULL`) from `disaster_events` to enable household intake admissions, scope operational dashboards, and display active emergency banners on the public map portal.
* **API Endpoint & DB Tables:** `GET /api/events`, `GET /api/events/active`, `GET /api/public/events/active` | `disaster_events`, `disaster_types`, `severity_levels`.

#### UC-50: Review Historical Disaster Scenarios & Event Logs
* **Actors:** Evacuation Personnel, Evacuation Admin, Super Admin
* **Description:** Inspects completed past disaster events (`ended_at IS NOT NULL`) and filters historical center evacuation rosters, analytics, and DROMIC/PDF exports by specific `event_id` without mixing them into live shelter counts.
* **API Endpoint & DB Tables:** `GET /api/events/history`, `GET /api/evacuations?event_id={id}` | `disaster_events`, `evacuation_records`, `event_center_history`.

#### UC-51: Automatic Live Operational Reset Upon External Event Closure
* **Actors:** System Automated Shared-DB Listener (Triggered by ResQperation setting `disaster_events.ended_at`)
* **Description:** As soon as an active disaster event's `ended_at` timestamp is populated in `disaster_events`, EvaTrack automatically clears stale `evacuation_centers.current_event_id` pointers, resets live center and accommodation unit occupancy counts to `0`, releases stale `unit_allocations`, and resets household statuses (`Evacuated` / `Returned Home`) back to default (`Not Evacuated`) across live views — while **immutably preserving** all historical `evacuation_records` and `evacuated_members` rows for auditing and reports.
* **DB Tables:** `disaster_events`, `evacuation_centers`, `evacuation_records`, `unit_allocations`.

---

### Package 11: Emergency Intervention & Oversight

#### UC-52: Emergency Override of Evac Admin Decisions
* **Actors:** Super Admin Only
* **Description:** Protocol-level override power to countermand center closures, re-allocate critical assets, or modify administrative settings during catastrophic contingencies.

#### UC-53: Emergency Override of Personnel Actions
* **Actors:** Super Admin Only
* **Description:** Direct administrative override to correct intake data, adjust erroneous allocations, or remediate shelter discrepancies.

#### UC-54: Global System Oversight & Audit Inspection
* **Actors:** Super Admin Only
* **Description:** Continuous monitoring across all system metrics, user actions, and error logs for accountability and governance compliance.
* **API Endpoint & DB Tables:** `GET /api/reports/system-wide` | System-wide audit inspection.

---

## 5. Role-to-Use-Case Traceability Matrix

| Use Case ID & Title | Super Admin | Evac Admin | Evac Personnel | Resident / Household | SafeTrack | ResQperation |
|:---|:---:|:---:|:---:|:---:|:---:|:---:|
| **UC-01 Login with Credentials** | ✓ | ✓ | ✓ | — | — | — |
| **UC-02 Logout & Revoke Session** | ✓ | ✓ | ✓ | — | — | — |
| **UC-03 View & Update Profile** | ✓ | ✓ | ✓ | — | — | — |
| **UC-04 Change Password** | ✓ | ✓ | ✓ | — | — | — |
| **UC-05 List System Users** | ✓ | ✓ | — | — | — | — |
| **UC-06 Register User Account** | **✓ (Exclusive)** | — | — | — | — | — |
| **UC-07 Update User Profile & Role** | ✓ | ✓ (Personnel) | — | — | — | — |
| **UC-08 Deactivate / Soft-Delete User** | ✓ | ✓ (Personnel) | — | — | — | — |
| **UC-09 Assign Personnel to Center Station** | ✓ | ✓ | — | — | — | — |
| **UC-10 Create Evacuation Center** | ✓ | ✓ | — | — | — | — |
| **UC-11 Configure & Toggle Units** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-12 Update Center & Toggle Status** | ✓ | ✓ | — | — | — | — |
| **UC-13 Monitor Center Capacity Rates** | ✓ | ✓ | ✓ | — | — | — |
| **UC-14 Auto-Update Shelter Capacity** | *System* | *System* | *System* | — | — | — |
| **UC-15 Assign Shelters to Event** | ✓ | ✓ | — | — | — | — |
| **UC-16 Verify via QR Scanner** | — | — | ✓ | Presents QR | Syncs data | — |
| **UC-17 Verify via Demographic Search** | — | — | ✓ | Presents ID | Syncs data | — |
| **UC-18 Admit Household (Active Event)** | — | — | ✓ | Admitted | — | Event State |
| **UC-19 Allocate Accommodation Unit** | — | — | ✓ | Allocated | — | — |
| **UC-20 Monitor In-Center Stay Duration** | ✓ | ✓ | ✓ | — | — | — |
| **UC-21 Update Member-Level Status** | ✓ | ✓ | ✓ | — | — | — |
| **UC-22 Process Checkout & Free Space** | ✓ | ✓ | ✓ | Released | — | — |
| **UC-23 View Evacuation Records** | ✓ | ✓ | ✓ | — | — | — |
| **UC-24 Sync Master Demographics** | *System* | ✓ | — | — | **Source** | — |
| **UC-25 Restrict Demographic Data** | *Policy* | *Policy* | *Policy* | Hidden | Isolated | — |
| **UC-26 Compute Vulnerability Metrics** | *System* | *System* | *System* | — | — | — |
| **UC-27 View Age Cohorts Breakdown** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-28 View Pregnant Women Count** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-29 View PWD / Special Needs Count**| ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-30 View Gender Demographics** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-31 View Total Affected Population** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-32 Export JSON & Official PDF Reports** | ✓ | ✓ | ✓ (Assigned) | — | — | — |
| **UC-32A External M2M Reports (JSON/PDF)** | *System* | — | — | — | **Consumer** | — |
| **UC-33 Report Incident / Center Issue** | ✓ | ✓ | ✓ | — | — | — |
| **UC-34 Upload Photo / Video Evidence** | ✓ | ✓ | ✓ | — | — | — |
| **UC-35 Monitor Issues Kanban & List** | ✓ | ✓ | ✓ | — | — | — |
| **UC-36 Triage Issue Status (w/ Caution)** | ✓ | ✓ | — | — | — | — |
| **UC-37 Edit / Delete Open Incident** | ✓ | ✓ | ✓ (Own Open) | — | — | — |
| **UC-38 Submit Normalized Resource Request** | ✓ | ✓ | ✓ | — | — | — |
| **UC-39 Monitor Resource Demands Board**| ✓ | ✓ | ✓ | — | — | — |
| **UC-40 Sync External Logistics Status** | — | — | — | — | — | **Authority** |
| **UC-41 Share Demands w/ ResQperation** | *System* | *System* | *System* | — | — | **Target** |
| **UC-42 Broadcast Emergency SMS** | ✓ | ✓ | — | **Receives** | — | — |
| **UC-43 Dispatch Mobile Push Alerts** | ✓ | ✓ | — | **Receives** | — | **Gateway** |
| **UC-44 Configure Recurring Dispatches** | ✓ | ✓ | — | **Receives** | — | **Gateway** |
| **UC-45 Filter Target Audience** | ✓ | ✓ | — | — | — | — |
| **UC-46 Include Center Status Advisory** | ✓ | ✓ | — | **Receives** | — | — |
| **UC-47 Monitor Dispatch Logs & Rates** | ✓ | ✓ | — | — | — | — |
| **UC-48 Cancel / Abort Scheduled Alert** | ✓ | ✓ | — | — | — | — |
| **UC-49 Monitor Active Shared-DB Events** | ✓ | ✓ | ✓ | Views Banner | — | **Source** |
| **UC-50 Review Historical Event Logs** | ✓ | ✓ | ✓ | — | — | — |
| **UC-51 Auto-Reset Live Views on Event End**| *System* | *System* | *System* | — | — | **Trigger** |
| **UC-52 Emergency Override of Admins** | **✓ (Exclusive)** | — | — | — | — | — |
| **UC-53 Emergency Override of Personnel**| **✓ (Exclusive)** | — | — | — | — | — |
| **UC-54 Global System Oversight** | **✓ (Exclusive)** | — | — | — | — | — |
