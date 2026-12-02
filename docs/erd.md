# EvaTrack — Entity-Relationship Diagram (ERD) Specification

**System Scope:** Barangay-based Evacuation Management & Tracking Platform (EvaTrack)  
**Reference Schema:** [`corrected_full_schema.sql`](file:///c:/CAPSTONE/EvaTrack/docs/corrected_full_schema.sql)  
**Notation Standard:** Crow's Foot Relational ER Model (Mermaid `erDiagram` syntax) — Optimized for modularity and high-resolution printability.

---

## 1. ER Model Notation Conventions (Crow's Foot Notation)

This specification follows the standard **Crow's Foot notation** rendered via Mermaid `erDiagram`. Each entity defines its relational attributes, storage datatypes, keys (`PK`, `FK`, `UK`), and field descriptions.

| Crow's Foot Symbol | Multiplicity / Cardinality | Meaning & Constraint |
| :---: | :--- | :--- |
| `||--||` | **Exactly One to Exactly One** | Mandatory one-to-one relationship on both sides. |
| `||--o{` | **One to Zero or More (1 : 0..N)** | Parent is mandatory (1); child records are optional (0 or many). |
| `||--|{` | **One to One or More (1 : 1..N)** | Parent is mandatory (1); child records are mandatory (at least 1). |
| `|o--o{` | **Zero or One to Zero or More (0..1 : 0..N)** | Parent is optional (0 or 1); child records are optional. |
| `PK` | **Primary Key** | Unique table identifier constraint. |
| `FK` | **Foreign Key** | Relational link referencing the parent table's primary key. |
| `UK` | **Unique Key** | Enforces unique non-repeating values across the table. |

> [!TIP]
> **Printability Notice:** When viewing or printing the ERD for system reports, documentation, or defense panels, reference the **Subsystem Decompositions (Section 3)**. Each feature diagram is partitioned with 4–7 focused tables so that all column types, keys, and foreign-key links remain 100% legible at standard Letter/A4 print scale.

---

## 2. Global Core ERD (Complete System Overview)

The global diagram illustrates the comprehensive schema architecture and inter-subsystem foreign key associations across all functional modules.

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ ACCOMMODATION_UNITS : "houses"
    ACCOMMODATION_TYPES ||--o{ ACCOMMODATION_UNITS : "classifies"
    ACCOMMODATION_UNITS ||--o{ UNIT_ALLOCATIONS : "allocates"
    EVACUATION_RECORDS ||--o{ UNIT_ALLOCATIONS : "receives"
    
    EVACUATION_CENTERS ||--o{ EVACUATION_RECORDS : "admits"
    HOUSEHOLDS ||--o{ EVACUATION_RECORDS : "enrolls"
    DISASTER_EVENTS ||--o{ EVACUATION_RECORDS : "triggers"
    HOUSEHOLD_STATUSES ||--o{ EVACUATION_RECORDS : "tracks status"
    EVACUATION_RECORDS ||--|{ EVACUATED_MEMBERS : "comprises"
    HOUSEHOLD_MEMBERS ||--o{ EVACUATED_MEMBERS : "identifies"
    
    ROLES ||--|{ USERS : "granted to"
    USERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "assigned to"
    EVACUATION_CENTERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "stationed at"
    USERS |o--o{ EVACUATION_RECORDS : "verified by"
    USERS ||--o{ USER_NOTIFICATIONS : "notified via"
    
    EVACUATION_CENTERS ||--o{ RESOURCE_REQUESTS : "originates"
    USERS ||--o{ RESOURCE_REQUESTS : "drafted by"
    RESOURCE_REQUEST_TYPES ||--o{ RESOURCE_REQUESTS : "classifies"
    RESOURCE_REQUEST_STATUS ||--o{ RESOURCE_REQUESTS : "status of"
    
    EVACUATION_CENTERS ||--o{ CENTER_ISSUE_REPORTS : "logs issue"
    USERS ||--o{ CENTER_ISSUE_REPORTS : "reported by"
    CENTER_ISSUE_CATEGORIES ||--o{ CENTER_ISSUE_REPORTS : "categorized as"
    SEVERITY_LEVELS ||--o{ CENTER_ISSUE_REPORTS : "graded by"
    CENTER_ISSUE_REPORT_STATUSES ||--o{ CENTER_ISSUE_REPORTS : "resolved as"
    
    USERS ||--o{ NOTIFICATIONS : "broadcasts"
    EVACUATION_CENTERS |o--o{ NOTIFICATIONS : "targets center"
    DISASTER_EVENTS |o--o{ NOTIFICATIONS : "targets event"
    RECURRENCE_TYPES |o--o{ NOTIFICATIONS : "recurrence pattern"
    NOTIFICATIONS ||--o{ NOTIFICATION_RECIPIENTS : "dispatched to"
    HOUSEHOLDS ||--o{ NOTIFICATION_RECIPIENTS : "received by"
    NOTIFICATIONS ||--o{ NOTIFICATION_LOGS : "logs attempt"
    NOTIFICATION_CHANNELS ||--o{ NOTIFICATION_LOGS : "sent via"
    NOTIFICATION_STATUSES ||--o{ NOTIFICATION_LOGS : "delivery status"
    HOUSEHOLDS ||--o{ DEVICE_TOKENS : "registers device"
    
    EVACUATION_CENTERS |o--o{ ANALYTICS : "summarizes center"
    DISASTER_EVENTS |o--o{ ANALYTICS : "summarizes event"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
        string center_type
        int capacity
        int current_occupancy
        string status
    }

    ACCOMMODATION_UNITS {
        int unit_id PK
        string center_id FK
        int type_id FK
        string name
        int max_capacity
        string status
    }

    ACCOMMODATION_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    UNIT_ALLOCATIONS {
        int allocation_id PK
        int evacuation_id FK
        int unit_id FK
        string assigned_by FK
        datetime created_at
    }

    EVACUATION_RECORDS {
        int evacuation_id PK
        string center_id FK
        string household_id FK
        string event_id FK
        int household_status_id FK
        string verified_by FK
        int evacuated_count
        string method
        datetime verified_at
        datetime checkout_at
    }

    HOUSEHOLD_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    EVACUATED_MEMBERS {
        int evacuated_member_id PK
        int evacuation_id FK
        string member_id FK
        datetime verified_at
    }

    HOUSEHOLDS {
        string household_id PK
        string household_number
        string household_name
        int member_count
        string contact_number
    }

    HOUSEHOLD_MEMBERS {
        string member_id PK
        string household_id FK
        string first_name
        string last_name
        string relationship
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        datetime started_at
        datetime ended_at
    }

    ROLES {
        int role_id PK
        string role_key UK
        string role_name
    }

    USERS {
        string user_id PK
        int role_id FK
        string name
        string username UK
        string email UK
        bool is_active
    }

    CENTER_PERSONNEL_ASSIGNMENTS {
        bigint assignment_id PK
        string user_id FK
        string evacuation_center_id FK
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
        datetime read_at
    }

    RESOURCE_REQUESTS {
        string request_id PK
        string evacuation_center_id FK
        string requested_by FK
        string handled_by FK
        int resource_type_id FK
        int status_id FK
        string category
        string resource_type
        int quantity
        text description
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

    CENTER_ISSUE_REPORTS {
        string report_id PK
        string evacuation_center_id FK
        string reported_by FK
        int category_id FK
        int severity_id FK
        int status_id FK
        string title
        text attachment_path
    }

    CENTER_ISSUE_CATEGORIES {
        int category_id PK
        string category_key UK
        string category_label
    }

    SEVERITY_LEVELS {
        int severity_id PK
        string severity_key UK
        string severity_label
    }

    CENTER_ISSUE_REPORT_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    NOTIFICATIONS {
        int notif_id PK
        string sent_by FK
        string evacuation_center_id FK
        string evacuation_event_id FK
        string advisory_title
        text message
        datetime scheduled_at
    }

    RECURRENCE_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    NOTIFICATION_RECIPIENTS {
        int id PK
        int notification_id FK
        string household_id FK
        datetime read_at
        datetime acknowledged_at
    }

    NOTIFICATION_LOGS {
        int log_id PK
        int notification_id FK
        string household_id FK
        int channel_id FK
        int status_id FK
        string external_message_id
        datetime sent_at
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

    DEVICE_TOKENS {
        bigint id PK
        string household_id FK
        string device_uuid
        string platform
        string player_id
    }

    ANALYTICS {
        string analytic_id PK
        string evacuation_center_id FK
        string evacuation_event_id FK
        date record_period
        int total_households
        int total_population
        int total_males
        int total_females
        int total_pwd
        int total_seniors
        int total_children
        int total_adults
    }
```

---

## 3. Subsystem ERDs by Feature (Printable High-Readability Views)

Below, each subsystem is illustrated as an independent, modular **Crow's Foot ER diagram** containing only the entities, column datatypes, and primary/foreign/unique key designations.

---

### Feature Subsystem A: Shelter Infrastructure & Room Allocations
Models evacuation centers, categorized accommodation units (rooms, halls, tents), and unit space assignments.

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ ACCOMMODATION_UNITS : "houses"
    ACCOMMODATION_TYPES ||--o{ ACCOMMODATION_UNITS : "classifies"
    ACCOMMODATION_UNITS ||--o{ UNIT_ALLOCATIONS : "allocates"
    EVACUATION_RECORDS ||--o{ UNIT_ALLOCATIONS : "receives"
    USERS |o--o{ UNIT_ALLOCATIONS : "assigned by"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
        string center_type
        int capacity
        int current_occupancy
        decimal latitude
        decimal longitude
        string status
        string contact_person
        string contact_number
    }

    ACCOMMODATION_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    ACCOMMODATION_UNITS {
        int unit_id PK
        string center_id FK
        int type_id FK
        string name
        int max_capacity
        string status
        datetime created_at
    }

    UNIT_ALLOCATIONS {
        int allocation_id PK
        int evacuation_id FK
        int unit_id FK
        string assigned_by FK
        bool selected_by_resident
        datetime created_at
    }

    EVACUATION_RECORDS {
        int evacuation_id PK
        string household_id FK
    }

    USERS {
        string user_id PK
        string name
    }
```

---

### Feature Subsystem B: Evacuation Intake, Demographics & Admissions
Models resident arrival verification (`qr` scan vs. `manual` search), admitted family groups, and individual sheltered family members.

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ EVACUATION_RECORDS : "admits"
    HOUSEHOLDS ||--o{ EVACUATION_RECORDS : "enrolls"
    DISASTER_EVENTS ||--o{ EVACUATION_RECORDS : "triggers"
    HOUSEHOLD_STATUSES ||--o{ EVACUATION_RECORDS : "tracks status"
    USERS |o--o{ EVACUATION_RECORDS : "verified by"
    EVACUATION_RECORDS ||--|{ EVACUATED_MEMBERS : "comprises"
    HOUSEHOLD_MEMBERS ||--o{ EVACUATED_MEMBERS : "identifies"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
        string center_type
        int capacity
        int current_occupancy
        string status
    }

    HOUSEHOLDS {
        string household_id PK
        string household_number
        string household_name
        int member_count
        string contact_number
    }

    HOUSEHOLD_MEMBERS {
        string member_id PK
        string household_id FK
        string first_name
        string last_name
        string relationship
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        datetime started_at
        datetime ended_at
    }

    HOUSEHOLD_STATUSES {
        int status_id PK
        string status_key UK
        string status_label
    }

    USERS {
        string user_id PK
        string name
    }

    EVACUATION_RECORDS {
        int evacuation_id PK
        string center_id FK
        string household_id FK
        string event_id FK
        int household_status_id FK
        string verified_by FK
        int evacuated_count
        string method
        datetime verified_at
        datetime checkout_at
    }

    EVACUATED_MEMBERS {
        int evacuated_member_id PK
        int evacuation_id FK
        string member_id FK
        datetime verified_at
    }
```

---

### Feature Subsystem C: User Management, Roles & Station Assignments
Models administrator/personnel credentials, RBAC access levels, and duty assignments stationed at specific evacuation centers.

```mermaid
erDiagram
    ROLES ||--|{ USERS : "granted to"
    USERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "assigned to"
    EVACUATION_CENTERS ||--o{ CENTER_PERSONNEL_ASSIGNMENTS : "stationed at"
    USERS |o--o{ CENTER_PERSONNEL_ASSIGNMENTS : "assigned by"

    ROLES {
        int role_id PK
        string role_key UK
        string role_name
    }

    USERS {
        string user_id PK
        int role_id FK
        string name
        string username UK
        string email UK
        string contact_number
        string assigned_center_id FK
        bool is_active
    }

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
        string status
    }

    CENTER_PERSONNEL_ASSIGNMENTS {
        bigint assignment_id PK
        string user_id FK
        string evacuation_center_id FK
        string assigned_by FK
        string role_at_center
        string status
        datetime assigned_at
        datetime relieved_at
    }
```

---

### Feature Subsystem D: Center Logistics & Issue Incident Reports
Models normalized emergency relief supply and personnel requisitions (`resource_request_types`) and facility/medical/safety incident logs.

```mermaid
erDiagram
    EVACUATION_CENTERS ||--o{ RESOURCE_REQUESTS : "originates"
    USERS ||--o{ RESOURCE_REQUESTS : "drafted by"
    USERS |o--o{ RESOURCE_REQUESTS : "handled by"
    RESOURCE_REQUEST_TYPES ||--o{ RESOURCE_REQUESTS : "classifies"
    RESOURCE_REQUEST_STATUS ||--o{ RESOURCE_REQUESTS : "status of"
    EVACUATION_CENTERS ||--o{ CENTER_ISSUE_REPORTS : "logs issue"
    USERS ||--o{ CENTER_ISSUE_REPORTS : "reported by"
    CENTER_ISSUE_CATEGORIES ||--o{ CENTER_ISSUE_REPORTS : "categorized as"
    SEVERITY_LEVELS ||--o{ CENTER_ISSUE_REPORTS : "graded by"
    CENTER_ISSUE_REPORT_STATUSES ||--o{ CENTER_ISSUE_REPORTS : "resolved as"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
    }

    USERS {
        string user_id PK
        string name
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
        string evacuation_center_id FK
        string requested_by FK
        string handled_by FK
        int resource_type_id FK
        int status_id FK
        string category
        string resource_type
        int quantity
        text description
        datetime created_at
        datetime updated_at
    }

    CENTER_ISSUE_CATEGORIES {
        int category_id PK
        string category_key UK
        string category_label
    }

    SEVERITY_LEVELS {
        int severity_id PK
        string severity_key UK
        string severity_label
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
        int category_id FK
        int severity_id FK
        int status_id FK
        string title
        text description
        text attachment_path
        datetime created_at
    }
```

---

### Feature Subsystem E: Emergency Broadcasts & Multi-Channel Notification Pipeline
Models SMS & mobile push advisories dispatched to evacuees, delivery logs, channels, delivery statuses, recurrence schedules, and resident push tokens.

```mermaid
erDiagram
    USERS ||--o{ NOTIFICATIONS : "broadcasts"
    EVACUATION_CENTERS |o--o{ NOTIFICATIONS : "targets center"
    DISASTER_EVENTS |o--o{ NOTIFICATIONS : "targets event"
    RECURRENCE_TYPES |o--o{ NOTIFICATIONS : "recurrence pattern"
    NOTIFICATIONS ||--o{ NOTIFICATION_RECIPIENTS : "dispatched to"
    HOUSEHOLDS ||--o{ NOTIFICATION_RECIPIENTS : "received by"
    NOTIFICATIONS ||--o{ NOTIFICATION_LOGS : "logs attempt"
    NOTIFICATION_CHANNELS ||--o{ NOTIFICATION_LOGS : "sent via"
    NOTIFICATION_STATUSES ||--o{ NOTIFICATION_LOGS : "delivery status"
    HOUSEHOLDS ||--o{ DEVICE_TOKENS : "registers device"

    USERS {
        string user_id PK
        string name
    }

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
    }

    RECURRENCE_TYPES {
        int type_id PK
        string type_key UK
        string type_label
    }

    NOTIFICATIONS {
        int notif_id PK
        string sent_by FK
        string evacuation_center_id FK
        string evacuation_event_id FK
        string advisory_title
        text message
        datetime scheduled_at
        bool is_recurring
        int recurrence_type_id FK
        datetime last_sent_at
    }

    NOTIFICATION_RECIPIENTS {
        int id PK
        int notification_id FK
        string household_id FK
        datetime read_at
        datetime acknowledged_at
    }

    HOUSEHOLDS {
        string household_id PK
        string household_name
        string contact_number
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
        string external_message_id
        int retry_count
        datetime sent_at
    }

    DEVICE_TOKENS {
        bigint id PK
        string household_id FK
        string device_uuid
        string platform
        string push_provider
        string player_id
        datetime updated_at
    }
```

---

### Feature Subsystem F: Evacuation Analytics & Demographic Intelligence Snapshots
Models periodic census summary aggregations (gender, age cohorts, vulnerability indicators) per center and disaster event.

```mermaid
erDiagram
    EVACUATION_CENTERS |o--o{ ANALYTICS : "summarizes center"
    DISASTER_EVENTS |o--o{ ANALYTICS : "summarizes event"

    EVACUATION_CENTERS {
        string evacuation_center_id PK
        string name
        int capacity
    }

    DISASTER_EVENTS {
        string event_id PK
        string name
        datetime started_at
    }

    ANALYTICS {
        string analytic_id PK
        string evacuation_center_id FK
        string evacuation_event_id FK
        date record_period
        string snapshot_type
        int total_households
        int total_population
        int total_males
        int total_females
        int total_pwd
        int total_seniors
        int total_children
        int total_adults
    }
```

---

## 4. Entity & Cardinality Summary Table

| Relationship | Primary Parent Entity | Related Child Entity | Multiplicity | Participation | Relational Enforcement & Description |
| :--- | :--- | :--- | :---: | :---: | :--- |
| **Houses** | `EVACUATION_CENTERS` | `ACCOMMODATION_UNITS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | One evacuation center divides into zero or many rooms/tents. |
| **Classifies** | `ACCOMMODATION_TYPES` | `ACCOMMODATION_UNITS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Classifies unit architecture (`classroom`, `tent`, `hall`). |
| **Allocates** | `ACCOMMODATION_UNITS` | `UNIT_ALLOCATIONS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Individual living spaces allocated to checked-in families. |
| **Receives** | `EVACUATION_RECORDS` | `UNIT_ALLOCATIONS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | Family intake stay linking to an allocated room/space. |
| **Admits** | `EVACUATION_CENTERS` | `EVACUATION_RECORDS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | Evacuation center registering incoming resident admissions. |
| **Enrolls** | `HOUSEHOLDS` *(SafeTrack)* | `EVACUATION_RECORDS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | A registered household undergoes one or more evacuation stays. |
| **Triggers** | `DISASTER_EVENTS` *(ResQ)* | `EVACUATION_RECORDS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | Active ongoing disaster event required for household admission; `ended_at` drives live display reset. |
| **Tracks Status** | `HOUSEHOLD_STATUSES` | `EVACUATION_RECORDS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | Normalized evacuation lifecycle state (`evacuated`, `returned`). |
| **Comprises** | `EVACUATION_RECORDS` | `EVACUATED_MEMBERS` | **`1 : N`** (`||--|{`) | Mandatory $\rightarrow$ Mandatory | Each family admission records individual checked-in members. |
| **Identifies** | `HOUSEHOLD_MEMBERS` *(SafeTrack)*| `EVACUATED_MEMBERS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Optional | Resolves member identity against SafeTrack master census. |
| **Stationed At** | `EVACUATION_CENTERS` | `CENTER_PERSONNEL_ASSIGNMENTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Centers hosting scheduled shifts for personnel. |
| **Assigned To** | `USERS` | `CENTER_PERSONNEL_ASSIGNMENTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Personnel assigned to on-site shelter duty shifts. |
| **Notified Via** | `USERS` | `USER_NOTIFICATIONS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Real-time in-app notification bell alerts for personnel and admins. |
| **Granted To** | `ROLES` | `USERS` | **`1 : N`** (`||--|{`) | Mandatory $\rightarrow$ Mandatory | Enforces role access tier (`super_admin`, `evac_admin`, `evac_personnel`). |
| **Originates** | `EVACUATION_CENTERS` | `RESOURCE_REQUESTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Shelter facility requisitioning relief supplies or personnel. |
| **Drafted By** | `USERS` | `RESOURCE_REQUESTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Staff member authoring and submitting the requisition. |
| **Classifies Type**| `RESOURCE_REQUEST_TYPES` | `RESOURCE_REQUESTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Normalized catalog (`food_packs`, `drinking_water`, `medical_team`, `other`). |
| **Status Of** | `RESOURCE_REQUEST_STATUS` | `RESOURCE_REQUESTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Logistics triage status (`pending`, `acknowledged`, `approved`, `rejected`, `delivered`). |
| **Logs Issue** | `EVACUATION_CENTERS` | `CENTER_ISSUE_REPORTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Shelter incident log (sanitation, medical, security). |
| **Reported By** | `USERS` | `CENTER_ISSUE_REPORTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Personnel or Camp Commander reporting the incident. |
| **Categorized As**| `CENTER_ISSUE_CATEGORIES` | `CENTER_ISSUE_REPORTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Category categorization (`facility_issue`, `health_issue`, `safety_issue`, `incident`). |
| **Graded By** | `SEVERITY_LEVELS` | `CENTER_ISSUE_REPORTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Normalized incident severity level (`low`, `medium`, `high`, `critical`). |
| **Resolved As** | `CENTER_ISSUE_REPORT_STATUSES` | `CENTER_ISSUE_REPORTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Resolution status (`open`, `in_progress`, `resolved`, `closed`). |
| **Broadcasts** | `USERS` | `NOTIFICATIONS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Administrator creating and issuing emergency advisories. |
| **Targets Center**| `EVACUATION_CENTERS` | `NOTIFICATIONS` | **`1 : N`** (`|o--o{`) | Optional $\rightarrow$ Optional | Broadcast filtered specifically to evacuees at a shelter. |
| **Targets Event** | `DISASTER_EVENTS` | `NOTIFICATIONS` | **`1 : N`** (`|o--o{`) | Optional $\rightarrow$ Optional | Advisory linked to an active disaster emergency. |
| **Recurrence** | `RECURRENCE_TYPES` | `NOTIFICATIONS` | **`1 : N`** (`|o--o{`) | Optional $\rightarrow$ Optional | Automated recurrence pattern (`none`, `hourly`, `daily`, `weekly`). |
| **Dispatched To**| `NOTIFICATIONS` | `NOTIFICATION_RECIPIENTS` | **`1 : N`** (`||--o{`) | Mandatory $\rightarrow$ Mandatory | Recipient distribution list for audience dispatch. |
| **Received By** | `HOUSEHOLDS` | `NOTIFICATION_RECIPIENTS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Individual household tracking read and safety ACK timestamps. |
| **Logs Attempt** | `NOTIFICATIONS` | `NOTIFICATION_LOGS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Technical transmission attempt record and retry counter. |
| **Sent Via** | `NOTIFICATION_CHANNELS` | `NOTIFICATION_LOGS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Gateway channel (`sms`, `push`, `in_app`). |
| **Delivery Status**| `NOTIFICATION_STATUSES` | `NOTIFICATION_LOGS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Mandatory | Gateway response status (`pending`, `sent`, `failed`, `delivered`). |
| **Registers Device**| `HOUSEHOLDS` | `DEVICE_TOKENS` | **`1 : N`** (`||--o{`) | Optional $\rightarrow$ Optional | Mobile devices registered by households for OneSignal push. |
| **Summarizes Center**| `EVACUATION_CENTERS` | `ANALYTICS` | **`1 : N`** (`|o--o{`) | Optional $\rightarrow$ Optional | Periodic demographic rollups aggregated per evacuation center. |
| **Summarizes Event**| `DISASTER_EVENTS` | `ANALYTICS` | **`1 : N`** (`|o--o{`) | Optional $\rightarrow$ Optional | Demographic intelligence snapshots aggregated per calamity event. |
