# Admin Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 025
> **Module**: `Modules/Admin/`

## Overview

`Admin` is the platform-level actor module: it owns Platform Admin accounts, custom RBAC roles (translatable, permission-array based), and the OTP records consumed by `Auth`. Confirmed via full code read: the module's architecture is sound — Controller→Service→Repository→Model layering, Form Requests, API Resources, EloquentFilter, and ACL config all follow the mandatory pattern correctly. This audit found one HTTP-status/envelope bug, a missing named queue, zero test coverage, a hardcoded default-password import fallback, and several smaller consistency gaps. **Zero behavior regression** for everything already correct — most of the module stays untouched.

## Problem / Current State

`Modules/Admin/` is fully implemented and in active use:

- **Entities**: `Admin` (`admins` table — `Authenticatable` + `JWTSubject`, polymorphic `created_by`/`updated_by` via `Modules\Core\App\Traits\TracksUserActionsTrait`, `is_active`/`blocked`/`login_attempts`, image upload, FCM token relation into `Modules\Notification`); `Role` (`roles` + `role_translations`, astrotomic-translatable, `permission_type` `all`/`custom` + JSON `permissions` array); `AdminOTP` (`admin_o_t_ps`, OTP lifecycle consumed by `Modules\Auth`).
- **Endpoints** (guard `admin-api`, prefix `api/admin/v1/...`, route names `admin-api.<entity>.<action>`): full CRUD + `list-dropdown` + `deactivate` + `export` + `import` + `import/validate` on `/admins`; full CRUD + `list-dropdown` + unpaginated `list` on `/roles`; `GET /permissions`. Every action is guarded by `auth:admin-api` plus one `permission:<key>` middleware entry.
- **Layering**: Controllers extend `BaseModule`'s `BaseController` and delegate to `handleIndex/handleShow/handleStore/handleUpdate/handleDestroy`; Services extend `BaseService`; Repositories extend `CustomBaseRepository` (the project's Prettus `BaseRepository` extension). This is correctly Principle II-compliant.
- **Audit tracking**: actually implemented via `TracksUserActionsTrait` model-boot hooks (`creating`/`updating` → `Auth::user()`) on both `Admin` and `Role` — **not** via a `RoleService::actingAdminId()` method as `documentation/modules/admin.md` (lines 187–200) describes. That doc section is stale, not a code defect.
- **Tenant isolation**: N/A — Admin is intentionally platform-level, no `tenant_id` anywhere, consistent with the constitution's design (platform admins operate across tenants).

Gaps found against `documentation/` and `.specify/memory/constitution.md` are listed below.

## Outcome

Admin module fully compliant with the response-envelope contract, named-queue convention, and strict-types convention, with a baseline feature-test suite covering every endpoint's auth/permission/validation/success paths — and zero behavior regression for every part of the module already confirmed correct.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Manage Admin accounts, Roles, view Permissions | Platform-wide (no tenant scope) |

## User Stories

- As a **Platform Admin**, I want **a permission-denied request to return a `403` with a matching `statusCode` in the body**, so that API clients can rely on the response envelope being internally consistent.
- As a **maintainer**, I want **Admin's CSV/Excel import job to run on the `imports` queue**, so that bulk imports don't compete with default-queue jobs and match the project's queue-naming convention.
- As a **maintainer**, I want **the Admin module covered by feature tests**, so that a future refactor can't silently break authentication, authorization, validation, or CRUD behavior.
- As a **security-conscious maintainer**, I want **imported admin rows without a password to not receive a hardcoded, predictable password**, so that bulk-imported accounts aren't left with a guessable credential.

## Functional Requirements

### Response Envelope Correctness

**REQ-025-001**: A permission-denied request (authenticated admin, missing permission) must return HTTP `403` with a JSON body whose `statusCode` field also reads `403`.
- Acceptance: Calling any permission-guarded endpoint as an admin lacking that permission returns HTTP status `403`, and the JSON body's `statusCode` field equals `403` (not `401`).

### Queue Naming Convention

**REQ-025-002**: `ImportAdminsJob` must be dispatched onto the `imports` named queue.
- Acceptance: Triggering an admin import enqueues the job on the `imports` queue (verifiable via `Queue::fake()` assertion on the queue name), with identical import behavior otherwise.

### Import Password Handling

**REQ-025-003**: An imported admin row with no password value must not be assigned the hardcoded literal `Password1!`; it must instead receive a randomly generated password (and/or be flagged for a forced password reset on first login), following whatever pattern the nearest compliant module uses for generated credentials.
- Acceptance: Importing a row with an empty password column results in a non-predictable, non-hardcoded password being set; no two password-less import rows in the same batch receive the same generated password.

### Test Coverage

**REQ-025-004**: The Admin module must have a `Modules/Admin/tests/Feature` suite registered in `phpunit.xml`, covering: unauthenticated access (401), authenticated-but-unauthorized access (403), validation failure (422), successful CRUD (200/201) for both `Admin` and `Role` entities, and not-found behavior (404) for a nonexistent record ID.
- Acceptance: `php artisan test Modules/Admin` runs and passes a suite exercising all six listed cases.

### Code Consistency

**REQ-025-005**: All Admin module PHP files must declare `declare(strict_types=1);`, matching the remainder of the codebase.
- Acceptance: No `.php` file under `Modules/Admin/` (excluding views/migrations where not applicable) lacks the declaration.

**REQ-025-006**: `UpdateAdminRequest` must resolve the route's `{id}` parameter via `$this->route('id')`, matching the pattern already used by the sibling `UpdateRoleRequest`, instead of the magic `request()->id` property access.
- Acceptance: `UpdateAdminRequest`'s uniqueness rules use `$this->route('id')`; behavior (which record ID is excluded from the uniqueness check) is unchanged.

**REQ-025-007**: The super-admin delete-protection check in `RoleController::destroy()` must move into `RoleService`'s delete flow (mirroring how `RoleService` already overrides other CRUD methods for guard logic), referencing a named constant rather than the magic literal `1`.
- Acceptance: Attempting to delete the super-admin role still returns the same rejection message/status as today; the check is no longer present in the Controller.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `CheckPermission` middleware throws HTTP 401 but JSON body claims `statusCode: 403` (`Modules/Admin/App/Http/Middleware/CheckPermission.php:20-25`) | Response envelope convention (CLAUDE.md Conventions) | High |
| No `Modules/Admin/tests/` directory; module absent from `phpunit.xml` | Constitution Principle VII (testability) | High |
| `ImportAdminsJob` dispatched without `->onQueue('imports')` (`Modules/Admin/App/Services/AdminService.php:93`) | Named-queue convention (`documentation/ai-context.md`) | High |
| Hardcoded fallback password `'Password1!'` for import rows missing a password (`Modules/Admin/App/Imports/Concerns/ProcessesAdminImportRows.php:275`) | Security hardening, no direct constitution citation | Medium |
| 15 of ~40 module PHP files missing `declare(strict_types=1)` (Filters, Middleware, Models, Providers, all Resources) | CLAUDE.md Conventions: "Strict types ... in all PHP files" | Medium |
| `UpdateAdminRequest` uses `request()->id` magic property instead of `$this->route('id')` (`Modules/Admin/App/Http/Requests/Admin/UpdateAdminRequest.php:21,26`) | Internal consistency vs. sibling `UpdateRoleRequest.php:29` | Medium |
| `RoleController::destroy()` hardcodes super-admin protection (`if ($id == 1)`) in the Controller (`Modules/Admin/App/Http/Controllers/RoleController.php:196-204`) | `documentation/ai-context.md` — business logic lives in Services | Medium |
| `documentation/modules/admin.md:187-200` describes a non-existent `RoleService::actingAdminId()` method | Documentation accuracy | Low (doc-only) |
| `Requests/{Admin,Role}/` and `resources/{Admin,Role}/` use entity-first layout (no surface subfolder) | CLAUDE.md layout convention | Low — accepted exception, single-surface module |
| `AdminService::import()`/`validateImport()` accept an unused `?int $tenantId` parameter | Shared interface contract | Low — accepted, N/A for platform-level module |

## Success Criteria

- Every permission-denied response returns HTTP 403 with a matching `statusCode: 403` body.
- Admin CSV/Excel imports run on the `imports` queue, not the default queue.
- No import row can result in a predictable, hardcoded password being assigned to an account.
- `php artisan test Modules/Admin` exists and passes, covering auth/permission/validation/success/not-found cases.
- Every Admin module PHP file declares `strict_types=1`.
- No change to any already-working list/show/store/update/deactivate/export/dropdown endpoint's behavior or response shape.

## Tenant Isolation Rules

- Not applicable. `Admin`, `Role`, and `AdminOTP` are platform-level entities with no `tenant_id` column — Platform Admins are the actor type that operates across all tenants by design. This audit found no cross-tenant leakage risk because there is no tenant scope to leak across.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Admin (`admins`) | Platform admin account | No (platform-wide) |
| Role (`roles` + `role_translations`) | Translatable RBAC role with permission array | No (platform-wide) |
| AdminOTP (`admin_o_t_ps`) | OTP record consumed by Auth module | No (platform-wide) |

## Reference Modules

- `Modules/Notification` — most recently audited module in this rollout; its `NotificationRepository`/`NotificationService` pair is the pattern reference for correctly-layered Repository/Service usage.
- `Modules/Pricing`, `Modules/Wishlist` — reference for the `Requests/{Surface}/<Entity>/` layout convention that Admin intentionally deviates from (single-surface exception, see Compliance Gaps).

## Documentation Sources

- `documentation/modules/admin.md` (contains the stale `actingAdminId()` reference noted above)
- `documentation/architecture.md`, `documentation/business-rules.md`, `documentation/api-reference.md`
- `documentation/ai-context.md` (queue naming, business-logic-in-Services rule)
- `.specify/memory/constitution.md`

## Edge Cases

- What happens to an in-flight `ImportAdminsJob` already queued on the default queue during the REQ-025-002 deploy? → Operational/deploy concern, not a spec-level requirement (drain queues before deploying); noted in Assumptions.
- What happens if an imported row has an empty password AND the row also fails other validation? → Existing validation failure handling takes precedence; REQ-025-003 only changes the password-assignment fallback, not validation order.

## Assumptions

- REQ-025-007's move to `RoleService` is a mechanical relocation of existing logic (same rejection message/status), not a redesign of super-admin protection.
- Rolling-deploy queue-draining for REQ-025-002 is an operational concern handled at deploy time, not a spec requirement.

## Dependencies

- **Requires**: Core, Area, Notification (Tier 1, already audited) — no functional dependency, same rollout only.
- **Enables**: Auth (026), which consumes `AdminOTP` and depends on Admin's account model being stable and compliant.

## Out of Scope

- No new Admin features, entities, or endpoints.
- No change to the RBAC permission model itself (`permission_type`/`permissions` JSON array design) — only to the bugs/gaps listed above.
- No Vendor or Tenant API surface — Admin is intentionally platform-only.
- No change to `AdminObserver`'s username-generation logic — already correct and in scope-appropriate.

## Clarifications

### Session 2026-07-07

- Q: REQ-025-003 requires imported admin rows with no password to get something other than a hardcoded literal. A codebase scan (`grep -rn "Str::password\|Str::random.*password\|generateRandomPassword" Modules/`) found no existing random-password-generation precedent in `Modules/User` or `Modules/Auth` to mirror. Should the fix generate a random password via Laravel's built-in `Str::password()` helper, or invent a new generation scheme? → A: Use `Str::password()` (Laravel's built-in secure random password generator, default length) since no project precedent exists and inventing a bespoke scheme would violate "never invent new architectural patterns" — this is the standard framework primitive for exactly this case. No forced-reset flag is added (out of scope — `Admin` has no "must reset password" field today, and adding one is a schema change beyond this audit's scope).

## Notes

- No other ambiguities were found requiring user input: every other requirement (REQ-025-001, 002, 004–007) is fully determined by reading the existing code and citing the exact convention it violates — there is one correct fix per gap, not a choice between reasonable alternatives.
