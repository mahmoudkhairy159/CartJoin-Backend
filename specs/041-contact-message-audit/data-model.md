# Phase 1 Data Model: ContactMessage Module — Compliance Audit

## Schema Change

New migration: convert `contact_messages.updated_by` (currently a single `unsignedBigInteger` FK-constrained to `admins.id`) into a polymorphic pair `updated_by_id` (unsignedBigInteger, nullable) / `updated_by_type` (string, nullable), dropping the old FK constraint and column. `down()` recreates the original single FK-constrained column (data in the old shape is not recoverable across the two `updated_by_*` fields generically, so `down()` documents this as a best-effort reversal — acceptable since the column has been effectively broken for tenant admins since it was introduced).

## Existing Entities

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| ContactMessage | `contact_messages` | `tenant_id`, `status`, `assigned_to_id`, **`updated_by_id`/`updated_by_type` (CHANGED from single `updated_by`)** | Yes |
| ContactMessageReply | `contact_message_replies` | `contact_message_id` | Yes (via `contact_message_id`), unwired |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Admin/Reports/ContactMessageReportController.php` | Extends `Controller` + `ApiResponseTrait`; calls nonexistent `internalServerErrorResponse()` | Extends `BaseController` (or implements the method locally) |
| `ContactMessageService::updateStatus()` | `updated_by = Auth::guard('admin-api')->id() ?? Auth::guard('tenant-api')->id()` written to FK-constrained `admins.id` column | Writes polymorphic `updated_by_id`/`updated_by_type` matching the resolved guard's model |
| `Admin/ContactMessages/UpdateContactStatusRequest.php` | `assigned_to_id` validated against `exists:admins,id` only | Validation reconciled with actual assignment semantics and tenant scope |
| `ContactMessageStatus` enum | `values()`/`labels()` only | Adds `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` |
| `Modules/ContactMessage/App/Filters/ContactMessageReplyFilter.php` | Dead code | Removed |
| `routes/{user-api,admin-api,tenant-api}.php` | No `throttle` middleware | Adds `throttle` to submission and export routes |

## State Transitions

None — `ContactMessageStatus` transitions are unchanged; only the actor-tracking mechanism for who made the change is fixed.
