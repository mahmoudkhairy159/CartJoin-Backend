# Phase 1 Data Model: Admin Module — Compliance Audit

No new entities, no migrations. Documented for completeness.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Admin | `admins` | name, email, phone, password, image, is_active, blocked, login_attempts, created_by/updated_by (polymorphic) | No (platform-wide) |
| Role | `roles` + `role_translations` | name (translatable), permission_type (all/custom), permissions (JSON array), created_by/updated_by (polymorphic) | No (platform-wide) |
| AdminOTP | `admin_o_t_ps` | admin_id, otp, expires_at, consumed_at | No (platform-wide) |

## Code-Level Changes (not schema)

| Class | Before | After |
|---|---|---|
| `CheckPermission` | Throws `HttpResponseException` with HTTP 401 + body `statusCode: 403` | Throws with HTTP 403 + body `statusCode: 403` (both agree) |
| `AdminService::import()` | `ImportAdminsJob::dispatch(...)` (default queue) | `ImportAdminsJob::dispatch(...)->onQueue('imports')` |
| `ProcessesAdminImportRows` | `$data['password'] = ! empty($data['password']) ? $data['password'] : 'Password1!';` | `$data['password'] = ! empty($data['password']) ? $data['password'] : Str::password();` |
| `RoleController::destroy()` | Inline `if ($id == 1) { ... }` guard | Guard removed; delegates entirely to `RoleService::deleteOne()` |
| `RoleService` | No override handling super-admin protection | `deleteOne()` override checks `$id === Role::SUPER_ADMIN_ID` and rejects with the same existing message/status |
| `UpdateAdminRequest` | `'unique:admins,email,'.request()->id` | `'unique:admins,email,'.$this->route('id')` |
| 15 files (Filters, Middleware, Models, Providers, Resources) | No `declare(strict_types=1);` | `declare(strict_types=1);` added as the first statement after `<?php` |

## State Transitions

None — no lifecycle model change. Admin `is_active`/`blocked` deactivation flow and Role permission-array semantics are unchanged; only the fixes listed above are applied.
