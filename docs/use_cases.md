# EvaTrack – System Overview, Use Case Diagram & Use Case Narratives

**Project Title:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Proponents:** Klint M. Ruales, Danica Gelbolingo, Anna Rhea Villadolid, Vhenz Cernal  
**Institution:** School of Computer Studies, University of San Jose-Recoletos (USJ-R)  
**Adviser:** Mr. Stefan A.D. Flores | **Project Coordinator:** Mr. Roderick A. Bandalan  
**Date:** December 2026 (Version 2.0 – Aligned with Final Thesis Diagram & Concise Narrative Format)

---

## 1. Application Overview & Architectural Diagram Description

### Application Overview

The proposed application, **EvaTrack**, is a web-based barangay evacuation management platform designed to streamline shelter operations, real-time occupancy tracking, evacuee verification, and emergency communications during disaster events. Authorized administrators and evacuation personnel use the React web frontend to manage centers and units, admit households via QR code, manual lookup, or walk-in registration, track resource requests and center issues, broadcast advisories, and generate analytical reports. Powered by a Laravel REST API backend, EvaTrack integrates with partner platforms **SafeTrack** and **ResQperation** through a shared MySQL database, Report APIs, and OneSignal and TextBee messaging gateways.

### Architectural Diagram Description

Figure 2 illustrates the multi-system architecture of EvaTrack alongside SafeTrack and ResQperation. At the client tier, the EvaTrack Web Frontend communicates with the **EvaTrack (Backend API)** over a REST API, where operations are handled by five core services: `EvacuationCenterService`, `EvacuationService`, `ResourceRequestService`, `NotificationService`, and `ReportService`.

At the integration and data tiers, all three platforms connect to a centralized **MySQL Data Layer** through domain-scoped access paths (Household, Evacuation, and Rescue Data Access) to keep demographics, disaster events, shelter occupancy, and resource requests synchronized in real time. Additionally, SafeTrack's `ExternalReportsService` communicates with EvaTrack's and ResQperation's `ReportService` via the Report API to retrieve JSON and signed PDF reports. For emergency alerts, EvaTrack's `NotificationService` and ResQperation's `BroadcastAlertService` dispatch notifications through **OneSignal** (push) and **TextBee** (SMS) to reach both online and offline residents.

---

## 2. System Actors

| Actor | Role Type | Description & System Scope |
| :--- | :--- | :--- |
| **Super Admin** | Primary Actor | Logs in to oversee system-level user management, create staff accounts, and archive or restore user accounts without hard deletion. |
| **Evacuation Admin** | Primary Actor | Logs in to access the dashboard, manage users and assign personnel to centers, manage evacuation centers and accommodation units/rooms, monitor resource requests and center issues, broadcast SMS and push alerts, and view or export reports and analytics. |
| **Evacuation Personnel** | Primary Actor | Logs in to access the dashboard, perform household admission (QR scanning, manual entry, unregistered walk-in admission, and unit/room assignment), create and view resource requests, and create, view, update, or delete center issue reports. |
| **Household / Resident** | Primary Actor | Displaced citizens and barangay residents without administrative login credentials who view open shelters via the Public Evacuation Center Portal and receive SMS and push emergency alerts. |
| **SafeTrack System** | External Integration | Supplies resident household demographics in the shared database for intake verification and consumes EvaTrack's Report API (structured JSON & signed PDF reports). |
| **ResQperation System** | External Integration | Manages disaster event lifecycles in the shared database, receives and updates status on EvaTrack resource requests, and complements emergency broadcast operations. |

---

## 3. Use Case Diagram

### Use Case Diagram Description

The diagram below illustrates the use case diagram of the **EvaTrack** system. The system has four main actors: the **Super Admin**, **Evacuation Admin**, **Evacuation Personnel**, and **Household / Resident**. The **Super Admin** logs in to oversee user management, including archiving and restoring user accounts. The **Evacuation Admin** logs in to access the dashboard, manage users and assign personnel, manage evacuation centers and accommodation units or rooms, monitor resource requests and center issues, broadcast emergency notifications via SMS and push alerts, and view reports and analytics. The **Evacuation Personnel** logs in to access the dashboard, perform household admission—through QR code scanning, manual entry, admitting unregistered walk-in households, and assigning households to units or rooms—create and view resource requests, and create, view, update, or delete center issue reports. Meanwhile, the **Household / Resident** can receive SMS and push emergency alerts and access the public evacuation center portal.

```mermaid
flowchart LR
    SA["🧍<br/><b>Super Admin</b>"]:::actorNode
    EP["🧍<br/><b>Evacuation Personnel</b>"]:::actorNode
    EA["🧍<br/><b>Evacuation Admin</b>"]:::actorNode
    HH["🧍<br/><b>Household / Resident</b>"]:::actorNode

    subgraph EVATRACK ["EvaTrack"]
        direction TB

        UC_LOGIN(["Login"]):::bwUC
        UC_ARCHIVE(["Archive & Restore User"]):::bwUC
        UC_ASSIGN_P(["Assign Personnel"]):::bwUC
        UC_DASH(["Dashboard"]):::bwUC
        UC_USERS(["User Management"]):::bwUC

        UC_ADMIT(["Household Admission"]):::bwUC
        UC_QR(["Scan QR"]):::bwUC
        UC_MANUAL(["Manual Entry"]):::bwUC
        UC_UNREG(["Admit unregistered households"]):::bwUC
        UC_ASSIGN_HH(["Assign household"]):::bwUC

        UC_CENTERS(["Evacuation Center Management"]):::bwUC
        UC_UNITS(["Unit / Room Management"]):::bwUC

        UC_REQ(["Resource Requests"]):::bwUC
        UC_VIEW_REQ(["View Resource Request"]):::bwUC
        UC_CREATE_REQ(["Create Resource Request"]):::bwUC

        UC_ISSUES(["Center Issues"]):::bwUC
        UC_VIEW_ISS(["View Center Issues"]):::bwUC
        UC_EDIT_ISS(["Create & Update Center Issues"]):::bwUC
        UC_DEL_ISS(["Delete Center Issue Status"]):::bwUC

        UC_ALERTS(["Sms & Push"]):::bwUC
        UC_SMS(["Send SMS Alerts"]):::bwUC
        UC_PUSH(["Send Push Alert"]):::bwUC

        UC_REPORTS(["Reports & Analytics"]):::bwUC

        UC_RCV(["Receive SMS & Push Alerts"]):::bwUC
        UC_PORTAL(["Public Evacuation Center Portal"]):::bwUC
    end

    %% Super Admin
    SA --> UC_LOGIN
    SA --> UC_ARCHIVE
    SA --> UC_USERS

    %% Evacuation Personnel
    EP --> UC_LOGIN
    EP --> UC_DASH
    EP --> UC_ADMIT
    EP --> UC_REQ
    EP --> UC_VIEW_REQ
    EP --> UC_ISSUES

    %% Evacuation Admin
    EA --> UC_LOGIN
    EA --> UC_ASSIGN_P
    EA --> UC_DASH
    EA --> UC_USERS
    EA --> UC_CENTERS
    EA --> UC_UNITS
    EA --> UC_ALERTS
    EA --> UC_SMS
    EA --> UC_PUSH
    EA --> UC_VIEW_REQ
    EA --> UC_VIEW_ISS
    EA --> UC_REPORTS

    %% Household / Resident
    HH --> UC_RCV
    HH --> UC_PORTAL

    %% Sub-use-case Flows
    UC_USERS --> UC_ARCHIVE
    UC_USERS --> UC_ASSIGN_P
    UC_CENTERS --> UC_UNITS
    UC_ADMIT --> UC_QR
    UC_ADMIT --> UC_MANUAL
    UC_ADMIT --> UC_UNREG
    UC_ADMIT --> UC_ASSIGN_HH
    UC_ASSIGN_HH --> UC_UNITS
    UC_REQ --> UC_VIEW_REQ
    UC_REQ --> UC_CREATE_REQ
    UC_ISSUES --> UC_VIEW_ISS
    UC_ISSUES --> UC_EDIT_ISS
    UC_ISSUES --> UC_DEL_ISS
    UC_ALERTS --> UC_SMS
    UC_ALERTS --> UC_PUSH
    UC_CREATE_REQ --> UC_REPORTS
    UC_ALERTS --> UC_REPORTS

    classDef actorNode fill:transparent,stroke:none,color:#0f172a,font-size:12px;
    classDef bwUC fill:#ffffff,stroke:#334155,stroke-width:1.6px,color:#0f172a,font-weight:600;
    style EVATRACK fill:#ffffff,stroke:#0f172a,stroke-width:2px;
```

---

## 4. Use Case Narratives

The use case narratives below detail the step-by-step interactions between the **EvaTrack** system and its actors—**Super Admin**, **Evacuation Admin**, **Evacuation Personnel**, and **Household / Resident**—along with its integrations with **SafeTrack** and **ResQperation**. Each narrative follows the standardized single-table format with paired odd-numbered **Actor Actions** (`1, 3, 5, ...`) and even-numbered **System Responses** (`2, 4, 6, ...`), starting from **Login**.

---

### Use Case Narrative 01: Login

The purpose of this use case is to allow authorized barangay staff to securely log in to the EvaTrack system using their official credentials. Doing this grants each actor access to their designated role-based workspace and provides OTP-based password recovery when needed.

*Table 1: Login Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Login</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Super Admin, Evacuation Admin, Evacuation Personnel.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Authenticates authorized personnel into their role-based EvaTrack workspace and supports OTP password recovery.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; The user signs in using their User ID and Password or resets a forgotten password via SMS or Email OTP.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must have an active, non-archived account in EvaTrack and be on the Login page.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; The user is authenticated and redirected to their designated workspace.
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
      1. Enter User ID and Password.<br/>
      3. Click the "Sign In" button.<br/>
      5. Enter invalid or archived account credentials.<br/>
      7. Click "Forgot Password", choose SMS or Email OTP, and enter the 6-digit code.<br/>
      9. Enter and confirm a new password.
    </td>
    <td>
      2. The system will accept the credentials in the login form.<br/>
      4. The system will verify credentials, issue a secure session cookie, and redirect to the role workspace.<br/>
      6. The system will deny login and display an invalid or archived account error message.<br/>
      8. The system will send the 6-digit OTP via SMS or Email and verify the submitted code.<br/>
      10. The system will update the password, revoke old tokens, and redirect to the Login page.
    </td>
  </tr>
</table>

---

### Use Case Narrative 02: User Management

The purpose of this use case is to allow Super Admins and Evacuation Admins to oversee staff accounts, assign personnel to evacuation centers, and archive or restore user accounts without deleting records. Doing this ensures proper access control, clear center stationing, and preserved audit trails across disaster operations.

*Table 2: User Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> User Management (Archive &amp; Restore User, Assign Personnel)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Super Admin, Evacuation Admin.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Enables administrators to create accounts, assign personnel to centers, and archive or restore user accounts non-destructively.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Administrators manage active and archived staff accounts and station personnel at active evacuation centers.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as a Super Admin or Evacuation Admin.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Staff accounts, center assignments, or archive/restore statuses are saved in the database.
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
      1. Open User Management and select the "Active Personnel" or "Archived" tab.<br/>
      3. Click "Create User" (Super Admin), fill in account details, and submit.<br/>
      5. Select a personnel account and assign an evacuation center.<br/>
      7. Click "Archive" on an active user.<br/>
      9. Click "Restore" on an archived user.
    </td>
    <td>
      2. The system will display the list of active or archived staff accounts.<br/>
      4. The system will validate the inputs, create the account, and update the personnel list.<br/>
      6. The system will update the personnel's assigned center and log the assignment.<br/>
      8. The system will soft-delete the account, relieve active center assignment, and revoke access tokens.<br/>
      10. The system will reactivate the account and move it back to Active Personnel.
    </td>
  </tr>
</table>

---

### Use Case Narrative 03: Dashboard

The purpose of this use case is to provide Evacuation Admins and Evacuation Personnel with a real-time operational overview of active disaster events, shelter occupancy, and ongoing center activities. Doing this helps barangay staff monitor shelter capacity and respond promptly to urgent evacuation needs.

*Table 3: Dashboard Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Dashboard</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Displays real-time evacuation KPIs, shelter occupancy, active disaster events, and operational alerts.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; The user monitors live shelter capacity, evacuated counts, and pending operational items.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as an Evacuation Admin or Evacuation Personnel.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Live role-scoped dashboard metrics are displayed to the user.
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
      1. Navigate to the Dashboard.<br/>
      3. Select a center card or filter option.<br/>
      5. Click a quick-action or operational summary link.
    </td>
    <td>
      2. The system will fetch and render live KPIs, active event status, and center occupancy.<br/>
      4. The system will update the displayed metrics for the selected scope.<br/>
      6. The system will navigate to the corresponding management module.
    </td>
  </tr>
</table>

---

### Use Case Narrative 04: Evacuation Center & Unit / Room Management

The purpose of this use case is to allow authorized staff to register, update, and enable or disable evacuation centers as well as configure accommodation units and rooms. Doing this keeps shelter capacity records accurate and ensures disabled centers cannot be accidentally accessed or allocated.

*Table 4: Evacuation Center &amp; Unit / Room Management Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Evacuation Center Management &amp; Unit / Room Management</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin, Evacuation Personnel.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Manages evacuation center profiles, operational statuses, and accommodation unit/room capacities.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Administrators manage evacuation centers while staff configure rooms/units and toggle active or disabled status.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as an Evacuation Admin or assigned Evacuation Personnel.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Evacuation center details, operational statuses, and unit capacities are persisted.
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
      1. Open Evacuation Centers and click "Add Center" or "Edit".<br/>
      3. Toggle a center's status between Active and Disabled.<br/>
      5. Open Unit / Room Management inside an active center.<br/>
      7. Add, edit, or toggle an accommodation unit/room and click "Save".
    </td>
    <td>
      2. The system will validate center details (name, location, capacity) and save the record.<br/>
      4. The system will update the center status and lock detail access while disabled.<br/>
      6. The system will display all units/rooms along with current occupancy and available slots.<br/>
      8. The system will save the unit configuration and refresh available shelter capacity.
    </td>
  </tr>
</table>

---

### Use Case Narrative 05: Household Admission

The purpose of this use case is to allow Evacuation Personnel to verify arriving households via QR code or manual lookup, register unregistered walk-in families, admit evacuees, and assign them to rooms or units. Doing this ensures accurate headcounts, automatic vulnerable-group tracking, and real-time occupancy updates during evacuation and checkout.

*Table 5: Household Admission Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Household Admission (Scan QR, Manual Entry, Admit Unregistered Households, Assign Household)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Personnel.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Verifies arriving households, registers walk-in families, admits evacuees, and allocates them to rooms/units.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Personnel admit registered or unregistered households during an active disaster event and assign living spaces.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as Evacuation Personnel assigned to an active center with an ongoing disaster event.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; The household is marked as Evacuated, occupancy updates automatically, and unit assignment is recorded.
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
      1. Select "Scan QR" or "Manual Entry" and search for a household.<br/>
      3. *(Alternate)* Click "Admit Unregistered Household" and enter family member details.<br/>
      5. Select arriving family members and click "Admit Household".<br/>
      7. Select an available unit/room and click "Assign Household".<br/>
      9. Click "Checkout" when a household departs the center.
    </td>
    <td>
      2. The system will retrieve and display the matching SafeTrack household roster.<br/>
      4. The system will auto-tag Child (&lt;18) and Senior (60+) vulnerabilities, register the walk-in household, and prepare intake.<br/>
      6. The system will create the evacuation record, mark members as Evacuated, and increment center occupancy.<br/>
      8. The system will allocate the household to the selected unit and update remaining room slots.<br/>
      10. The system will mark the household as Returned, release the unit allocation, and decrement occupancy.
    </td>
  </tr>
</table>

---

### Use Case Narrative 06: Resource Requests

The purpose of this use case is to allow Evacuation Personnel to submit standardized supply and personnel requests and enable staff and administrators to monitor fulfillment statuses. Doing this coordinates relief logistics smoothly with the ResQperation platform to address shortages at evacuation centers.

*Table 6: Resource Requests Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Resource Requests (View &amp; Create Resource Request)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Personnel, Evacuation Admin.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Submits standardized supply and personnel requests and tracks fulfillment statuses synced with ResQperation.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Personnel create normalized resource requests while both personnel and admins monitor request status updates.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as Evacuation Personnel or Evacuation Admin.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; The resource request is saved in the shared database for tracking and ResQperation fulfillment.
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
      1. Navigate to Resource Requests.<br/>
      3. Click "Create Resource Request" (Personnel), select a resource type, enter quantity and notes, and submit.<br/>
      5. Click a request item to view details.
    </td>
    <td>
      2. The system will display all resource requests with center, type, quantity, and current status.<br/>
      4. The system will validate the request, save it with Pending status, and expose it to admins and ResQperation.<br/>
      6. The system will display full requisition details and latest fulfillment status.
    </td>
  </tr>
</table>

---

### Use Case Narrative 07: Center Issues

The purpose of this use case is to allow Evacuation Personnel and Evacuation Admins to log, track, update, and manage facility, health, or safety incidents occurring inside evacuation centers. Doing this ensures timely intervention, accountability, and safe shelter conditions for displaced families.

*Table 7: Center Issues Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Center Issues (View, Create &amp; Update, Delete Center Issue Status)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Personnel, Evacuation Admin.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Logs, tracks, and resolves facility, health, or safety incidents reported inside evacuation centers.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Staff create issue reports with optional attachments, monitor status progress, and update or remove issue records.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as Evacuation Personnel or Evacuation Admin.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Center issue records and their resolution statuses are saved or removed in the database.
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
      1. Open Center Issues.<br/>
      3. Click "Create Issue", enter category, title, description, severity, and optional media, then submit.<br/>
      5. Update an issue's status (Open, In Progress, Resolved, Closed).<br/>
      7. Click "Delete" on an issue report and confirm.
    </td>
    <td>
      2. The system will display reported issues organized by status, category, and severity.<br/>
      4. The system will store the issue report and attachments and notify relevant staff.<br/>
      6. The system will update the issue status and refresh the board/list view.<br/>
      8. The system will remove the issue report and update the displayed list.
    </td>
  </tr>
</table>

---

### Use Case Narrative 08: SMS & Push Alerts

The purpose of this use case is to allow Evacuation Admins to compose and broadcast immediate, scheduled, or recurring emergency advisories through cellular SMS and mobile push notifications. Doing this enables barangay officials to reach both online and offline residents quickly during emergencies.

*Table 8: SMS &amp; Push Alerts Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> SMS &amp; Push Alerts (Send SMS Alerts, Send Push Alert)</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Broadcasts immediate, scheduled, or recurring emergency advisories via SMS (TextBee) and Push (OneSignal).
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; The Evacuation Admin composes targeted alerts and dispatches them across cellular SMS and mobile push channels.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as an Evacuation Admin.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Emergency alerts are dispatched or scheduled and delivery logs are persisted.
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
      1. Open Alerts / Broadcasts and click "Create Alert".<br/>
      3. Enter the alert message and choose the target audience (All, Non-Evacuated, or specific centers).<br/>
      5. Select SMS and/or Push channels and configure immediate or scheduled delivery.<br/>
      7. Click "Confirm &amp; Broadcast".
    </td>
    <td>
      2. The system will display the alert composer modal with live mobile preview.<br/>
      4. The system will update the target recipient scope and preview details.<br/>
      6. The system will validate the selected channels and schedule configuration.<br/>
      8. The system will dispatch alerts through TextBee (SMS) and OneSignal (Push) and record delivery logs.
    </td>
  </tr>
</table>

---

### Use Case Narrative 09: Reports & Analytics

The purpose of this use case is to allow Evacuation Admins to filter live evacuation analytics by disaster event, center, and timeframe, and export official JSON and PDF reports. Doing this supports data-driven decision-making and provides standardized evacuation reports for barangay reporting and SafeTrack integration.

*Table 9: Reports &amp; Analytics Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Reports &amp; Analytics</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Evacuation Admin.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Generates event-scoped evacuation analytics and exports official JSON and PDF reports (including SafeTrack API requests).
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; The Evacuation Admin filters live operational analytics and exports DROMIC, demographic, utilization, resource, and issue reports.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The user must be authenticated as an Evacuation Admin (or SafeTrack authenticates via External API key).
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; Filtered analytics are displayed or downloaded as official PDF/JSON reports.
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
      1. Navigate to Reports &amp; Analytics.<br/>
      3. Select Disaster Event, Evacuation Center, and Time Range filters.<br/>
      5. Click "Export PDF" on a chosen report category.
    </td>
    <td>
      2. The system will load live KPIs, demographics, center utilization, resource requests, center issues, and broadcast metrics.<br/>
      4. The system will recompute and refresh all charts and summary tables for the selected filters.<br/>
      6. The system will generate and download the formatted official PDF report.
    </td>
  </tr>
</table>

---

### Use Case Narrative 10: Public Evacuation Center Portal & Receive Alerts

The purpose of this use case is to allow households and residents to view open evacuation centers and real-time vacancies without logging in, and receive emergency SMS and push alerts on their devices. Doing this helps community members locate safe, available shelters quickly during disaster events.

*Table 10: Public Evacuation Center Portal &amp; Receive Alerts Use Case Narrative*

<table>
  <tr>
    <td colspan="2"><b>Use Case Name:</b> Public Evacuation Center Portal &amp; Receive SMS &amp; Push Alerts</td>
  </tr>
  <tr>
    <td colspan="2"><b>Actor(s):</b> Household / Resident.</td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Purpose</b><br/>
      &#9744; Allows residents to view open shelters and real-time vacancies without logging in and receive emergency alerts.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Overview</b><br/>
      &#9744; Residents check evacuation center availability on the public map portal and receive SMS and push advisories.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Pre-condition</b><br/>
      &#9744; The resident accesses the public portal URL or has a registered contact number / push-enabled device.
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <b>Post-condition</b><br/>
      &#9744; The resident views live shelter availability and receives timely disaster notifications.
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
      1. Open the Public Evacuation Center Portal.<br/>
      3. Select an active evacuation center marker or card.<br/>
      5. Receive an emergency advisory on their mobile device.
    </td>
    <td>
      2. The system will display the interactive map and list of evacuation centers with live occupancy status.<br/>
      4. The system will show the center's location, capacity, available slots, and operational status.<br/>
      6. The system will deliver the alert via SMS (TextBee) and/or Push Notification (OneSignal) with center details and portal links.
    </td>
  </tr>
</table>

---

## 5. Role-Based Use Case Traceability Matrix

| # | Use Case | Super Admin | Evacuation Admin | Evacuation Personnel | Household / Resident |
| :-: | :--- | :-: | :-: | :-: | :-: |
| 1 | **Login** | ✅ | ✅ | ✅ | — |
| 2 | **User Management (Archive, Restore & Assign Personnel)** | ✅ | ✅ | — | — |
| 3 | **Dashboard** | — | ✅ | ✅ | — |
| 4 | **Evacuation Center & Unit / Room Management** | — | ✅ | ✅ *(Units)* | — |
| 5 | **Household Admission** | — | — | ✅ | — |
| 6 | **Resource Requests** | — | ✅ *(View)* | ✅ *(Create & View)* | — |
| 7 | **Center Issues** | — | ✅ *(View & Manage)* | ✅ *(Create, Update, Delete)* | — |
| 8 | **SMS & Push Alerts** | — | ✅ | — | — |
| 9 | **Reports & Analytics** | — | ✅ | — | — |
| 10 | **Public Evacuation Center Portal & Receive Alerts** | — | — | — | ✅ |
