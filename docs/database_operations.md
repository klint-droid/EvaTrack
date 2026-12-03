# EvaTrack – Operations, Eloquent Statements & Database Effects

**Project:** EVATRACK: Streamlined Evacuation Processes and Coordination Platform Integrating SafeTrack Demographics and ResQperation Response Support  
**Database Connection:** `mysql_v2` (`shared_db`)  
**Date:** December 2026

---

## 1. Authentication & Profile Management

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **Login (`POST /api/login`)** | `Auth::attempt(['user_id' => ..., 'password' => ...])`<br>`$user->tokens()->delete()`<br>`$user->createToken('api-token')` | Reads `users` (blocks if `deleted_at IS NOT NULL` or `is_active = 0`), **DELETEs** old rows in `personal_access_tokens`, and **INSERTs** 1 new Sanctum token row. |
| **Logout (`POST /api/logout`)** | `$request->user()->currentAccessToken()->delete()` | **DELETEs** the active token row in `personal_access_tokens`. |
| **Update Profile (`PUT /api/user/profile`)** | `$user->update($data)` | **UPDATEs** `first_name`, `last_name`, `email`, `contact_number`, `profile_photo` on the matching `users` row. |
| **Change Password (`PUT /api/user/password`)** | `$user->update(['password' => $newPassword])` | **UPDATEs** `users.password` with a new Bcrypt hash. |

---

## 2. User Management (Active, Archive & Restore)

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **List Users (`GET /api/users?status=...`)** | `User::with([...])->paginate($perPage)` *(active)*<br>`User::onlyTrashed()->with([...])->paginate($perPage)` *(archived)*<br>`User::onlyTrashed()->whereHas('role', ...)->count()` | **SELECTs** paginated staff rows from `users` joined with `roles`, `evacuation_centers`, and `center_personnel_assignments` plus active/archived counts. |
| **Create User (`POST /api/users`)** | `User::create($data)` | **INSERTs** a new row in `users` with auto-generated prefixed `user_id` (`SUP-`, `EAD-`, `EPE-`). |
| **Update User (`PUT /api/users/{id}`)** | `$user->update($data)` | **UPDATEs** profile and `role_id` columns on `users`. |
| **Assign Center (`POST /api/users/{user}/assign-center`)** | `CenterPersonnelAssignment::where('user_id', ...)->where('status', 'active')->update(['status' => 'relieved', 'relieved_at' => now()])`<br>`CenterPersonnelAssignment::create([...])`<br>`$user->update(['assigned_center_id' => $centerId])` | **UPDATEs** prior active assignment to `relieved`, **INSERTs** a new active row in `center_personnel_assignments`, and **UPDATEs** `users.assigned_center_id`. |
| **Archive User (`DELETE /api/users/{id}` or `POST /api/users/{id}/archive`)** | `$user->tokens()->delete()`<br>`CenterPersonnelAssignment::where(...)->update(['status' => 'relieved', 'relieved_at' => now()])`<br>`$user->forceFill(['is_active' => false, 'assigned_center_id' => null])->save()`<br>`$user->delete()` | **DELETEs** active rows in `personal_access_tokens`, relieves active row in `center_personnel_assignments`, **UPDATEs** `users.is_active = 0`, `assigned_center_id = NULL`, and stamps `users.deleted_at = NOW()` (**never hard-deletes**). |
| **Restore User (`POST /api/users/{id}/restore`)** | `$user = User::onlyTrashed()->find($id)`<br>`$user->restore()`<br>`$user->forceFill(['is_active' => true])->save()` | **UPDATEs** `users.deleted_at = NULL` and `users.is_active = 1`. |

---

## 3. Evacuation Centers

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **List Centers w/ Live Occupancy (`GET /api/evacuation-centers`)** | `EvacuationCenter::whereNotNull('current_event_id')->whereDoesntHave('currentEvent', fn($q) => $q->whereNull('ended_at'))->update(['current_event_id' => null])`<br>`EvacuationCenter::selectRaw('evacuation_centers.*, (SELECT ... FROM evacuation_records INNER JOIN disaster_events ...)')` | Auto-clears `current_event_id` and resets `current_occupancy` for any center whose disaster event ended, then **SELECTs** all centers with live `household_count` and `current_occupancy` scoped to active (`ended_at IS NULL`) events. |
| **Create Center (`POST /api/evacuation-centers`)** | `EvacuationCenter::create($data)`<br>`$event->historicalCenters()->syncWithoutDetaching([$center->evacuation_center_id])` | **INSERTs** a new shelter in `evacuation_centers` (auto-attaching active `current_event_id` if one exists) and **INSERTs** a pivot row in `event_evacuation_centers`. |
| **Update Center (`PUT /api/evacuation-centers/{center}`)** | `$center->update($data)` | **UPDATEs** `name`, `osm_address`, `latitude`, `longitude`, `capacity`, etc. in `evacuation_centers`. |
| **Enable / Disable Center (`PATCH /api/evacuation-centers/{center}/status`)** | `$center->update(['status' => $nextStatus])`<br>`DB::table('audit_logs')->insert([...])` | **UPDATEs** `evacuation_centers.status` (`active` ↔ `inactive`) without deleting historical records, and **INSERTs** an audit row in `audit_logs`. |

---

## 4. Accommodation Units & Space Allocations

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **List Units (`GET /api/centers/{centerId}/units`)** | `AccommodationUnit::withTrashed()->with('type')->where('center_id', $centerId)->paginate($perPage)`<br>`UnitAllocation::where('unit_id', ...)->whereHas('evacuationRecord', ...)->get()` | **SELECTs** active and disabled rooms/tents in `accommodation_units` along with their live active `unit_allocations`. |
| **Create Unit (`POST /api/centers/{centerId}/units`)** | `AccommodationUnit::where('center_id', ...)->whereNull('deleted_at')->sum('max_capacity')`<br>`AccommodationUnit::create($data)` | Validates capacity sum against `evacuation_centers.capacity`, then **INSERTs** a new row in `accommodation_units`. |
| **Update Unit (`PUT/PATCH /api/centers/{centerId}/units/{unitId}`)** | `$unit->update($data)` | **UPDATEs** `name`, `type_id`, `max_capacity` in `accommodation_units`. |
| **Enable / Disable Unit (`PATCH/DELETE /api/centers/{centerId}/units/{unitId}`)** | `$unit->delete()` *(disable)* or `$unit->restore()` *(enable)*<br>`DB::table('audit_logs')->insert([...])` | **UPDATEs** `accommodation_units.deleted_at` (`NOW()` to disable if empty, `NULL` to re-enable) and **INSERTs** an audit entry in `audit_logs`. |
| **Assign / Transfer Family (`POST /api/units/{unitId}/allocations`)** | Wrapped in `DB::connection('mysql_v2')->transaction(...)`:<br>`UnitAllocation::updateOrCreate(['evacuation_id' => $evacuationId], ['unit_id' => $unitId, 'assigned_by' => $userId])` | **INSERTs** or **UPDATEs** the family's room link in `unit_allocations` (transferring replaces the prior `unit_id`). |
| **Unassign Family (`DELETE /api/units/{unitId}/allocations/{allocationId}`)** | `UnitAllocation::where('allocation_id', ...)->delete()` | **DELETEs** the row from `unit_allocations`, immediately freeing unit capacity. |

---

## 5. Households, Members, Verification & Checkout

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **Search SafeTrack Registry (`GET /api/households/search`)** | `Household::with(['members.gender', 'members.vulnerableGroupDetails', 'address'])->where(...)->get()` | **SELECTs** matching households/members from SafeTrack-shared `households` and `household_members` tables (read-only). |
| **On-Site Walk-In Registration (`POST /api/households`)** | Wrapped in `DB::transaction`:<br>`Household::create([...])`<br>`HouseholdMember::create([...])` *(per member)*<br>`VulnerableGroup::upsert([...])`<br>`$member->vulnerableGroupDetails()->sync($vulnerableIds)`<br>`$household->update(['member_count' => $count])` | **INSERTs** 1 row in `households`, **INSERTs** N rows in `household_members` (with auto-computed `is_senior` / `is_pwd` / `is_pregnant`), **UPSERTs** lookup rows in `vulnerable_groups`, **INSERTs** pivot links in `member_vulnerable_groups`, and **UPDATEs** `households.member_count`. |
| **Add / Update Member (`POST/PATCH /api/households/{id}/members`)** | `HouseholdMember::create($data)` / `$member->update($data)`<br>`$member->vulnerableGroupDetails()->sync($ids)` | **INSERTs** or **UPDATEs** `household_members` and syncs `member_vulnerable_groups`. |
| **QR / Manual Admission (`POST /api/evacuations/process-scan`, `verify-manual`, `admit`)** | `DisasterEvent::whereNull('ended_at')->first()` *(guard)*<br>`EvacuationRecord::create([...])`<br>`EvacuatedMember::create([...])` *(per arriving member)*<br>`UnitAllocation::create([...])` *(if unit picked)*<br>`DB::table('evacuation_centers')->where(...)->update(['current_occupancy' => $total])` | Requires an active event (`ended_at IS NULL`) and active center; **INSERTs** 1 row in `evacuation_records` (`household_status_id = 2` Evacuated), **INSERTs** rows in `evacuated_members`, optionally **INSERTs** `unit_allocations`, and **UPDATEs** `evacuation_centers.current_occupancy`. |
| **Checkout Household (`POST /api/evacuations/{id}/checkout`)** | Wrapped in `DB::connection('mysql_v2')->transaction(...)`:<br>`$record->update(['household_status_id' => 6, 'checkout_at' => Carbon::now()])`<br>`UnitAllocation::where('evacuation_id', $id)->delete()`<br>`syncCenterOccupancy($centerId)` | **UPDATEs** `evacuation_records` (`household_status_id = 6` Returned, stamps `checkout_at`), **DELETEs** active room link in `unit_allocations`, and **UPDATEs** `evacuation_centers.current_occupancy` downward while preserving the historical record. |

---

## 6. Resource Requests & Center Issue Reports

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **List Normalized Types (`GET /api/resource-request-types`)** | `ResourceRequestType::select(['type_id', 'type_key', 'type_label', 'category', 'resource_type'])->orderBy('type_id')->get()` | **SELECTs** only EvaTrack's 5 columns from `resource_request_types` (ignoring external inventory columns). |
| **Create Resource Request (`POST /api/resource-requests`)** | `ResourceRequestStatus::upsert([...])` *(if missing)*<br>`ResourceRequest::create($data)` | **INSERTs** a new `REQ-YYYY-XXXXXX` row into `resource_requests` with `resource_type_id` FK, `category`, `resource_type`, `quantity`, and `status_id = 1` (`pending`). |
| **Delete Pending Request (`DELETE /api/resource-requests/{id}`)** | `$request->delete()` *(only when status is `pending`)* | **DELETEs** the pending row from `resource_requests`. |
| **Report Center Issue (`POST /api/center-issue-reports`)** | `CenterIssueReport::create($data)`<br>`UserNotification::create([...])` *(notify admins)* | **INSERTs** a `CIR-YYYY-XXXXXX` row into `center_issue_reports` (with JSON media paths in `attachment_path`, `category_id`, `severity_id`, `status_id = open`) and **INSERTs** alert rows in `user_notifications`. |
| **Update Issue Status (`PATCH /api/center-issue-reports/{id}/status`)** | `$report->update(['status_id' => $statusId, 'handled_by' => $userId])` | **UPDATEs** `status_id` and `handled_by` on `center_issue_reports`. |

---

## 7. Emergency Broadcasts & Staff Notifications

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **Send / Schedule Broadcast (`POST /api/notifications`)** | `Notification::create($data)`<br>`NotificationRecipient::insert([...])`<br>`NotificationLog::create([...])` *(per household & channel)* | **INSERTs** 1 advisory row in `notifications`, **INSERTs** target rows in `notification_recipients`, dispatches via TextBee SMS / OneSignal Push, and **INSERTs** per-attempt delivery records (`sent` / `failed` / `pending`) in `notification_logs`. |
| **Cancel Scheduled Broadcast (`DELETE /api/notifications/{id}`)** | `$notification->update(['status' => 'cancelled'])` | **UPDATEs** `notifications.status = 'cancelled'` to stop pending/recurring dispatches. |
| **Mark Staff Alert Read (`PATCH /api/user-notifications/{id}/read`)** | `UserNotification::where(...)->update(['read_at' => now()])` | **UPDATEs** `user_notifications.read_at` for the logged-in user. |

---

## 8. Analytics, Exports & Disaster Events

| Operation | Eloquent / DB Statement | Effect on `shared_db` |
| :--- | :--- | :--- |
| **Dashboard Analytics (`GET /api/analytics/dashboard`)** | Read-only aggregate queries (`COUNT`, `SUM`, `GROUP BY`, `DATE_FORMAT`) across `evacuation_records`, `evacuated_members`, `household_members`, `evacuation_centers`, `resource_requests`, `center_issue_reports`, `notifications`, `notification_logs`, `notification_recipients`, `device_tokens`, and `disaster_events` filtered by `event_id`, `center_id`, and `range` (`24h` / `3d` / `7d` / `all`). | **SELECT only** (no writes to `shared_db`). |
| **In-App & External Reports (`GET /api/analytics/export/*`, `GET/POST /api/v1/external/reports`)** | Same read-only Eloquent queries; when `format=pdf`, DomPDF renders the official PDF (and external API stores it on disk and returns a 30-minute signed URL). | **SELECT only** (no writes to `shared_db`). |
| **Disaster Events Monitoring (`GET /api/events`, `GET /api/analytics/events-list`)** | `DisasterEvent::withCount('evacuationRecords')->with('primaryType')->orderByDesc('started_at')->get()` | **SELECT only** from ResQperation-managed `disaster_events`. |
