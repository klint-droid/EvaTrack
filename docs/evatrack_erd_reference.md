# EvaTrack – Entity Relationship Diagram (ERD) Reference

> [!NOTE]
> **Schema Source:** Verified directly against `docs/current_db_schema.sql` (`shared_db` / `mysql_v2`, generated **2026-12-10**) and active Laravel Eloquent domain models & repositories in **EvaTrack**.
> **Scope:** Documents all **51 active database entities** utilized by EvaTrack across **11 functional domains** within the shared capstone database (`EvaTrack` ↔ `SafeTrack` ↔ `ResQperation`). Legacy tables no longer present in `shared_db` (`center_occupancies`, `urgency_levels`) have been removed and replaced by their current schema structures (`evacuation_centers.current_occupancy`, `resource_request_types`, `event_center_history`, `audit_logs`, `personal_access_tokens`, `center_issue_report_comments`, and `resource_request_comments`).

---

## Table of Contents

1. [Visual ER Diagram (Mermaid)](#1-visual-er-diagram-mermaid)
2. [Domain Summary Overview](#2-domain-summary-overview)
3. [Detailed Entity Catalog & Attribute Significance](#3-detailed-entity-catalog--attribute-significance)
   - [Domain 1: Authentication, RBAC & Audit (6 Entities)](#domain-1-authentication-rbac--audit)
   - [Domain 2: Households, Members & Demographics (8 Entities)](#domain-2-households-members--demographics)
   - [Domain 3: Address & Philippine Geographic Hierarchy (8 Entities)](#domain-3-address--philippine-geographic-hierarchy)
   - [Domain 4: Disaster Events & Hazard Classification (4 Entities)](#domain-4-disaster-events--hazard-classification)
   - [Domain 5: Evacuation Centers & Operational History (2 Entities)](#domain-5-evacuation-centers--operational-history)
   - [Domain 6: Evacuation Intake & Tracking (2 Entities)](#domain-6-evacuation-intake--tracking)
   - [Domain 7: Accommodation Units & Room Allocation (3 Entities)](#domain-7-accommodation-units--room-allocation)
   - [Domain 8: Center Issue Reports & Triage (4 Entities)](#domain-8-center-issue-reports--triage)
   - [Domain 9: Resource Requests & Logistics Coordination (4 Entities)](#domain-9-resource-requests--logistics-coordination)
   - [Domain 10: Notifications & Multi-Channel Alerting (7 Entities)](#domain-10-notifications--multi-channel-alerting)
   - [Domain 11: Analytics & Background Job Monitoring (3 Entities)](#domain-11-analytics--background-job-monitoring)
4. [Complete Relationships & Cardinality Matrix](#4-complete-relationships--cardinality-matrix)

---

## 1. Visual ER Diagram (Mermaid)

```mermaid
erDiagram

    %% ==========================================
    %% 1. AUTHENTICATION, RBAC & AUDIT
    %% ==========================================
    roles ||--o{ users : "assigns role (role_id)"
    evacuation_centers |o--o{ users : "active station (assigned_center_id)"
    households |o--o{ users : "linked household (household_id)"
    household_members |o--o| users : "resident login (member_id)"
    users ||--o{ personal_access_tokens : "authenticates (tokenable_id)"
    users ||--o{ user_notifications : "receives (user_id)"
    users |o--o{ audit_logs : "performs (user_id)"

    users ||--o{ center_personnel_assignments : "assigned staff (user_id)"
    users |o--o{ center_personnel_assignments : "assigned by admin (assigned_by)"
    evacuation_centers ||--o{ center_personnel_assignments : "hosts staff (evacuation_center_id)"
    disaster_events |o--o{ center_personnel_assignments : "deployment event (event_id)"

    %% ==========================================
    %% 2. HOUSEHOLDS, MEMBERS & DEMOGRAPHICS
    %% ==========================================
    addresses |o--o{ households : "locates (address_id)"
    users |o--o{ households : "created by (created_by)"
    users |o--o{ households : "portal account (login_user_id)"
    households |o--o{ household_members : "contains (household_id)"

    genders |o--o{ household_members : "classifies (gender_id)"
    civil_statuses |o--o{ household_members : "classifies (civil_status_id)"
    relationships |o--o{ household_members : "defines relation (relationship_id)"

    household_members |o--o{ member_vulnerable_groups : "tagged with (member_id)"
    vulnerable_groups ||--o{ member_vulnerable_groups : "categorizes (vulnerable_group_id)"

    %% ==========================================
    %% 3. ADDRESS & GEOGRAPHIC HIERARCHY
    %% ==========================================
    regions ||--o{ provinces : "contains (region_id)"
    provinces ||--o{ cities : "contains (province_id)"
    cities ||--o{ barangays : "contains (city_id)"
    cities ||--o{ zipcodes : "assigned (city_id)"
    barangays ||--o{ sitios : "contains (barangay_id)"
    sitios ||--o{ puroks : "contains (sitio_id)"

    barangays |o--o{ addresses : "jurisdiction (barangay_id)"
    sitios |o--o{ addresses : "sub-area (sitio_id)"
    puroks |o--o{ addresses : "zone (purok_id)"
    zipcodes |o--o{ addresses : "postal code (zipcode_id)"

    %% ==========================================
    %% 4. DISASTER EVENTS & CLASSIFICATION
    %% ==========================================
    disaster_types ||--o{ disaster_events : "primary hazard (type_id)"
    severity_levels |o--o{ disaster_events : "rates threat (severity_level_id)"
    disaster_events |o--o{ disaster_event_types : "multi-hazard (event_id)"
    disaster_types ||--o{ disaster_event_types : "links hazard (type_id)"

    %% ==========================================
    %% 5. EVACUATION CENTERS & HISTORY
    %% ==========================================
    disaster_events |o--o{ evacuation_centers : "active event (current_event_id)"
    disaster_events ||--o{ event_center_history : "activated in (event_id)"
    evacuation_centers ||--o{ event_center_history : "participated in (evacuation_center_id)"

    %% ==========================================
    %% 6. EVACUATION INTAKE & TRACKING
    %% ==========================================
    disaster_events |o--o{ evacuation_records : "occurs during (event_id)"
    households |o--o{ evacuation_records : "evacuates (household_id)"
    evacuation_centers |o--o{ evacuation_records : "admits (center_id)"
    household_statuses |o--o{ evacuation_records : "tracks state (household_status_id)"
    users |o--o{ evacuation_records : "verified by (verified_by)"

    evacuation_records ||--o{ evacuated_members : "verifies (evacuation_id)"
    household_members |o--o{ evacuated_members : "checked in (member_id)"

    %% ==========================================
    %% 7. ACCOMMODATION UNITS & ALLOCATIONS
    %% ==========================================
    evacuation_centers |o--o{ accommodation_units : "subdivided into (center_id)"
    accommodation_types |o--o{ accommodation_units : "classifies (type_id)"
    evacuation_records ||--o{ unit_allocations : "assigned room (evacuation_id)"
    accommodation_units ||--o{ unit_allocations : "occupies (unit_id)"
    users |o--o{ unit_allocations : "allocated by (assigned_by)"

    %% ==========================================
    %% 8. CENTER ISSUE REPORTS
    %% ==========================================
    evacuation_centers |o--o{ center_issue_reports : "occurs at (evacuation_center_id)"
    users |o--o{ center_issue_reports : "reported by (reported_by)"
    users |o--o{ center_issue_reports : "handled by (handled_by)"
    center_issue_categories ||--o{ center_issue_reports : "categorizes (category_id)"
    severity_levels |o--o{ center_issue_reports : "rates urgency (severity_id)"
    center_issue_report_statuses |o--o{ center_issue_reports : "triage state (status_id)"
    center_issue_reports ||--o{ center_issue_report_comments : "discussed in (report_id)"
    users ||--o{ center_issue_report_comments : "authors (user_id)"

    %% ==========================================
    %% 9. RESOURCE REQUESTS & LOGISTICS
    %% ==========================================
    evacuation_centers |o--o{ resource_requests : "requested for (evacuation_center_id)"
    users |o--o{ resource_requests : "requested by (requested_by)"
    users |o--o{ resource_requests : "handled by (handled_by)"
    users |o--o{ resource_requests : "validated by (validated_by_user_id)"
    resource_request_types |o--o{ resource_requests : "catalog item (resource_type_id)"
    resource_request_status |o--o{ resource_requests : "workflow state (status_id)"
    resource_requests ||--o{ resource_request_comments : "discussed in (request_id)"
    users ||--o{ resource_request_comments : "authors (user_id)"

    %% ==========================================
    %% 10. NOTIFICATIONS & MULTI-CHANNEL ALERTING
    %% ==========================================
    users |o--o{ notifications : "dispatched by (sent_by)"
    disaster_events |o--o{ notifications : "scoped to event (evacuation_event_id)"
    evacuation_centers |o--o{ notifications : "scoped to center (evacuation_center_id)"
    recurrence_types |o--o{ notifications : "schedule rule (recurrence_type_id)"

    notifications ||--o{ notification_recipients : "targets (notification_id)"
    households |o--o{ notification_recipients : "receives (household_id)"

    notifications ||--o{ notification_logs : "logs dispatch (notification_id)"
    households |o--o{ notification_logs : "delivered to (household_id)"
    notification_channels ||--o{ notification_logs : "sent via (channel_id)"
    notification_statuses ||--o{ notification_logs : "delivery result (status_id)"

    households |o--o{ device_tokens : "registered devices (household_id)"
    household_members |o--o{ device_tokens : "member device (member_id)"
    users |o--o{ device_tokens : "user device (user_id)"
    personal_access_tokens |o--o{ device_tokens : "active session (selection_token_id)"

    %% ==========================================
    %% 11. ANALYTICS & JOB MONITORING
    %% ==========================================
    disaster_events |o--o{ analytics : "summarizes event (evacuation_event_id)"
    evacuation_centers |o--o{ analytics : "summarizes center (evacuation_center_id)"
    barangays |o--o{ analytics : "geographic rollup (barangay_id)"
    analytics_job_status ||--o{ analytics_job_logs : "job outcome (status_id)"
```

---

## 2. Domain Summary Overview

| # | Domain | Entities | Primary Operational Role in EvaTrack |
|---|---|---|---|
| 1 | **Authentication, RBAC & Audit** | `users`, `roles`, `personal_access_tokens`, `center_personnel_assignments`, `user_notifications`, `audit_logs` | Staff identity, role-based access control, Sanctum API tokens, personnel station history, staff alerts, and immutable action auditing |
| 2 | **Households, Members & Demographics** | `households`, `household_members`, `household_statuses`, `genders`, `civil_statuses`, `relationships`, `vulnerable_groups`, `member_vulnerable_groups` | Resident family registry, walk-in registration, demographic profiling, and vulnerability classification (`Child <18`, `Senior 60+`, `PWD`, `Pregnant`) |
| 3 | **Address & Geographic Hierarchy** | `addresses`, `regions`, `provinces`, `cities`, `barangays`, `sitios`, `puroks`, `zipcodes` | Standardized Philippine Standard Geographic Code (PSGC) hierarchy for household residences and barangay-level analytics |
| 4 | **Disaster Events & Classification** | `disaster_events`, `disaster_types`, `disaster_event_types`, `severity_levels` | Active/historical emergency lifecycle, single/multi-hazard tagging, and shared threat severity ratings |
| 5 | **Evacuation Centers & History** | `evacuation_centers`, `event_center_history` | Shelter registry, GPS coordinates, active/inactive visibility control, real-time occupancy bounds, and historical event activations |
| 6 | **Evacuation Intake & Tracking** | `evacuation_records`, `evacuated_members` | QR-code, manual, and walk-in household admissions, member-level headcount verification, and checkout/release tracking |
| 7 | **Accommodation Units & Allocation** | `accommodation_units`, `accommodation_types`, `unit_allocations` | Room/classroom/tent subdivision within centers and capacity-enforced household space assignment |
| 8 | **Center Issue Reports & Triage** | `center_issue_reports`, `center_issue_categories`, `center_issue_report_statuses`, `center_issue_report_comments` | Field incident reporting (medical, sanitation, facility damage, security), photo evidence attachment, triage resolution, and staff comment threads |
| 9 | **Resource Requests & Logistics** | `resource_requests`, `resource_request_types`, `resource_request_status`, `resource_request_comments` | Normalized shelter supply/manpower requisitions synchronized with ResQperation logistics, validation tracking, and staff coordination comments |
| 10 | **Notifications & Alerting** | `notifications`, `notification_recipients`, `notification_logs`, `notification_channels`, `notification_statuses`, `recurrence_types`, `device_tokens` | Scheduled, recurring, and immediate emergency broadcasts via Android SMS Gateway (`sms-gate.app`) / TextBee and OneSignal Push |
| 11 | **Analytics & Job Monitoring** | `analytics`, `analytics_job_logs`, `analytics_job_status` | Persisted demographic/evacuation snapshots for reporting and SafeTrack exports, plus automated rollup job telemetry |

> [!TIP]
> **Total Count:** 51 verified tables in `shared_db`. (Domain 5 contains 2 tables: `evacuation_centers` and `event_center_history`; note `evacuation_centers.current_occupancy` replaced the deprecated `center_occupancies` table.)

---

## 3. Detailed Entity Catalog & Attribute Significance

---

### Domain 1: Authentication, RBAC & Audit

#### 1.1 `users`
**Entity Description:** Master account table storing authenticated staff operators (Super Admin, Evacuation Admin, Evacuation Personnel) as well as shared resident/responder accounts across the capstone ecosystem. Controls login credentials, RBAC role membership, active station assignment, and account lifecycle (active/archived via `SoftDeletes`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `user_id` | `varchar(255)` | **PK**, NOT NULL | Business-formatted unique identifier (`SUP-YYYY-XXXXXX`, `EAD-YYYY-XXXXXX`, `EPE-YYYY-XXXXXX`) encoding role prefix and creation year for human-readable auditability. |
| `first_name` | `varchar(100)` | NULL | Operator's given name; combined with `last_name` to derive display names across UI and reports. |
| `last_name` | `varchar(100)` | NULL | Operator's surname for formal identification in audit trails and printed PDF exports. |
| `name` | `varchar(255)` | NULL | Stored full display name for compatibility with shared modules and external auth flows. |
| `username` | `varchar(100)` | NULL, INDEX | Optional alternative login handle used by partner systems in `shared_db`. |
| `email` | `varchar(255)` | NULL, INDEX | Primary login credential and OTP password-recovery email destination. |
| `email_verified_at` | `timestamp` | NULL | Timestamp recording email ownership verification when required by authentication workflows. |
| `password` | `varchar(255)` | NULL | Bcrypt-hashed password protecting system access (hidden from JSON serialization). |
| `role_id` | `int` | **FK → `roles.role_id`**, NULL, INDEX | Governs RBAC permissions (`1 = Super Admin`, `2 = Evacuation Admin`, `3 = Evacuation Personnel`). |
| `contact_number` | `varchar(50)` | NULL, INDEX | Staff mobile phone used for account lookup and 6-digit SMS OTP password recovery. |
| `assigned_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`**, NULL, INDEX | Denormalized active pointer to the Evacuation Personnel's currently assigned shelter for fast zero-join authorization checks. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`**, NULL, INDEX | Links resident portal/mobile accounts to their parent household record in `shared_db`. |
| `member_id` | `varchar(255)` | **FK → `household_members.member_id`**, **UNIQUE**, NULL | Enforces a 1-to-1 binding between a resident login account and a specific household member profile. |
| `is_active` | `tinyint(1)` | NULL | Account activation flag; prevents deactivated staff from authenticating without losing historical audit references. |
| `must_change_password` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Security flag forcing newly provisioned accounts to replace temporary credentials on first login. |
| `temp_password` | `varchar(255)` | NULL | Temporary credential field used during initial onboarding (hidden from API responses). |
| `remember_token` | `varchar(100)` | NULL | Laravel persistent session token for stateful web sessions (hidden from API responses). |
| `profile_photo` | `varchar(255)` | NULL | Relative storage path for the user's avatar image rendered in navigation bars and staff cards. |
| `security_question_1` | `varchar(100)` | NULL | First fallback security verification prompt for account recovery in shared modules. |
| `security_answer_1` | `varchar(255)` | NULL | Hashed answer to the first security question (hidden from API responses). |
| `security_question_2` | `varchar(100)` | NULL | Second fallback security verification prompt. |
| `security_answer_2` | `varchar(255)` | NULL | Hashed answer to the second security question (hidden from API responses). |
| `password_changed_at` | `timestamp` | NULL | Audit timestamp recording the most recent password update or OTP reset. |
| `created_at` | `datetime` | NULL | Account creation timestamp for administrative lifecycle tracking. |
| `updated_at` | `timestamp` | NULL | Last profile or permission modification timestamp. |
| `deleted_at` | `datetime` | NULL, INDEX | Soft-delete timestamp enabling Super Admin user archiving and safe restoration without breaking FKs. |

---

#### 1.2 `roles`
**Entity Description:** Lookup table defining system authorization roles and module-level capability flags across the shared platform. In EvaTrack, it strictly separates Super Admin, Evacuation Admin, and Evacuation Personnel privileges.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `role_id` | `int` | **PK**, NOT NULL | Canonical integer role ID referenced by middleware (`1 = super_admin`, `2 = evac_admin`, `3 = evac_personnel`). |
| `role_key` | `varchar(50)` | **UNIQUE**, NULL | Machine-readable slug (`super_admin`, `evac_admin`, `evac_personnel`) used in RBAC middleware and frontend route guards. |
| `role_name` | `varchar(100)` | NULL | Human-readable role title displayed in staff tables, badges, and user management modals. |
| `name` | `varchar(255)` | NULL | Compatibility display name column used by partner applications sharing `shared_db`. |
| `base_role_key` | `varchar(80)` | NULL | Parent role classification key for hierarchical role inheritance in shared modules. |
| `web_modules` | `json` | NULL | JSON list of permitted web modules/routes for dynamic frontend navigation scoping. |
| `can_manage_personnel` | `tinyint(1)` | NULL | Capability flag indicating whether the role may assign or transfer shelter personnel. |
| `can_approve_requests` | `tinyint(1)` | NULL | Capability flag indicating whether the role may approve or process resource requisitions. |

---

#### 1.3 `personal_access_tokens`
**Entity Description:** Laravel Sanctum bearer token store governing stateless REST API authentication between the EvaTrack React frontend (`EvaTrackFrontEnd`) and backend API, as well as partner mobile clients.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Surrogate primary key identifying each issued API token record. |
| `tokenable_id` | `varchar(255)` | NULL, COMPOSITE INDEX | Polymorphic owner identifier (stores `users.user_id`) tying the token to an authenticated staff member. |
| `tokenable_type` | `varchar(255)` | NULL, COMPOSITE INDEX | Polymorphic Eloquent model class (e.g., `App\Domains\Authentication\Models\User`). |
| `name` | `text` | NOT NULL | Token descriptor identifying the client session or device that requested authentication. |
| `token` | `varchar(64)` | **UNIQUE**, NULL | SHA-256 hash of the bearer token; ensures raw secrets are never persisted in plaintext. |
| `abilities` | `text` | NULL | JSON-encoded permission scopes granted to the token (typically `["*"]` for role-gated sessions). |
| `last_used_at` | `timestamp` | NULL | Tracks most recent API activity for session security auditing and idle monitoring. |
| `expires_at` | `timestamp` | NULL | Optional token expiration timestamp enforcing automatic session invalidation. |
| `created_at` | `timestamp` | NULL | Token issuance timestamp (login time). |
| `updated_at` | `timestamp` | NULL | Last metadata update timestamp (refreshed on `last_used_at` updates). |

---

#### 1.4 `center_personnel_assignments`
**Entity Description:** Authoritative historical and active station-assignment ledger mapping Evacuation Personnel to Evacuation Centers. Complements the cached `users.assigned_center_id` pointer by recording every assignment, transfer, and relief event with full accountability.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `assignment_id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Unique surrogate ID for each personnel deployment record. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the Evacuation Personnel deployed to the shelter. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the destination evacuation center where the personnel is stationed. |
| `assigned_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Records which Evacuation Admin executed the assignment or transfer for administrative accountability. |
| `event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`SET NULL`), NULL, INDEX | Links the deployment to the specific disaster operation active at the time of assignment. |
| `role_at_center` | `varchar(100)` | NULL, DEFAULT `'personnel'` | Functional on-site duty title (e.g., `personnel`, `camp_manager`, `intake_officer`). |
| `status` | `enum('active','completed','transferred')` | NOT NULL, DEFAULT `'active'`, INDEX | Tracks deployment lifecycle so only one active deployment governs current shelter duties while preserving history. |
| `assigned_at` | `timestamp` | NOT NULL, DEFAULT `CURRENT_TIMESTAMP`, INDEX | Exact timestamp when the staff member assumed duty at the center. |
| `relieved_at` | `timestamp` | NULL | Exact timestamp when the staff member was transferred or relieved from duty. |
| `remarks` | `text` | NULL | Operational notes explaining transfer reasons, shift handovers, or relief instructions. |
| `created_at` | `timestamp` | NULL, DEFAULT `CURRENT_TIMESTAMP` | Row creation timestamp. |
| `updated_at` | `timestamp` | NULL, ON UPDATE `CURRENT_TIMESTAMP` | Row modification timestamp. |

---

#### 1.5 `user_notifications`
**Entity Description:** In-app notification inbox for authenticated EvaTrack staff (Evacuation Admins and Personnel), delivering real-time operational alerts such as new resource requests, center issue reports, and station assignments.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Unique identifier for each staff in-app notification. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`CASCADE`), NOT NULL, INDEX | Target staff recipient who sees the alert in their dashboard bell menu. |
| `type` | `varchar(50)` | NOT NULL, DEFAULT `'general'` | Categorizes notification type (e.g., `issue_report`, `resource_request`, `assignment`) for UI icons and filtering. |
| `title` | `varchar(255)` | NOT NULL | Concise headline displayed in the notification dropdown. |
| `message` | `text` | NOT NULL | Full descriptive body summarizing the operational event. |
| `data` | `json` | NULL | Structured contextual payload (entity IDs, center IDs, route deep links) enabling one-click navigation. |
| `read_at` | `timestamp` | NULL, INDEX | Null while unread; populated upon user click to drive unread badge counters (indexed via `idx_user_notif_unread_created`). |
| `created_at` | `timestamp` | NULL | Timestamp when the notification was generated. |
| `updated_at` | `timestamp` | NULL | Timestamp when the notification read state was updated. |

---

#### 1.6 `audit_logs`
**Entity Description:** Immutable security and operations audit log recording sensitive state changes (such as deleting/disabling evacuation centers and modifying accommodation units) along with actor metadata and before/after JSON snapshots.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `audit_log_id` | `int` | **PK**, AUTO_INCREMENT | Sequential unique ID preserving exact chronological order of audited events. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`RESTRICT`), NULL, INDEX | Identifies the authenticated operator responsible for the action (`RESTRICT` prevents erasing audited actors). |
| `role_key` | `varchar(50)` | NULL | Snapshots the actor's role at the time of action even if their role changes later. |
| `module` | `varchar(80)` | NOT NULL, COMPOSITE INDEX | Functional subsystem affected (e.g., `evacuation_centers`, `accommodation_units`). |
| `action` | `varchar(80)` | NOT NULL, COMPOSITE INDEX | Operation performed (e.g., `delete`, `disable`, `update`, `create`). |
| `reference_table` | `varchar(80)` | NULL, COMPOSITE INDEX | Target database table modified by the audited operation. |
| `reference_id` | `varchar(255)` | NULL, COMPOSITE INDEX | Primary key value of the modified record for rapid forensic lookup. |
| `old_values` | `json` | NULL | Pre-change JSON snapshot enabling diff inspection and recovery verification. |
| `new_values` | `json` | NULL | Post-change JSON snapshot recording the resulting state. |
| `ip_address` | `varchar(45)` | NULL | IPv4/IPv6 client address captured for security forensics. |
| `user_agent` | `varchar(255)` | NULL | Browser/client user-agent string identifying the device used. |
| `created_at` | `datetime` | NULL, INDEX | Exact timestamp when the audited event occurred. |

---

### Domain 2: Households, Members & Demographics

#### 2.1 `households`
**Entity Description:** Master family/domicile registry shared with **SafeTrack** and extended by EvaTrack's walk-in registration workflow. Serves as the primary unit of QR-code identification, evacuation intake, room allocation, and emergency alert targeting.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `household_id` | `varchar(255)` | **PK**, NOT NULL | Canonical unique family ID (e.g., `NHH-YYYY-XXXXXX` or walk-in generated ID) encoded into household QR codes. |
| `household_code` | `varchar(255)` | **UNIQUE**, NULL | Secondary human-readable or QR lookup code guaranteeing unambiguous scanning and manual search. |
| `household_number` | `varchar(255)` | NULL | Barangay/census household serial number for LGU record cross-referencing. |
| `household_name` | `varchar(100)` | NULL | Family surname or household label displayed on intake rosters, room cards, and reports. |
| `email` | `varchar(255)` | NULL | Household contact email for digital advisories and profile completeness. |
| `member_count` | `int unsigned` | NOT NULL, DEFAULT `0` | Cached count of registered household members for fast roster summaries and walk-in validation. |
| `created_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Records which staff member registered the household (especially for EvaTrack walk-in registrations). |
| `address_id` | `int` | **FK → `addresses.address_id`** (`SET NULL`), NULL, INDEX | Links the household to its normalized residential address for barangay/purok filtering and analytics. |
| `contact_number` | `varchar(50)` | NULL | Primary mobile phone number targeted by EvaTrack's SMS emergency broadcast engine (`SmsGateService` / `TextBeeService`). |
| `emergency_contact` | `varchar(50)` | NULL | Secondary fallback contact number in case the primary head's phone is unreachable during a disaster. |
| `login_user_id` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Links the household to its associated resident portal/mobile account. |
| `created_at` | `timestamp` | NULL | Household registration timestamp. |
| `updated_at` | `timestamp` | NULL | Last profile modification timestamp. |
| `deleted_at` | `timestamp` | NULL, INDEX | Soft-delete timestamp preventing loss of historical evacuation records when a household is archived. |

---

#### 2.2 `household_members`
**Entity Description:** Individual persons belonging to a registered household. Drives EvaTrack's automated demographic classification (`Child < 18`, `Adult 18–59`, `Senior 60+`), biological validation (`Male` cannot be marked `Pregnant`), vulnerability analytics, and member-level shelter check-in.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `member_id` | `varchar(255)` | **PK**, NOT NULL | Unique individual person identifier synced with SafeTrack or generated during EvaTrack walk-in intake. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`** (`CASCADE`), NULL, INDEX | Associates the individual with their parent family unit. |
| `first_name` | `varchar(100)` | NULL | Member's given name for shelter roll calls and DROMIC-style rosters. |
| `middle_name` | `varchar(100)` | NULL | Member's middle name for disambiguating residents with identical first/last names. |
| `last_name` | `varchar(100)` | NULL | Member's surname. |
| `birth_date` | `date` | NOT NULL | Mandatory date of birth used to dynamically compute exact age, auto-flag `Child (< 18)` and `Senior (60+)`, and populate age-group analytics. |
| `gender_id` | `int` | **FK → `genders.gender_id`** (`SET NULL`), NULL, INDEX | Normalized sex/gender key used for gender breakdowns and enforcing the Male → non-Pregnant validation rule. |
| `relationship_id` | `int` | **FK → `relationships.relationship_id`** (`SET NULL`), NULL, INDEX | Normalized kinship role relative to the household head (`Head`, `Spouse`, `Child`, etc.). |
| `is_household_head` | `tinyint(1)` | NOT NULL, DEFAULT `0`, COMPOSITE INDEX | Flags the primary head of family; indexed with `household_id` for fast head-of-family lookup. |
| `can_report_for_household` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Indicates whether this member is authorized to represent and report status for the household. |
| `contact_number` | `varchar(50)` | NULL | Individual member mobile phone number for direct contact if separated from the household head. |
| `civil_status_id` | `int` | **FK → `civil_statuses.status_id`** (`SET NULL`), NULL, INDEX | Normalized marital/civil status classification for census completeness. |
| `occupation` | `int` | **FK → `occupations.occuaption_id`** (`SET NULL`), NULL, INDEX | Reference to shared `occupations` lookup table maintained by SafeTrack. |
| `education_level_id` | `int` | **FK → `education_levels.education_level_id`** (`SET NULL`), NULL, INDEX | Reference to shared `education_levels` lookup table maintained by SafeTrack. |
| `is_graduate` | `tinyint(1)` | NULL | Indicates completion of the member's recorded educational attainment level. |
| `is_pwd` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Person with Disability vulnerability flag directly driving priority shelter allocation and PWD analytics counts. |
| `is_senior` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Senior citizen flag (auto-computed at age 60+) used for elderly vulnerability counts and priority medical care. |
| `is_pregnant` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Pregnancy vulnerability flag (auto-blocked when gender is Male) used for maternal health prioritization and analytics. |
| `name` | `varchar(255)` | NULL | Denormalized full name synced from legacy/external census payloads. |
| `sex` | `varchar(1)` | NULL | Single-character sex indicator (`M`/`F`) retained for external census payload compatibility. |
| `gender` | `varchar(20)` | NULL | Textual gender fallback label retained for legacy/external sync compatibility. |
| `relation` | `varchar(50)` | NULL | Textual relationship fallback label retained for external sync compatibility. |
| `civil_status` | `varchar(50)` | NULL | Textual civil status fallback label retained for external sync compatibility. |
| `religion` | `varchar(100)` | NULL | Religious affiliation helpful for dietary sensitivity (e.g., Halal relief packs) in shelters. |
| `education_level` | `varchar(100)` | NULL | Textual education level label synced from external household payloads. |
| `special_needs` | `varchar(50)` | NULL | Concise notes on medical, dietary, mobility, or assistive requirements during shelter stay. |
| `legacy_member_id` | `varchar(255)` | NULL | Cross-reference ID mapping migrated census records to earlier dataset versions. |
| `created_at` | `timestamp` | NULL | Record creation timestamp. |
| `updated_at` | `timestamp` | NULL | Last modification timestamp. |
| `deleted_at` | `timestamp` | NULL, INDEX | Soft-delete timestamp preserving historical `evacuated_members` audit integrity. |

---

#### 2.3 `household_statuses`
**Entity Description:** Reference catalog defining the operational evacuation and safety states of a household during a disaster event (e.g., `Evacuated`, `Safe / Checked Out`, `Needs Rescue`), shared across EvaTrack, SafeTrack, and ResQperation.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, NOT NULL | Canonical status ID referenced by `evacuation_records.household_status_id` (e.g., `1 = Evacuated`, `6 = Checked Out / Returned Home`). |
| `status_key` | `varchar(50)` | **UNIQUE**, NULL | Stable machine-readable identifier preventing brittle label comparisons in backend queries. |
| `status_label` | `varchar(100)` | NULL | Human-readable status text rendered on admission badges and dashboards. |
| `severity_rank` | `tinyint unsigned` | NOT NULL, DEFAULT `0` | Numeric priority ordering allowing dashboards to sort critical/unaccounted households first. |
| `requires_rescue` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Cross-system flag signaling ResQperation whether this status triggers active rescue dispatch. |
| `color_hex` | `varchar(7)` | NULL | Standardized UI hex color (e.g., `#10B981`, `#EF4444`) ensuring visual consistency across apps. |
| `sort_order` | `smallint unsigned` | NOT NULL, DEFAULT `999` | Controls display order in dropdowns and filter lists. |
| `is_active` | `tinyint(1)` | NOT NULL, DEFAULT `1` | Allows deprecating legacy statuses without breaking historical evacuation records. |
| `safety_basis` | `varchar(6)` | NULL | Short safety classification grouping (`safe`, `risk`, etc.) used in cross-system status boards. |

---

#### 2.4 `genders`
**Entity Description:** Standardized gender taxonomy table normalizing resident sex/gender values for demographic breakdowns and maternal-eligibility validation.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `gender_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `household_members.gender_id`. |
| `gender_key` | `varchar(20)` | **UNIQUE**, NULL | Canonical machine slug (`male`, `female`, `other`) used in validation logic (e.g., disabling `is_pregnant` for `male`). |
| `gender_label` | `varchar(20)` | NULL | Human-readable display label (`Male`, `Female`, `Other`) for forms and analytics charts. |

---

#### 2.5 `civil_statuses`
**Entity Description:** Standardized marital/civil status lookup table supporting resident demographic profiling.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `household_members.civil_status_id`. |
| `status_key` | `varchar(20)` | **UNIQUE**, NULL | Machine-readable key (`single`, `married`, `widowed`, `separated`, `divorced`). |
| `status_label` | `varchar(100)` | NULL | Display label shown in member creation/edit modals. |

---

#### 2.6 `relationships`
**Entity Description:** Standardized kinship taxonomy describing how each member relates to the household head, including reporting-authority metadata.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `relationship_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `household_members.relationship_id`. |
| `relationship_key` | `varchar(50)` | **UNIQUE**, NULL | Machine-readable slug (`head`, `spouse`, `child`, `parent`, `sibling`, `relative`). |
| `relationship_label` | `varchar(100)` | NULL | Display label shown in household member rosters. |
| `is_head` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Automatically identifies which relationship type corresponds to the household head. |
| `is_immediate_family` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Distinguishes nuclear family members from extended relatives or boarders. |
| `can_report_for_household` | `tinyint(1)` | NOT NULL, DEFAULT `0` | Default authorization flag indicating whether holders of this relationship may check in the household. |
| `sort_order` | `smallint unsigned` | NOT NULL, DEFAULT `999` | Controls dropdown ordering in member registration forms. |
| `is_active` | `tinyint(1)` | NOT NULL, DEFAULT `1` | Enables/disables relationship options without affecting existing records. |
| `created_at` | `timestamp` | NULL, DEFAULT `CURRENT_TIMESTAMP` | Row creation timestamp. |
| `updated_at` | `timestamp` | NULL, ON UPDATE `CURRENT_TIMESTAMP` | Last update timestamp. |

---

#### 2.7 `vulnerable_groups`
**Entity Description:** Master taxonomy of specialized vulnerability classifications (`PWD`, `Pregnant`, `Infant`, `Senior`, `Lactating`) used for targeted relief prioritization and DROMIC vulnerability reporting.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `vulnerable_group_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `member_vulnerable_groups.vulnerable_group_id`. |
| `vulnerable_group_key` | `varchar(20)` | **UNIQUE**, NULL | Machine-readable classification slug used by analytics calculators and filters. |
| `vulnerable_group_label` | `varchar(100)` | NULL | Human-readable label shown in vulnerability badges and report tables. |

---

#### 2.8 `member_vulnerable_groups`
**Entity Description:** Many-to-many associative (junction) table linking individual `household_members` to one or more `vulnerable_groups` classifications (e.g., an individual who is both `Senior` and `PWD`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `int` | **PK**, AUTO_INCREMENT | Surrogate primary key for the vulnerability assignment record. |
| `member_id` | `varchar(255)` | **FK → `household_members.member_id`** (`CASCADE`), **UNIQUE (composite)**, NULL | Links to the vulnerable individual; composite unique key prevents duplicate tagging. |
| `vulnerable_group_id` | `int` | **FK → `vulnerable_groups.vulnerable_group_id`** (`CASCADE`), **UNIQUE (composite)**, NOT NULL, INDEX | Links to the assigned vulnerability category. |

---

### Domain 3: Address & Philippine Geographic Hierarchy

#### 3.1 `addresses`
**Entity Description:** Physical residence records linking households to standardized Barangay, Sitio, Purok, and Postal Code jurisdictions, plus detailed street/apartment/landmark metadata for field location and geographic alert targeting.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `address_id` | `int` | **PK**, AUTO_INCREMENT | Unique address identifier referenced by `households.address_id`. |
| `street_address` | `int` | NULL | Legacy numeric street reference retained for shared-database schema compatibility. |
| `street` | `varchar(255)` | NULL | Street or road name of the household residence. |
| `barangay_id` | `int` | **FK → `barangays.barangay_id`** (`SET NULL`), NULL, INDEX | Normalized Barangay jurisdiction (e.g., Barangay Mambaling) enabling geographic filtering and parent city/province/region resolution. |
| `barangay_name` | `varchar(255)` | NULL | Denormalized Barangay name cached for fast display without deep joins. |
| `sitio_id` | `int` | **FK → `sitios.sitio_id`** (`SET NULL`), NULL, INDEX | Normalized Sitio sub-area reference for hyper-local flood/evacuation zone targeting. |
| `purok_sitio` | `varchar(255)` | NULL | Combined Purok/Sitio text label for quick search and legacy display compatibility. |
| `house_number` | `varchar(255)` | NULL | Specific house or lot number on the street. |
| `purok_id` | `int` | **FK → `puroks.purok_id`** (`SET NULL`), NULL, INDEX | Normalized Purok zone reference nested beneath a Sitio. |
| `zipcode_id` | `int` | **FK → `zipcodes.zipcode_id`** (`SET NULL`), NULL, INDEX | Normalized postal code reference linked to the municipality/city. |
| `zip_code` | `varchar(50)` | NULL | Cached postal code string (e.g., `6000`) for rapid address formatting. |
| `full_address` | `varchar(500)` | NULL | Pre-formatted complete residence string displayed in household search and PDF exports. |
| `is_apartment` | `tinyint(1)` | NULL | Flags multi-unit residential buildings where floor/unit details are needed to locate evacuees. |
| `building_name` | `varchar(120)` | NULL | Name of apartment, condominium, or compound. |
| `floor_number` | `varchar(30)` | NULL | Floor level within a multi-story residential structure. |
| `unit_number` | `varchar(80)` | NULL | Specific apartment or housing unit identifier. |
| `room_number` | `varchar(80)` | NULL | Specific room identifier for boarding houses or dormitories. |
| `landmark` | `varchar(255)` | NULL | Nearby recognizable landmark assisting responders and field intake verification. |
| `created_at` | `timestamp` | NOT NULL | Address creation timestamp. |
| `updated_at` | `timestamp` | NULL | Last address update timestamp. |
| `deleted_at` | `timestamp` | NULL, COMPOSITE INDEX | Soft-delete timestamp indexed with `barangay_id` (`idx_addresses_barangay_deleted`) for fast active-resident queries. |

---

#### 3.2 `regions`
**Entity Description:** Top-level Philippine Standard Geographic Code (PSGC) administrative region lookup (e.g., Region VII – Central Visayas).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `region_id` | `int` | **PK**, NOT NULL | Unique region identifier referenced by `provinces.region_id`. |
| `region_code` | `varchar(20)` | **UNIQUE**, NULL | Official PSGC region code preventing duplicate regional entries. |
| `region_name` | `varchar(100)` | NULL | Official human-readable region name. |

#### 3.3 `provinces`
**Entity Description:** Second-level PSGC administrative division nested under `regions` (e.g., Cebu).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `province_id` | `int` | **PK**, NOT NULL | Unique province identifier referenced by `cities.province_id`. |
| `province_code` | `varchar(20)` | **UNIQUE**, NULL | Official PSGC province code. |
| `province_name` | `varchar(100)` | NULL | Official province name. |
| `region_id` | `int` | **FK → `regions.region_id`** (`RESTRICT`), NOT NULL, INDEX | Parent region linking the province into the national geographic tree. |

#### 3.4 `cities`
**Entity Description:** Third-level PSGC city/municipality division nested under `provinces` (e.g., Cebu City).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `city_id` | `int` | **PK**, NOT NULL | Unique city/municipality identifier referenced by `barangays.city_id` and `zipcodes.city_id`. |
| `city_code` | `varchar(20)` | **UNIQUE**, NULL | Official PSGC city/municipality code. |
| `city_name` | `varchar(100)` | NULL | Official city or municipality name. |
| `province_id` | `int` | **FK → `provinces.province_id`** (`RESTRICT`), NOT NULL, INDEX | Parent province reference. |

#### 3.5 `barangays`
**Entity Description:** Fourth-level PSGC barangay division nested under `cities` (e.g., Barangay Mambaling). Serves as the primary LGU operational jurisdiction for EvaTrack analytics and address linkage.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `barangay_id` | `int` | **PK**, NOT NULL | Unique barangay identifier referenced by `addresses`, `sitios`, and `analytics`. |
| `barangay_code` | `varchar(20)` | **UNIQUE**, NULL | Official PSGC barangay code. |
| `barangay_name` | `varchar(100)` | NULL | Official barangay name displayed on reports and resident filters. |
| `city_id` | `int` | **FK → `cities.city_id`** (`RESTRICT`), NOT NULL, INDEX | Parent city/municipality reference. |

#### 3.6 `sitios`
**Entity Description:** Sub-barangay community division nested under `barangays`, enabling targeted evacuation advisories for localized flood or landslide zones.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `sitio_id` | `int` | **PK**, NOT NULL | Unique sitio identifier referenced by `puroks.sitio_id` and `addresses.sitio_id`. |
| `sitio_name` | `varchar(100)` | NULL | Community/sitio name shown in address dropdowns. |
| `barangay_id` | `int` | **FK → `barangays.barangay_id`** (`RESTRICT`), NOT NULL, INDEX | Parent barangay jurisdiction. |

#### 3.7 `puroks`
**Entity Description:** Finest-grained community zone nested under `sitios`, used for household-level neighborhood grouping.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `purok_id` | `int` | **PK**, NOT NULL | Unique purok identifier referenced by `addresses.purok_id`. |
| `purok_name` | `varchar(100)` | NULL | Neighborhood purok label. |
| `sitio_id` | `int` | **FK → `sitios.sitio_id`** (`RESTRICT`), NOT NULL, INDEX | Parent sitio reference. |

#### 3.8 `zipcodes`
**Entity Description:** Postal code reference table linked to `cities`, normalizing postal metadata for household addresses.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `zipcode_id` | `int` | **PK**, NOT NULL | Unique postal record identifier referenced by `addresses.zipcode_id`. |
| `zipcode` | `varchar(10)` | NULL | Standard 4-digit Philippine postal code (e.g., `6000`). |
| `city_id` | `int` | **FK → `cities.city_id`** (`RESTRICT`), NOT NULL, INDEX | City/municipality served by this postal code. |

---

### Domain 4: Disaster Events & Hazard Classification

#### 4.1 `disaster_events`
**Entity Description:** Represents active and historical disaster operations (e.g., Typhoon, Flood, Fire, Earthquake) synchronized across EvaTrack, SafeTrack, and ResQperation. Scopes all evacuation admissions, active centers, emergency broadcasts, and analytics exports.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `event_id` | `varchar(255)` | **PK**, NOT NULL | Formatted event code (`EVT-YYYYMMDD-XXXXXX`) uniquely scoping all operations for a disaster incident. |
| `name` | `varchar(100)` | NULL | Official disaster event title (e.g., `"Typhoon Odette"` or `"Mambaling Fire Incident"`) shown across portals and PDF headers. |
| `type_id` | `int` | **FK → `disaster_types.type_id`** (`RESTRICT`), NOT NULL, INDEX | Primary hazard classification required for every disaster event. |
| `severity_level_id` | `int` | **FK → `severity_levels.severity_id`** (`SET NULL`), NULL, INDEX | Threat severity / alert signal rating guiding response urgency. |
| `started_at` | `datetime` | NULL, COMPOSITE INDEX | Event declaration timestamp defining the start of the operational analytics window. |
| `ended_at` | `datetime` | NULL, **CHECK (`chk_de_event_timeline`)**, INDEX | Event termination timestamp (`NULL` = currently active); CHECK constraint enforces `ended_at >= started_at`. |
| `rescue_priority_version` | `bigint unsigned` | NULL | Optimistic concurrency/version counter maintained by ResQperation for synchronized rescue queue ordering. |
| `created_at` | `timestamp` | NULL | Record creation timestamp. |
| `updated_at` | `timestamp` | NULL | Last modification timestamp. |
| `deleted_at` | `timestamp` | NULL, COMPOSITE INDEX | Soft-delete timestamp; deleting an event cleanly detaches `current_event_id`, closes active admissions, and frees unit allocations. |

---

#### 4.2 `disaster_types`
**Entity Description:** Master catalog of standardized hazard categories (`TYPHOON`, `FLOOD`, `EARTHQUAKE`, `FIRE`, `LANDSLIDE`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `type_id` | `int` | **PK**, NOT NULL | Canonical hazard ID referenced by `disaster_events` and `disaster_event_types`. |
| `type_code` | `varchar(20)` | **UNIQUE**, NULL | Standardized uppercase machine code (e.g., `TYPHOON`, `FLOOD`) used for icon mapping and API filters. |
| `type_name` | `varchar(100)` | NULL | Human-readable hazard title displayed on Public Portal banners and reports. |
| `is_active` | `tinyint(1)` | NULL | Controls whether the hazard category is selectable for new events. |
| `created_at` | `timestamp` | NULL | Creation timestamp. |
| `updated_at` | `timestamp` | NULL | Last update timestamp. |
| `deleted_at` | `timestamp` | NULL | Soft-delete timestamp preserving historical disaster classifications. |

---

#### 4.3 `disaster_event_types`
**Entity Description:** Many-to-many associative table supporting compound multi-hazard events (e.g., a Typhoon simultaneously triggering Flooding and Landslides).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `event_type_id` | `int` | **PK**, AUTO_INCREMENT | Surrogate primary key for the event-hazard association. |
| `event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`CASCADE`), **UNIQUE (composite)**, NULL | Links to the disaster event; paired uniquely with `type_id` to prevent duplicate hazard tags. |
| `type_id` | `int` | **FK → `disaster_types.type_id`** (`RESTRICT`), **UNIQUE (composite)**, NOT NULL, INDEX | Links to each associated hazard category. |

---

#### 4.4 `severity_levels`
**Entity Description:** Shared threat-severity and incident-priority taxonomy (`low`, `moderate`, `high`, `critical`) used by both `disaster_events` and `center_issue_reports`.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `severity_id` | `int` | **PK**, NOT NULL | Primary key referenced by `disaster_events.severity_level_id` and `center_issue_reports.severity_id`. |
| `severity_key` | `varchar(50)` | **UNIQUE**, NULL | Stable machine key (`low`, `moderate`, `high`, `critical`) driving color-coded badges and escalation sorting. |
| `severity_label` | `varchar(100)` | NULL | Display title shown in UI dropdowns, alerts, and reports. |
| `severity_desc` | `varchar(255)` | NULL | Operational description defining the criteria for each severity tier. |

---

### Domain 5: Evacuation Centers & Operational History

#### 5.1 `evacuation_centers`
**Entity Description:** Registry of designated shelter facilities (schools, gymnasiums, covered courts, barangay halls). Stores geospatial coordinates for Public Portal interactive maps & OSRM routing, capacity thresholds, live headcount occupancy, and active/inactive operational status (disabled centers are locked from intake and hidden from the Public Portal).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `evacuation_center_id` | `varchar(255)` | **PK**, NOT NULL | Formatted shelter identifier (`EC-YYYY-XXXXXX`) used across intake, analytics, alerts, and personnel assignments. |
| `current_event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`SET NULL`), NULL, INDEX | Links the center to its currently active disaster operation (`NULL` when standing by between events). |
| `name` | `varchar(100)` | NULL | Official facility name (e.g., `"Mambaling Elementary School"`) shown on maps, rosters, and PDF exports. |
| `center_type` | `varchar(80)` | NULL | Structural facility category (e.g., `School`, `Gymnasium`, `Barangay Hall`, `Covered Court`). |
| `latitude` | `decimal(10,7)` | NULL, **CHECK (`chk_ec_latitude`: -90 to 90)** | High-precision GPS latitude powering Leaflet map markers and OSRM nearest-center routing. |
| `longitude` | `decimal(10,7)` | NULL, **CHECK (`chk_ec_longitude`: -180 to 180)** | High-precision GPS longitude paired with `latitude` for exact geospatial plotting. |
| `capacity` | `int` | NULL, **CHECK (`chk_ec_capacity`: >= 0)** | Maximum individual occupancy limit; used to calculate utilization %, vacancy, and overcrowding warnings. |
| `status` | `varchar(30)` | NOT NULL, DEFAULT `'active'`, COMPOSITE INDEX | Operational state (`active`, `inactive`, `full`, `maintenance`); `inactive` centers are excluded from Public Portal live feeds and blocked from admissions. |
| `current_occupancy` | `int` | NULL, **CHECK (`chk_ec_occupancy`: >= 0)** | Real-time synchronized individual evacuee headcount maintained by `EloquentEvacuationRepository::syncCenterOccupancy()` (replaces legacy `center_occupancies`). |
| `contact_person` | `varchar(150)` | NULL | On-site camp focal person or school principal contact name. |
| `contact_number` | `varchar(30)` | NULL | Direct facility phone number displayed on the Public Portal for resident inquiries. |
| `osm_address` | `varchar(255)` | NULL | OpenStreetMap / street location label describing the shelter's physical address. |
| `notes` | `text` | NULL | Operational remarks regarding facility amenities, accessibility ramps, generator availability, or restrictions. |
| `created_at` | `datetime` | NULL | Facility registration timestamp. |
| `updated_at` | `datetime` | NULL | Last configuration or occupancy sync timestamp. |
| `deleted_at` | `datetime` | NULL, COMPOSITE INDEX | Soft-delete timestamp ensuring historical event records and analytics remain intact if a facility is retired. |

---

#### 5.2 `event_center_history`
**Entity Description:** Many-to-many associative history table recording every Evacuation Center activated during each Disaster Event. Preserves historical participation even after `evacuation_centers.current_event_id` is cleared or reassigned to a newer disaster.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Surrogate primary key for each event-center activation record. |
| `event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`CASCADE`), **UNIQUE (composite)**, NOT NULL | Identifies the disaster event; unique pair prevents duplicate activation rows. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`CASCADE`), **UNIQUE (composite)**, NOT NULL, INDEX | Identifies the shelter facility activated during that event. |
| `created_at` | `timestamp` | NULL | Timestamp when the center was first activated for the event. |
| `updated_at` | `timestamp` | NULL | Last modification timestamp of the activation record. |

---

### Domain 6: Evacuation Intake & Tracking

#### 6.1 `evacuation_records`
**Entity Description:** Core transactional admission ticket recording a household's arrival, verification, active stay, and checkout/release at an Evacuation Center during a Disaster Event. Serves as the primary data source for live occupancy, Public Portal feeds, and SafeTrack external reports.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `evacuation_id` | `int` | **PK**, AUTO_INCREMENT | Unique admission ticket ID referenced by `evacuated_members` and `unit_allocations`. |
| `event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Associates the admission with a specific disaster operation for event-scoped analytics and historical filtering. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`** (`CASCADE`), NULL, COMPOSITE INDEX | Identifies the admitted family; prevents duplicate concurrent active admissions for the same household. |
| `center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`CASCADE`), NULL, COMPOSITE INDEX | Identifies the host evacuation shelter receiving the household. |
| `household_status_id` | `int` | **FK → `household_statuses.status_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Tracks whether the household is currently checked in (`Evacuated`) or released/checked out (`Not Evacuated` / `Returned Home`). |
| `evacuated_count` | `int` | NULL | Verified count of household members physically present at the shelter; drives center occupancy and room capacity math. |
| `method` | `enum('qr','manual')` | NULL | Records intake workflow (`qr` for SafeTrack QR scan; `manual` for search or walk-in registration) for intake-channel analytics. |
| `verified_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Identifies the Evacuation Personnel who verified and admitted the household. |
| `verified_at` | `datetime` | NULL | Timestamp of physical check-in verification used for arrival trend timelines. |
| `created_at` | `datetime` | NULL | Admission record creation timestamp. |
| `updated_at` | `datetime` | NULL | Last modification timestamp (including member headcount updates or household checkout time). |

---

#### 6.2 `evacuated_members`
**Entity Description:** Member-level check-in ledger recording exactly which individuals from a household are physically present in the shelter (supporting partial-family evacuations where some members stay behind or arrive later). Powers exact age, gender, and vulnerability analytics.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `evacuated_member_id` | `int` | **PK**, AUTO_INCREMENT | Surrogate primary key for the individual member check-in record. |
| `evacuation_id` | `int` | **FK → `evacuation_records.evacuation_id`** (`CASCADE`), **UNIQUE (composite)**, NOT NULL | Links to the parent household admission ticket; cascades cleanly if an intake is voided. |
| `member_id` | `varchar(255)` | **FK → `household_members.member_id`** (`CASCADE`), **UNIQUE (composite)**, NULL, INDEX | Links to the physically verified person; composite unique key prevents double-counting the same person in one admission. |
| `verified_at` | `datetime` | NULL | Exact timestamp when the individual member's physical presence was confirmed by staff. |

---

### Domain 7: Accommodation Units & Room Allocation

#### 7.1 `accommodation_units`
**Entity Description:** Sub-spaces within an Evacuation Center (such as individual classrooms, modular tents, gym bays, or isolation rooms) allowing camp personnel to manage interior crowding and assign families to specific quarters.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `unit_id` | `int` | **PK**, AUTO_INCREMENT | Unique room/unit identifier referenced by `unit_allocations.unit_id`. |
| `center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`CASCADE`), NULL, COMPOSITE INDEX | Links the room/tent to its parent evacuation center. |
| `name` | `varchar(100)` | NULL | Human-readable room designation (e.g., `"Room 101"`, `"Modular Tent B-2"`). |
| `type_id` | `int` | **FK → `accommodation_types.type_id`** (`SET NULL`), NULL, INDEX | Categorizes the living quarter type (Classroom, Tent, Covered Court, Isolation Room). |
| `max_capacity` | `int` | NULL | Maximum individual evacuees permitted inside this unit; enforced before allowing new room allocations. |
| `created_at` | `datetime` | NULL | Unit creation timestamp. |
| `deleted_at` | `datetime` | NULL, COMPOSITE INDEX | Soft-delete timestamp enabling safe unit retirement without invalidating past allocation audits. |

---

#### 7.2 `accommodation_types`
**Entity Description:** Lookup table standardizing structural types of shelter living quarters across evacuation centers.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `type_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `accommodation_units.type_id`. |
| `type_key` | `varchar(50)` | **UNIQUE**, NULL | Machine-readable slug (`classroom`, `modular_tent`, `gym_floor`, `isolation_room`). |
| `type_label` | `varchar(100)` | NULL | Display title shown in room management UI and capacity breakdowns. |

---

#### 7.3 `unit_allocations`
**Entity Description:** Transactional assignment linking an admitted household (`evacuation_records`) to a specific interior room or tent (`accommodation_units`), enabling real-time per-room headcount tracking and family locatability.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `allocation_id` | `int` | **PK**, AUTO_INCREMENT | Unique room-assignment ticket identifier. |
| `evacuation_id` | `int` | **FK → `evacuation_records.evacuation_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the admitted household being assigned to a room. |
| `unit_id` | `int` | **FK → `accommodation_units.unit_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the assigned classroom, tent, or bay. |
| `assigned_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Records the Evacuation Personnel who performed or updated the room assignment. |
| `selected_by_resident` | `tinyint(1)` | NULL | Flags whether the resident expressed a specific unit preference (e.g., ground-floor accessibility for PWD/Seniors). |
| `created_at` | `datetime` | NULL | Exact timestamp when the household was placed into the room. |

---

### Domain 8: Center Issue Reports & Triage

#### 8.1 `center_issue_reports`
**Entity Description:** Field incident tracking table for on-site problems reported at evacuation centers (medical emergencies, sanitation breakdowns, structural damage, security concerns), supporting photographic evidence and admin triage resolution.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `report_id` | `varchar(255)` | **PK**, NOT NULL | Formatted issue ticket code (`CIR-YYYY-XXXXXX`) for tracking and reference in external general reports. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Identifies the shelter experiencing the operational issue. |
| `reported_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Identifies the Evacuation Personnel or Admin who filed the incident report. |
| `handled_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Identifies the Admin or responder assigned to resolve the incident. |
| `category_id` | `int` | **FK → `center_issue_categories.category_id`** (`RESTRICT`), NOT NULL, INDEX | Classifies the incident domain (medical, sanitation, facility damage, security, food/water). |
| `title` | `varchar(150)` | NULL | Short headline summarizing the incident for alert feeds and issue tables. |
| `description` | `text` | NULL | Detailed field description, affected rooms/persons, and triage notes. |
| `severity_id` | `int` | **FK → `severity_levels.severity_id`** (`SET NULL`), NULL, INDEX | Urgency/severity rating (`low`, `moderate`, `high`, `critical`) guiding triage prioritization. |
| `status_id` | `int` | **FK → `center_issue_report_statuses.status_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Tracks triage workflow state from `pending` through `resolved` or `dismissed`. |
| `attachment_path` | `varchar(255)` | NULL | Storage path to uploaded photographic proof or incident documentation. |
| `created_at` | `datetime` | NULL, COMPOSITE INDEX | Timestamp when the issue was initially reported (used for response-time analytics). |
| `updated_at` | `datetime` | NULL | Timestamp of last triage status change or resolution. |

---

#### 8.2 `center_issue_categories`
**Entity Description:** Lookup table categorizing types of shelter operational incidents for structured reporting and analytics aggregation.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `category_id` | `int` | **PK**, NOT NULL | Primary key referenced by `center_issue_reports.category_id`. |
| `category_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug (`medical_emergency`, `facility_damage`, `sanitation`, `security`, `food_water`). |
| `category_label` | `varchar(100)` | NULL | Display title shown in filing forms and summary charts. |

---

#### 8.3 `center_issue_report_statuses`
**Entity Description:** Workflow state lookup governing the triage lifecycle of reported center issues.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, NOT NULL | Primary key referenced by `center_issue_reports.status_id`. |
| `status_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug (`pending`, `under_review`, `in_progress`, `resolved`, `dismissed`). |
| `status_label` | `varchar(100)` | NULL | Display status badge label. |

---

#### 8.4 `center_issue_report_comments`
**Entity Description:** Chronological discussion thread table storing staff comments, triage follow-ups, and on-site status notes posted on individual `center_issue_reports` tickets from EvaTrack's Kanban modal and List drawer.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `comment_id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Unique surrogate identifier for each issue comment entry. |
| `report_id` | `varchar(255)` | **FK → `center_issue_reports.report_id`** (`CASCADE`), NOT NULL, COMPOSITE INDEX | Links the comment to its parent center issue report; indexed with `created_at` (`idx_circ_report_created`) for fast chronological thread loading. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the staff author (Super Admin, Evacuation Admin, or Evacuation Personnel) for attribution, role badges, and delete permissions. |
| `body` | `text` | NOT NULL | Plain-text comment message (up to 2,000 characters) recording coordination notes, field updates, or resolution details. |
| `created_at` | `timestamp` | NULL, DEFAULT `CURRENT_TIMESTAMP`, COMPOSITE INDEX | Exact timestamp when the comment was posted, driving chronological ordering and relative-time labels. |
| `updated_at` | `timestamp` | NULL, ON UPDATE `CURRENT_TIMESTAMP` | Tracks the last modification timestamp of the comment record. |
| `deleted_at` | `timestamp` | NULL, INDEX | Soft-delete timestamp (`idx_circ_deleted`) allowing safe comment removal without losing forensic history. |

---

### Domain 9: Resource Requests & Logistics Coordination

#### 9.1 `resource_requests`
**Entity Description:** Requisition table tracking food packs, potable water, hygiene kits, medicines, cots, and manpower requested by Evacuation Centers. Directly shared in `shared_db` with **ResQperation** for cross-system logistics validation, dispatch tracking, and fulfillment.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `request_id` | `varchar(255)` | **PK**, NOT NULL | Formatted requisition code (`REQ-YYYY-XXXXXX`) tracked end-to-end between EvaTrack and ResQperation. |
| `request_source` | `varchar(80)` | NULL | Identifies the originating system or portal (e.g., `evatrack`, `resqperation`) for multi-system provenance. |
| `source_reference` | `varchar(120)` | NULL | External reference ticket ID when correlated with an upstream request or incident. |
| `category` | `varchar(30)` | NULL | High-level request classification (e.g., `resource`, `manpower`, `medical`, `food`) derived from `resource_request_types`. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Shelter facility needing the requested supplies or personnel. |
| `requested_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Evacuation Personnel or Admin who submitted the requisition. |
| `handled_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Admin or logistics officer processing/approving the requisition. |
| `resource_type_id` | `int` | **FK → `resource_request_types.type_id`** (`SET NULL`), NULL, INDEX | Normalized reference to the standardized supply/inventory catalog item. |
| `resource_type` | `varchar(100)` | NULL | Snapshot label of the requested resource type for historical readability and reports. |
| `item_name` | `varchar(150)` | NULL | Specific item name (e.g., `"Family Food Pack"`, `"Bottled Water 1L"`) for warehouse picking. |
| `quantity` | `int` | NULL | Requested numeric volume of items or manpower units. |
| `unit` | `varchar(50)` | NULL | Unit of measurement (e.g., `packs`, `boxes`, `liters`, `personnel`). |
| `description` | `text` | NULL | Operational justification, beneficiary count, or special delivery notes. |
| `destination` | `varchar(255)` | NULL | Delivery drop-off point or specific shelter building/gate instructions. |
| `status_id` | `int` | **FK → `resource_request_status.status_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Current logistics fulfillment state (`pending`, `approved`, `in_transit`, `delivered`, `rejected`). |
| `validation_status` | `varchar(30)` | NOT NULL, DEFAULT `'needs_validation'` | Cross-system verification state (`needs_validation`, `validated`, `rejected`) used by ResQperation before dispatch release. |
| `validation_notes` | `text` | NULL | Remarks recorded by the validator explaining approval adjustments or denial reasons. |
| `validated_by_user_id` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Officer who validated the authenticity and urgency of the requisition. |
| `validated_at` | `datetime` | NULL | Timestamp when logistics validation was completed. |
| `released_for_tracking_at` | `datetime` | NULL | Timestamp when the validated requisition entered active delivery tracking. |
| `tracking_reference` | `varchar(120)` | NULL | Dispatch/waybill tracking number linking the request to physical relief transport. |
| `urgency_id` | `int` | NULL, INDEX | Optional numeric urgency indicator retained for backward compatibility after removal of `urgency_levels`. |
| `created_at` | `datetime` | NULL, COMPOSITE INDEX | Timestamp when the requisition was filed. |
| `updated_at` | `datetime` | NULL | Timestamp of last status update or fulfillment. |

---

#### 9.2 `resource_request_types`
**Entity Description:** Normalized catalog of standard relief supplies, depots, and requisition categories used by EvaTrack's normalized resource-request UI and shared logistics inventory.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `type_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `resource_requests.resource_type_id`. |
| `type_key` | `varchar(60)` | **UNIQUE**, NOT NULL | Stable machine-readable catalog slug preventing duplicate resource definitions. |
| `type_label` | `varchar(100)` | NOT NULL | Human-readable label shown in EvaTrack's resource request dropdowns. |
| `category` | `varchar(30)` | NOT NULL, DEFAULT `'resource'`, INDEX | Groups items into operational categories (`food`, `water`, `medical`, `hygiene`, `shelter`, `manpower`). |
| `resource_type` | `varchar(100)` | NULL | Standardized resource group classification mirrored onto `resource_requests`. |
| `item_name` | `varchar(150)` | NULL | Standard inventory item name. |
| `quantity` | `int` | NULL, DEFAULT `0` | Reference stock level or default pack quantity available in depot inventory. |
| `unit` | `varchar(50)` | NULL | Default measurement unit (`packs`, `kits`, `boxes`, `units`). |
| `storage_depot` | `varchar(150)` | NULL | Warehouse or barangay depot location storing this supply item. |
| `exp_date` | `date` | NULL | Expiration date for perishable food or medical supplies enabling FEFO (First-Expired, First-Out) tracking. |

---

#### 9.3 `resource_request_status`
**Entity Description:** Lookup table defining the standardized fulfillment lifecycle stages for logistics requests.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, NOT NULL | Primary key referenced by `resource_requests.status_id`. |
| `status_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug (`pending`, `acknowledged`, `approved`, `rejected`, `delivered`). |
| `status_label` | `varchar(100)` | NULL | Display status label used across EvaTrack and ResQperation boards. |

---

#### 9.4 `resource_request_comments`
**Entity Description:** Chronological coordination thread table storing remarks, delivery follow-ups, and logistics clarifications posted on `resource_requests` tickets from EvaTrack's Kanban modal and List drawer.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `comment_id` | `bigint unsigned` | **PK**, AUTO_INCREMENT | Unique surrogate identifier for each resource request comment entry. |
| `request_id` | `varchar(255)` | **FK → `resource_requests.request_id`** (`CASCADE`), NOT NULL, COMPOSITE INDEX | Links the comment to its parent resource request; indexed with `created_at` (`idx_rrc_request_created`) for fast chronological thread loading. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`CASCADE`), NOT NULL, INDEX | Identifies the staff member who posted the comment for author attribution, role badges, and delete authorization. |
| `body` | `text` | NOT NULL | Plain-text comment body (up to 2,000 characters) capturing supply updates, ETA remarks, or shortage clarifications. |
| `created_at` | `timestamp` | NULL, DEFAULT `CURRENT_TIMESTAMP`, COMPOSITE INDEX | Exact posting timestamp ordering the coordination thread chronologically. |
| `updated_at` | `timestamp` | NULL, ON UPDATE `CURRENT_TIMESTAMP` | Tracks the last modification timestamp of the comment record. |
| `deleted_at` | `timestamp` | NULL, INDEX | Soft-delete timestamp (`idx_rrc_deleted`) enabling non-destructive deletion of comments. |

---

### Domain 10: Notifications & Multi-Channel Alerting

#### 10.1 `notifications`
**Entity Description:** Master emergency broadcast entity storing evacuation advisories, weather alerts, and scheduled/recurring bulletins dispatched by Evacuation Admins via SMS (Android SMS Gateway `sms-gate.app` / TextBee fallback) and Push (OneSignal).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `notif_id` | `int` | **PK**, AUTO_INCREMENT | Unique broadcast identifier referenced by `notification_recipients` and `notification_logs`. |
| `message` | `text` | NULL | Emergency alert body text transmitted via SMS and Push notifications. |
| `sent_by` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Identifies the Evacuation Admin who authored and authorized the broadcast. |
| `evacuation_event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Links the alert to an active disaster event for event-scoped communication reporting. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Optional shelter target when an advisory applies specifically to evacuees of one center. |
| `scheduled_at` | `datetime` | NULL, COMPOSITE INDEX | Planned dispatch time processed by the `ProcessRecurringAlerts` scheduler (`NULL` = immediate send). |
| `is_recurring` | `tinyint(1)` | NULL | Flag enabling automated repeated alert dispatches during ongoing emergencies. |
| `recurrence_type_id` | `int` | **FK → `recurrence_types.type_id`** (`SET NULL`), NULL, INDEX | Normalized recurrence pattern (`hourly`, `daily`, `custom`) governing automated repeat cadence. |
| `recurrence_end_at` | `datetime` | NULL | Cutoff datetime after which recurring transmissions automatically halt. |
| `last_sent_at` | `datetime` | NULL | Timestamp of the most recent actual dispatch cycle; prevents duplicate sends within the same interval. |
| `created_at` | `datetime` | NULL, COMPOSITE INDEX | Broadcast creation timestamp. |
| `channel` | `varchar(50)` | NULL | Selected delivery medium (`sms`, `push`, `both`) controlling which gateway services execute. |
| `status` | `varchar(50)` | NULL, COMPOSITE INDEX | Overall broadcast state (`scheduled`, `sending`, `sent`, `partial`, `failed`, `cancelled`). |
| `target_filter` | `varchar(50)` | NULL | Audience segmentation filter (`all`, `evacuated`, `not_evacuated`, `center`, `barangay`). |
| `source_key` | `varchar(120)` | **UNIQUE**, NULL | Deduplication key preventing automated feeds from creating duplicate alert records. |
| `onesignal_id` | `varchar(36)` | NULL | Primary OneSignal notification UUID returned after Push API dispatch. |
| `onesignal_ids_json` | `json` | NULL | Array of OneSignal batch UUIDs when large recipient lists are chunked across multiple Push API requests. |
| `feed_payload_json` | `json` | NULL | Extensible JSON metadata storing custom recurrence intervals (`recurrence_interval_minutes/value/unit`) and rich feed payloads. |
| `advisory_source` | `varchar(16)` | NULL | External advisory agency code (e.g., `PAGASA`, `PHIVOLCS`, `LGU`) for official weather/hazard bulletins. |
| `advisory_fingerprint` | `varchar(64)` | **UNIQUE**, NULL | SHA-256 content hash ensuring identical external advisories are never re-broadcasted accidentally. |
| `advisory_title` | `varchar(255)` | NULL | Headline title for Push notifications and public advisory feeds. |
| `advisory_source_url` | `text` | NULL | Canonical reference URL to the official external agency bulletin. |

---

#### 10.2 `notification_recipients`
**Entity Description:** Audience targeting and resident-acknowledgment pivot linking each `notifications` broadcast to every targeted `households` record, tracking read and acknowledgment receipts.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `int` | **PK**, AUTO_INCREMENT | Surrogate primary key for the recipient delivery entry. |
| `notification_id` | `int` | **FK → `notifications.notif_id`** (`CASCADE`), **UNIQUE (composite)**, NOT NULL | Links to the parent broadcast; unique pair prevents targeting the same household twice in one broadcast. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`** (`CASCADE`), **UNIQUE (composite)**, NULL, INDEX | Identifies the targeted resident household. |
| `read_at` | `datetime` | NULL | Timestamp when the resident opened the alert on their mobile app. |
| `acknowledged_at` | `datetime` | NULL | Timestamp when the resident explicitly confirmed receipt/compliance with an evacuation advisory. |

---

#### 10.3 `notification_logs`
**Entity Description:** Low-level per-channel transmission audit log recording every individual SMS (`SmsGateService` / `TextBeeService`) and Push (`OneSignalService`) API call outcome, retry count, and external gateway message ID. Powers EvaTrack's broadcast delivery-rate analytics.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `log_id` | `int` | **PK**, AUTO_INCREMENT | Unique transmission log entry ID. |
| `notification_id` | `int` | **FK → `notifications.notif_id`** (`CASCADE`), NOT NULL, INDEX | Links the gateway attempt to its parent broadcast campaign. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Identifies the household targeted by this specific transmission attempt. |
| `channel_id` | `int` | **FK → `notification_channels.channel_id`** (`RESTRICT`), NOT NULL, INDEX | Records whether this attempt used `sms` or `push`. |
| `status_id` | `int` | **FK → `notification_statuses.status_id`** (`RESTRICT`), NOT NULL, INDEX | Records exact transmission outcome (`pending`, `sent`, `delivered`, `failed`) for delivery-rate KPIs. |
| `sent_at` | `datetime` | NULL | Exact timestamp when the gateway API request was executed. |
| `retry_count` | `int` | NULL | Number of delivery retry attempts performed on transient carrier/network failures. |
| `external_message_id` | `varchar(255)` | NULL | Provider tracking ID returned by `sms-gate.app`, TextBee, or OneSignal for external delivery troubleshooting. |

---

#### 10.4 `notification_channels`
**Entity Description:** Lookup table standardizing alert transmission channels (`sms`, `push`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `channel_id` | `int` | **PK**, NOT NULL | Primary key referenced by `notification_logs.channel_id`. |
| `channel_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug (`sms`, `push`) used by `BroadcastMetricsCalculator` to segment SMS vs Push metrics. |
| `channel_label` | `varchar(100)` | NULL | Display label shown in delivery logs and analytics charts. |

---

#### 10.5 `notification_statuses`
**Entity Description:** Lookup table standardizing gateway transmission states (`pending`, `sent`, `delivered`, `failed`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, NOT NULL | Primary key referenced by `notification_logs.status_id`. |
| `status_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug driving success/failure rate formulas in broadcast analytics. |
| `status_label` | `varchar(100)` | NULL | Human-readable delivery status badge text. |

---

#### 10.6 `recurrence_types`
**Entity Description:** Lookup table defining recurring alert interval schedules (`once`, `hourly`, `daily`, `custom`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `type_id` | `int` | **PK**, AUTO_INCREMENT | Primary key referenced by `notifications.recurrence_type_id`. |
| `type_key` | `varchar(50)` | **UNIQUE**, NULL | Machine key parsed by `ProcessRecurringAlerts` to compute the next execution time. |
| `type_label` | `varchar(100)` | NULL | Display label shown in EvaTrack's Alert Schedule Panel. |

---

#### 10.7 `device_tokens`
**Entity Description:** Registry of mobile push endpoints (OneSignal Player IDs / Expo Push Tokens) and device telemetry shared across the resident mobile app and EvaTrack's Push notification service (`OneSignalService`).

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `id` | `bigint` | **PK**, AUTO_INCREMENT | Surrogate primary key identifying each registered mobile device record. |
| `device_uuid` | `varchar(150)` | NULL, INDEX | Stable hardware/installation UUID preventing duplicate push registrations for the same physical phone. |
| `household_id` | `varchar(255)` | **FK → `households.household_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Primary link used by EvaTrack to resolve target OneSignal push recipients for a household. |
| `member_id` | `varchar(255)` | **FK → `household_members.member_id`** (`SET NULL`), NULL, INDEX | Associates the device with a specific individual household member. |
| `user_id` | `varchar(255)` | **FK → `users.user_id`** (`SET NULL`), NULL, INDEX | Links the device to an authenticated user account. |
| `team_id` | `int` | **FK → `rescue_teams.team_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Shared ResQperation link for responder team devices. |
| `responder_id` | `int` | **FK → `responders.responder_id`** (`SET NULL`), NULL, INDEX | Shared ResQperation link for individual responder devices. |
| `selection_token_id` | `bigint unsigned` | **FK → `personal_access_tokens.id`** (`SET NULL`), NULL, INDEX | Associates the active device registration with its current Sanctum API token session. |
| `device_name` | `varchar(100)` | NULL | Friendly device model label (e.g., `"Samsung Galaxy A54"`). |
| `platform` | `varchar(30)` | NULL | Mobile OS (`android`, `ios`, `web`) used for platform-specific push payload formatting. |
| `app_role` | `varchar(30)` | NULL | Distinguishes resident app installations from responder app installations. |
| `push_provider` | `varchar(50)` | NULL | Active push gateway provider (`onesignal`, `expo`, `fcm`). |
| `player_id` | `varchar(255)` | NULL | OneSignal Player / Subscription ID targeted by EvaTrack's `OneSignalService`. |
| `expo_push_token` | `varchar(255)` | NULL | Expo Push notification token for React Native / Expo clients. |
| `push_token` | `varchar(255)` | NULL | Generic push token column supporting unified push routing. |
| `one_signal_user_id` | `varchar(255)` | NULL | OneSignal External User ID alias for cross-device notification targeting. |
| `battery_level` | `int` | NULL | Last reported battery percentage (0–100) for field device health telemetry. |
| `signal_strength` | `int` | NULL | Last reported cellular signal metric for connectivity diagnostics. |
| `location_permission_status` | `varchar(30)` | NOT NULL, DEFAULT `'unknown'` | Tracks whether the user granted GPS access in the mobile app. |
| `notification_permission_status` | `varchar(30)` | NOT NULL, DEFAULT `'unknown'` | Tracks whether OS-level push notifications are permitted (explains non-delivery). |
| `last_latitude` | `decimal(10,7)` | NULL | Last reported device GPS latitude. |
| `last_longitude` | `decimal(10,7)` | NULL | Last reported device GPS longitude. |
| `last_location_label` | `varchar(255)` | NULL | Reverse-geocoded human-readable location label. |
| `last_location_accuracy_m` | `decimal(8,2)` | NULL | GPS horizontal accuracy radius in meters. |
| `last_location_at` | `datetime` | NULL | Timestamp of the most recent GPS fix. |
| `last_seen_at` | `datetime` | NULL | Last heartbeat timestamp confirming the app is still active. |
| `is_active` | `tinyint(1)` | NOT NULL, DEFAULT `1` | Filters out logged-out or stale device tokens so EvaTrack only pushes to active devices. |
| `logged_at` | `datetime` | NULL | Initial device telemetry registration timestamp. |
| `last_sync_at` | `timestamp` | NULL | Timestamp of the last background synchronization with the server. |
| `owner_selected_at` | `timestamp` | NULL | Timestamp when the resident confirmed their active profile on the device. |
| `created_at` | `timestamp` | NULL | Record creation timestamp. |
| `updated_at` | `timestamp` | NULL | Last modification timestamp. |

---

### Domain 11: Analytics & Background Job Monitoring

#### 11.1 `analytics`
**Entity Description:** Persisted time-series statistical rollup table storing demographic, vulnerability, and headcount snapshots per Disaster Event, Evacuation Center, and Barangay. Generated periodically by `GenerateAnalyticsSnapshots` to support historical trend charts and fast high-level reporting without recomputing millions of rows.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `analytic_id` | `varchar(255)` | **PK**, NOT NULL | Formatted snapshot identifier (`ANA-YYYY-XXXXXX`). |
| `evacuation_event_id` | `varchar(255)` | **FK → `disaster_events.event_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Disaster operation being summarized. |
| `evacuation_center_id` | `varchar(255)` | **FK → `evacuation_centers.evacuation_center_id`** (`SET NULL`), NULL, COMPOSITE INDEX | Specific evacuation center summarized (`NULL` for city/barangay-wide rollup). |
| `barangay_id` | `int` | **FK → `barangays.barangay_id`** (`SET NULL`), NULL, INDEX | Barangay jurisdiction summarized for geographic impact breakdowns. |
| `purok_sitio` | `varchar(150)` | NULL | Optional sub-barangay zone label for localized demographic snapshots. |
| `record_period` | `date` | NULL, COMPOSITE INDEX | Calendar date bucket enabling daily trend series indexing. |
| `snapshot_type` | `varchar(50)` | NULL | Granularity of the rollup (`hourly`, `daily`, `live`, `final`). |
| `total_households` | `int unsigned` | NOT NULL, DEFAULT `0` | Total active evacuated households in the snapshot scope. |
| `total_population` | `int` | NULL | Total population count captured in the snapshot scope. |
| `total_evacuees` | `int unsigned` | NOT NULL, DEFAULT `0` | Cumulative verified individual evacuees within the period. |
| `total_males` / `male_count` | `int unsigned` / `int` | NOT NULL / NULL | Male evacuee count (paired cumulative & snapshot columns supporting both EvaTrack and SafeTrack reporting schemas). |
| `total_females` / `female_count` | `int unsigned` / `int` | NOT NULL / NULL | Female evacuee count for gender-disaggregated DROMIC statistics. |
| `total_children` / `children_count` | `int unsigned` / `int` | NOT NULL / NULL | Evacuated minors (`< 18` years old) for child-protection and milk/school-kit planning. |
| `total_adults` / `adult_count` | `int unsigned` / `int` | NOT NULL / NULL | Evacuated working-age adults (`18–59` years old). |
| `total_seniors` / `elderly_count` | `int unsigned` / `int` | NOT NULL / NULL | Evacuated senior citizens (`60+` years old) for geriatric medical planning. |
| `total_pwd` / `pwd_count` | `int unsigned` / `int` | NOT NULL / NULL | Evacuated Persons with Disabilities for accessibility and assistive-device allocation. |
| `total_pregnant` / `pregnant_count` | `int unsigned` / `int` | NOT NULL / NULL | Evacuated pregnant women for maternal/prenatal health prioritization. |
| `recorded_at` | `datetime` | NULL | Exact timestamp when the statistical calculation was captured. |
| `created_at` | `timestamp` | NULL | Row insertion timestamp. |
| `updated_at` | `timestamp` | NULL | Last rollup refresh timestamp. |

---

#### 11.2 `analytics_job_logs`
**Entity Description:** Execution audit log tracking scheduled runs of EvaTrack's automated analytics snapshot generator (`GenerateAnalyticsSnapshots`), surfacing execution duration and error diagnostics.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `job_id` | `int` | **PK**, AUTO_INCREMENT | Unique execution run identifier. |
| `status_id` | `int` | **FK → `analytics_job_status.status_id`** (`RESTRICT`), NOT NULL, COMPOSITE INDEX | Outcome of the scheduled rollup job (`pending`, `running`, `completed`, `failed`). |
| `started_at` | `datetime` | NULL, COMPOSITE INDEX | Timestamp when the background analytics aggregation began. |
| `finished_at` | `datetime` | NULL | Timestamp when the job completed or halted; enables runtime performance monitoring. |
| `message` | `text` | NULL | Summary metrics (e.g., rows snapshotted) or exception stack summary if the job failed. |

---

#### 11.3 `analytics_job_status`
**Entity Description:** Lookup table defining execution states for scheduled analytics rollup jobs.

| Column | Data Type | Constraints | Significance |
|---|---|---|---|
| `status_id` | `int` | **PK**, NOT NULL | Primary key referenced by `analytics_job_logs.status_id`. |
| `status_key` | `varchar(50)` | **UNIQUE**, NULL | Machine slug (`pending`, `processing`, `completed`, `failed`). |
| `status_label` | `varchar(100)` | NULL | Human-readable status label for monitoring dashboards. |

---

## 4. Complete Relationships & Cardinality Matrix

Every foreign-key relationship below is verified directly against `docs/current_db_schema.sql`. Cardinality is expressed from **Parent (Referenced Table) → Child (Origin Table)**:
- **`1 : N` (Mandatory Many):** Every child row requires a parent (`NOT NULL` FK).
- **`0..1 : N` (Optional Many):** Child row may optionally reference a parent (`NULL` FK).
- **`0..1 : 0..1` (Optional One-to-One):** Enforced via `UNIQUE` constraint on the FK column.
- **`M : N` (Many-to-Many via Bridge Table):** Implemented through a dedicated associative table with a composite `UNIQUE` key.

| # | Parent Table (Referenced) | Child Table (Origin) | Foreign Key Column → Referenced Column | Cardinality (Parent → Child) | Referential Action (`DELETE` / `UPDATE`) | Functional Significance |
|---|---|---|---|---|---|---|
| 1 | `roles` | `users` | `role_id` → `role_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Assigns each staff or resident user to an authorization role tier. |
| 2 | `evacuation_centers` | `users` | `assigned_center_id` → `evacuation_center_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Cached active station pointer for fast Evacuation Personnel shelter scoping. |
| 3 | `households` | `users` | `household_id` → `household_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Links resident portal/mobile accounts to their household family record. |
| 4 | `household_members` | `users` | `member_id` → `member_id` | `0..1 : 0..1` (`UNIQUE`) | `SET NULL` / `CASCADE` | One-to-one binding between an individual member profile and their login account. |
| 5 | `users` | `personal_access_tokens` | `tokenable_id` → `user_id` *(polymorphic)* | `1 : N` | App-managed | Allows a user to hold multiple active Sanctum API bearer tokens across devices. |
| 6 | `users` | `user_notifications` | `user_id` → `user_id` | `1 : N` | `CASCADE` / `CASCADE` | Delivers in-app operational notifications to specific authenticated staff accounts. |
| 7 | `users` | `audit_logs` | `user_id` → `user_id` | `0..1 : N` | `RESTRICT` / `RESTRICT` | Preserves non-repudiable forensic attribution for every audited administrative action. |
| 8 | `users` | `center_personnel_assignments` | `user_id` → `user_id` | `1 : N` | `CASCADE` / `RESTRICT` | Tracks a staff member's full chronological history of shelter assignments & transfers. |
| 9 | `users` | `center_personnel_assignments` | `assigned_by` → `user_id` | `0..1 : N` | `SET NULL` / `RESTRICT` | Records which Evacuation Admin authorized each personnel deployment. |
| 10 | `evacuation_centers` | `center_personnel_assignments` | `evacuation_center_id` → `evacuation_center_id` | `1 : N` | `CASCADE` / `RESTRICT` | Lists all past and currently deployed personnel assigned to a given shelter. |
| 11 | `disaster_events` | `center_personnel_assignments` | `event_id` → `event_id` | `0..1 : N` | `SET NULL` / `RESTRICT` | Contextualizes each staff deployment under the active disaster operation. |
| 12 | `addresses` | `households` | `address_id` → `address_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Maps one or more households (e.g., compound/multi-family residence) to a physical address. |
| 13 | `users` | `households` | `created_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Audits which staff user created a household (notably walk-in registrations). |
| 14 | `users` | `households` | `login_user_id` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the primary resident login account associated with the household. |
| 15 | `households` | `household_members` | `household_id` → `household_id` | `0..1 : N` | `CASCADE` / `CASCADE` | Composes a family household out of its individual member profiles. |
| 16 | `genders` | `household_members` | `gender_id` → `gender_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Standardizes member gender for demographics and pregnancy-eligibility checks. |
| 17 | `civil_statuses` | `household_members` | `civil_status_id` → `status_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Standardizes member marital/civil status across census and walk-in forms. |
| 18 | `relationships` | `household_members` | `relationship_id` → `relationship_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Classifies each member's kinship relationship to the household head. |
| 19 | `household_members` | `member_vulnerable_groups` | `member_id` → `member_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Assigns multiple vulnerability tags to an individual member without duplication. |
| 20 | `vulnerable_groups` | `member_vulnerable_groups` | `vulnerable_group_id` → `vulnerable_group_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Links each vulnerability classification to all qualifying household members. |
| 21 | `regions` | `provinces` | `region_id` → `region_id` | `1 : N` | `RESTRICT` / `CASCADE` | Enforces top-level PSGC nesting: one Region contains many Provinces. |
| 22 | `provinces` | `cities` | `province_id` → `province_id` | `1 : N` | `RESTRICT` / `CASCADE` | Enforces PSGC nesting: one Province contains many Cities/Municipalities. |
| 23 | `cities` | `barangays` | `city_id` → `city_id` | `1 : N` | `RESTRICT` / `CASCADE` | Enforces PSGC nesting: one City contains many Barangays. |
| 24 | `cities` | `zipcodes` | `city_id` → `city_id` | `1 : N` | `RESTRICT` / `CASCADE` | Associates postal codes with their governing City/Municipality. |
| 25 | `barangays` | `sitios` | `barangay_id` → `barangay_id` | `1 : N` | `RESTRICT` / `CASCADE` | Enforces local nesting: one Barangay contains many Sitios. |
| 26 | `sitios` | `puroks` | `sitio_id` → `sitio_id` | `1 : N` | `RESTRICT` / `CASCADE` | Enforces local nesting: one Sitio contains many Puroks. |
| 27 | `barangays` | `addresses` | `barangay_id` → `barangay_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Places a household address inside an official Barangay jurisdiction. |
| 28 | `sitios` | `addresses` | `sitio_id` → `sitio_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Refines address location to a specific Sitio sub-area. |
| 29 | `puroks` | `addresses` | `purok_id` → `purok_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Refines address location to a specific neighborhood Purok. |
| 30 | `zipcodes` | `addresses` | `zipcode_id` → `zipcode_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Attaches a standardized postal code to the address record. |
| 31 | `disaster_types` | `disaster_events` | `type_id` → `type_id` | `1 : N` | `RESTRICT` / `CASCADE` | Assigns a mandatory primary hazard type to every disaster event. |
| 32 | `severity_levels` | `disaster_events` | `severity_level_id` → `severity_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Classifies the alert level / severity rating of a disaster operation. |
| 33 | `disaster_events` | `disaster_event_types` | `event_id` → `event_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Supports compound multi-hazard events linked to multiple hazard types. |
| 34 | `disaster_types` | `disaster_event_types` | `type_id` → `type_id` | `M : N` *(bridge)* | `RESTRICT` / `CASCADE` | Links each hazard category to all multi-hazard events exhibiting it. |
| 35 | `disaster_events` | `evacuation_centers` | `current_event_id` → `event_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Indicates which active disaster operation a shelter is currently serving. |
| 36 | `disaster_events` | `event_center_history` | `event_id` → `event_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Permanently logs every evacuation center activated during a disaster event. |
| 37 | `evacuation_centers` | `event_center_history` | `evacuation_center_id` → `evacuation_center_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Permanently logs every disaster event in which a shelter participated. |
| 38 | `disaster_events` | `evacuation_records` | `event_id` → `event_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Scopes each household admission record to a specific disaster event. |
| 39 | `households` | `evacuation_records` | `household_id` → `household_id` | `0..1 : N` | `CASCADE` / `CASCADE` | Tracks all historical and current evacuation stays for a family across disasters. |
| 40 | `evacuation_centers` | `evacuation_records` | `center_id` → `evacuation_center_id` | `0..1 : N` | `CASCADE` / `CASCADE` | Aggregates all household admissions hosted by a specific evacuation center. |
| 41 | `household_statuses` | `evacuation_records` | `household_status_id` → `status_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Distinguishes currently checked-in families from checked-out/released families. |
| 42 | `users` | `evacuation_records` | `verified_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Audits which Evacuation Personnel verified and admitted the household. |
| 43 | `evacuation_records` | `evacuated_members` | `evacuation_id` → `evacuation_id` | `1 : N` | `CASCADE` / `CASCADE` | Breaks down a household admission into the exact individual members physically present. |
| 44 | `household_members` | `evacuated_members` | `member_id` → `member_id` | `0..1 : N` | `CASCADE` / `CASCADE` | Tracks an individual person's shelter check-in history across events. |
| 45 | `evacuation_centers` | `accommodation_units` | `center_id` → `evacuation_center_id` | `0..1 : N` | `CASCADE` / `CASCADE` | Subdivides an evacuation center into manageable classrooms, tents, or zones. |
| 46 | `accommodation_types` | `accommodation_units` | `type_id` → `type_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Standardizes the structural category of each shelter living unit. |
| 47 | `evacuation_records` | `unit_allocations` | `evacuation_id` → `evacuation_id` | `1 : N` | `CASCADE` / `CASCADE` | Assigns an admitted household to one (or split) interior accommodation unit(s). |
| 48 | `accommodation_units` | `unit_allocations` | `unit_id` → `unit_id` | `1 : N` | `CASCADE` / `CASCADE` | Tracks all admitted households occupying a given room/tent to enforce `max_capacity`. |
| 49 | `users` | `unit_allocations` | `assigned_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Audits which staff member assigned the household to the room. |
| 50 | `evacuation_centers` | `center_issue_reports` | `evacuation_center_id` → `evacuation_center_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Associates field incident tickets with the affected evacuation center. |
| 51 | `users` | `center_issue_reports` | `reported_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the staff member who reported the center incident. |
| 52 | `users` | `center_issue_reports` | `handled_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the Admin/responder handling incident resolution. |
| 53 | `center_issue_categories` | `center_issue_reports` | `category_id` → `category_id` | `1 : N` | `RESTRICT` / `CASCADE` | Categorizes every center issue into a structured incident domain. |
| 54 | `severity_levels` | `center_issue_reports` | `severity_id` → `severity_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Rates the severity/priority of the reported shelter incident. |
| 55 | `center_issue_report_statuses` | `center_issue_reports` | `status_id` → `status_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Tracks the triage workflow state of the issue report. |
| 56 | `evacuation_centers` | `resource_requests` | `evacuation_center_id` → `evacuation_center_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Links supply/manpower requisitions to the requesting evacuation center. |
| 57 | `users` | `resource_requests` | `requested_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the shelter operator who submitted the requisition. |
| 58 | `users` | `resource_requests` | `handled_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the logistics/admin officer processing the requisition. |
| 59 | `users` | `resource_requests` | `validated_by_user_id` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Identifies the authority who validated the requisition for dispatch tracking. |
| 60 | `resource_request_types` | `resource_requests` | `resource_type_id` → `type_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Normalizes requisitions against the standardized relief supply catalog. |
| 61 | `resource_request_status` | `resource_requests` | `status_id` → `status_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Tracks requisition fulfillment progress across EvaTrack and ResQperation. |
| 62 | `users` | `notifications` | `sent_by` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Audits which Evacuation Admin initiated each public alert broadcast. |
| 63 | `disaster_events` | `notifications` | `evacuation_event_id` → `event_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Associates emergency bulletins with their corresponding disaster event. |
| 64 | `evacuation_centers` | `notifications` | `evacuation_center_id` → `evacuation_center_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Scopes center-specific advisories to a designated evacuation facility. |
| 65 | `recurrence_types` | `notifications` | `recurrence_type_id` → `type_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Defines automated repeat intervals for recurring emergency broadcasts. |
| 66 | `notifications` | `notification_recipients` | `notification_id` → `notif_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Maps each broadcast campaign to every targeted resident household. |
| 67 | `households` | `notification_recipients` | `household_id` → `household_id` | `M : N` *(bridge)* | `CASCADE` / `CASCADE` | Tracks every emergency alert received, read, and acknowledged by a household. |
| 68 | `notifications` | `notification_logs` | `notification_id` → `notif_id` | `1 : N` | `CASCADE` / `CASCADE` | Records every per-channel gateway transmission attempt for a broadcast. |
| 69 | `households` | `notification_logs` | `household_id` → `household_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Preserves SMS/Push dispatch audit logs per recipient household. |
| 70 | `notification_channels` | `notification_logs` | `channel_id` → `channel_id` | `1 : N` | `RESTRICT` / `CASCADE` | Classifies each dispatch log entry as `sms` or `push`. |
| 71 | `notification_statuses` | `notification_logs` | `status_id` → `status_id` | `1 : N` | `RESTRICT` / `CASCADE` | Records exact transmission status (`sent`, `delivered`, `failed`) for KPI reporting. |
| 72 | `households` | `device_tokens` | `household_id` → `household_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Resolves all active mobile push endpoints registered to a household. |
| 73 | `household_members` | `device_tokens` | `member_id` → `member_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Associates a registered mobile device with a specific individual resident. |
| 74 | `users` | `device_tokens` | `user_id` → `user_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Associates a registered mobile device with an authenticated user account. |
| 75 | `personal_access_tokens` | `device_tokens` | `selection_token_id` → `id` | `0..1 : N` | `SET NULL` / `RESTRICT` | Links the active device registration to its live Sanctum authentication token. |
| 76 | `disaster_events` | `analytics` | `evacuation_event_id` → `event_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Stores time-series statistical snapshots scoped to a disaster event. |
| 77 | `evacuation_centers` | `analytics` | `evacuation_center_id` → `evacuation_center_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Stores per-center demographic and population rollup snapshots. |
| 78 | `barangays` | `analytics` | `barangay_id` → `barangay_id` | `0..1 : N` | `SET NULL` / `CASCADE` | Stores barangay-level geographic rollup snapshots. |
| 79 | `analytics_job_status` | `analytics_job_logs` | `status_id` → `status_id` | `1 : N` | `RESTRICT` / `CASCADE` | Tracks execution outcome of every scheduled analytics snapshot generation run. |
| 80 | `center_issue_reports` | `center_issue_report_comments` | `report_id` → `report_id` | `1 : N` | `CASCADE` / `CASCADE` | Stores chronological staff discussion comments attached to a center issue report. |
| 81 | `users` | `center_issue_report_comments` | `user_id` → `user_id` | `1 : N` | `CASCADE` / `CASCADE` | Attributes each issue comment to its authenticated staff author. |
| 82 | `resource_requests` | `resource_request_comments` | `request_id` → `request_id` | `1 : N` | `CASCADE` / `CASCADE` | Stores chronological logistics coordination comments attached to a resource request. |
| 83 | `users` | `resource_request_comments` | `user_id` → `user_id` | `1 : N` | `CASCADE` / `CASCADE` | Attributes each resource request comment to its authenticated staff author. |

---

> [!IMPORTANT]
> **Cross-System Shared References (Non-EvaTrack Tables in `shared_db`):**
> Three EvaTrack-used tables hold optional foreign keys pointing to lookup/responder tables owned by partner systems (**SafeTrack** and **ResQperation**) in `shared_db`:
> - `household_members.occupation` → `occupations.occuaption_id` (SafeTrack census taxonomy)
> - `household_members.education_level_id` → `education_levels.education_level_id` (SafeTrack census taxonomy)
> - `device_tokens.team_id` → `rescue_teams.team_id` and `device_tokens.responder_id` → `responders.responder_id` (ResQperation responder telemetry)
