# Tenant Admins — Tenancy

## Scope

Platform-administrator **oversight** of tenant-level admin accounts, via the `admin-api` guard.
This is the Platform Admin's cross-tenant view into the `TenantAdmin` module — creating,
listing, editing, deactivating, and restoring the staff accounts that belong to each tenant. It is
**not** the tenant-api guard's own self-service surface (`Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantAdminController.php`),
which this app never authenticates as (plan.md §3.5).

A tenant admin belongs to exactly one tenant (`tenant_id`) and one tenant role (`role_id`, scoped
to that same tenant). Screens cover list (cross-tenant and tenant-scoped), create, edit, detail,
one deactivate action, one restore-account action, and export/import. Users are platform operators
holding `tenant-admins.*` permissions.

Per plan.md §5, this is a legitimate cross-tenant resource for the platform admin: `tenant_id` is a
real create/update payload field, `?tenantId=` is a real list filter, and a `/tenant/{tenantId}`
sub-resource route also exists. No request carries `X-Tenant-ID` (§3.5/§5.1.3).

Source: `Modules/TenantAdmin/routes/admin-api.php`,
`Modules/TenantAdmin/App/Http/Controllers/Admin/TenantAdminController.php`,
`Modules/TenantAdmin/App/Http/Controllers/Admin/TenantRoleController.php` (role picker source).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/TenantAdmin/routes/admin-api.php:8-24` · Middleware:
`TenantAdminController.php:34-40`

| Operation                  | Method   | Path                                | Permission middleware   | Frontend method               |
| --------------------------- | -------- | ------------------------------------ | ------------------------ | ------------------------------ |
| List tenant admins (cross-tenant) | `GET`    | `/tenant-admins`                     | `tenant-admins.show`     | `list(query)`                  |
| Dropdown                    | `GET`    | `/tenant-admins/list-dropdown`       | **`tenant-admins.show`** | `listDropdown(search?)`        |
| List for one tenant         | `GET`    | `/tenant-admins/tenant/{tenantId}`   | `tenant-admins.show`     | `listForTenant(tenantId, query)` |
| Show                        | `GET`    | `/tenant-admins/{id}`                | `tenant-admins.show`     | `show(id)`                     |
| Create                      | `POST`   | `/tenant-admins`                     | `tenant-admins.create`   | `create(payload)`              |
| Update                      | `PUT` or `POST`+spoof | `/tenant-admins/{id}`  | `tenant-admins.update`   | `update(id, payload)`          |
| Delete (hard)                | `DELETE` | `/tenant-admins/{id}`                | `tenant-admins.destroy`  | `destroy(id)`                  |
| Deactivate                  | `POST`   | `/tenant-admins/{id}/deactivate`     | **`tenant-admins.destroy`** | `deactivate(id)`            |
| Restore self-deleted account | `POST`   | `/tenant-admins/{id}/restore-account` | **`tenant-admins.update`** | `restoreAccount(id)`         |
| Start export                | `POST`   | `/tenant-admins/export`              | `tenant-admins.export`   | `startExport(filters)`         |
| Import                      | `POST`   | `/tenant-admins/import`              | `tenant-admins.import`   | `startImport(payload)`         |
| Import validation (dry-run) | `POST`   | `/tenant-admins/import/validate`     | `tenant-admins.import`   | `startImportValidation(payload)` |

**There is no export or import-validation status/download route in this module** — see
Constraints §7/§8 below; this is the single biggest deviation from the plan.md §6.5 "Pattern A"
description and from the Admins feature this module otherwise mirrors.

## Screens

Sidebar group **Tenancy → Tenant Admins**; group hidden when no `tenant-admins.*` permission is
held. All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the session.

| Route                     | Screen      | Route permission        | Other guards           |
| -------------------------- | ----------- | ------------------------ | ----------------------- |
| `/tenant-admins`           | List (cross-tenant, `tenant-select` filter) | `tenant-admins.show` | — |
| `/tenant-admins/new`       | Create form | `tenant-admins.create`   | `unsavedChangesGuard`   |
| `/tenant-admins/:id`       | Detail      | `tenant-admins.show`     | —                        |
| `/tenant-admins/:id/edit`  | Edit form   | `tenant-admins.update`   | `unsavedChangesGuard`   |

Per plan.md §5.2, the list carries the shared `<app-tenant-select>` as an optional `?tenantId=`
filter (persisted in the URL query) and every row shows its owning tenant as a column. The list is
never tenant-required — an unfiltered `GET /tenant-admins` legitimately returns every tenant's
admins, badge-labelled "All tenants" per §5.2. A tenant-scoped variant exists at
`GET /tenant-admins/tenant/{tenantId}` (`indexTenantAdmins`, `TenantAdminController.php:126-140`)
but has no dedicated screen in this blueprint; the query-filtered `/tenant-admins?tenantId=` list
covers the same need and stays URL-shareable per §5.2 — documented for completeness (mirrors
`listAll`/`list-dropdown` no-consumer entries in roles.md/admins.md).

## Models

`TenantAdmin` (detail and list use the **same resource shape**, unlike Admins — see Constraint
§3), `TenantAdminListItem`/`TenantAdmin` (list rows are sparse — see Constraint §3),
`TenantAdminCreatePayload` / `TenantAdminUpdatePayload` / `ImportTenantAdminsPayload` (writes),
`TenantAdminListQuery` (filters), `TenantAdminAddress` (nested 1:1, `address` object on
create/update and on detail), `TenantRole` (role picker source — same shape as the platform
`Role` model: `id`, `name`, `description`, `permission_type`, `permissions`, `admins_count`,
`created_at`, `updated_at`, `translations`).

`TenantAdminProfile` and `Gender` exist in the module (`App/Models/TenantAdminProfile.php`,
`App/Enums/Gender.php`) but belong to the **tenant-api self-service surface only** — the Admin
`Store`/`UpdateTenantAdminRequest` never accept profile/gender fields, and
`TenantAdminController::showWith()` never eager-loads `profile`
(`TenantAdminController.php:75-78`). The plan's flagged `TenantAdminGender`/VendorAdmin `Gender`
name collision therefore never surfaces on this screen — profile/gender are out of scope for the
platform-admin oversight feature entirely.

## Payload and Response Shapes

### Write transport — same multipart exception as Admins

| Scenario            | Request                                  | Body           |
| -------------------- | ------------------------------------------ | --------------- |
| Create, no image     | `POST /tenant-admins`                       | JSON            |
| Create, with image    | `POST /tenant-admins`                       | `multipart/form-data` (`image`) |
| Update, no image      | `PUT /tenant-admins/{id}`                   | JSON            |
| Update, with image    | `POST /tenant-admins/{id}` + `_method=PUT`  | `multipart/form-data` |

Same reasoning as `admins.md`: PHP does not populate `$_FILES` on a `PUT` body, so an update with
an avatar must POST with `_method=PUT` spoofing. Only one route is declared
(`Route::put('/{id}', 'update')`, `admin-api.php:19`) — Laravel's global `_method` override
resolves the spoofed POST to it, exactly as it does for Admins.

### Create/update payload (JSON form)

```jsonc
{
  "tenant_id": 4,                     // REQUIRED — legitimate per plan.md §5.1.1
  "role_id": 12,                      // must belong to tenant_id (server-validated)
  "name": "Branch Ops Lead",
  "username": "branch_ops",           // optional; nullable — no auto-generation on omit (see Constraint §2)
  "email": "ops@tenant.com",
  "phone": "+201234567890",
  "birth_date": "1990-04-02",         // optional, must be before today
  "is_active": 1,                     // optional, numeric 0|1
  "blocked": 0,                       // optional, numeric 0|1
  "password": "Str0ng!Pass",          // required on create, optional on update
  "password_confirmation": "Str0ng!Pass",
  "address": {                        // optional nested object, written to tenant_admin_addresses
    "type": 1,                        // 1=HOME, 2=WORK, 3=OFFICE, 4=OTHER
    "label": "Main office",
    "phone": "+201234567890",
    "address": "12 Tahrir St",        // required only if `address` is sent at all
    "latitude": 30.0444,
    "longitude": 31.2357,
    "city_id": 3,
    "state_id": 1,
    "country_id": 1,
    "postal_code": "11511"
  }
}
```

`image` is appended as a `FormData` entry (field name `image`) only when a file was chosen.
`tenant_id`/`role_id` are re-sent on update (both required every time — see Validation Rules); the
server re-validates `role_id` belongs to the submitted `tenant_id` on every write
(`StoreTenantAdminRequest.php:24-27`, `UpdateTenantAdminRequest.php:22-28`).

### List query and response

Query: `page`, `per_page` (snake_case) plus exactly six filters the backend `TenantAdminFilter`
whitelists (camelCase): `search` (name/phone/email/role.name LIKE — **not username**), `tenantId`,
`roleId`, `isActive` (`1`|`0`), `blocked` (`1`|`0`), `deletedByUser` (`1`|`0` — filters on
`deleted_by_user_at` IS NOT NULL / IS NULL). Source:
`TenantAdminController::indexFilters()` (`TenantAdminController.php:58-62`),
`TenantAdminFilter.php:9-57`. There is no sort parameter for this list either (mirrors roles.md
OPEN-1).

**List row fields are severely restricted — read this before building the table.**
`TenantAdminController::indexSelected()` (`TenantAdminController.php:69-73`) selects only:
`id, tenant_id, birth_date, role_id, name, email, image, is_active, blocked`. But the **same**
`TenantAdminResource` (no separate `Base…Resource`) renders every field regardless
(`TenantAdminResource.php:19-49`), including `username`, `phone`, `email_verified_at`,
`phone_verified_at`, `deleted_by_user_at`, `last_login_at`, `last_failed_login_at`,
`login_attempts`, `created_at`, and `updated_at`. **Every one of those un-selected columns comes
back `null` on the list** (Eloquent returns `null` for an attribute that was never selected) —
this is a stricter, wider version of admins.md's D-1: there, four fields were missing from a
dedicated list resource; here, ten fields are silently nulled by an unselected-column read, not by
a smaller resource. Do not render `created_at`, `updated_at`, `phone`, or `username` from the list
response — they will show as blank/`null` even though the field exists in the TypeScript model. Use
the detail screen (`showWith()`/`showSelected()`, unrestricted) for those.

List row (`Paginated<TenantAdmin>`): usable fields are `id`, `tenant_id`, `role_id`, `name`,
`email`, `image_url`, `birth_date`, `is_active`, `blocked`, plus nested `role` (from
`indexWith(): ['role']`, `TenantAdminController.php:64-67`). `address`/`profile` are never
eager-loaded on the list and render as absent keys.

**Detail** (`GET /tenant-admins/{id}`, `showWith(): ['role', 'address']`,
`TenantAdminController.php:75-78`): full `TenantAdminResource` with real values for every field,
plus loaded `role` and `address`. `profile` is **never** loaded here either (not in `showWith()`)
and is always absent, even though `TenantAdminResource` declares a `profile` key.

### Export / import

Dispatch response is **`200`, not `202`** — `TenantAdminController::exportTenantAdmins()` calls
`handleExport(1000)` (`TenantAdminController.php:232-237`), which routes through
`BaseController::handleExportResult()` → `handleImportResult()` →
`ApiResponseTrait::successResponse($data, $message)` with no explicit status code, defaulting to
`200` (`ApiResponseTrait.php:17-27`). Body: `{ success: true, statusCode: 200, data: { job_id,
estimated_count }, message }`. An export matching zero rows returns `success: false` with
`estimated_count: 0` and **no `job_id`**, rendered as a `400` by `handleImportResult()`
(`TenantAdminService.php:264-270`, `BaseController.php:292-300`).

Import dispatch (`POST /import`) and import-validate dispatch (`POST /import/validate`) return the
same `200` envelope shape: `{ job_id, file_name, file_size }` for the real import;
`{ …import stats via ImportPreviewResponse::fromImportStats() }` for validate — but **validate is
synchronous**, not a pollable job: `TenantAdminService::validateImport()` calls `Excel::import()`
inline and returns the parsed preview directly in the same response
(`TenantAdminService.php:330-359`). There is no `job_id` to poll for validate either; the "preview"
appears immediately in the dispatch response.

## Validation Rules

Mirrors `StoreTenantAdminRequest` / `UpdateTenantAdminRequest`
(`Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/`).

| Field                    | Create                                  | Update                              | Notes |
| -------------------------- | ------------------------------------------ | -------------------------------------- | ------- |
| `tenant_id`                | required, `exists:tenants,id`               | required, `exists:tenants,id`           | legitimate per plan.md §5.1.1; drives every other rule's scoping |
| `role_id`                  | required, exists in `tenant_roles` **where `tenant_id` = submitted `tenant_id`** | same | picking a role from another tenant fails validation, not just business logic |
| `name`                     | required, string, 3–256                     | same                                    | |
| `username`                 | nullable, string, 3–256, unique per `(tenant_id, username)` | same, ignoring self | **no server-side auto-generation on omit** — unlike Admins, a blank `username` here is simply persisted as `null`/absent; do not port Admins' "server generates one" assumption |
| `email`                    | required, email, max 255, unique per `(tenant_id, email)` | same, ignoring self | |
| `phone`                    | required, `^\+\d{10,15}$`, unique per `(tenant_id, phone)` | same, ignoring self | |
| `password`                 | required, min 8, `confirmed`, ≥1 lower+upper+digit+special | nullable (same complexity when present) | omitted entirely on update when unchanged (service unsets it — `TenantAdminService.php:128-130`) |
| `birth_date`                | nullable, date, `before:today`              | same                                    | same "no client-side check" caveat as admins.md — confirm before porting |
| `image`                    | sometimes, image, jpeg/png/jpg/svg, **max `15000` KB** (≈14.6 MiB) | same | **not 5000 KB like Admins** — do not reuse the Admins avatar-size validator unmodified |
| `is_active`                 | nullable, `in:0,1`                          | same                                    | nullable, not required — differs from Admins' `required` |
| `blocked`                   | nullable, `in:0,1`                          | same                                    | nullable, not required |
| `address.type`              | nullable, integer, `in:1,2,3,4`             | same                                    | `TenantAdminAddressType`: 1 HOME, 2 WORK, 3 OFFICE, 4 OTHER |
| `address.address`           | required only if `address` object present (`required_with:address`) | same | every other `address.*` key is optional |
| `address.latitude`/`longitude` | nullable, numeric, `-90..90` / `-180..180` | same                             | |

Import file: `mimes:xlsx,xls,csv`, `max:10240` KB (same as Admins); `chunk_size` optional integer
10–1000 (default 500); `override` accepts `true|false|1|0` string or int forms (default true) —
`ImportTenantAdminsRequest.php:16-48`.

## Verified Contract Constraints

1. **`/deactivate` is a toggle, not an idempotent deactivate — this is the headline behavioral
   difference from Admins.** `TenantAdminController::deactivateAdmin()` calls
   `TenantAdminService::toggleIsActive()`, which flips the current `is_active` value
   (`TenantAdminService.php:209-221`: `updateOne(['is_active' => ! $tenantAdmin->is_active], $id)`).
   There is **no separate reactivate endpoint and no separate toggle-status endpoint** — this one
   route does both jobs depending on the row's current state. A second click on the same control
   re-activates the admin. Unlike admins.md's BUG-002 (where a *distinct*, clearly-labelled
   toggle-status route existed alongside safe deactivate/reactivate), here the only status route
   **is** the unsafe toggle. The frontend must refetch and re-render the resulting `is_active`
   after every call and must not assume a second click is a no-op or a safe retry.
2. **`/deactivate` is gated by `tenant-admins.destroy`, not a dedicated `tenant-admins.deactivate`
   key** (`TenantAdminController.php:38`, `config/acl.php` — no such key exists in the module's ACL
   at all). Never invent a `tenant-admins.deactivate` permission.
3. **`/restore-account` is unrelated to `is_active`.** It clears `deleted_by_user_at`
   (`TenantAdminRepository::restoreTenantAdminAccount()`,
   `TenantAdminRepository.php:158-164`) — the nullable-timestamp "soft removal" pattern (CLAUDE.md
   convention) for an account the tenant-side actor self-deleted, not a deactivated account. It is
   gated by `tenant-admins.update` (`TenantAdminController.php:37`). A blocked/deactivated admin
   and a self-deleted admin are two independent states, each with its own action; do not merge
   their UI.
4. **The list resource is not restricted by a separate `Base…Resource`; it is restricted by
   unselected SQL columns.** `TenantAdminController::indexSelected()` omits `username`, `phone`,
   `created_at`, `updated_at`, and every verification/audit timestamp; the same
   `TenantAdminResource` still declares those keys, so they arrive as `null` rather than being
   absent. Never treat a `null` `created_at`/`phone` on a list row as "no data" — refetch the
   detail record instead.
5. **`profile` never loads on either surface of this feature.** Neither `indexWith()` (`['role']`)
   nor `showWith()` (`['role', 'address']`) includes `profile`, so `TenantAdminResource.profile` is
   always the Laravel "missing" marker. This is by design — profile/gender belong to the tenant
   self-service surface, out of scope here.
6. **There is no export status or download route, and no import-validate status route, anywhere in
   this module.** `Modules/TenantAdmin/routes/admin-api.php:8-24` declares only `POST /export`,
   `POST /import`, and `POST /import/validate` — compare to the Admin module's `admin-api.php:51-57`,
   which additionally declares `GET /export/{job}/status`, `GET /export/{job}/download`, and
   `GET /import/validate/{job}/status`. `ExportTenantAdminsJob` writes its workbook to local
   storage (`tenant_admin_exports/{job_id}/…xlsx`) with **no HTTP surface that ever exposes that
   path** (`ExportTenantAdminsJob.php:46-57`, verified no controller method or route references
   job status/download anywhere under `Modules/TenantAdmin/`). **This means the export button
   cannot be built as an async-job-with-polling widget for this feature** — see Known Limitations.
   Import-validate, by contrast, needs no status route because it is synchronous (Constraint 8).
7. **Export dispatch is HTTP `200`, not `202`.** `handleExport()` routes through the same
   `successResponse($data, $message)` call used for every other message-only write in this
   codebase, which defaults to `200` (`ApiResponseTrait.php:17`). Do not special-case a `202`
   check for this endpoint.
8. **Import-validate is synchronous, not a dispatched job.** `TenantAdminService::validateImport()`
   runs `Excel::import()` inline inside the request and returns the parsed preview in the same
   response body (`TenantAdminService.php:330-359`) — there is no `job_id` worth polling, unlike
   Admins' async validate-then-poll flow. The real import (`POST /import`) *is* dispatched to the
   `imports` queue and remains fire-and-forget with no status route, exactly like Admins'
   constraint 9.
9. **`GET /tenant-admins/list-dropdown` requires `tenant-admins.show`.** Unlike Admins' equivalent
   (auth-only), `TenantAdminController.php:35` includes `listDropdown` in the
   `permission:tenant-admins.show` group. An operator who can create but cannot list tenant admins
   cannot use this dropdown.
10. **The role picker (`GET /tenant-roles/all`, `TenantRoleController::getAllWithoutPagination()`)
    does not filter by tenant.** Its filters array is hardcoded to `['search']`
    (`TenantRoleController.php:88-101`); `tenantId` is silently dropped even though it is a valid
    filter on the *paginated* `GET /tenant-roles` list (`indexFilters()` inherits the
    `BaseController` default, which includes `tenantId`, and `TenantRoleFilter::tenantId()` does
    apply it — `TenantRoleFilter.php:23-26`). **Use `GET /tenant-roles?tenantId={id}&per_page=100`
    for the role picker, never `GET /tenant-roles/all`**, or the create/edit form will offer roles
    belonging to every tenant, and the server-side `role_id` ↔ `tenant_id` correlation check
    (Validation Rules) will then reject most of what it lists. Both routes require
    `tenant-roles.show` — an operator with `tenant-admins.create` but not `tenant-roles.show`
    cannot populate the picker at all (no auth-only dropdown exists for tenant roles, unlike
    Admins' `/roles/list-dropdown`).
11. **`username` has no server-side auto-generation.** Do not port Admins' "omit on blank → server
    generates one" behavior; `StoreTenantAdminRequest` simply allows `username` to be
    `nullable`, so leaving it blank persists `null`, not a generated value.
12. **`tenant_id` is a required, resend-every-time field on both create and update** — the create
    form must collect it via `<app-tenant-select>` (plan.md §5.2) and the edit form must resubmit
    the admin's existing tenant unless a genuine cross-tenant reassignment is intended (server
    re-validates `role_id` against whatever `tenant_id` arrives, so changing `tenant_id` without
    changing `role_id` on submit will 422).
13. **Address is a single nested 1:1 object, not a list.** `tenant_admin_addresses` enforces
    `unique(admin_id)` at the DB level and the model exposes `address(): HasOne`
    (`TenantAdmin.php:146-149`); the payload key is `address` (singular object), never an array.
14. **Writes are message-only.** Create (`201`)/update/delete/deactivate/restore return no `data`
    key via `BaseController::handleStore/handleUpdate/handleDestroy`
    (`BaseController.php:211-248`); an `undefined` result is success.
15. **No `X-Tenant-ID`, ever.** Consistent with plan.md §5.1.3 — cross-tenant capability here comes
    entirely from body/query fields, never a header.
16. **Gating is UX only.** Every control is behind `*appHasPermission`; the server re-checks.

## Error Handling

| Status | Where it occurs                          | Rendering                                                                                     |
| ------ | ----------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                  | Field-level mapping (`tenant_id`, `role_id`, `name`, `username`, `email`, `phone`, `password`, `birth_date`, `is_active`, `blocked`, `address.*`) |
| `404`  | unknown id (show/update/destroy/deactivate/restore-account); `handleNotFoundException` also catches `ModelNotFoundException` from `findOrFail` | Not-found state or toast; never a logout |
| `400`  | zero-match export (`estimated_count: 0`, no `job_id`); import/import-validate failure envelopes (`handleImportResult` on `success: false`) | Message shown; export starts no polling because there is nothing to poll (Constraint 6) |
| `429`  | throttled requests                        | Cooldown with retry affordance                                                                  |

Never happens here: a 403 anywhere in this controller (no privilege-refusal exceptions are thrown
by `TenantAdminService`/`TenantAdminRepository` the way `AdminService` throws
`AdminPrivilegeDeniedException`); a session-ending redirect on 404; an export "ready to download"
state (Constraint 6 makes this state unreachable for this feature).

## Screen States

| Screen              | States |
| --------------------- | -------- |
| Tenant Admin list     | loading · error + retry · ready: table (identity cell = avatar/initials + name, email, role, active chip, blocked chip, owning-tenant column per plan.md §5.2, actions) · filtered-empty (search/tenantId/roleId/isActive/blocked/deletedByUser active → clear filters) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each gated; "All tenants" badge when `tenantId` is unset (§5.2) |
| Tenant Admin form     | loading (edit) · error + retry · not-found · ready: `<app-tenant-select>` drives the role picker's `tenantId` filter (Constraint 10), avatar picker (15000 KB ceiling, not 5000), optional address sub-form, password optional on edit · unsaved-changes confirm |
| Tenant Admin detail   | loading · error + retry · not-found · ready: identity header (full fields — this is the only place `phone`/`username`/`created_at`/`updated_at` are trustworthy per Constraint 4), owning tenant, role, address block, sign-in history section; `profile` never renders (Constraint 5) |
| Export button          | **cannot reach a "ready/download" phase** for this feature (Constraint 6) — realistic phases are `starting` → dispatched-confirmation (job id shown, no polling) · zero-match `400` message · 429 cooldown. Do not wire the shared `export-job.service.ts` polling state machine here without a status route to poll — see Known Limitations |
| Import dialog          | file rejected locally (extension/size) · **validate is synchronous** — the defensive preview renders directly from the dispatch response, no polling phase (Constraint 8) · real import dispatch confirmation ("processing in the background", no status route) · dispatch failure surfaced |

## i18n and RTL

- Strings from `public/i18n/{en,ar}.json` under a `tenantAdmins` tree (mirrors `admins`), plus the
  shared `filters`, `table`, `paginator`, `validation` trees.
- Phone numbers wrapped in `<bdi dir="ltr">` (same LTR-isolation need as admins.md).
- `birth_date` is a date-only ISO string; pin `UTC` on display exactly as admins.md does.
- Address fields (`label`, `address`) are free text and should flow with document direction, not be
  forced LTR.
- Logical CSS properties throughout; verified pattern carried over from roles.md/admins.md.

## Shared Building Blocks

Reuses `data-table`, `filter-bar`, `entity-select`, `not-found-state` from roles.md, and
`import-dialog` from admins.md (validate is synchronous here, so the dialog's polling branch never
activates — it should render the preview the instant the dispatch call resolves). Adds/consumes
`<app-tenant-select>` (plan.md §5.2, fed by `GET /tenants/list-dropdown`) as both the list filter
and the create/edit form's tenant field, and drives the role picker's `tenantId` query param per
Constraint 10. **Does not fully reuse `export-button`/`export-job.service.ts`** as designed for
Admins — that component assumes a pollable job; this feature's export has no status/download route
to poll (Constraint 6), so either a reduced "dispatched, check back later" variant or a backend fix
is required before the shared component applies unmodified.

## Verification

No frontend test suite exists yet for this feature (no `src/app/features/tenant-admins/` found in
the repo at documentation time). When written, tests should assert, at minimum:
- `tenant-admins-api.service.spec.ts`: path/verb per the Endpoints table; `/deactivate` is
  documented and tested as a **toggle** (state after two consecutive calls returns to the original,
  not "stays deactivated"); `/restore-account` only ever clears `deleted_by_user_at` and never
  touches `is_active`; export dispatch is parsed as `200` with `data.job_id`/`data.estimated_count`
  and the service does **not** attempt to start polling (no status endpoint exists); import-validate
  response is parsed as an immediate preview, not a job handle.
- `tenant-admin-list.component.spec.ts`: list rows never render `phone`/`username`/`created_at`
  from the list payload (Constraint 4) — the columns that show them must be fed from a
  supplementary detail fetch or omitted; owning-tenant column present per plan.md §5.2; the
  deactivate action confirms and refetches rather than optimistically flipping a switch (Constraint 1).
- `tenant-admin-form.component.spec.ts`: role picker requests `GET /tenant-roles?tenantId=…`, never
  `GET /tenant-roles/all` (Constraint 10); avatar rejected above 15000 KB, not 5000 KB; `address`
  sub-form omitted entirely (not sent as `{}`) when the operator leaves every address field blank.

## Known Limitations and Open Questions

- **Export is effectively non-functional for this feature as currently specified.** The dispatch
  endpoint exists and queues real work (`ExportTenantAdminsJob` writes a real `.xlsx` to local
  storage), but nothing in `Modules/TenantAdmin/routes/admin-api.php` or any controller exposes a
  way to check job status or download the result — contrast directly with the Admin module's three
  extra routes. Either the backend needs the same `export/{job}/status` +
  `export/{job}/download` pair added (matching plan.md §6.5 Pattern A, which lists Tenant Admins as
  an async-job feature), or the frontend must ship a reduced UX that tells the operator the export
  was queued with no in-app way to retrieve it. This should be raised with the backend team before
  building the export button.
- **Role picker/tenant correlation is easy to get wrong** (Constraint 10) — `GET /tenant-roles/all`
  looks like the natural "give me a flat list for a dropdown" endpoint (it mirrors roles.md's
  `/roles/list`) but silently ignores `tenantId`. This is worth a backend fix (accept `tenantId` in
  `getAllWithoutPagination()`) rather than working around it forever on the frontend.
- **The single toggle-only deactivate action is a UX risk** (Constraint 1) — recommend, as a
  backend follow-up, splitting `/deactivate` into idempotent `/deactivate` and `/reactivate`
  routes the way the Admin module already does, rather than shipping a "confirm, then refetch"
  workaround indefinitely.
- **No client-side birth-date-before-today check** — same gap admins.md flags (D-equivalent): the
  backend enforces `before:today` but nothing in the request layer suggests a matching Angular
  validator exists yet; flag when the form is actually built.
- **`username` uniqueness is per-tenant, not global** — two different tenants may have admins with
  the same `username`; the picker/search UX should make the owning tenant visible whenever a
  username-like value is shown, to avoid an operator assuming uniqueness that doesn't exist.
