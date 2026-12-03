# EvaTrack – Use Case Diagram & Detailed Use Case Narratives

**Project Title:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Proponents:** Klint M. Ruales, Danica Gelbolingo, Anna Rhea Villadolid, Vhenz Cernal  
**Institution:** School of Computer Studies, University of San Jose-Recoletos (USJ-R)  
**Adviser:** Mr. Stefan A.D. Flores | **Project Coordinator:** Mr. Roderick A. Bandalan  
**Date:** December 2026 (Version 1.3 – Thesis Narrative Format Verified Against Production Architecture)

---

## 1. System Overview & Must-Haves Alignment

EvaTrack streamlines barangay evacuation operations, real-time center occupancy tracking, demographic and broadcast analytics, in-center incident triage, and multi-agency response coordination by integrating with:
1. **SafeTrack System:** Provides pre-registered household demographic records solely for on-site personnel identity verification, demographic breakdown, and needs prioritization (strictly isolated from public/household view), and consumes EvaTrack's External Reporting API (raw structured JSON for live dashboards plus expiring cryptographically signed official EvaTrack PDF reports for preview and download).
2. **ResQperation System:** Serves as the authoritative source for disaster event lifecycle state (`disaster_events`) in the shared database, validates and updates status on EvaTrack `resource_requests`, and acts as the push notification delivery gateway for smartphone alerts.

### Core Must-Have System Capabilities:
1. **SafeTrack Demographics Integration & On-Site Walk-In Intake:** Rapid verification via QR code or demographic lookup, plus a header-aligned On-Site Walk-In Registration modal with automatic age-based vulnerability detection (**Child `< 18`** and **Senior `60+`** auto-checked & locked) and **Male → Pregnant disabled** validation.
2. **Event-Scoped Real-Time Evacuation Status Tracking:** Discrete tracking of households and individuals (`Evacuated` [Status ID: 2] vs. `Returned` [Status ID: 6] vs. default `Not Evacuated`) strictly scoped to active ongoing disaster events (`ended_at IS NULL`), automatically resetting live displays upon event closure while preserving immutable historical logs.
3. **Automated Shelter Capacity, Non-Destructive Status Toggle & Locked Disabled Centers:** Automatic real-time increments/decrements of shelter and unit occupancy upon admission and checkout, non-destructive Enable/Disable (`active` / `inactive`) controls for centers and accommodation units, slate-gray map indicators, and blocked detail access while a center is disabled.
4. **Non-Destructive User Archiving & Restoration:** Super Admins and Evacuation Admins archive accounts (soft delete, token revocation, active center relief, login block) with dedicated **Active Personnel** and **Archived** tabs and one-click account restoration, preserving audit trails with zero hard deletion.
5. **Event-Aware Demographic, Operational & Broadcast Analytics:** Filterable by **Disaster Event**, **Evacuation Center**, and **24 Hours / 3 Days / 7 Days / Full Duration** windows — covering Evacuation Intake Trends, Demographics, Center Utilization, Resource Requests, Center Issues, and **Emergency Broadcasts & Alert Delivery** (SMS vs. Push reliability and household reachability coverage) — exportable as JSON and official EvaTrack PDFs both in-app and via SafeTrack's M2M API.
6. **In-Center Incident & Health Condition Reporting:** Real-time triage, normalized category and severity assessment (`low`, `medium`, `high`, `critical`), multi-file photo/video evidence uploads, confirmation caution when moving resolved/closed issues back to active states, and Jira-style Kanban/List monitoring.
7. **Normalized Resource Logistics & ResQperation Routing:** Standardized supply and personnel requisitioning backed by `resource_request_types` (`type_key`, `type_label`, `category`, `resource_type` + `"Other"` custom specification) with read-only external status synchronization from ResQperation.
8. **Multi-Channel Emergency Alerts:** Instant, scheduled, and recurring broadcast dispatch through cellular SMS (TextBee for offline residents) and mobile push notifications (OneSignal / ResQperation), plus in-app staff notifications (`user_notifications`).

---

## 2. System Actors

| Actor | Role Type | Description & System Scope |
|-------|-----------|-----------------------------|
| **Super Admin** | Primary System Actor | Dedicated to system-level user account administration and governance (Barangay IT / System Administrator). **Exclusively authorized to register new user accounts** (`POST /api/users`), assign roles, archive and restore accounts, and oversee system-wide operations. |
| **Evacuation Admin** | Primary System Actor | Coordinates center operations and emergency directives (Barangay Camp Commander / BDRRMC Operations Lead). Monitors active/historical disaster events, creates/updates/enables/disables evacuation centers, assigns personnel to centers, archives/restores personnel accounts, broadcasts emergency SMS and push alerts, monitors resource logistics and center issues, and exports JSON/PDF analytics reports. |
| **Evacuation Personnel** | Primary System Actor | Stationed at an assigned evacuation center. Performs on-site intake verification via QR scanning, demographic search, or walk-in registration during active disaster events, admits households, configures/enables/disables accommodation units, allocates living spaces, tracks member stay and departure checkout, reports facility issues, submits normalized resource requests, and exports center-scoped analytics. |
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
        UC_USERS(["Manage, Archive & Restore User Accounts"]):::bwUC
        
        %% Evacuation Admin Use Cases
        UC_EVENTS(["Monitor Events & Operational Dashboard"]):::bwUC
        UC_CENTERS(["Manage Centers & Assign Personnel"]):::bwUC
        UC_ALERTS(["Broadcast Emergency Alerts (SMS & Push)"]):::bwUC
        UC_ANALYTICS(["View & Export Analytics Reports (JSON & PDF)"]):::bwUC

        %% Shared Collaborative Operations (Admin & Personnel)
        UC_ISSUES(["Report & Monitor Center Issues"]):::bwUC
        UC_RESOURCES(["Submit & Track Normalized Resource Requests"]):::bwUC

        %% Evacuation Personnel Use Cases
        UC_VERIFY(["Verify, Register Walk-Ins & Admit Households"]):::bwUC
        UC_UNITS(["Configure Units & Allocate Families"]):::bwUC
        UC_CHECKOUT(["Manage Households & Process Checkout"]):::bwUC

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
    %% ==========================================

    %% Super Admin Associations (Purple)
    SA --- UC_USERS

    %% Evacuation Admin Associations (Blue)
    EA --- UC_USERS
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
    %% ==========================================
    UC_VERIFY -->|"Demographics Query"| ST
    UC_ANALYTICS -->|"Raw JSON & Signed PDF Reports"| ST
    RQ -->|"Disaster Event State"| UC_EVENTS
    UC_RESOURCES -->|"Logistics Demand & Status Sync"| RQ
    UC_ALERTS -->|"Push Notification Dispatch"| RQ

    classDef actorNode fill:transparent,stroke:none,color:#0f172a,font-size:12px;
    classDef extNode fill:#f8fafc,stroke:#475569,stroke-width:1.8px,color:#0f172a,font-size:11px;
    classDef bwUC fill:#ffffff,stroke:#334155,stroke-width:1.8px,color:#0f172a,font-weight:600;

    style EVATRACK fill:#ffffff,stroke:#0f172a,stroke-width:2.5px;

    linkStyle 0 stroke:#9333ea,stroke-width:2.5px;
    linkStyle 1 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 2 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 3 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 4 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 5 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 6 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 7 stroke:#2563eb,stroke-width:2.5px;
    linkStyle 8 stroke:#059669,stroke-width:2.5px;
    linkStyle 9 stroke:#059669,stroke-width:2.5px;
    linkStyle 10 stroke:#059669,stroke-width:2.5px;
    linkStyle 11 stroke:#059669,stroke-width:2.5px;
    linkStyle 12 stroke:#059669,stroke-width:2.5px;
    linkStyle 13 stroke:#059669,stroke-width:2.5px;
    linkStyle 14 stroke:#0891b2,stroke-width:2.5px;
    linkStyle 15 stroke:#0891b2,stroke-width:2.5px;
    linkStyle 16 stroke:#4f46e5,stroke-width:2.5px;
    linkStyle 17 stroke:#4f46e5,stroke-width:2.5px;
    linkStyle 18 stroke:#e11d48,stroke-width:2.5px;
    linkStyle 19 stroke:#e11d48,stroke-width:2.5px;
    linkStyle 20 stroke:#e11d48,stroke-width:2.5px;
```

---

## 4. Detailed Use Case Narratives

Each use case narrative below documents a functional module of the EvaTrack platform in a standardized two-column **Actor Actions / System Response** format, pairing odd-numbered actor actions (`1, 3, 5, ...`) with their corresponding even-numbered system responses (`2, 4, 6, ...`).

---

### 4.1 User Authentication & Profile Management

The User Authentication and Profile Management module secures access to EvaTrack through role-based credentials, single-session Sanctum tokens stored in `HttpOnly` cookies, and brute-force rate limiting. It also allows authenticated staff to maintain their personal profile information, upload a profile photo, and rotate their account password.

*Table 1: User Authentication & Profile Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> User Authentication &amp; Profile Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Super Admin, Evacuation Admin, Evacuation Personnel</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Authenticates authorized personnel into role-tailored EvaTrack workspaces and lets staff manage their profile and password securely.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases login validation, archived-account access blocking, profile updates, password changes, and secure logout.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; A staff account must exist in <code>users</code> with <code>is_active = 1</code> and <code>deleted_at IS NULL</code>, and the user is navigated to <code>/login</code> (or <code>/profile</code> when already authenticated).
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; User establishes or terminates a secure Sanctum session, or updates their persisted profile/password credentials.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/login</code> and enter User ID and Password, then click Button "Sign In".<br/>
      3. (Alternate) Enter credentials belonging to an archived account or invalid password.<br/>
      5. Navigate to <code>/profile</code>.<br/>
      7. Edit First Name, Last Name, Email, Contact Number, or upload a Profile Photo, then click Button "Save Changes".<br/>
      9. Open the Security / Password section, enter Current Password, New Password, and Confirmation, then click Button "Update Password".<br/>
      11. Click Button "Sign Out" in the sidebar.
    </td>
    <td>
      2. System enforces rate limiting (<code>throttle:6,1</code>), verifies Bcrypt hash, revokes prior tokens, issues an <code>HttpOnly</code> <code>SameSite=Lax</code> <code>access_token</code> cookie, and redirects to the role's workspace (<code>/user-management</code> or <code>/dashboard</code>).<br/>
      4. System denies login with HTTP 401 (invalid credentials) or HTTP 403 ("This account has been archived and can no longer access the system.").<br/>
      6. System fetches and displays the authenticated user's profile details, assigned role, and current center station.<br/>
      8. System validates the inputs, stores the uploaded photo if provided, updates the <code>users</code> record, and displays a confirmation toast.<br/>
      10. System verifies the current password hash, persists the newly hashed password, and confirms the security update.<br/>
      12. System deletes the active Sanctum token, expires the <code>access_token</code> cookie, clears client state, and redirects to <code>/login</code>.
    </td>
  </tr>
</table>

---

### 4.2 User Account Management (Active, Archive & Restore)

The User Account Management module enables Super Admins and Evacuation Admins to oversee staff accounts, assign roles and evacuation center stations, and maintain audit integrity through non-destructive account archiving. Archived accounts are immediately revoked and placed under a dedicated Archived tab where they can be inspected or restored without any hard deletion.

*Table 2: User Account Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> User Account Management (Active, Archive &amp; Restore)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Super Admin, Evacuation Admin</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Organizes and administers staff accounts, roles, and station deployments while preserving historical audit trails via non-destructive archiving and restoration.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Active/Archived tabs, search and column filters, staff registration (Super Admin exclusive), center assignment, profile details drawer, archiving, and restoration.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>super_admin</code> or <code>evac_admin</code> and navigated to <code>/user-management</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Staff accounts are created, updated, assigned to stations, archived (tokens revoked &amp; login blocked), or restored to active status.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/user-management</code>.<br/>
      3. Filter by Name, Contact, Role, or Station Assignment.<br/>
      5. (Super Admin) Click Button "Add Personnel", fill in personal details, role, password, and optional center, then confirm.<br/>
      7. Click a personnel row or Row Menu "View Details".<br/>
      9. Click "Edit" or "Edit Personnel", modify fields, and confirm.<br/>
      11. Select an Evacuation Center from "Change Station Assignment" in the drawer and confirm.<br/>
      13. Click Row Menu "Archive" (or Drawer Button "Archive") and confirm "Archive Account".<br/>
      15. Click Tab "Archived".<br/>
      17. Click Row Menu "Restore Account" (or Drawer Button "Restore Account") and confirm.
    </td>
    <td>
      2. System fetches paginated active accounts via <code>GET /api/users?status=active</code> along with <code>counts.active</code> and <code>counts.archived</code> badges and KPI stat cards.<br/>
      4. System filters the displayed table rows to matching personnel records.<br/>
      6. System generates a prefixed ID (<code>SUP-</code>, <code>EAD-</code>, or <code>EPE-</code>), creates the account in <code>users</code>, optionally assigns the center, and refreshes the table.<br/>
      8. System opens the inline right-hand <code>UserDetailsDrawer</code> displaying full metadata, current station, and quick actions.<br/>
      10. System validates role permissions (preventing self-role change), updates the account, and refreshes the list and drawer.<br/>
      12. System relieves any prior active record in <code>center_personnel_assignments</code>, creates the new active assignment, and updates <code>assigned_center_id</code>.<br/>
      14. System validates safeguards (cannot archive self or last super admin), revokes Sanctum tokens, relieves active center assignment, sets <code>is_active = 0</code> and <code>deleted_at</code>, and moves the account to Archived.<br/>
      16. System fetches soft-deleted accounts via <code>GET /api/users?status=archived</code>, displays their Archived Date badge, and disables Edit/Assign actions (with no permanent delete option).<br/>
      18. System executes <code>POST /api/users/{id}/restore</code>, clears <code>deleted_at</code>, sets <code>is_active = 1</code>, and moves the account back to Active Personnel.
    </td>
  </tr>
</table>

---

### 4.3 Operational Dashboard & Disaster Event Monitoring

The Operational Dashboard provides real-time situational awareness of ongoing barangay evacuation activity synchronized with disaster event states managed by ResQperation in the shared database. When an active disaster event is closed (`ended_at IS NOT NULL`), EvaTrack automatically clears live occupancy and active household views while keeping all historical records intact for reporting.

*Table 3: Operational Dashboard & Disaster Event Monitoring Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Operational Dashboard &amp; Disaster Event Monitoring</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel (External: ResQperation Platform)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Displays live evacuation KPIs, active disaster event banners, shelter occupancy summaries, and recent operational alerts while synchronizing with ResQperation's disaster event lifecycle.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases live occupancy counters, active event indicators, notification bell alerts, and automatic post-event display reset.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>evac_admin</code> or <code>evac_personnel</code> and navigated to <code>/dashboard</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; User views live operational figures scoped to active ongoing disaster events (or zeroed live metrics when no disaster event is active).
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/dashboard</code>.<br/>
      3. Inspect active disaster event status banner.<br/>
      5. Click the in-app Notification Bell icon in the header.<br/>
      7. Click "Mark as Read" on a staff notification.<br/>
      9. (External Trigger) ResQperation marks the active disaster event as ended (sets <code>disaster_events.ended_at</code> in shared DB) and user refreshes the dashboard.
    </td>
    <td>
      2. System queries active ongoing <code>disaster_events</code> (<code>ended_at IS NULL</code>) and computes live evacuated households, headcounts, center occupancy percentages, and recent activity (scoped to assigned center for Personnel).<br/>
      4. System displays active calamity details (name, type, start timestamp) or a standby state if no event is currently active.<br/>
      6. System loads unread/recent staff notifications from <code>user_notifications</code> (center issues, resource updates, assignments).<br/>
      8. System updates <code>user_notifications.read_at</code> and decrements the unread badge count.<br/>
      10. System automatically resets live dashboard occupancy and active household displays to zero without deleting historical records in <code>evacuation_records</code>.
    </td>
  </tr>
</table>

---

### 4.4 Evacuation Center Management

The Evacuation Center Management module allows administrators to register shelters with GPS coordinates, monitor occupancy across an interactive Leaflet map or full table view, assign personnel, and toggle centers between Active and Disabled states. Disabled centers appear in slate gray on the map and are locked so their details cannot be opened until re-enabled.

*Table 4: Evacuation Center Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Evacuation Center Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel (read-only list)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Manages barangay evacuation center profiles, GPS locations, capacity thresholds, personnel assignments, and non-destructive operational status toggles.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Map &amp; List split view, Full Table view, center registration/editing, personnel assignment, Enable/Disable controls, and locked details for disabled centers.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated and navigated to <code>/evacuation-centers</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Evacuation center records, GPS pins, personnel deployments, or active/disabled statuses are persisted and reflected on both the internal and public maps.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/evacuation-centers</code>.<br/>
      3. Toggle View Switcher between "Map &amp; List" and "Full Table".<br/>
      5. Enter a shelter name or street in the Filter search bar.<br/>
      7. (Admin) Click Button "Add Center", enter name, address, GPS coordinates, and capacity, then confirm.<br/>
      9. (Admin) Click Row Menu "Edit", modify center details, and confirm.<br/>
      11. (Admin) Click Row Menu "Assign Personnel", pick personnel, and save.<br/>
      13. (Admin) Click Row Menu "Disable Center" and confirm.<br/>
      15. Attempt to click a Disabled center card, table row, or map popup.<br/>
      17. (Admin) Click Row Menu "Enable Center" on a disabled shelter and confirm.
    </td>
    <td>
      2. System fetches all centers with live occupancy counts, summary stat cards, and renders color-coded markers on the interactive Leaflet map (green accepting, amber near capacity, red full, slate gray disabled).<br/>
      4. System switches between the two-column card/map layout and the full tabular shelter layout.<br/>
      6. System dynamically filters both the shelter list/cards and map pins.<br/>
      8. System validates coordinates and capacity, generates an <code>EC-YYYY-XXXXXX</code> ID, inserts into <code>evacuation_centers</code>, and pins it on the map.<br/>
      10. System updates the shelter attributes and recalculates occupancy percentages.<br/>
      12. System creates an active assignment in <code>center_personnel_assignments</code> and updates the user's <code>assigned_center_id</code>.<br/>
      14. System toggles <code>evacuation_centers.status</code> to <code>inactive</code> (preserving all historical records), turns the map marker slate gray, and hides Edit/View/Assign actions.<br/>
      16. System blocks navigation (card/row/map button disabled); direct URL access to <code>/evacuation-centers/{id}</code> displays an "Evacuation Center Disabled" screen.<br/>
      18. System sets <code>status = active</code>, restores normal marker colors, and re-enables full shelter detail access and evacuee admissions.
    </td>
  </tr>
</table>

---

### 4.5 Accommodation Unit & Space Allocation Management

The Accommodation Unit and Space Allocation Management module lets administrators and station personnel subdivide an active evacuation center into individual rooms, classrooms, or tents, monitor per-unit capacity, and assign or transfer evacuated families.

*Table 5: Accommodation Unit & Space Allocation Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Accommodation Unit &amp; Space Allocation Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Configures living spaces inside an active evacuation center and tracks real-time household-to-unit room allocations.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases center detail stats, Accommodation Units tab, Evacuated Households tab, unit Enable/Disable toggles, and family room allocation drawers.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated, the target evacuation center must have <code>status = active</code>, and the user is navigated to <code>/evacuation-centers/:id</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Accommodation units are configured or toggled, and evacuated households are allocated to or unassigned from living units with live headcount updates.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Open an active evacuation center at <code>/evacuation-centers/:id</code>.<br/>
      3. Filter units by Name or Status (<code>Available</code>, <code>Full</code>, <code>Disabled</code>).<br/>
      5. Click Button "Add Unit", select Accommodation Type, enter Unit Name and Max Capacity, then submit.<br/>
      7. Click Row Menu "Edit" on a unit and save changes.<br/>
      9. Click Row Menu "Disable Unit" or "Enable Unit" and confirm.<br/>
      11. Switch to Tab "Evacuated Households" and click "Assign Unit" (or "Transfer") for an admitted family.<br/>
      13. Select an available active unit with sufficient remaining capacity and confirm.<br/>
      15. Click "Unassign" on an allocated family and confirm.
    </td>
    <td>
      2. System verifies the center is active (otherwise displays "Evacuation Center Disabled"), loads center KPIs, paginated <code>accommodation_units</code>, and active evacuated households.<br/>
      4. System filters the units table to matching rooms/tents.<br/>
      6. System creates the record in <code>accommodation_units</code> with <code>status = active</code> and updates total center capacity metrics.<br/>
      8. System validates that the new max capacity is not below current occupancy and updates the unit.<br/>
      10. System toggles <code>accommodation_units.status</code> between <code>active</code> and <code>inactive</code> without deleting historical allocations.<br/>
      12. System opens the unit allocation modal listing active units with available slots.<br/>
      14. System persists the assignment in <code>unit_allocations</code> (replacing prior room if transferring) and updates both unit and center occupancy bars.<br/>
      16. System removes the family's active room assignment and immediately frees the unit's occupied slots.
    </td>
  </tr>
</table>

---

### 4.6 Household Verification, QR Admission & On-Site Walk-In Registration

The Household Verification module enables on-site Evacuation Personnel to verify pre-registered SafeTrack households via QR scan or demographic lookup and admit them during an active disaster event. For unregistered walk-in families, personnel can launch a header-aligned On-Site Registration modal with automatic age-based vulnerability tagging and gender-aware pregnancy validation.

*Table 6: Household Verification, QR Admission & On-Site Walk-In Registration Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Household Verification, QR Admission &amp; On-Site Walk-In Registration</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Personnel (External: SafeTrack System, ResQperation Platform)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Verifies arriving families against SafeTrack demographic rosters or registers walk-in households on the spot, enforcing active-event rules and demographic data integrity.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Household/Member search, QR pass scanner modal, On-Site Registration form modal with auto-calculated vulnerabilities, and AdmissionModal room allocation.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>evac_personnel</code>, navigated to <code>/household-verification</code>, and an active ongoing disaster event (<code>ended_at IS NULL</code>) must exist for admission.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Household and arriving members are recorded as <code>Evacuated</code> in <code>evacuation_records</code> and <code>evacuated_members</code>, allocated to a room unit, and reflected in live center occupancy.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/household-verification</code>.<br/>
      3. Toggle Search Mode ("Households" or "Members"), enter a family name, member name, or SafeTrack Household ID, and click Button "Search".<br/>
      5. (Alternate – QR Flow) Click Button "Scan QR" and align the resident's QR pass in the camera viewport.<br/>
      7. Click Button "Verify &amp; Admit" on a search result.<br/>
      9. (Alternate – Walk-In Flow) Click header Button "On-Site Registration".<br/>
      11. Enter Household Name, optional Contact Number, and arriving family members (Name, Birth Date, Gender, Relationship).<br/>
      13. Select a Birth Date corresponding to age &lt; 18 or age &ge; 60.<br/>
      15. Select Gender "Male" for a family member.<br/>
      17. Click Button "Create &amp; Admit Household (N)".<br/>
      19. In <code>AdmissionModal</code>, confirm arriving members, select an active Accommodation Unit, and click "Confirm Admission".
    </td>
    <td>
      2. System displays the SafeTrack-integrated search bar, QR scan trigger, and header-aligned "On-Site Registration" button.<br/>
      4. System queries SafeTrack-synced <code>households</code> / <code>household_members</code> tables and displays matching families with active evacuation status badges.<br/>
      6. System opens <code>QrScannerModal</code>, decodes the QR payload, retrieves the household roster, and opens <code>AdmissionModal</code>.<br/>
      8. System opens <code>AdmissionModal</code> preloaded with the household's members and active center units.<br/>
      10. System opens the blurred <code>ManualEntry</code> On-Site Walk-In Registration form modal over the search workspace.<br/>
      12. System auto-counts arriving members and validates required fields inline inside the modal.<br/>
      14. System automatically computes age, checks and disables the <b>Child (Auto)</b> (&lt; 18) or <b>Senior (Auto)</b> (&ge; 60) checkbox, and displays the age badge.<br/>
      16. System automatically unchecks and disables the <b>Pregnant</b> checkbox ("Not applicable for Male").<br/>
      18. System validates all member entries, temporarily pauses the registration modal, and opens <code>AdmissionModal</code>.<br/>
      20. System verifies an active ongoing disaster event and active center, creates walk-in records if new, inserts into <code>evacuation_records</code> (Status: <code>Evacuated</code>), <code>evacuated_members</code>, and <code>unit_allocations</code>, updates occupancy, and opens the household detail view.
    </td>
  </tr>
</table>

---

### 4.7 Household Management & Evacuee Checkout

The Household Management module provides a searchable directory of currently evacuated households, member roster management (with the same automatic vulnerability rules), and partial or full departure checkout workflows that release unit space and update occupancy in real time.

*Table 7: Household Management & Evacuee Checkout Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Household Management &amp; Evacuee Checkout</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Monitors active evacuated families, manages individual member demographic profiles, and processes safe checkout upon return home.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases active evacuated households table, household profile &amp; member roster view, Add/Edit Member modal, and partial/full checkout processing.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated and navigated to <code>/households</code> or <code>/households/:id</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Member records are updated with accurate vulnerability flags, or departing households are marked <code>Returned</code> with <code>checkout_at</code> stamped and room capacity freed.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/households</code>.<br/>
      3. Search by Household Name, ID, or Contact Number, or filter by Evacuation Center.<br/>
      5. Click a household row to open <code>/households/:id</code>.<br/>
      7. Click Button "Add Member" (or "Edit" on an existing member), enter Name, Birth Date, Gender, Relationship, and Vulnerabilities, then click "Save".<br/>
      9. Click Button "Checkout Household" (full or partial member departure) and confirm.
    </td>
    <td>
      2. System loads households currently marked <code>Evacuated</code> under active ongoing disaster events (automatically clear when all events have ended).<br/>
      4. System filters the displayed households table.<br/>
      6. System renders the household's assigned shelter, allocated unit, arrival timestamp, and full member list with age and vulnerability badges.<br/>
      8. System automatically locks/syncs <b>Children</b> (&lt; 18) and <b>Elderly</b> (&ge; 60) from Birth Date, disables <b>Pregnant Women</b> if Gender is Male, persists the member, and refreshes the roster.<br/>
      10. System stamps <code>checkout_at</code>, updates <code>household_status_id</code> to <code>Returned</code> (ID: 6) when fully checked out, frees the allocated unit space, and decrements live center occupancy while preserving the historical log.
    </td>
  </tr>
</table>

---

### 4.8 Emergency Broadcast & Alert Management

The Emergency Broadcast and Alert Management module empowers Evacuation Admins to send instant, scheduled, or recurring disaster advisories via cellular SMS (TextBee) and smartphone push notifications (OneSignal / ResQperation) to targeted household groups, with full delivery log visibility.

*Table 8: Emergency Broadcast & Alert Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Emergency Broadcast &amp; Alert Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin (External: ResQperation Platform, Resident / Household)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Dispatches timely evacuation advisories, shelter updates, and safety reminders across SMS and mobile push channels to reach both online and offline residents.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases advisory composer modal, channel selection (SMS, Push, Both), audience targeting, scheduling/recurrence controls, delivery logs, and cancel/retry actions.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>evac_admin</code> and navigated to <code>/evacuation-alerts</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Advisory is saved in <code>notifications</code>, recipients are logged in <code>notification_recipients</code>, and gateway dispatch attempts are recorded in <code>notification_logs</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/evacuation-alerts</code>.<br/>
      3. Click Button "Create Broadcast / New Alert".<br/>
      5. Enter advisory message, choose Target Audience (All Households, Evacuated, Not Yet Evacuated, or Specific Center), and select Channel (SMS, Push, or Both).<br/>
      7. Choose Immediate dispatch, Scheduled timestamp, or Recurring interval (Hourly, Daily, Weekly, Custom), then click Button "Send / Schedule Alert".<br/>
      9. Click an advisory row to open <code>AlertDetailModal</code>.<br/>
      11. Click Button "Cancel Scheduled Alert" on a pending scheduled or recurring broadcast.
    </td>
    <td>
      2. System loads sent, scheduled, and recurring advisories with status badges and recipient counts.<br/>
      4. System opens <code>CreateAlertModal</code>.<br/>
      6. System resolves the target audience scope and links the active disaster event if present.<br/>
      8. System creates the <code>notifications</code> record, dispatches via TextBee SMS and/or OneSignal Push (or queues for schedule), and writes per-household statuses into <code>notification_logs</code>.<br/>
      10. System displays full message details, channel breakdown, and per-household delivery statuses (Sent / Failed / Pending).<br/>
      12. System marks the notification as <code>cancelled</code> and halts future recurring dispatches.
    </td>
  </tr>
</table>

---

### 4.9 Reports, Analytics & External Reporting API

The Reports and Analytics module transforms live evacuation, demographic, shelter utilization, logistics, incident, and broadcast logs into visual dashboards and official DROMIC/summary exports. Filters are driven by declared **Disaster Events**, **Evacuation Centers**, and **24 Hours / 3 Days / 7 Days / Full Duration** windows, while also serving SafeTrack via an API key–authenticated M2M reporting API supporting raw JSON and expiring signed PDF links.

*Table 9: Reports, Analytics & External Reporting API Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Reports, Analytics &amp; External Reporting API</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel (center-scoped), SafeTrack System (M2M API)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Organizes and visualizes real-time evacuation trends, demographics, shelter utilization, logistics, center issues, and broadcast delivery reliability, with structured JSON and official PDF reporting.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Disaster Event &amp; Center selectors, 24h / 3d / 7d / Full Duration time filters, 7 analytics panels (including Emergency Broadcasts), in-app JSON/PDF exports, and SafeTrack M2M reporting.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; User must be authenticated as <code>evac_admin</code> or <code>evac_personnel</code> and navigated to <code>/analytics</code> (or SafeTrack authenticates via <code>X-External-Api-Key</code> to <code>/api/v1/external/reports</code>).
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Filtered analytics metrics are rendered on screen, or structured JSON / official EvaTrack PDF reports are downloaded or delivered via expiring signed URLs.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/analytics</code>.<br/>
      3. Select a specific declared event (or "All Disaster Events") from the <b>Disaster Event</b> dropdown.<br/>
      5. (Admin) Select an <b>Evacuation Center</b> from the center dropdown.<br/>
      7. Click a <b>Time Window</b> button: "24 Hours", "3 Days", "7 Days", or "Full Duration".<br/>
      9. Review KPI cards, Evacuation Intake Trends, Demographics (Children, Youth, Adults, Seniors, PWD, Pregnant, Gender), Center Performance, Resource Requests, Center Issues, and <b>Emergency Broadcasts &amp; Alert Delivery</b>.<br/>
      11. Click Button "Export", pick a report (DROMIC, Demographics, Utilization, Vulnerable, Resources, Issues, Daily Intake), and choose <b>JSON</b> or <b>PDF</b>.<br/>
      13. (External – SafeTrack) Send authenticated request to <code>GET /api/v1/external/reports</code> with <code>format=json</code> or <code>format=pdf</code>, <code>event_id</code>, and <code>range</code>.
    </td>
    <td>
      2. System loads declared events via <code>GET /api/analytics/events-list</code>, defaults to the active event (or latest declared event in Full Duration), and fetches scoped analytics from <code>GET /api/analytics/dashboard</code>.<br/>
      4. System switches to "Full Duration" for the selected disaster event and reloads all 7 analytics panels scoped to that event.<br/>
      6. System scopes all metrics and charts to the chosen shelter (Personnel are automatically locked to their assigned center).<br/>
      8. System resolves the rolling window (anchored to <code>now()</code> for active events or <code>ended_at</code> for past ended events) and refreshes all charts and KPIs.<br/>
      10. System renders interactive charts, SMS vs. Push channel success bars, barangay SMS/Push reachability coverage percentages, and the top 5 recent advisories table.<br/>
      12. System invokes <code>/api/analytics/export/{type}</code> with active <code>event_id</code>, <code>center_id</code>, and <code>range</code>, downloading raw structured JSON or a DomPDF-rendered official EvaTrack PDF.<br/>
      14. System validates <code>X-External-Api-Key</code>, returning raw JSON directly (<code>format=json</code>) or persisting the official PDF and returning 30-minute expiring signed <code>download_url</code> and <code>attachment_url</code> links (<code>format=pdf</code>).
    </td>
  </tr>
</table>

---

### 4.10 Center Issue Reporting & Resolution Management

The Center Issue Reporting module allows station personnel and administrators to log facility, health, safety, and security incidents with multi-file photo/video evidence, track resolution across Kanban and List views, and prevent accidental reopening of resolved incidents through a caution confirmation prompt.

*Table 10: Center Issue Reporting & Resolution Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Center Issue Reporting &amp; Resolution Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Logs, categorizes, prioritizes, and tracks in-center facility, medical, and safety issues with photo/video evidence until resolution.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Kanban Board and List views, multi-media incident reporting modal, detail inspection drawer, and caution-guarded status transitions.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>evac_admin</code> or <code>evac_personnel</code> and navigated to <code>/center-issue-reports</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Incident reports and media attachments are saved in <code>center_issue_reports</code>, status transitions are audited, and staff notifications are dispatched.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/center-issue-reports</code>.<br/>
      3. Switch between Kanban Board and List View, or filter by Search, Status, Category, Severity, or Disaster Event.<br/>
      5. Click header Button "Report Issue", fill in Title, Category, Severity, Description, attach one or more photos/videos, and submit.<br/>
      7. Click an issue card or list row.<br/>
      9. (Admin) Drag an issue card across Kanban columns (<code>Open</code> &rarr; <code>In Progress</code> &rarr; <code>Resolved</code> &rarr; <code>Closed</code>) or change status in the drawer.<br/>
      11. (Admin) Drag a <code>Resolved</code> or <code>Closed</code> card backward to <code>Open</code> or <code>In Progress</code>.
    </td>
    <td>
      2. System loads issue reports with normalized <code>center_issue_categories</code>, <code>severity_levels</code>, and <code>center_issue_report_statuses</code>.<br/>
      4. System renders matching cards across status columns or clean list rows (without redundant inline action columns).<br/>
      6. System stores uploaded media files, saves JSON paths in <code>attachment_path</code>, creates a <code>CIR-YYYY-XXXXXX</code> record, and notifies administrators.<br/>
      8. System opens <code>ViewDetailsModal</code> displaying full description, evidence gallery/video preview, reporter info, and status controls (without a direct "Re-open" shortcut button).<br/>
      10. System updates <code>status_id</code> and <code>handled_by</code> via <code>PATCH /api/center-issue-reports/{id}/status</code> and refreshes counts.<br/>
      12. System displays a caution confirmation dialog warning that the issue is already resolved/closed and only proceeds if explicitly confirmed.
    </td>
  </tr>
</table>

---

### 4.11 Normalized Resource Request & Logistics Tracking

The Normalized Resource Request module allows evacuation centers to submit standardized supply and personnel requisitions backed by the normalized `resource_request_types` catalog (`type_key`, `type_label`, `category`, `resource_type`) and monitor fulfillment statuses synchronized from ResQperation.

*Table 11: Normalized Resource Request & Logistics Tracking Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Normalized Resource Request &amp; Logistics Tracking</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel (External: ResQperation Platform)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Standardizes supply and personnel requisitions from evacuation shelters and synchronizes approval and delivery statuses with ResQperation.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases Kanban Board and List views, Supplies/Personnel requisition modal backed by <code>resource_request_types</code>, external status tracking, and pending-only deletion.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; The user must be authenticated as <code>evac_admin</code> or <code>evac_personnel</code> and navigated to <code>/resource-requests</code>.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Normalized requisition is saved in <code>resource_requests</code> (linked via <code>resource_type_id</code> FK) for ResQperation validation and fulfillment tracking.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/resource-requests</code>.<br/>
      3. Switch between Board and List views, or filter by Search, Status, Category, or Disaster Event.<br/>
      5. Click header Button "New Request".<br/>
      7. Toggle "Supplies" or "Personnel", select a normalized type (or choose "Other" and type a custom specification), enter Quantity, select Center (Admin), add optional notes, and click "Submit Request".<br/>
      9. Click a request card or list row.<br/>
      11. Click "Delete" on a <code>Pending</code> request (or attempt to delete an Acknowledged/Approved/Delivered request).<br/>
      13. (External – ResQperation) Validate and update request status in the shared database.
    </td>
    <td>
      2. System fetches requisitions via <code>GET /api/resource-requests</code> and normalized EvaTrack catalog types (<code>type_id</code>, <code>type_key</code>, <code>type_label</code>, <code>category</code>, <code>resource_type</code>) via <code>GET /api/resource-request-types</code>.<br/>
      4. System filters requests across status columns (<code>Pending</code>, <code>Acknowledged</code>, <code>Approved</code>, <code>Rejected</code>, <code>Delivered</code>) or list rows.<br/>
      6. System opens <code>RequestModal</code> with blurred backdrop.<br/>
      8. System validates the payload via <code>StoreResourceRequest</code>, generates a <code>REQ-YYYY-XXXXXX</code> ID, saves <code>resource_type_id</code>, <code>category</code>, <code>resource_type</code>, and <code>quantity</code> with initial status <code>Pending</code>, and refreshes the board.<br/>
      10. System opens <code>ViewRequestDetailsModal</code> displaying requisition details and read-only status (status progression is governed externally by ResQperation).<br/>
      12. System deletes the record if status is <code>Pending</code> after confirmation, or blocks deletion with a warning if already acknowledged/processed.<br/>
      14. System reflects updated status badges (<code>Acknowledged</code>, <code>Approved</code>, <code>Delivered</code>, <code>Rejected</code>) on the next query refresh.
    </td>
  </tr>
</table>

---

### 4.12 Public Evacuation Portal & Resident Alert Reception

The Public Evacuation Portal provides unauthenticated community access to real-time shelter availability, locations, and active disaster advisories without exposing any private household demographic records, while residents receive emergency alerts via cellular SMS and mobile push notifications.

*Table 12: Public Evacuation Portal & Resident Alert Reception Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Public Evacuation Portal &amp; Resident Alert Reception</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Resident / Household (Public, Unauthenticated)</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9723; Gives residents open, real-time visibility into active evacuation shelter locations and available capacity while keeping sensitive household demographics strictly isolated.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9723; Showcases public landing page, interactive evacuation shelter map with live vacancy indicators, active disaster event banner, and SMS/Push emergency alert reception.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9723; Resident navigates to <code>/</code> or <code>/portal</code> (no login required), or has a registered mobile number / device token for SMS and Push advisories.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9723; Resident identifies the nearest available active evacuation center and receives timely barangay emergency advisories.
    </td>
  </tr>
  <tr>
    <td colspan="2"><b>Flow of Events</b></td>
  </tr>
  <tr>
    <th>Actor Actions</th>
    <th>System Response</th>
  </tr>
  <tr>
    <td>
      1. Navigate to <code>/</code> or <code>/portal</code>.<br/>
      3. Inspect the interactive public shelter map and click a shelter marker.<br/>
      5. Search or filter shelters on the public portal.<br/>
      7. Receive an emergency SMS or mobile Push notification dispatched by Evacuation Admin.
    </td>
    <td>
      2. System calls public read-only endpoints (<code>GET /api/public/evacuation-centers</code> and <code>GET /api/public/events/active</code>), exposing only aggregate occupancy counts and never exposing private household PII.<br/>
      4. System displays shelter name, address, available slots, occupancy status (Accepting, Near Capacity, Full, or Disabled), and active disaster event banner.<br/>
      6. System filters visible shelter cards and map pins.<br/>
      8. Resident's cellular phone or mobile app receives the evacuation directive delivered via TextBee SMS or OneSignal / ResQperation Push.
    </td>
  </tr>
</table>

---

## 5. Role-Based Use Case Traceability Matrix

| Use Case Module | Super Admin | Evacuation Admin | Evacuation Personnel | Resident / Household | SafeTrack System | ResQperation System |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Table 1: User Authentication & Profile** | ✓ | ✓ | ✓ | — | — | — |
| **Table 2: User Management (Active, Archive & Restore)** | **✓ (Full + Create)** | ✓ (Personnel Only) | — | — | — | — |
| **Table 3: Operational Dashboard & Event Monitoring** | ✓ | ✓ | ✓ (Assigned Center) | — | — | **Event Source** |
| **Table 4: Evacuation Center Management** | ✓ | ✓ | View Only | — | — | — |
| **Table 5: Accommodation Units & Allocations** | ✓ | ✓ | ✓ (Assigned Center) | Allocated | — | — |
| **Table 6: Household Verification, QR & Walk-In Modal** | — | — | ✓ | Verified / Admitted | **Demographics Source** | **Active Event Gate** |
| **Table 7: Household Management & Checkout** | ✓ | ✓ | ✓ (Assigned Center) | Checked Out | — | — |
| **Table 8: Emergency Broadcast & Alert Management** | ✓ | ✓ | — | **Receives** | — | **Push Gateway** |
| **Table 9: Reports, Analytics & External M2M API** | ✓ | ✓ (All Centers) | ✓ (Assigned Center) | — | **JSON / PDF Consumer** | — |
| **Table 10: Center Issue Reporting & Resolution** | ✓ | ✓ (Triage w/ Caution) | ✓ (Report & View) | — | — | — |
| **Table 11: Normalized Resource Requests & Tracking** | ✓ | ✓ (Submit & Track) | ✓ (Submit & Track) | — | — | **Status Authority** |
| **Table 12: Public Portal & Resident Alerts** | — | — | — | **✓ (Public)** | — | — |
