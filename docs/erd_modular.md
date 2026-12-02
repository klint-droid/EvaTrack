# EvaTrack Unified Database — Tabular ERD Modular Specifications

**Reference Schema:** [`corrected_full_schema.sql`](file:///c:/CAPSTONE/EvaTrack/docs/corrected_full_schema.sql)
**Design Pattern:** Modular Tabular Crow's Foot ERD partitioned into cohesive relationship clusters of 5 to 6 entities each, optimized for 100% legibility on Letter/A4 printouts and reports.

---

## Group 1: Shelter Infrastructure & Room Allocations (5 Entities)
*Evacuation centers, accommodation unit configurations, classifications, and unit space allocations.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`accommodation_types`** | `type_id` | *None* | `type_key` (string), `type_label` (string) |
| **`accommodation_units`** | `unit_id` | `center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`type_id` &rarr; `accommodation_types.type_id` | `name` (string), `max_capacity` (int), `created_at` (datetime), `deleted_at` (datetime) |
| **`unit_allocations`** | `allocation_id` | `evacuation_id` &rarr; `evacuation_records.evacuation_id`<br>`unit_id` &rarr; `accommodation_units.unit_id`<br>`assigned_by` &rarr; `users.user_id` | `selected_by_resident` (boolean), `created_at` (datetime) |
| **`evacuation_records`** | `evacuation_id` | `event_id` &rarr; `disaster_events.event_id`<br>`household_id` &rarr; `households.household_id`<br>`center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_status_id` &rarr; `household_statuses.status_id`<br>`verified_by` &rarr; `users.user_id` | `evacuated_count` (int), `method` (string), `verified_at` (datetime), `created_at` (datetime) |

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ ACCOMMODATION_UNITS : "houses"
    ACCOMMODATION_TYPES ||--o{ ACCOMMODATION_UNITS : "classifies"
    ACCOMMODATION_UNITS ||--o{ UNIT_ALLOCATIONS : "allocates"
    EVACUATION_RECORDS ||--o{ UNIT_ALLOCATIONS : "receives"
    EVACUATION_CENTERS ||--o{ EVACUATION_RECORDS : "admits"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    ACCOMMODATION_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    ACCOMMODATION_UNITS {
        int unit_id PK
        string center_id FK
        string name
        int type_id FK
        int max_capacity
        datetime created_at
        datetime deleted_at
    }

    UNIT_ALLOCATIONS {
        int allocation_id PK
        int evacuation_id FK
        int unit_id FK
        string assigned_by FK
        boolean selected_by_resident
        datetime created_at
    }

    EVACUATION_RECORDS {
        int evacuation_id PK
        string event_id FK
        string household_id FK
        string center_id FK
        int household_status_id FK
        int evacuated_count
        string method
        string verified_by FK
    }

```

---

## Group 2: Evacuation Intake, Demographics & Admissions (6 Entities)
*Family check-in, verified demographics, event triggers, and individual evacuee tracking.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`households`** | `household_id` | `created_by` &rarr; `users.user_id`<br>`address_id` &rarr; `addresses.address_id`<br>`login_user_id` &rarr; `users.user_id` | `household_code` (string), `household_number` (string), `household_name` (string), `email` (string) |
| **`disaster_events`** | `event_id` | `type_id` &rarr; `disaster_types.type_id`<br>`severity_level_id` &rarr; `severity_levels.severity_id` | `name` (string), `started_at` (datetime), `ended_at` (datetime), `created_at` (datetime) |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`evacuation_records`** | `evacuation_id` | `event_id` &rarr; `disaster_events.event_id`<br>`household_id` &rarr; `households.household_id`<br>`center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_status_id` &rarr; `household_statuses.status_id`<br>`verified_by` &rarr; `users.user_id` | `evacuated_count` (int), `method` (string), `verified_at` (datetime), `created_at` (datetime) |
| **`evacuated_members`** | `evacuated_member_id` | `evacuation_id` &rarr; `evacuation_records.evacuation_id`<br>`member_id` &rarr; `household_members.member_id` | `verified_at` (datetime) |

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ EVACUATION_RECORDS : "admits"
    HOUSEHOLDS ||--o{ EVACUATION_RECORDS : "enrolls"
    DISASTER_EVENTS |o--o{ EVACUATION_RECORDS : "triggers"
    USERS |o--o{ EVACUATION_RECORDS : "verified_by"
    EVACUATION_RECORDS ||--|{ EVACUATED_MEMBERS : "comprises"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    HOUSEHOLDS {
        string household_id PK
        string household_code UK
        string household_number
        string household_name
        string email
        int member_count
        string created_by FK
        int address_id FK
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        int type_id FK
        int severity_level_id FK
        datetime started_at
        datetime ended_at
        datetime created_at
        datetime updated_at
    }

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    EVACUATION_RECORDS {
        int evacuation_id PK
        string event_id FK
        string household_id FK
        string center_id FK
        int household_status_id FK
        int evacuated_count
        string method
        string verified_by FK
    }

    EVACUATED_MEMBERS {
        int evacuated_member_id PK
        int evacuation_id FK
        string member_id FK
        datetime verified_at
    }

```

---

## Group 3: Staff Accounts, RBAC Roles & Station Shifts (5 Entities)
*Administrator/personnel credentials, RBAC access levels, station assignments, and in-app alerts.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`roles`** | `role_id` | *None* | `role_key` (string), `role_name` (string), `name` (string), `base_role_key` (string) |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`center_personnel_assignments`** | `assignment_id` | `user_id` &rarr; `users.user_id`<br>`evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`assigned_by` &rarr; `users.user_id`<br>`event_id` &rarr; `disaster_events.event_id` | `role_at_center` (string), `status` (string), `assigned_at` (datetime), `relieved_at` (datetime) |
| **`user_notifications`** | `id` | `user_id` &rarr; `users.user_id` | `type` (string), `title` (string), `message` (text), `data` (json) |

```mermaid
erDiagram
    ROLES ||--|{ USERS : "granted_to"
    USERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "assigned_to"
    EVACUATION_CENTERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "stationed_at"
    USERS |o--o{ CENTER_PERSONNEL_ASSIGNMENTS : "assigned_by"
    USERS ||--o{ USER_NOTIFICATIONS : "receives"

    ROLES {
        int role_id PK
        string role_key UK
        string role_name
        string name
        string base_role_key
        json web_modules
        boolean can_manage_personnel
        boolean can_approve_requests
    }

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    CENTER_PERSONNEL_ASSIGNMENTS {
        bigint assignment_id PK
        string user_id FK
        string evacuation_center_id FK
        string assigned_by FK
        string event_id FK
        string role_at_center
        string status
        datetime assigned_at
    }

    USER_NOTIFICATIONS {
        bigint id PK
        string user_id FK
        string type
        string title
        text message
        json data
        datetime read_at
        datetime created_at
    }

```

---

## Group 4: Center Logistics & Relief Requisitions (6 Entities)
*Normalized relief supply & personnel requisitions (`resource_request_types`), approval triage, and validation tracking.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`resource_request_types`** | `type_id` | *None* | `type_key` (string UK), `type_label` (string), `category` (string), `resource_type` (string) |
| **`resource_request_status`** | `status_id` | *None* | `status_key` (string), `status_label` (string) |
| **`resource_requests`** | `request_id` | `evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`requested_by` &rarr; `users.user_id`<br>`handled_by` &rarr; `users.user_id`<br>`resource_type_id` &rarr; `resource_request_types.type_id`<br>`status_id` &rarr; `resource_request_status.status_id` | `category` (string), `resource_type` (string), `quantity` (int), `description` (text) |
| **`request_validations`** | `validation_id` | `request_id` &rarr; `resource_requests.request_id`<br>`validator_user_id` &rarr; `users.user_id` | `validation_status` (string), `validation_notes` (text), `missing_information` (text), `duplicate_request_id` (string) |

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ RESOURCE_REQUESTS : "originates"
    USERS ||--o{ RESOURCE_REQUESTS : "drafted_by"
    RESOURCE_REQUEST_TYPES ||--o{ RESOURCE_REQUESTS : "classifies"
    RESOURCE_REQUEST_STATUS ||--o{ RESOURCE_REQUESTS : "status_of"
    RESOURCE_REQUESTS ||--o{ REQUEST_VALIDATIONS : "validates"
    USERS |o--o{ REQUEST_VALIDATIONS : "validated_by"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    RESOURCE_REQUEST_TYPES {
        int type_id PK
        string type_key UK
        string type_label
        string category
        string resource_type
    }

    RESOURCE_REQUEST_STATUS {
        int status_id PK
        string status_key UK
        string status_label
    }

    RESOURCE_REQUESTS {
        string request_id PK
        string category
        string evacuation_center_id FK
        string requested_by FK
        string handled_by FK
        int resource_type_id FK
        int status_id FK
        string resource_type
        int quantity
        text description
    }

    REQUEST_VALIDATIONS {
        int validation_id PK
        string request_id FK
        string validation_status
        string validator_user_id FK
        text validation_notes
        text missing_information
        string duplicate_request_id
        datetime validated_at
    }

```

---

## Group 5: Camp Incidents & Health Triage Logs (6 Entities)
*Facility damage, medical emergencies, sanitation, and safety incident reporting and resolution.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`severity_levels`** | `severity_id` | *None* | `severity_key` (string), `severity_label` (string), `severity_desc` (string) |
| **`center_issue_categories`** | `category_id` | *None* | `category_key` (string), `category_label` (string) |
| **`center_issue_report_statuses`** | `status_id` | *None* | `status_key` (string), `status_label` (string) |
| **`center_issue_reports`** | `report_id` | `evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`reported_by` &rarr; `users.user_id`<br>`handled_by` &rarr; `users.user_id`<br>`category_id` &rarr; `center_issue_categories.category_id`<br>`severity_id` &rarr; `severity_levels.severity_id`<br>`status_id` &rarr; `center_issue_report_statuses.status_id` | `title` (string), `description` (text), `created_at` (datetime), `updated_at` (datetime) |

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ CENTER_ISSUE_REPORTS : "logs_issue"
    USERS ||--o{ CENTER_ISSUE_REPORTS : "reported_by"
    CENTER_ISSUE_CATEGORIES ||--o{ CENTER_ISSUE_REPORTS : "categorized_as"
    CENTER_ISSUE_REPORT_STATUSES ||--o{ CENTER_ISSUE_REPORTS : "resolved_as"
    SEVERITY_LEVELS ||--o{ CENTER_ISSUE_REPORTS : "rates_severity"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    SEVERITY_LEVELS {
        int severity_id PK
        string severity_key UK
        string severity_label
        string severity_desc
    }

    CENTER_ISSUE_CATEGORIES {
        int category_id PK
        string category_key UK
        string category_label
    }

    CENTER_ISSUE_REPORT_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    CENTER_ISSUE_REPORTS {
        string report_id PK
        string evacuation_center_id FK
        string reported_by FK
        string handled_by FK
        int category_id FK
        string title
        text description
        int severity_id FK
    }

```

---

## Group 6: Emergency Broadcast Advisories & Recipients (6 Entities)
*Advisory composition, recurrence schedules, target center filtering, and recipient dispatch.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`disaster_events`** | `event_id` | `type_id` &rarr; `disaster_types.type_id`<br>`severity_level_id` &rarr; `severity_levels.severity_id` | `name` (string), `started_at` (datetime), `ended_at` (datetime), `created_at` (datetime) |
| **`recurrence_types`** | `type_id` | *None* | `type_key` (string), `type_label` (string) |
| **`notifications`** | `notif_id` | `sent_by` &rarr; `users.user_id`<br>`evacuation_event_id` &rarr; `disaster_events.event_id`<br>`evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`recurrence_type_id` &rarr; `recurrence_types.type_id` | `message` (text), `scheduled_at` (datetime), `is_recurring` (boolean), `recurrence_end_at` (datetime) |
| **`notification_recipients`** | `id` | `notification_id` &rarr; `notifications.notif_id`<br>`household_id` &rarr; `households.household_id` | `read_at` (datetime), `acknowledged_at` (datetime) |

```mermaid
erDiagram
    USERS ||--o{ NOTIFICATIONS : "broadcasts"
    EVACUATION_CENTERS |o--o{ NOTIFICATIONS : "targets_center"
    DISASTER_EVENTS |o--o{ NOTIFICATIONS : "targets_event"
    RECURRENCE_TYPES |o--o{ NOTIFICATIONS : "schedules"
    NOTIFICATIONS ||--o{ NOTIFICATION_RECIPIENTS : "dispatched_to"

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        int type_id FK
        int severity_level_id FK
        datetime started_at
        datetime ended_at
        datetime created_at
        datetime updated_at
    }

    RECURRENCE_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    NOTIFICATIONS {
        int notif_id PK
        text message
        string sent_by FK
        string evacuation_event_id FK
        string evacuation_center_id FK
        datetime scheduled_at
        boolean is_recurring
        int recurrence_type_id FK
    }

    NOTIFICATION_RECIPIENTS {
        int id PK
        int notification_id FK
        string household_id FK
        datetime read_at
        datetime acknowledged_at
    }

```

---

## Group 7: Gateway Delivery Pipeline & Device Tokens (6 Entities)
*Carrier SMS (TextBee) and mobile push (OneSignal) delivery tracking and resident device tokens.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`households`** | `household_id` | `created_by` &rarr; `users.user_id`<br>`address_id` &rarr; `addresses.address_id`<br>`login_user_id` &rarr; `users.user_id` | `household_code` (string), `household_number` (string), `household_name` (string), `email` (string) |
| **`notifications`** | `notif_id` | `sent_by` &rarr; `users.user_id`<br>`evacuation_event_id` &rarr; `disaster_events.event_id`<br>`evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`recurrence_type_id` &rarr; `recurrence_types.type_id` | `message` (text), `scheduled_at` (datetime), `is_recurring` (boolean), `recurrence_end_at` (datetime) |
| **`notification_channels`** | `channel_id` | *None* | `channel_key` (string), `channel_label` (string) |
| **`notification_statuses`** | `status_id` | *None* | `status_key` (string), `status_label` (string) |
| **`notification_logs`** | `log_id` | `notification_id` &rarr; `notifications.notif_id`<br>`household_id` &rarr; `households.household_id`<br>`channel_id` &rarr; `notification_channels.channel_id`<br>`status_id` &rarr; `notification_statuses.status_id` | `sent_at` (datetime), `retry_count` (int), `external_message_id` (string) |
| **`device_tokens`** | `id` | `household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id`<br>`user_id` &rarr; `users.user_id`<br>`team_id` &rarr; `rescue_teams.team_id`<br>`selection_token_id` &rarr; `personal_access_tokens.id`<br>`responder_id` &rarr; `responders.responder_id` | `device_uuid` (string), `device_name` (string), `platform` (string), `app_role` (string) |

```mermaid
erDiagram
    NOTIFICATIONS ||--o{ NOTIFICATION_LOGS : "logs_attempt"
    NOTIFICATION_CHANNELS ||--o{ NOTIFICATION_LOGS : "sent_via"
    NOTIFICATION_STATUSES ||--o{ NOTIFICATION_LOGS : "delivery_status"
    HOUSEHOLDS ||--o{ NOTIFICATION_LOGS : "delivered_to"
    HOUSEHOLDS ||--o{ DEVICE_TOKENS : "registers_device"

    HOUSEHOLDS {
        string household_id PK
        string household_code UK
        string household_number
        string household_name
        string email
        int member_count
        string created_by FK
        int address_id FK
    }

    NOTIFICATIONS {
        int notif_id PK
        text message
        string sent_by FK
        string evacuation_event_id FK
        string evacuation_center_id FK
        datetime scheduled_at
        boolean is_recurring
        int recurrence_type_id FK
    }

    NOTIFICATION_CHANNELS {
        int channel_id PK
        string channel_key UK
        string channel_label
    }

    NOTIFICATION_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    NOTIFICATION_LOGS {
        int log_id PK
        int notification_id FK
        string household_id FK
        int channel_id FK
        int status_id FK
        datetime sent_at
        int retry_count
        string external_message_id
    }

    DEVICE_TOKENS {
        bigint id PK
        string device_uuid
        string household_id FK
        string member_id FK
        string device_name
        string platform
        string app_role
        string push_provider
    }

```

---

## Group 8: Demographic Intelligence & Analytics Snapshots (5 Entities)
*Census rollups, demographic distributions (age cohorts, gender, PWD, pregnant), and automated job logs.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`evacuation_centers`** | `evacuation_center_id` | `current_event_id` &rarr; `disaster_events.event_id` | `name` (string), `center_type` (string), `latitude` (decimal), `longitude` (decimal) |
| **`disaster_events`** | `event_id` | `type_id` &rarr; `disaster_types.type_id`<br>`severity_level_id` &rarr; `severity_levels.severity_id` | `name` (string), `started_at` (datetime), `ended_at` (datetime), `created_at` (datetime) |
| **`barangays`** | `barangay_id` | `city_id` &rarr; `cities.city_id` | `barangay_code` (string), `barangay_name` (string) |
| **`analytics`** | `analytic_id` | `evacuation_event_id` &rarr; `disaster_events.event_id`<br>`evacuation_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`barangay_id` &rarr; `barangays.barangay_id` | `purok_sitio` (string), `record_period` (date), `total_households` (int), `snapshot_type` (string) |
| **`analytics_job_logs`** | `job_id` | `status_id` &rarr; `analytics_job_status.status_id` | `started_at` (datetime), `finished_at` (datetime), `message` (text) |

```mermaid
erDiagram
    EVACUATION_CENTERS |o--o{ ANALYTICS : "summarizes_center"
    DISASTER_EVENTS |o--o{ ANALYTICS : "summarizes_event"
    BARANGAYS |o--o{ ANALYTICS : "summarizes_barangay"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string current_event_id FK
        string name
        string center_type
        decimal latitude
        decimal longitude
        int capacity
        string status
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        int type_id FK
        int severity_level_id FK
        datetime started_at
        datetime ended_at
        datetime created_at
        datetime updated_at
    }

    BARANGAYS {
        int barangay_id PK
        string barangay_code UK
        string barangay_name
        int city_id FK
    }

    ANALYTICS {
        string analytic_id PK
        string evacuation_event_id FK
        string evacuation_center_id FK
        int barangay_id FK
        string purok_sitio
        date record_period
        int total_households
        string snapshot_type
    }

    ANALYTICS_JOB_LOGS {
        int job_id PK
        int status_id FK
        datetime started_at
        datetime finished_at
        text message
    }

```

---

## Group 9: SafeTrack Master Household Census & Family Roster (5 Entities)
*Pre-disaster resident master registry, household head identification, and family member relationships.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`households`** | `household_id` | `created_by` &rarr; `users.user_id`<br>`address_id` &rarr; `addresses.address_id`<br>`login_user_id` &rarr; `users.user_id` | `household_code` (string), `household_number` (string), `household_name` (string), `email` (string) |
| **`household_members`** | `member_id` | `household_id` &rarr; `households.household_id`<br>`gender_id` &rarr; `genders.gender_id`<br>`relationship_id` &rarr; `relationships.relationship_id`<br>`civil_status_id` &rarr; `civil_statuses.status_id`<br>`occupation` &rarr; `occupations.occuaption_id`<br>`education_level_id` &rarr; `education_levels.education_level_id` | `first_name` (string), `middle_name` (string), `last_name` (string), `birth_date` (date) |
| **`addresses`** | `address_id` | `barangay_id` &rarr; `barangays.barangay_id`<br>`sitio_id` &rarr; `sitios.sitio_id`<br>`purok_id` &rarr; `puroks.purok_id`<br>`zipcode_id` &rarr; `zipcodes.zipcode_id` | `street_address` (int), `street` (string), `barangay_name` (string), `purok_sitio` (string) |
| **`genders`** | `gender_id` | *None* | `gender_key` (string), `gender_label` (string) |
| **`relationships`** | `relationship_id` | *None* | `relationship_key` (string), `relationship_label` (string), `is_head` (boolean), `is_immediate_family` (boolean) |

```mermaid
erDiagram
    ADDRESSES ||--o{ HOUSEHOLDS : "locates"
    HOUSEHOLDS ||--|{ HOUSEHOLD_MEMBERS : "contains"
    GENDERS ||--o{ HOUSEHOLD_MEMBERS : "classifies_gender"
    RELATIONSHIPS ||--o{ HOUSEHOLD_MEMBERS : "defines_relation"

    HOUSEHOLDS {
        string household_id PK
        string household_code UK
        string household_number
        string household_name
        string email
        int member_count
        string created_by FK
        int address_id FK
    }

    HOUSEHOLD_MEMBERS {
        string member_id PK
        string household_id FK
        string first_name
        string middle_name
        string last_name
        date birth_date
        int gender_id FK
        int relationship_id FK
    }

    ADDRESSES {
        int address_id PK
        int street_address
        string street
        int barangay_id FK
        string barangay_name
        int sitio_id FK
        string purok_sitio
        string house_number
    }

    GENDERS {
        int gender_id PK
        string gender_key UK
        string gender_label
    }

    RELATIONSHIPS {
        int relationship_id PK
        string relationship_key UK
        string relationship_label
        boolean is_head
        boolean is_immediate_family
        boolean can_report_for_household
        int sort_order
        boolean is_active
    }

```

---

## Group 10: Geographic Administrative Hierarchy (6 Entities)
*Barangay, sitio, purok, and LGU geographic divisions locating households and shelters.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`regions`** | `region_id` | *None* | `region_code` (string), `region_name` (string) |
| **`provinces`** | `province_id` | `region_id` &rarr; `regions.region_id` | `province_code` (string), `province_name` (string) |
| **`cities`** | `city_id` | `province_id` &rarr; `provinces.province_id` | `city_code` (string), `city_name` (string) |
| **`barangays`** | `barangay_id` | `city_id` &rarr; `cities.city_id` | `barangay_code` (string), `barangay_name` (string) |
| **`puroks`** | `purok_id` | `sitio_id` &rarr; `sitios.sitio_id` | `purok_name` (string) |
| **`sitios`** | `sitio_id` | `barangay_id` &rarr; `barangays.barangay_id` | `sitio_name` (string) |

```mermaid
erDiagram
    REGIONS ||--o{ PROVINCES : "contains"
    PROVINCES ||--o{ CITIES : "contains"
    CITIES ||--o{ BARANGAYS : "contains"
    BARANGAYS ||--o{ SITIOS : "contains"
    SITIOS ||--o{ PUROKS : "contains"

    REGIONS {
        int region_id PK
        string region_code UK
        string region_name
    }

    PROVINCES {
        int province_id PK
        string province_code UK
        string province_name
        int region_id FK
    }

    CITIES {
        int city_id PK
        string city_code UK
        string city_name
        int province_id FK
    }

    BARANGAYS {
        int barangay_id PK
        string barangay_code UK
        string barangay_name
        int city_id FK
    }

    PUROKS {
        int purok_id PK
        string purok_name
        int sitio_id FK
    }

    SITIOS {
        int sitio_id PK
        string sitio_name
        int barangay_id FK
    }

```

---

## Group 11: Member Vulnerabilities & Demographic Profiles (6 Entities)
*Vulnerable group tagging (PWD, pregnant, senior, infant), civil statuses, and socio-economic profiling.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`household_members`** | `member_id` | `household_id` &rarr; `households.household_id`<br>`gender_id` &rarr; `genders.gender_id`<br>`relationship_id` &rarr; `relationships.relationship_id`<br>`civil_status_id` &rarr; `civil_statuses.status_id`<br>`occupation` &rarr; `occupations.occuaption_id`<br>`education_level_id` &rarr; `education_levels.education_level_id` | `first_name` (string), `middle_name` (string), `last_name` (string), `birth_date` (date) |
| **`civil_statuses`** | `status_id` | *None* | `status_key` (string), `status_label` (string) |
| **`education_levels`** | `education_level_id` | *None* | `education_level_key` (string), `education_level_label` (string) |
| **`occupations`** | `occuaption_id` | *None* | `occupation_id` (int), `occupation_name` (string) |
| **`vulnerable_groups`** | `vulnerable_group_id` | *None* | `vulnerable_group_key` (string), `vulnerable_group_label` (string) |
| **`member_vulnerable_groups`** | `id` | `member_id` &rarr; `household_members.member_id`<br>`vulnerable_group_id` &rarr; `vulnerable_groups.vulnerable_group_id` | *None* |

```mermaid
erDiagram
    CIVIL_STATUSES ||--o{ HOUSEHOLD_MEMBERS : "classifies_status"
    EDUCATION_LEVELS ||--o{ HOUSEHOLD_MEMBERS : "attains_level"
    OCCUPATIONS ||--o{ HOUSEHOLD_MEMBERS : "works_as"
    HOUSEHOLD_MEMBERS ||--o{ MEMBER_VULNERABLE_GROUPS : "tagged_in"
    VULNERABLE_GROUPS ||--o{ MEMBER_VULNERABLE_GROUPS : "categorizes"

    HOUSEHOLD_MEMBERS {
        string member_id PK
        string household_id FK
        string first_name
        string middle_name
        string last_name
        date birth_date
        int gender_id FK
        int relationship_id FK
    }

    CIVIL_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    EDUCATION_LEVELS {
        int education_level_id PK
        string education_level_key UK
        string education_level_label
    }

    OCCUPATIONS {
        int occuaption_id PK
        int occupation_id
        string occupation_name
    }

    VULNERABLE_GROUPS {
        int vulnerable_group_id PK
        string vulnerable_group_key UK
        string vulnerable_group_label
    }

    MEMBER_VULNERABLE_GROUPS {
        int id PK
        string member_id FK
        int vulnerable_group_id FK
    }

```

---

## Group 12: ResQ Disaster Events & Calamity Areas (6 Entities)
*Disaster emergency declarations, hazard classifications, severity ratings, and affected barangay boundaries.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`disaster_types`** | `type_id` | *None* | `type_code` (string), `type_name` (string), `is_active` (boolean), `created_at` (datetime) |
| **`severity_levels`** | `severity_id` | *None* | `severity_key` (string), `severity_label` (string), `severity_desc` (string) |
| **`disaster_events`** | `event_id` | `type_id` &rarr; `disaster_types.type_id`<br>`severity_level_id` &rarr; `severity_levels.severity_id` | `name` (string), `started_at` (datetime), `ended_at` (datetime), `created_at` (datetime) |
| **`disaster_event_types`** | `event_type_id` | `event_id` &rarr; `disaster_events.event_id`<br>`type_id` &rarr; `disaster_types.type_id` | *None* |
| **`affected_areas`** | `affected_area_id` | `disaster_id` &rarr; `disaster_events.event_id`<br>`severity_id` &rarr; `severity_levels.severity_id`<br>`purok_id` &rarr; `puroks.purok_id`<br>`sitio_id` &rarr; `sitios.sitio_id`<br>`barangay_id` &rarr; `barangays.barangay_id` | `confirmed_by_admin_id` (string), `confirmed_by_hq` (boolean), `confirmed_at` (datetime) |
| **`barangays`** | `barangay_id` | `city_id` &rarr; `cities.city_id` | `barangay_code` (string), `barangay_name` (string) |

```mermaid
erDiagram
    DISASTER_TYPES ||--o{ DISASTER_EVENTS : "categorizes"
    SEVERITY_LEVELS ||--o{ DISASTER_EVENTS : "rates"
    DISASTER_EVENTS ||--o{ DISASTER_EVENT_TYPES : "specifies"
    DISASTER_TYPES ||--o{ DISASTER_EVENT_TYPES : "applies_to"
    DISASTER_EVENTS ||--o{ AFFECTED_AREAS : "impacts"
    BARANGAYS ||--o{ AFFECTED_AREAS : "covers"

    DISASTER_TYPES {
        int type_id PK
        string type_code UK
        string type_name
        boolean is_active
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }

    SEVERITY_LEVELS {
        int severity_id PK
        string severity_key UK
        string severity_label
        string severity_desc
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        int type_id FK
        int severity_level_id FK
        datetime started_at
        datetime ended_at
        datetime created_at
        datetime updated_at
    }

    DISASTER_EVENT_TYPES {
        int event_type_id PK
        string event_id FK
        int type_id FK
    }

    AFFECTED_AREAS {
        int affected_area_id PK
        string disaster_id FK
        string confirmed_by_admin_id
        int severity_id FK
        int purok_id FK
        int sitio_id FK
        int barangay_id FK
        boolean confirmed_by_hq
    }

    BARANGAYS {
        int barangay_id PK
        string barangay_code UK
        string barangay_name
        int city_id FK
    }

```

---

## Group 13: Household Disaster Statuses & Real-Time Tracking (6 Entities)
*Real-time safety reporting, rescue requirements, GPS geotags, and status audit logs per family.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`households`** | `household_id` | `created_by` &rarr; `users.user_id`<br>`address_id` &rarr; `addresses.address_id`<br>`login_user_id` &rarr; `users.user_id` | `household_code` (string), `household_number` (string), `household_name` (string), `email` (string) |
| **`disaster_events`** | `event_id` | `type_id` &rarr; `disaster_types.type_id`<br>`severity_level_id` &rarr; `severity_levels.severity_id` | `name` (string), `started_at` (datetime), `ended_at` (datetime), `created_at` (datetime) |
| **`household_statuses`** | `status_id` | *None* | `status_key` (string), `status_label` (string), `severity_rank` (int), `requires_rescue` (boolean) |
| **`household_disasters`** | `household_disaster_id` | `household_id` &rarr; `households.household_id`<br>`disaster_id` &rarr; `disaster_events.event_id`<br>`initial_status_id` &rarr; `household_statuses.status_id`<br>`current_status_id` &rarr; `household_statuses.status_id` | `last_status_source` (string), `last_status_notes` (text), `last_reported_by_user_id` (string), `last_responder_id` (int) |
| **`household_status_logs`** | `status_log_id` | `disaster_id` &rarr; `disaster_events.event_id`<br>`household_id` &rarr; `households.household_id`<br>`status_id` &rarr; `household_statuses.status_id` | `source` (string), `submitted_by_user_id` (string), `responder_id` (int), `device_token_id` (bigint) |
| **`member_disaster_statuses`** | `member_status_id` | `disaster_id` &rarr; `disaster_events.event_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id`<br>`status_id` &rarr; `member_statuses.status_id`<br>`previous_status_id` &rarr; `member_statuses.status_id` | `report_source` (string), `reported_by_user_id` (string), `reported_by_member_id` (string), `responder_id` (int) |

```mermaid
erDiagram
    HOUSEHOLDS ||--o{ HOUSEHOLD_DISASTERS : "tracks"
    DISASTER_EVENTS ||--o{ HOUSEHOLD_DISASTERS : "incurs"
    HOUSEHOLD_STATUSES ||--o{ HOUSEHOLD_DISASTERS : "current_state"
    HOUSEHOLDS ||--o{ HOUSEHOLD_STATUS_LOGS : "logs_history"
    HOUSEHOLDS ||--o{ MEMBER_DISASTER_STATUSES : "reports_member"

    HOUSEHOLDS {
        string household_id PK
        string household_code UK
        string household_number
        string household_name
        string email
        int member_count
        string created_by FK
        int address_id FK
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        int type_id FK
        int severity_level_id FK
        datetime started_at
        datetime ended_at
        datetime created_at
        datetime updated_at
    }

    HOUSEHOLD_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
        int severity_rank
        boolean requires_rescue
        string color_hex
        int sort_order
        boolean is_active
    }

    HOUSEHOLD_DISASTERS {
        int household_disaster_id PK
        string household_id FK
        string disaster_id FK
        int initial_status_id FK
        int current_status_id FK
        string last_status_source
        text last_status_notes
        string last_reported_by_user_id
    }

    HOUSEHOLD_STATUS_LOGS {
        int status_log_id PK
        string disaster_id FK
        string household_id FK
        int status_id FK
        string source
        string submitted_by_user_id
        int responder_id
        bigint device_token_id
    }

    MEMBER_DISASTER_STATUSES {
        bigint member_status_id PK
        string disaster_id FK
        string household_id FK
        string member_id FK
        int status_id FK
        int previous_status_id FK
        string report_source
        string reported_by_user_id
    }

```

---

## Group 14: Field Responders, Teams & Dispatch Operations (6 Entities)
*Emergency rescue teams, assigned personnel, operational dispatch missions, and shift check-ins.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`users`** | `user_id` | `role_id` &rarr; `roles.role_id`<br>`assigned_center_id` &rarr; `evacuation_centers.evacuation_center_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `first_name` (string), `last_name` (string), `username` (string), `email` (string) |
| **`rescue_teams`** | `team_id` | `assigned_purok_id` &rarr; `puroks.purok_id`<br>`leader_responder_id` &rarr; `responders.responder_id` | `team_code` (string), `team_name` (string), `team_type` (string), `duty_status` (string) |
| **`responders`** | `responder_id` | `user_id` &rarr; `users.user_id`<br>`team_id` &rarr; `rescue_teams.team_id` | `responder_code` (string), `created_by_admin_id` (string), `username` (string), `password_hash` (string) |
| **`responder_assignments`** | `assignment_id` | `responder_id` &rarr; `responders.responder_id`<br>`team_id` &rarr; `rescue_teams.team_id`<br>`disaster_id` &rarr; `disaster_events.event_id`<br>`affected_area_id` &rarr; `affected_areas.affected_area_id`<br>`household_id` &rarr; `households.household_id`<br>`status` &rarr; `dispatch_statuses.status_key` | `assignment_code` (string), `status_log_id` (int), `assigned_area` (string), `route_notes` (text) |
| **`dispatch_statuses`** | `status_key` | *None* | `label` (string), `is_open` (boolean), `allow_create` (boolean), `allow_mobile` (boolean) |
| **`responder_check_ins`** | `check_in_id` | `responder_id` &rarr; `responders.responder_id`<br>`disaster_id` &rarr; `disaster_events.event_id`<br>`team_id` &rarr; `rescue_teams.team_id`<br>`affected_area_id` &rarr; `affected_areas.affected_area_id`<br>`household_id` &rarr; `households.household_id`<br>`member_id` &rarr; `household_members.member_id` | `latitude` (decimal), `longitude` (decimal), `check_in_method` (string), `status_id` (int) |

```mermaid
erDiagram
    USERS |o--o{ RESPONDERS : "authenticates"
    RESCUE_TEAMS ||--o{ RESPONDERS : "members_of"
    RESPONDERS ||--o{ RESPONDER_ASSIGNMENTS : "assigned_to"
    RESCUE_TEAMS ||--o{ RESPONDER_ASSIGNMENTS : "dispatches_team"
    DISPATCH_STATUSES ||--o{ RESPONDER_ASSIGNMENTS : "status_of"
    RESPONDERS ||--o{ RESPONDER_CHECK_INS : "checks_in"

    USERS {
        string user_id PK
        string first_name
        string last_name
        string username
        string email
        datetime email_verified_at
        string password
        int role_id FK
    }

    RESCUE_TEAMS {
        int team_id PK
        string team_code UK
        string team_name
        string team_type
        int assigned_purok_id FK
        int leader_responder_id FK
        string duty_status
        datetime created_at
    }

    RESPONDERS {
        int responder_id PK
        string user_id FK
        string responder_code UK
        string created_by_admin_id
        int team_id FK
        string username
        string password_hash
        string full_name
    }

    RESPONDER_ASSIGNMENTS {
        int assignment_id PK
        string assignment_code UK
        int responder_id FK
        int team_id FK
        string disaster_id FK
        int affected_area_id FK
        string household_id FK
        int status_log_id
    }

    DISPATCH_STATUSES {
        string status_key PK
        string label
        boolean is_open
        boolean allow_create
        boolean allow_mobile
        string dashboard_group
        boolean is_alias
        boolean is_active
    }

    RESPONDER_CHECK_INS {
        int check_in_id PK
        int responder_id FK
        string disaster_id FK
        int team_id FK
        int affected_area_id FK
        string household_id FK
        string member_id FK
        decimal latitude
    }

```

---

## Group 15: Responder Field Incident Reports & Navigation Routes (6 Entities)
*On-scene damage assessments, casualty assessments, GPS trip polylines, and responder route coordinates.*

| Entity Table | Primary Key | Foreign Key References | Key Attributes & Types |
| :--- | :--- | :--- | :--- |
| **`responders`** | `responder_id` | `user_id` &rarr; `users.user_id`<br>`team_id` &rarr; `rescue_teams.team_id` | `responder_code` (string), `created_by_admin_id` (string), `username` (string), `password_hash` (string) |
| **`responder_assignments`** | `assignment_id` | `responder_id` &rarr; `responders.responder_id`<br>`team_id` &rarr; `rescue_teams.team_id`<br>`disaster_id` &rarr; `disaster_events.event_id`<br>`affected_area_id` &rarr; `affected_areas.affected_area_id`<br>`household_id` &rarr; `households.household_id`<br>`status` &rarr; `dispatch_statuses.status_key` | `assignment_code` (string), `status_log_id` (int), `assigned_area` (string), `route_notes` (text) |
| **`responder_field_reports`** | `report_id` | `responder_id` &rarr; `responders.responder_id`<br>`disaster_id` &rarr; `disaster_events.event_id`<br>`household_id` &rarr; `households.household_id`<br>`assignment_id` &rarr; `responder_assignments.assignment_id`<br>`status_log_id` &rarr; `household_status_logs.status_log_id`<br>`property_damage` &rarr; `property_damage_levels.damage_key` | `latitude` (decimal), `longitude` (decimal), `notes` (text), `created_at` (datetime) |
| **`field_report_categories`** | `category_id` | *None* | `category_key` (string), `category_label` (string) |
| **`responder_routes`** | `route_id` | `assignment_id` &rarr; `responder_assignments.assignment_id`<br>`responder_id` &rarr; `responders.responder_id`<br>`household_id` &rarr; `households.household_id` | `route_name` (string), `route_status` (string), `start_latitude` (decimal), `start_longitude` (decimal) |
| **`route_coordinates`** | `coordinate_id` | `route_id` &rarr; `responder_routes.route_id` | `latitude` (decimal), `longitude` (decimal), `sequence_order` (int), `recorded_at` (datetime) |

```mermaid
erDiagram
    RESPONDERS ||--o{ RESPONDER_FIELD_REPORTS : "submits"
    RESPONDER_ASSIGNMENTS ||--o{ RESPONDER_FIELD_REPORTS : "documents"
    RESPONDER_ASSIGNMENTS ||--o{ RESPONDER_ROUTES : "guides"
    RESPONDER_ROUTES ||--o{ ROUTE_COORDINATES : "traces"

    RESPONDERS {
        int responder_id PK
        string user_id FK
        string responder_code UK
        string created_by_admin_id
        int team_id FK
        string username
        string password_hash
        string full_name
    }

    RESPONDER_ASSIGNMENTS {
        int assignment_id PK
        string assignment_code UK
        int responder_id FK
        int team_id FK
        string disaster_id FK
        int affected_area_id FK
        string household_id FK
        int status_log_id
    }

    RESPONDER_FIELD_REPORTS {
        int report_id PK
        int responder_id FK
        string disaster_id FK
        string household_id FK
        decimal latitude
        decimal longitude
        text notes
        datetime created_at
    }

    FIELD_REPORT_CATEGORIES {
        int category_id PK
        string category_key UK
        string category_label
    }

    RESPONDER_ROUTES {
        int route_id PK
        int assignment_id FK
        string route_name
        string route_status
        decimal start_latitude
        decimal start_longitude
        decimal end_latitude
        decimal end_longitude
    }

    ROUTE_COORDINATES {
        int coordinate_id PK
        int route_id FK
        decimal latitude
        decimal longitude
        int sequence_order
        datetime recorded_at
        decimal accuracy_m
    }

```

---
