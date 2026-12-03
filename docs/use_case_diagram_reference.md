# EvaTrack – Use Case Diagram Reference (Thesis Style)

Use this document as your direct reference when drawing **EvaTrack's Use Case Diagram** manually in draw.io, StarUML, Lucidchart, or Visual Paradigm to match the two-sided thesis diagram layout.

---

## Manuscript Text (Ready for Copy-Paste)

**Use Case Diagram**

The diagram below illustrates the use case diagram of the EvaTrack platform. The system has four primary human actors: the **Super Admin**, **Evacuation Admin**, **Evacuation Personnel**, and **Resident / Household**, alongside external integrations with **SafeTrack** and **ResQperation**. The **Super Admin** exclusively creates staff accounts and oversees user archiving, restoration, and role governance. The **Evacuation Admin** monitors disaster events on the operational dashboard, manages evacuation centers (including enabling/disabling facilities and assigning personnel), dispatches SMS and push emergency broadcasts, triages center issues, tracks resource requests, archives/restores personnel accounts, and exports analytics reports. The **Evacuation Personnel** verifies arriving evacuees via QR code or SafeTrack search, registers on-site walk-in families, configures accommodation units and room allocations, processes household checkouts, submits center issues and normalized resource requests, and views center-scoped analytics. The **Resident / Household** accesses the unauthenticated public evacuation map to check live shelter availability and receives SMS and push emergency advisories.

---

## Mermaid Reference Diagram (Two-Sided Left/Right Actor Layout)

> **Layout Tip for Manual Drawing:** Place **Evacuation Personnel** and **Resident / Household** stick figures on the **left** outside the `EvaTrack System` rectangle, place **Super Admin** and **Evacuation Admin** stick figures on the **right** outside the rectangle, center **Login** at the top of the box, and branch sub-use cases inward toward the center.

```mermaid
flowchart LR
    %% ==========================================
    %% LEFT ACTORS (Field & Public Users)
    %% ==========================================
    EP["Evacuation Personnel"]
    RES["Resident / Household"]

    %% ==========================================
    %% SYSTEM BOUNDARY: EvaTrack System
    %% ==========================================
    subgraph EVATRACK ["EvaTrack System"]
        direction TB

        %% Shared Top Use Case
        UC_LOGIN(["Login"])

        %% --- Left Column: Personnel & Public Primary Use Cases ---
        UC_VERIFY(["Household Verification"])
        UC_VERIFY_QR(["Scan QR Pass"])
        UC_VERIFY_SEARCH(["SafeTrack Search"])
        UC_VERIFY_WALKIN(["On-Site Walk-In Registration"])
        UC_VERIFY_ADMIT(["Admit and Assign Unit"])

        UC_HH(["Household Management"])
        UC_HH_MEMBERS(["Manage Family Members"])
        UC_HH_CHECKOUT(["Process Evacuee Checkout"])

        UC_UNITS(["Accommodation Units"])
        UC_UNITS_CFG(["Add, Edit, Enable/Disable Units"])
        UC_UNITS_ALLOC(["Allocate and Transfer Families"])

        UC_PORTAL(["Public Evacuation Portal"])
        UC_PORTAL_MAP(["View Live Shelter Map"])
        UC_RCV_ALERTS(["Receive SMS and Push Alerts"])

        %% --- Center Shared Collaborative Use Cases ---
        UC_ISSUES(["Center Issue Reports"])
        UC_ISSUES_MEDIA(["Upload Photo/Video Evidence"])
        UC_ISSUES_TRIAGE(["Triage Status with Reopen Caution"])

        UC_RES(["Resource Requests"])
        UC_RES_TYPES(["Select Normalized Request Type"])
        UC_RES_SYNC(["Track ResQperation Status"])

        UC_PROFILE(["Profile and Security"])

        %% --- Right Column: Admin & Super Admin Primary Use Cases ---
        UC_DASH(["Operational Dashboard"])
        UC_DASH_EVT(["Monitor Shared-DB Disaster Events"])
        UC_DASH_NOTIF(["View Staff Notifications"])

        UC_CENTERS(["Evacuation Center Management"])
        UC_CENTERS_CRUD(["Register and Edit Center"])
        UC_CENTERS_TOGGLE(["Enable / Disable Center"])
        UC_CENTERS_ASSIGN(["Assign Personnel"])

        UC_ALERTS(["Emergency Broadcasts"])
        UC_ALERTS_SEND(["Send SMS and Push Advisories"])
        UC_ALERTS_SCHED(["Schedule and Recurring Alerts"])

        UC_ANALYTICS(["Reports and Analytics"])
        UC_ANA_FILTER(["Event and 24h / 3d / 7d / Full Filters"])
        UC_ANA_BCAST(["Broadcast Delivery Analytics"])
        UC_ANA_EXPORT(["Export JSON and Official PDF"])
        UC_ANA_API(["SafeTrack M2M Reports API"])

        UC_USERS(["User Management"])
        UC_USERS_CREATE(["Register Staff Account"])
        UC_USERS_ARCHIVE(["Archive and Restore Account"])

        %% --- Sub-Use Case Branches (Inward Arrows) ---
        UC_VERIFY -. "include" .-> UC_VERIFY_QR
        UC_VERIFY -. "include" .-> UC_VERIFY_SEARCH
        UC_VERIFY -. "extend" .-> UC_VERIFY_WALKIN
        UC_VERIFY -. "include" .-> UC_VERIFY_ADMIT

        UC_HH -. "include" .-> UC_HH_MEMBERS
        UC_HH -. "include" .-> UC_HH_CHECKOUT

        UC_UNITS -. "include" .-> UC_UNITS_CFG
        UC_UNITS -. "include" .-> UC_UNITS_ALLOC

        UC_PORTAL -. "include" .-> UC_PORTAL_MAP

        UC_ISSUES -. "extend" .-> UC_ISSUES_MEDIA
        UC_ISSUES -. "include" .-> UC_ISSUES_TRIAGE

        UC_RES -. "include" .-> UC_RES_TYPES
        UC_RES -. "include" .-> UC_RES_SYNC

        UC_DASH -. "include" .-> UC_DASH_EVT
        UC_DASH -. "include" .-> UC_DASH_NOTIF

        UC_CENTERS -. "include" .-> UC_CENTERS_CRUD
        UC_CENTERS -. "include" .-> UC_CENTERS_TOGGLE
        UC_CENTERS -. "include" .-> UC_CENTERS_ASSIGN

        UC_ALERTS -. "include" .-> UC_ALERTS_SEND
        UC_ALERTS -. "extend" .-> UC_ALERTS_SCHED

        UC_ANALYTICS -. "include" .-> UC_ANA_FILTER
        UC_ANALYTICS -. "include" .-> UC_ANA_BCAST
        UC_ANALYTICS -. "include" .-> UC_ANA_EXPORT
        UC_ANALYTICS -. "extend" .-> UC_ANA_API

        UC_USERS -. "extend" .-> UC_USERS_CREATE
        UC_USERS -. "include" .-> UC_USERS_ARCHIVE
    end

    %% ==========================================
    %% RIGHT ACTORS (Administrative Users)
    %% ==========================================
    EA["Evacuation Admin"]
    SA["Super Admin"]

    %% ==========================================
    %% ACTOR-TO-USE-CASE ASSOCIATIONS
    %% ==========================================
    %% Left: Evacuation Personnel
    EP --- UC_LOGIN
    EP --- UC_VERIFY
    EP --- UC_HH
    EP --- UC_UNITS
    EP --- UC_ISSUES
    EP --- UC_RES
    EP --- UC_ANALYTICS
    EP --- UC_PROFILE

    %% Left: Resident / Household
    RES --- UC_PORTAL
    RES --- UC_RCV_ALERTS

    %% Right: Evacuation Admin
    UC_LOGIN --- EA
    UC_DASH --- EA
    UC_CENTERS --- EA
    UC_ALERTS --- EA
    UC_ANALYTICS --- EA
    UC_ISSUES --- EA
    UC_RES --- EA
    UC_USERS --- EA
    UC_PROFILE --- EA

    %% Right: Super Admin
    UC_LOGIN --- SA
    UC_USERS --- SA
    UC_USERS_CREATE --- SA
    UC_PROFILE --- SA
```

*Figure 3: EvaTrack Use Case Diagram*

---

## Manual Drawing Blueprint (Quick Checklist for draw.io / StarUML)

Use this placement map when arranging ovals inside the `EvaTrack System` frame so lines stay clean and avoid crossing:

| Canvas Zone | Elements to Place (Top to Bottom) | Connected To |
| :--- | :--- | :--- |
| **Left Margin (Outside Box)** | Stick figure: **Evacuation Personnel** (upper-left)<br/>Stick figure: **Resident / Household** (lower-left) | Solid lines (no arrowheads) to left/center primary ovals |
| **Top Center (Inside Box)** | Oval: **Login** | Connected to **Evacuation Personnel**, **Evacuation Admin**, and **Super Admin** |
| **Left Column (Inside Box)** | 1. **Household Verification** → *(Scan QR Pass, SafeTrack Search, On-Site Walk-In Registration, Admit & Assign Unit)*<br/>2. **Household Management** → *(Manage Family Members, Process Evacuee Checkout)*<br/>3. **Accommodation Units** → *(Add/Edit/Enable/Disable Units, Allocate & Transfer Families)*<br/>4. **Public Evacuation Portal** → *(View Live Shelter Map)*<br/>5. **Receive SMS & Push Alerts** | **Evacuation Personnel** (1–3)<br/>**Resident / Household** (4–5) |
| **Center Column (Inside Box)** | 1. **Center Issue Reports** → *(Upload Photo/Video Evidence, Triage Status w/ Reopen Caution)*<br/>2. **Resource Requests** → *(Select Normalized Request Type, Track ResQperation Status)*<br/>3. **Profile & Security** | Shared by **Evacuation Personnel** (left) and **Evacuation Admin** (right); **Profile & Security** also connects to **Super Admin** |
| **Right Column (Inside Box)** | 1. **Operational Dashboard** → *(Monitor Disaster Events, View Staff Notifications)*<br/>2. **Evacuation Center Management** → *(Register/Edit Center, Enable/Disable Center, Assign Personnel)*<br/>3. **Emergency Broadcasts** → *(Send SMS & Push Advisories, Schedule/Recurring Alerts)*<br/>4. **Reports & Analytics** → *(Event & 24h/3d/7d/Full Filters, Broadcast Delivery Analytics, Export JSON/PDF, SafeTrack M2M API)*<br/>5. **User Management** → *(Register Staff Account [Super Admin exclusive], Archive & Restore Account)* | **Evacuation Admin** (1–5)<br/>**Super Admin** (5 + Register Staff Account) |
| **Right Margin (Outside Box)** | Stick figure: **Evacuation Admin** (middle-right)<br/>Stick figure: **Super Admin** (lower-right) | Solid lines (no arrowheads) to right/center primary ovals |

### Optional External System Actors (If Your Adviser Requires Them)
If your panel wants external systems shown explicitly outside the box (bottom-right or far-right):
- **`<<external system>> SafeTrack System`** → links to **SafeTrack Search** and **SafeTrack M2M Reports API**
- **`<<external system>> ResQperation Platform`** → links to **Monitor Shared-DB Disaster Events**, **Track ResQperation Status**, and **Send SMS & Push Advisories**
