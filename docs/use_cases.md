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

The use case narratives below detail the step-by-step interactions between the **EvaTrack** system and its actors—**Super Admin**, **Evacuation Admin**, **Evacuation Personnel**, and **Household / Resident**—along with its integrations with **SafeTrack** and **ResQperation**. Each narrative specifies the participating actors, description, preconditions, postconditions, and paired **Actor Actions** and **System Responses** starting from **Login**.

---

### Table 1: Login

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Login |
| **Actor(s)** | Super Admin, Evacuation Admin, Evacuation Personnel |
| **Description** | Allows authorized staff to authenticate into their role-based EvaTrack workspace or recover a forgotten password via OTP. |
| **Pre-condition** | The user has an active, non-archived account in EvaTrack and is on the Login page. |
| **Post-condition** | The user is authenticated and redirected to their designated workspace. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Navigate to the Login page and enter User ID and Password, then click **Sign In**. | 2. System validates credentials, checks that the account is active (not archived), issues a secure `HttpOnly` session cookie, and redirects the user to their role workspace (`/user-management` or `/dashboard`). |
| 3. *(Alternate)* Enter invalid credentials or an archived account's credentials. | 4. System denies access and displays an appropriate error message. |
| 5. *(Alternate)* Click **Forgot Password**, choose SMS or Email OTP, verify the 6-digit code, and set a new password. | 6. System sends and verifies the OTP, updates the password, revokes prior tokens, and redirects the user back to Sign In. |

---

### Table 2: User Management (Archive, Restore & Assign Personnel)

| Field | Details |
| :--- | :--- |
| **Use Case Name** | User Management (Archive & Restore User, Assign Personnel) |
| **Actor(s)** | Super Admin, Evacuation Admin |
| **Description** | Enables administrators to create accounts (Super Admin), assign personnel to evacuation centers, and archive or restore staff accounts without hard deletion. |
| **Pre-condition** | The actor is logged in as a Super Admin or Evacuation Admin. |
| **Post-condition** | Staff account details, center assignments, or archived/restored statuses are updated in the database. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open **User Management** and view the **Active Personnel** or **Archived** tab. | 2. System displays the corresponding list of staff accounts, roles, and assigned evacuation centers. |
| 3. *(Super Admin)* Click **Create User**, enter user details and role, and submit. | 4. System validates the inputs, creates the account, and adds it to Active Personnel. |
| 5. Select a personnel account and assign them to an active evacuation center. | 6. System updates the personnel's center assignment and records the stationing history. |
| 7. Click **Archive** on an active user or **Restore** on an archived user. | 8. System soft-deletes, relieves active center assignment, and revokes access for archived users, or reactivates restored users. |

---

### Table 3: Dashboard

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Dashboard |
| **Actor(s)** | Evacuation Admin, Evacuation Personnel |
| **Description** | Provides real-time visibility of active disaster events, shelter occupancy, evacuee totals, pending requests, and recent center issues. |
| **Pre-condition** | The user is logged in as an Evacuation Admin or Evacuation Personnel. |
| **Post-condition** | Live operational metrics are displayed according to the user's role scope. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Navigate to **Dashboard**. | 2. System loads live KPIs, evacuation center occupancy summaries, active disaster event status, and recent operational activity. |
| 3. Filter or select an evacuation center or metric card. | 4. System updates the view or navigates to the corresponding management module. |

---

### Table 4: Evacuation Center & Unit / Room Management

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Evacuation Center Management & Unit / Room Management |
| **Actor(s)** | Evacuation Admin, Evacuation Personnel |
| **Description** | Allows admins to create, update, and enable/disable evacuation centers, and allows staff to manage accommodation units/rooms and capacities. |
| **Pre-condition** | The actor is logged in with admin or assigned personnel privileges. |
| **Post-condition** | Evacuation center profiles, statuses, and room/unit capacities are saved. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open **Evacuation Centers** and click **Add Center** or select an existing center to edit. | 2. System validates center details (name, location, capacity) and saves the record. |
| 3. Toggle a center's status between **Active** and **Disabled**. | 4. System updates the center status and locks detail access while disabled. |
| 5. Open **Unit / Room Management** inside an active center to add, edit, or toggle rooms/tents. | 6. System saves unit capacity and updates available room slots in real time. |

---

### Table 5: Household Admission

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Household Admission (Scan QR, Manual Entry, Admit Unregistered Households, Assign Household) |
| **Actor(s)** | Evacuation Personnel |
| **Description** | Enables personnel to verify arriving households via QR code or manual lookup, register walk-in unregistered households, admit members, and assign them to units/rooms. |
| **Pre-condition** | Evacuation Personnel is logged in, assigned to an active center, and a disaster event is active. |
| **Post-condition** | The household is recorded as **Evacuated**, center/unit occupancy increments automatically, and room allocation is saved. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open **Household Admission** and choose **Scan QR**, **Manual Entry**, or **Admit Unregistered Household**. | 2. System retrieves the matching SafeTrack household roster (or displays the walk-in registration modal with automatic Child `< 18` / Senior `60+` vulnerability tagging and Male → Pregnant validation). |
| 3. Confirm arriving family members and click **Admit Household**. | 4. System creates the evacuation record, marks members as **Evacuated**, and updates center occupancy. |
| 5. Assign the admitted household to an available unit/room (or process **Checkout** upon departure). | 6. System links the household to the selected unit (or marks them **Returned** and frees capacity). |

---

### Table 6: Resource Requests

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Resource Requests (View & Create Resource Request) |
| **Actor(s)** | Evacuation Personnel, Evacuation Admin |
| **Description** | Allows personnel to submit normalized supply/personnel requests and enables personnel and admins to monitor request statuses synced with ResQperation. |
| **Pre-condition** | The user is logged in as Evacuation Personnel or Evacuation Admin. |
| **Post-condition** | The resource request is persisted and visible for monitoring and ResQperation fulfillment. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Navigate to **Resource Requests** to view existing requests. | 2. System displays requests with normalized resource type, quantity, evacuation center, and current status. |
| 3. *(Personnel)* Click **Create Resource Request**, select resource type, enter quantity and notes, and submit. | 4. System validates and saves the request with **Pending** status and makes it visible to admins and ResQperation. |

---

### Table 7: Center Issues

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Center Issues (View, Create & Update, Delete Center Issue Status) |
| **Actor(s)** | Evacuation Personnel, Evacuation Admin |
| **Description** | Enables staff to report facility, health, or safety incidents inside centers, track resolution progress, and manage issue records. |
| **Pre-condition** | The user is logged in as Evacuation Personnel or Evacuation Admin. |
| **Post-condition** | Center issue reports and statuses are created, updated, or removed in the database. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Navigate to **Center Issues** to view reported incidents. | 2. System displays issues grouped by status, category, and severity. |
| 3. Click **Create Issue**, fill in category, title, description, severity, and optional attachments, then submit. | 4. System saves the issue report and notifies relevant staff. |
| 5. Update an issue's status (Open, In Progress, Resolved, Closed) or delete a report. | 6. System updates or removes the issue record and refreshes the view. |

---

### Table 8: SMS & Push Alerts

| Field | Details |
| :--- | :--- |
| **Use Case Name** | SMS & Push Alerts (Send SMS Alerts, Send Push Alert) |
| **Actor(s)** | Evacuation Admin |
| **Description** | Allows admins to compose and broadcast immediate, scheduled, or recurring emergency alerts via SMS (TextBee) and Push Notifications (OneSignal). |
| **Pre-condition** | The actor is logged in as an Evacuation Admin. |
| **Post-condition** | Alerts are dispatched to target households and delivery logs are recorded. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open **Alerts / Broadcasts** and click **Create Alert**. | 2. System displays the alert composer with target audience, channel toggles (SMS / Push), and scheduling options. |
| 3. Enter the message, choose target audience and channels, configure immediate or scheduled delivery, and click **Confirm & Broadcast**. | 4. System resolves target recipients, dispatches alerts via TextBee (SMS) and OneSignal (Push), and logs delivery statuses. |

---

### Table 9: Reports & Analytics

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Reports & Analytics |
| **Actor(s)** | Evacuation Admin |
| **Description** | Generates event- and center-scoped evacuation analytics, demographics, resource/issue summaries, broadcast performance, and exportable JSON/PDF reports (including SafeTrack's External Report API). |
| **Pre-condition** | The actor is logged in as an Evacuation Admin (or SafeTrack authenticates with a valid external API key). |
| **Post-condition** | Filtered analytics are displayed on screen or exported as official PDF/JSON reports. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open **Reports & Analytics** and select Disaster Event, Evacuation Center, and Time Range filters. | 2. System computes and displays live KPIs, demographics, center utilization, resource requests, center issues, and broadcast delivery metrics. |
| 3. Click **Export PDF** on any report (DROMIC Master List, Demographics, Utilization, Vulnerable Groups, Resources, or Issues). | 4. System compiles the filtered dataset and downloads the formatted official PDF report. |

---

### Table 10: Public Evacuation Center Portal & Receive Alerts

| Field | Details |
| :--- | :--- |
| **Use Case Name** | Public Evacuation Center Portal & Receive SMS & Push Alerts |
| **Actor(s)** | Household / Resident |
| **Description** | Allows residents to check open evacuation centers and real-time vacancies without logging in, and receive emergency SMS and push notifications. |
| **Pre-condition** | The resident accesses the public portal URL or has a registered mobile number / push-enabled device. |
| **Post-condition** | The resident views live shelter locations/availability and receives timely disaster advisories. |

| Actor Actions | System Response |
| :--- | :--- |
| 1. Open the **Public Evacuation Center Portal**. | 2. System displays an interactive map and list of active evacuation centers with real-time occupancy and vacancy indicators. |
| 3. Receive an emergency advisory on their mobile device. | 4. System delivers the official alert via SMS (TextBee) and/or mobile push notification (OneSignal) containing center details and portal links. |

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
