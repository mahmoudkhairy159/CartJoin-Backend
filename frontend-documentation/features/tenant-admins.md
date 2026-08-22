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
| Export status               | `GET`    | `/tenant-admins/export/{job}/status` | `tenant-admins.export`   | `getExportStatus(jobId)`       |
| Download export             | `GET`    | `/tenant-admins/export/{job}/download` | `tenant-admins.export` | `downloadExport(jobId)`        |
| Import                      | `POST`   | `/tenant-admins/import`              | `tenant-admins.import`   | `startImport(payload)`         |
| Import validation (dry-run) | `POST`   | `/tenant-admins/import/validate`     | `tenant-admins.import`   | `startImportValidation(payload)` |
| Import-validation status    | `GET`    | `/tenant-admins/import/validate/{job}/status` | `tenant-admins.import` | `getImportValidationStatus(jobId)` |

The export and validation-preview flows use the shared queued-job polling pattern. Keep the
literal `export/...` and `import/validate/...` paths; do not treat `export` or `import` as an id.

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

`TenantAdminListItem` (the lean `BaseTenantAdminResource` list shape) and `TenantAdmin` (the full
detail shape),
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
`TenantAdminFilter.php:9-57`. Sorting accepts `sortBy` / `sortDirection` or the snake_case aliases
`sort_by` / `sort_direction`; this controller inherits the allowlist `id`, `created_at`, and
`updated_at` from `BaseController`.

List rows deliberately use `BaseTenantAdminResource`, backed by a matching selected-column set.
Each row contains `id`, `tenant_id`, `role_id`, `name`, `email`, `image_url`, `is_active`,
`blocked`, `is_owner`, `deleted_by_user_at`, `created_at`, `updated_at`, plus the loaded `role` and
`tenant` summaries. `username`, `phone`, and `birth_date` are absent: username and phone are
detail-only for privacy, while birth date is not part of the list contract. The row action menu
must use `deleted_by_user_at` to choose Restore versus Deactivate. `address` and `profile` are not
eager-loaded on the list and remain absent.

**Detail** (`GET /tenant-admins/{id}`, `showWith(): ['role', 'address']`,
`TenantAdminController.php:75-78`): full `TenantAdminResource` with real values for every field,
plus loaded `role` and `address`. `profile` is **never** loaded here either (not in `showWith()`)
and is always absent, even though `TenantAdminResource` declares a `profile` key.

### Export / import

Export dispatch returns **`202 Accepted`** with `{ success: true, statusCode: 202, data: {
job_id, status: "QUEUED", estimated_count }, message }`. Poll
`GET /tenant-admins/export/{job}/status`; on `COMPLETED`, the status payload includes `row_count`
and `expires_at`, and the download route streams the XLSX. A zero-row export still returns `400`
with `estimated_count: 0` and no job id.

The real import (`POST /import`) remains a fire-and-forget `200` dispatch. Admin-surface import
validation is now queued: `POST /import/validate` returns `{ job_id, status: "QUEUED",
file_name, file_size }`, then `GET /import/validate/{job}/status` returns `preview` when completed.
Status values are name strings: `QUEUED`, `PROCESSING`, `COMPLETED`, `FAILED`, `EXPIRED`.
Tracking rows are requester-scoped, so one platform admin cannot poll or download another's job.
When `expires_at` passes, status reports `EXPIRED`, the artifact is removed, and download returns
404; the UI must offer a re-run instead of a dead link.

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
4. **List and detail resources are intentionally different.** The list uses
   `BaseTenantAdminResource`: `username`, `phone`, and `birth_date` are absent, while
   `deleted_by_user_at`, `is_owner`, `created_at`, and `updated_at` are loaded and emitted.
   `TenantAdminResource` keeps username, phone, birth date, verification fields, and sign-in
   history for `GET /tenant-admins/{id}` only.
5. **`profile` never loads on either surface of this feature.** Neither `indexWith()` (`['role']`)
   nor `showWith()` (`['role', 'address']`) includes `profile`, so `TenantAdminResource.profile` is
   always the Laravel "missing" marker. This is by design — profile/gender belong to the tenant
   self-service surface, out of scope here.
6. **Export and import-preview tracking are platform-admin-owner-scoped.** The tracking row stores
   `requester_id`, and both status/download lookups require it to equal the authenticated
   `admin-api` id. Treat an unowned id exactly like an unknown id and never surface its state.
7. **Export dispatch is HTTP `202 Accepted`.** The body status and envelope `statusCode` are both
   significant: `data.status` is the enum name `QUEUED`, while `statusCode` is `202`. Begin polling
   only after this response; a zero-match export is still a `400` and has no job id.
8. **Admin import-validate is a queued preview.** It returns a job handle, not immediate stats;
   poll `/tenant-admins/import/validate/{job}/status` until `COMPLETED`, then read `data.preview`.
   The real import remains fire-and-forget and intentionally has no status endpoint.
9. **`GET /tenant-admins/list-dropdown` requires `tenant-admins.show`.** Unlike Admins' equivalent
   (auth-only), `TenantAdminController.php:35` includes `listDropdown` in the
   `permission:tenant-admins.show` group. An operator who can create but cannot list tenant admins
   cannot use this dropdown.
10. **The role picker is `GET /tenant-roles/all?tenantId={id}`.** The unpaged endpoint accepts
    `tenantId`, applies `TenantRoleFilter::tenantId()`, and returns the lean base-role shape without
    timestamps or translations. It still requires `tenant-roles.show`; an operator with
    `tenant-admins.create` but not `tenant-roles.show` cannot populate the picker.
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
| `400`  | zero-match export (`estimated_count: 0`, no `job_id`); import/import-validate failure envelopes; unknown/unowned status job | Message shown; do not start or continue polling |
| `404`  | unknown/unowned/unfinished/expired export download | Never expose a file; offer re-run when expired |
| `429`  | throttled requests                        | Cooldown with retry affordance                                                                  |

Never happens here: a privilege-refusal exception from `TenantAdminService`/`TenantAdminRepository`
like `AdminPrivilegeDeniedException`; a session-ending redirect on 404. Middleware can still
return 403 when the operator lacks the required `tenant-admins.export`/`.import` permission.

## Screen States

| Screen              | States |
| --------------------- | -------- |
| Tenant Admin list     | loading · error + retry · ready: table (identity cell = avatar/initials + name, email, role, active chip, blocked chip, owning-tenant column per plan.md §5.2, actions) · filtered-empty (search/tenantId/roleId/isActive/blocked/deletedByUser active → clear filters) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each gated; "All tenants" badge when `tenantId` is unset (§5.2) |
| Tenant Admin form     | loading (edit) · error + retry · not-found · ready: `<app-tenant-select>` drives the role picker's `tenantId` filter (Constraint 10), avatar picker (15000 KB ceiling, not 5000), optional address sub-form, password optional on edit · unsaved-changes confirm |
| Tenant Admin detail   | loading · error + retry · not-found · ready: identity header (full fields, including detail-only `phone`/`username`/`birth_date`), owning tenant, role, address block, sign-in history section; `profile` never renders (Constraint 5) |
| Export button          | starting → queued/polling (`QUEUED`/`PROCESSING`) → ready/download (`COMPLETED`) · failed (`FAILED`, show error) · expired (`EXPIRED`, offer re-run) · zero-match `400` · 429 cooldown |
| Import dialog          | file rejected locally (extension/size) · validation queued/polling → preview on `COMPLETED` · failed/expired re-run · real import dispatch confirmation (no real-import status route) |

## i18n and RTL

- Strings from `public/i18n/{en,ar}.json` under a `tenantAdmins` tree (mirrors `admins`), plus the
  shared `filters`, `table`, `paginator`, `validation` trees.
- Phone numbers wrapped in `<bdi dir="ltr">` (same LTR-isolation need as admins.md).
- `birth_date` is a date-only ISO string; pin `UTC` on display exactly as admins.md does.
- Address fields (`label`, `address`) are free text and should flow with document direction, not be
  forced LTR.
- Logical CSS properties throughout; verified pattern carried over from roles.md/admins.md.

## Shared Building Blocks

Reuses `data-table`, `filter-bar`, `entity-select`, `not-found-state`, the shared queued
`export-button`/`export-job.service.ts`, and `import-dialog` from admins.md. The import dialog's
polling branch resolves the preview from the completed status payload. Adds/consumes
`<app-tenant-select>` (plan.md §5.2, fed by `GET /tenants/list-dropdown`) as both the list filter
and the create/edit form's tenant field, and drives the role picker's `tenantId` query param per
Constraint 10.

## Verification

No frontend test suite exists yet for this feature (no `src/app/features/tenant-admins/` found in
the repo at documentation time). When written, tests should assert, at minimum:
- `tenant-admins-api.service.spec.ts`: path/verb per the Endpoints table; `/deactivate` is
  documented and tested as a **toggle** (state after two consecutive calls returns to the original,
  not "stays deactivated"); `/restore-account` only ever clears `deleted_by_user_at` and never
  touches `is_active`; export dispatch is parsed as `202` with `data.job_id`, `data.status`, and
  `data.estimated_count`; both status routes poll name-string states; completed export downloads;
  completed validation reads `data.preview`; `EXPIRED` offers a re-run and never downloads.
- `tenant-admin-list.component.spec.ts`: list rows include `deleted_by_user_at`, `is_owner`, and
  timestamps but never `phone`/`username`/`birth_date`; the row action switches to Restore when
  `deleted_by_user_at` is non-null; owning-tenant column present per plan.md §5.2; the deactivate
  action confirms and refetches rather than optimistically flipping a switch (Constraint 1).
- `tenant-admin-form.component.spec.ts`: role picker requests
  `GET /tenant-roles/all?tenantId=…` (Constraint 10); avatar rejected above 15000 KB, not 5000 KB; `address`
  sub-form omitted entirely (not sent as `{}`) when the operator leaves every address field blank.

## Known Limitations and Open Questions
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
