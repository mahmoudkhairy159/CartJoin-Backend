# Users — Platform

## Implementation status

**Implemented** (`src/app/features/users/`). Everything below in Endpoints / Payloads / Validation /
Constraints is the verified contract the implementation follows; this section records the as-built
frontend decisions on top of it:

- **Routes** — `users.routes.ts` builds the four canonical routes through `createCrudRoutes()`
  (`/users`, `/users/new`, `/users/:id`, `/users/:id/edit`), registered in `app.routes.ts` behind
  `permissionGuard` with `users.show`. Sidebar entry lives in the **Platform** group
  (`nav.config.ts`), gated by `users.show` — per the master plan's §3 nav map, which lists Users
  under Platform.
- **API layer** — `services/users-api.service.ts` extends `CrudApiService<User>` with
  `toggleActiveVerb: 'POST'` (route file declares `POST /{id}/toggle-is-active`) and the shared
  spreadsheet import validator (`xlsx/xls/csv`, 10 MB — `shared/validators/spreadsheet-import.validator.ts`,
  aliased per feature so no copy can drift). `listByTenant()` drops `tenantId` (it is the path
  segment) and never forwards `sortBy`/`sortDirection` — `indexTenantUsers()` does not read them.
  `startExport()` sends only `search`/`tenantId`/`blocked`/`verified` — the filter-method names —
  so the workbook matches the screen without paging noise. Writes are message-only envelopes:
  `undefined` results are success.
- **List screen** — exposes **search, tenant, blocked, verified** filters only. `createdBetween`,
  `createdBy`, and `updatedBy` are reachable per Constraints §3 but have no filter-bar primitive in
  this app and stay unused (documented decision, not an oversight). **No `isActive` filter exists**
  (Constraints §3). Columns: id, identity (avatar + name + username), email, phone, tenant,
  active chip, blocked chip, created (locale-formatted), actions. Toolbar: export + import +
  create, each gated by its own key; the import dialog is handed `users.import.*` copy and the
  users' own file validator rather than falling back to the admins defaults. Sorting:
  `id`/`created_at`/`updated_at` via the filter-bar sort select.
- **Row/detail actions** — `toggle-is-active` backs a single confirm-guarded **"Toggle active
  state"** action (never a labelled deactivate — the endpoint flips `1 ⇄ 0` and a double-click
  would reverse it, per the toggle note under Endpoints). `restore-account` renders only on rows
  carrying `deleted_by_user_at`. Delete is a destructive confirm and navigates back to the
  tenant-scoped list. All three are shared by list and detail through `user-actions.ts`.
- **Form** — groups fields into Identity (tenant, name, email, phone, username) and Account &
  security (password pair, is_active, blocked) Tagus fieldsets, avatar on top. Mode differences
  mirrored client-side: name is required 6–256 on create but optional 3–255 on update (distinct
  minlength messages per mode); **username is read-only on edit** with an explanatory hint (the
  update request has no `username` rule — it is dropped server-side); a typed username is bounded
  6–256 per `StoreUserRequest` while blank stays valid and is omitted on create so the observer
  generates one; password required on create, optional-but-validated on edit once typed. The
  tenant picker seeds from `?tenantId=` when arriving from a filtered list. Transport follows the
  shared `toRequestBody()` rule: JSON unless an image rides along, and image-bearing updates go as
  `POST` + `_method=PUT` multipart. Avatar rules: jpg/jpeg/png/gif (no svg), 10 MB
  (`shared/validators/user.validators.ts`) — users are the only resource that accepts gif and
  rejects svg, so the form passes its own `accept` list to `app-avatar-field` instead of
  inheriting the admin default.
- **Detail screen** — header chips (active, blocked, verified, self-deleted when present) and
  four info cards: Account (name, username, email, phone, preferred language, registered from),
  Tenant, Sign-in activity (last/failed sign-ins, attempts, verified_at, deleted_by_user_at),
  and Timeline (created/updated, plus `created_by`/`updated_by` rows rendered only if the backend
  ever eager-loads them — today it does not). `preferable_language` maps `en`/`ar` through the
  appearance labels and falls back to the raw code. List and detail parse the same row shape
  (Constraints §1) — no separate "detail adds fields" assumption. Both screens read their chip
  copy from `user-status-labels.ts` through `translatedComputed()`, so the two can never disagree
  and both survive a runtime language switch.
- **i18n** — full `users.*` tree in `public/i18n/{en,ar}.json` plus `nav.users`; phone/email wrap
  in `<bdi dir="ltr">` on list and detail.
- **Tests** — `users-api.service.spec.ts` (paths + verbs + payload shaping against the route
  file), `user-actions.spec.ts`, `users.routes.spec.ts`, and list/form/detail component specs
  (states, permission gating, mode-different validators, 422 mapping, avatar boundaries,
  unsaved-changes). `nav.config.spec.ts` asserts the Platform → Users placement.

## Scope

Customer/end-user account management for the `admin-api` guard. A **User** here is a shopper
account (`Modules\User\App\Models\User`), not an administrator, tenant admin, or vendor admin —
those are separate features (`admins.md`, and the Tenant/Vendor admin features). Screens cover
list, create, edit, detail, the single active-status toggle, account restoration, and the
async export/import workflow. Users are platform operators holding `users.*` permissions.

Unlike Admins and Roles, this resource is **cross-tenant by design** (plan.md §5): platform admins
create and browse user accounts across every tenant, so `tenant_id` is a legitimate required field
on both create and update, and `tenantId` is a legitimate list/export filter. No request carries
`X-Tenant-ID` — that header belongs to the vendor and storefront surfaces, never this one.

Backend authority: `Modules/User/routes/admin-api.php`,
`Modules/User/App/Http/Controllers/Admin/UserController.php`,
`Modules/User/App/Http/Requests/Admin/User/{Store,Update,Import}UserRequest.php`,
`Modules/User/App/resources/Admin/User/*`, `Modules/User/App/Models/User.php`,
`Modules/User/App/Filters/UserFilter.php`, `Modules/User/config/acl.php`. Backend-side spec:
`specs/029-user-audit/`. **No frontend spec folder for this feature exists in this backend repo**
(unlike `specs/002-administration-roles-admins/` referenced by `admins.md`/`roles.md`, which lives
in the separate Angular frontend repository) — flagged as an open item below.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/User/routes/admin-api.php:17-43` · Middleware: `UserController.php:39-45`

| Operation                | Method   | Path                                    | Permission middleware | Frontend method                    |
| ------------------------ | -------- | ---------------------------------------- | ---------------------- | ----------------------------------- |
| List users               | `GET`    | `/users`                                 | `users.show`            | `list(query)`                       |
| User dropdown            | `GET`    | `/users/list-dropdown`                   | auth only               | `listDropdown(search?)`             |
| Tenant's users           | `GET`    | `/users/tenant/{tenantId}`               | `users.show`            | `listByTenant(tenantId, query)`     |
| Show user                | `GET`    | `/users/{id}`                            | `users.show`            | `show(id)`                          |
| Create user              | `POST`   | `/users`                                 | `users.create`          | `create(payload)`                   |
| Update user              | `PUT` or `POST`+spoof | `/users/{id}`               | `users.update`          | `update(id, payload)`               |
| Delete user              | `DELETE` | `/users/{id}`                            | `users.destroy`         | `destroy(id)`                       |
| Toggle active status     | `POST`   | `/users/{id}/toggle-is-active`           | **`users.update`**      | `toggleIsActive(id)`                |
| Restore account          | `POST`   | `/users/{id}/restore-account`            | **`users.update`**      | `restoreAccount(id)`                |
| Start export             | `POST`   | `/users/export`                          | `users.export`          | `startExport(filters)`              |
| Export status             | `GET`    | `/users/export/{job}/status`             | `users.export`          | `exportStatus(jobId)`               |
| Export download           | `GET`    | `/users/export/{job}/download`           | `users.export`          | `downloadExport(jobId)` (blob)      |
| Import                    | `POST`   | `/users/import`                          | `users.import`          | `startImport(payload)`              |
| Import validation         | `POST`   | `/users/import/validate`                 | `users.import`          | `startImportValidation(payload)`    |
| Import validation status  | `GET`    | `/users/import/validate/{job}/status`    | `users.import`          | `importValidationStatus(jobId)`     |

- **There is no `users.toggle` permission key and no `users.restore` key.** Both `toggle-is-active`
  and `restore-account` are gated by `users.update` (`UserController.php:42`). `config/acl.php`
  only defines six keys for this resource: `users.show`, `users.create`, `users.update`,
  `users.destroy`, `users.export`, `users.import` — never invent a seventh.
- **`toggle-is-active` is not idempotent** — `UserRepository::toggleIsActive()` flips `1 ⇄ 0`
  (`UserRepository.php:86-95`), the same non-idempotent shape as Admins' `toggle-status`. It must
  never back a labelled "deactivate" control; a double-click would reactivate the account.
- **`restore-account` does not undo the admin `DELETE`.** `DELETE /users/{id}` is a genuine,
  irreversible hard delete (`CustomBaseRepository::deleteOne()` calls Eloquent `delete()` inside a
  transaction — `CustomBaseRepository.php:138-158`; the User model has no `SoftDeletes` trait).
  `restore-account` instead reverses a **customer's own self-delete request**
  (`users.deleted_by_user_at`, set only by the `user-api` guard's
  `UserService::deleteUserAccount()`), via `UserRepository::restoreUserAccount()`, which explicitly
  bypasses the model's default `NotSelfDeletedScope` (`UserRepository.php:225-231`). Do not offer
  "restore" as an undo path for the delete button — there is nothing to restore after a hard delete.
- **`/users/list-dropdown` sits outside the permission middleware** (`UserController.php:40`
  applies `users.show` only to `index`/`indexTenantUsers`/`show`) — an actor with `users.create`
  but not `users.show` can still populate a user picker.
- **`/users/tenant/{tenantId}` (`indexTenantUsers`) has no obvious screen consumer in this
  breakdown** and, unlike `/users/list-dropdown`, it **is** gated by `users.show`. It bypasses
  `handleIndex()` entirely (custom controller method, `UserController.php:105-119`) and does not
  support `sortBy`/`sortDirection` (see Constraints). Flagged as an open question — a plausible
  consumer is a "Users" tab on the Tenant detail screen, but that is not verified against any
  screen list.
- **The real import is fire-and-forget**, exactly like Admins: `POST /users/import` returns a job
  id with no status route (only `import/validate/{job}/status` exists).
- **`GET /users` supports server-side sorting** — a real difference from Admins/Roles. See
  Constraints §4.

## Screens

Sidebar group **Platform → Users** (plan.md §3.4, alongside Admins and Roles). All routes
lazy-loaded; guard failure redirects to `/forbidden` and never ends the session.

| Route             | Screen      | Route permission | Other guards          |
| ------------------ | ----------- | ----------------- | ---------------------- |
| `/users`          | User list  | `users.show`       | —                       |
| `/users/new`      | Create form | `users.create`     | `unsavedChangesGuard`  |
| `/users/:id`      | Detail      | `users.show`       | —                       |
| `/users/:id/edit` | Edit form   | `users.update`     | `unsavedChangesGuard`  |

The create/edit forms include a **tenant picker** (`<app-tenant-select>`, `GET
/tenants/list-dropdown`, plan.md §5.2) — this is the one CRUD form in the "Platform" nav group that
collects `tenant_id`, since Admins and Roles are platform-scoped and never do. The list carries a
tenant filter and a visible owning-tenant column per row, per plan.md §5.2.

## Models

`User` (detail) and the list row are **the same shape** — see Constraints §1; there is no
`BaseUserResource`/`UserResource` field split the way Admins trims `last_login_at` etc. for the
list. `UserCreatePayload` / `UserUpdatePayload` / `ImportUsersPayload` (writes), `UserListQuery`
(filters + sort), and the job models `ExportJobDispatch`, `ExportJobStatusResponse`,
`ImportDispatch`, `ImportPreviewDispatch`, `ExportJobStatus` (reusing the same shapes documented in
`admins.md`, backed here by `UserExportJobStatus`: `QUEUED=1`, `PROCESSING=2`, `COMPLETED=3`,
`FAILED=4`, `EXPIRED=5` — int-backed in PHP, but **the wire value is the enum name string**, see
Constraints §7). `preferable_language` arrives as a plain locale-code string (e.g. `"en"`) — the
model casts an internal int-backed `PreferredLanguageEnum` through `PreferredLanguageCast` before
it ever reaches the API Resource, so the frontend never sees an integer here (Known Limitations
notes a stale doc claim to the contrary).

## Payload and Response Shapes

### Write transport — the same multipart exception as Admins

| Scenario              | Request                                        | Body                 | Why                                                                                                                                            |
| ---------------------- | ----------------------------------------------- | --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| Create, no image      | `POST /users`                                  | JSON                 | Default transport                                                                                                                                |
| Create, with image    | `POST /users`                                  | `multipart/form-data` (`image` appended) | Only multipart carries files                                                                                                    |
| Update, no image      | `PUT /users/{id}`                              | JSON                 | The route's declared verb                                                                                                                        |
| Update, with image    | `POST /users/{id}` + `_method=PUT` in the form data | `multipart/form-data` | Same PHP behavior as Admins: a `PUT` body does not populate `$_FILES`, so an avatar sent on a real `PUT` would be silently dropped while every other field saves. Spoof `POST` + `_method=PUT`. |

`image` accepts `jpg,jpeg,png,gif` only (**no `svg`**, unlike Admins), max `10240` KB = 10 MB
(**not** Admins' 5 MB) — `StoreUserRequest.php:46`, `UpdateUserRequest.php:46`.

### Create payload (JSON form)

```jsonc
{
  "name": "Jane Doe",
  "username": "jane_doe",           // OMITTED entirely when blank — UserObserver generates one
  "email": "jane@example.com",      // nullable; sending "" is normalized to null server-side
  "phone": "+201234567890",
  "is_active": 1,                   // required, numeric 0|1
  "blocked": 0,                     // required, numeric 0|1
  "tenant_id": 4,                   // required — see Constraints §2
  "password": "Str0ng!Pass",
  "password_confirmation": "Str0ng!Pass"
}
```

`image` is appended as a `FormData` entry (field name exactly `image`) only when a file was
chosen. Uniqueness for `username`/`email`/`phone` is checked **per `tenant_id`**
(`StoreUserRequest.php:25-34`: `Rule::unique('users', 'username')->where('tenant_id', $tenantId)`
etc.), matching the composite unique indexes on the `users` table
(`users_tenant_username_unique`, `users_tenant_email_unique`, `users_tenant_phone_unique`,
`users_tenant_normalized_phone_unique` — `Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:83-86`).
Changing the tenant picker on the create form therefore changes which existing accounts collide.

### Update payload

Same shape minus `password`/`password_confirmation` when unchanged (both nullable on update) and
minus `username` — **`username` has no rule at all in `UpdateUserRequest`** (commented out at
`UpdateUserRequest.php:29`), so `$request->validated()` never contains it regardless of what the
client sends; it is silently dropped, not persisted. `tenant_id` is still **required** on update
(`UpdateUserRequest.php:47`) — moving a user to a different tenant re-runs the same tenant-scoped
uniqueness checks against the new tenant.

### List query and response

Query: `page`, `per_page` (snake_case, default 10), plus `sortBy`/`sort_by` and
`sortDirection`/`sort_direction` (see Constraints §4), plus the filters actually reachable from
`GET /users` — **`search`, `blocked`, `tenantId`, `verified`, `createdBetween`, `createdBy`,
`updatedBy`** (camelCase; `BaseController::indexFilters()`, not overridden by `UserController`).
**`isActive` is not reachable on this endpoint at all** despite `UserFilter` implementing it — see
Constraints §3. Empty filters are omitted from the query string; a `0` filter is preserved.

List row / detail row (`Paginated<User>`, identical shape — see Constraints §1): `id`, `name`,
`username`, `phone`, `email`, `is_active`, `blocked`, `tenant_id`, `deleted_by_user_at`,
`login_attempts`, `last_failed_login_at`, `verified_at`, `image_url`, `preferable_language`,
`dark_mode`, `registered_from`, `created_at`, `updated_at`, `last_login_at`, plus `created_by` /
`updated_by` (each `{id, name, email, image_url}`, only present when eager-loaded) and `tenant`
(`{id, name, email, image_url}`, only present when eager-loaded). `showWith()`/`indexWith()` both
default to `['tenant']` (not overridden), so `tenant` is present on both list and detail; `created_by`
/`updated_by` are **not** in either default eager-load list, so those two keys are absent in
practice on every response despite being in the Resource (`UserResource.php:37-52`,
`BaseController.php:55-58,124-127`).

### Export / import job payloads

Same shape and semantics as `admins.md`'s export/import section — this module reuses the
project-standard job-table pattern. Dispatch (`202`): `{ job_id, status: "QUEUED", estimated_count }`
with `status` as the **enum NAME string**. Status responses add `requested_at`, `completed_at`, and
per state `expires_at` + `row_count` (export, COMPLETED), `preview` (import-validate, COMPLETED —
the job's raw `stats_snapshot`), or `error` (FAILED). Import dispatch returns
`{ job_id, file_name, file_size }` with no status route.
(`Modules/User/App/Services/UserService.php:185-413`.)

## Validation Rules

Mirrors `StoreUserRequest` / `UpdateUserRequest`. Both request classes rely on the shared
`BaseFormRequest::failedValidation()` for the `{errors, message, statusCode: 422}` envelope — no
per-request override.

| Field                   | Create                                          | Update                                        | Notes |
| ------------------------ | ------------------------------------------------ | ------------------------------------------------ | ----- |
| `name`                  | required, string, 6–256                          | nullable, string, 3–255                          | Min length **differs** between create (6) and update (3) — `StoreUserRequest.php:28`, `UpdateUserRequest.php:28` |
| `username`               | nullable, string, 6–256, unique per `tenant_id`   | **no rule at all — never persisted**              | Omitted on create → `UserObserver::creating()` generates one (`UserObserver.php:44-66`) |
| `email`                  | nullable, valid email, unique per `tenant_id`     | sometimes, nullable, valid email, max 255, unique per `tenant_id` ignoring self | Blank string normalized to `null` before validation on both (`prepareForValidation()`) |
| `phone`                  | required, `^\+\d{10,15}$`, unique per `tenant_id` | required, same regex, unique per `tenant_id` ignoring self | Re-normalized to E.164 by `UserObserver` whenever `phone` is dirty |
| `password`               | required, 8–256, confirmed, ≥1 lower+upper+digit+symbol | nullable, same rules, confirmed when present | Same complexity regex as Admins |
| `password_confirmation`  | required, must match                             | required only if `password` present              | — |
| `is_active`              | required, integer, `in:0,1`                      | required, integer, `in:0,1`                       | Numeric, never boolean |
| `blocked`                | required, integer, `in:0,1`                      | required, integer, `in:0,1`                       | — |
| `tenant_id`              | required, integer, `exists:tenants`               | required, integer, `exists:tenants`               | The one Platform-group form field that legitimately carries a tenant identifier (plan.md §5) |
| `image`                  | nullable, file, `mimes:jpg,jpeg,png,gif`, max 10240 KB (~10 MB) | same                                | No `svg`; larger cap than Admins' 5 MB |

Import file: `ImportUsersRequest` — extension `xlsx`/`xls`/`csv`, max `10240` KB = 10 MB;
`chunk_size` optional integer 10–1000 (default 500 — `getChunkSize()`); `override` accepts
`true|false|1|0` as string or int (default `true` via `filter_var`, `getOverride()`).

## Verified Contract Constraints

1. **List and detail are the same shape.** Unlike Admins (`D-1`: list omits sign-in fields),
   `UserResource` and `BaseUserResource` are **field-identical**
   (`Modules/User/App/resources/Admin/User/UserResource.php` and `BaseUserResource.php` — both
   return the exact same 19-key array). There is nothing extra to fetch on the detail screen; do
   not port Admins' "detail-only fields" pattern here.
2. **`tenant_id` is required on both create and update** (`StoreUserRequest.php:47`,
   `UpdateUserRequest.php:47`) — this inverts the platform-scoped rule Admins/Roles follow. The
   form must always collect a tenant, and changing it on edit re-validates uniqueness against the
   new tenant.
3. **The list endpoint's filter whitelist does not match `UserFilter`'s methods — `isActive` is
   unreachable from `GET /users`.** `BaseController::indexFilters()` (not overridden by
   `UserController`) whitelists `search, status, blocked, tenantId, verified, createdBetween,
   createdBy, updatedBy, deletedBy` (`BaseController.php:42-52`). `UserFilter` implements `search,
   isActive, blocked, tenantId, verified, createdBetween, createdBy, updatedBy, deletedByUser`
   (`UserFilter.php`). The mismatches: `status` and `deletedBy` are whitelisted but no such filter
   method exists, so they are silently no-ops; `isActive` is a real filter method but is **not**
   whitelisted, so it can never reach the query from this endpoint no matter what the client sends.
   There is **no working active/inactive filter on the Users list screen** — do not build a filter
   chip for it against this endpoint.
4. **Export bypasses the whitelist entirely and can filter by `isActive`.** `UserController`
   does not override `exportFilters()`, so the base default (`return $request->all();` —
   `BaseController.php:254-257`) forwards every raw query param straight into
   `$this->userService->export($this->exportFilters(request()), ...)` →
   `UserRepository::countForExport()` → `$this->model->filter($filters)` (`CustomBaseRepository.php:179-186`).
   This means `isActive` and `deletedByUser` — unusable on the list — **do** work as export
   filters. If the export button reuses the list's current filter state, translate the list's UI
   filters into the filter-method names (`isActive`, not `status`) before sending them to
   `/users/export`, not the list's own query param names.
5. **`GET /users` supports server-side sorting — Admins/Roles do not.** `UserController::index()`
   delegates to `BaseController::handleIndex()` (`UserController.php:100-103`), which reads
   `sortBy`/`sort_by` and `sortDirection`/`sort_direction`, snake-cases and whitelists the column
   against `indexSortableColumns()` (default `['id', 'created_at', 'updated_at']`, not overridden),
   and falls back to `created_at desc` with an `id` tiebreaker for anything unrecognized
   (`BaseController.php:77-122`, `CustomBaseRepository.php:212-248`). `GET
   /users/tenant/{tenantId}` (`indexTenantUsers`) does **not** get this — it is a hand-written
   method that never reads `sortBy`/`sortDirection` at all (`UserController.php:105-119`).
6. **`username` is unvalidated (and therefore never persisted) on update.** `UpdateUserRequest`
   has no `username` key in `rules()` (commented out, `UpdateUserRequest.php:29`); Laravel's
   `validated()` only returns rule-defined keys, so sending `username` on `PUT /users/{id}` has
   no effect. On create, an omitted `username` triggers server-side generation via
   `UserObserver::creating()` — never send an empty string expecting default behavior; omit the
   key.
7. **Job status is the enum NAME string**, exactly like Admins (C4) — `UserExportJobStatus` is
   int-backed in PHP but `UserService::export()`/`showExportJob()` always serialize `$job->status->name`
   (`UserService.php:218, 258`). Parse `"COMPLETED"`, not `3`.
8. **An export matching zero users is a `400`** with message key `user::app.export.no_users_found`
   and **no job** (`UserService.php:190-196`) — same contract as Admins' `no_admins_found`.
9. **The real import is fire-and-forget** — `POST /users/import` returns `{job_id, file_name,
   file_size}` with no status route; only `import/validate/{job}/status` is pollable
   (`UserService.php:335-367` vs `374-413`). Do not poll against the real-import job id.
10. **`restore-account` reverses a customer self-delete, not the admin `DELETE`.** See the
    Endpoints bullet above — `deleted_by_user_at` is set only by the `user-api` guard's own
    `deleteUserAccount()`, which this admin surface never calls. `DELETE /users/{id}` here is a
    hard delete with no recovery path.
11. **`toggle-is-active` and `restore-account` are both gated by `users.update`**, not a dedicated
    key. Gate both controls on `users.update` in the frontend, and never invent `users.toggle` or
    `users.restore`.
12. **Writes are message-only.** Create/update/delete/toggle/restore all return an envelope with
    no `data` (`messageResponse(...)`/`handleStore` → `messageResponse(...)`); an `undefined`
    result **is** success and no returned id may be read.
13. **No `X-Tenant-ID`.** Even though `tenant_id` is a legitimate body/filter field here (§2),
    the header itself is never sent — it belongs to the vendor/storefront surfaces only.
14. **Gating is UX only.** Every control is behind `*appHasPermission` with generated keys; the
    server re-checks via `permission:` middleware.

## Error Handling

| Status | Where it occurs                          | Rendering                                                                                     |
| ------ | ------------------------------------------ | ----------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                   | Field-level mapping (`name`, `username` create-only, `email`, `phone`, `is_active`, `blocked`, `tenant_id`, `password`); unmapped keys (e.g. `image`) become the inline summary |
| `404`  | unknown id (show/update/delete), another operator's export job | Not-found state or toast; never a logout. Job ownership (`findOwnedExportJob`) presents as not-found |
| `400`  | `toggle-is-active` persistence failure, `destroy` persistence failure, `restore-account` failure, empty export (`no_users_found`) | Message shown inline/toast; for export, no polling starts. These are **not** validation errors — they carry `message` with no `errors` |
| `429`  | throttled requests (if applicable on this route group) | Cooldown with retry affordance |

Never happens here: a 403/404 ending the session (only 401 triggers renewal per plan.md §4.5), the
toggle control offered as a "deactivate" button, or a download link offered for an expired/missing
job (falls back to the same expired treatment as Admins).

## Screen States

| Screen      | States                                                                                                                                                                                                                                                                                                                                          |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| User list  | loading · error + retry · ready: table (identity cell = avatar/initials + name + username, email, phone, **tenant column** — mandatory per plan.md §5.2 — active chip, blocked chip, `created_at`, actions) · filtered-empty (`search`/`blocked`/`tenantId`/`verified`/`createdBetween`/`createdBy`/`updatedBy` active → clear filters; **no active/inactive filter chip — see Constraints §3**) · plain empty (→ create when permitted) · out-of-range page recovery · sortable `id`/`created_at`/`updated_at` columns · toolbar: export + import + create, each independently gated |
| User form  | loading (edit) · error + retry · not-found (bad id) · ready: tenant picker (required, both create and edit), avatar picker (10 MB cap, no svg), mode-aware fields (username create-only and server-generated when blank; password optional on edit), inline summary + field errors · unsaved-changes confirm |
| User detail | loading · error + retry · not-found · ready: identity header, contact/tenant/status/`created_at`/`updated_at` summary, sign-in fields (`last_login_at`, `login_attempts`, `last_failed_login_at`, `verified_at`) shown alongside everything else since list and detail share one shape (Constraints §1) — no separate "sign-in history" section is structurally required the way it is for Admins |
| Export button | phases: `starting` → `polling` → `ready` (download) · `failed` (retry) · `expired` (re-run, no download) · `timeout` (manual re-check) — identical state machine to Admins' `export-button` |
| Import dialog | file rejected locally before any request (extension/size) · validation job phases as above · preview rendered defensively as labelled key/value rows (`stats_snapshot`, shape not pinned — see Known Limitations) · import dispatch confirmation ("processing in the background") · dispatch failure surfaced |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`users`, `export`, `filters`, `table`, `paginator`,
  `validation` trees); job status labels reuse the `export.status.*` keys already established by
  Admins.
- Phone numbers wrap in `<bdi dir="ltr">` on both list and detail, same rationale as Admins (the
  leading `+` moves under RTL bidi without isolation).
- `preferable_language` is a plain locale-code string on the wire (`"en"`, `"ar"`, …) — render it
  through the same locale-name lookup used elsewhere; it is not an integer needing enum mapping
  despite the backing `PreferredLanguageEnum` being int-backed internally.
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (stacked cards under 768 px).

## Shared Building Blocks

Consumes the blocks already established by `roles.md`/`admins.md`: `data-table`, `filter-bar`,
`entity-select`, `not-found-state`, `export-button`, `import-dialog`, and
`core/api/export-job.service.ts` (same 3 s / 40-poll / terminal-stop / destroy-teardown contract).
Adds one new consumer for `<app-tenant-select>` (plan.md §5.2, `GET /tenants/list-dropdown`) as a
required **form** control, not just a list filter — the first Platform-group feature to need it on
a create/edit screen.

## Verification

- `users-api.service.spec.ts` — asserts path **and verb** for every method against the route file;
  that `isActive`/`blocked` never serialize as booleans; that a blank `username` is omitted on
  create; that `username` is never sent on update (or, if sent, is proven absent from the outgoing
  body regardless); that `tenant_id` is always present in create and update payloads; that create
  with an image posts `FormData`; that update without an image is `PUT` JSON and update with an
  image is `POST` `FormData` carrying `_method=PUT`; that message-only `undefined` results are
  treated as success; that `sortBy`/`sortDirection` are forwarded on `list()` but not on
  `listByTenant()`; that the export request translates `isActive`/`blocked` filter state into the
  filter-method names documented in Constraints §4; that the status parser accepts enum name
  strings and rejects int-backed values; that import posts are multipart and the real import never
  polls.
- `user-list.component.spec.ts` — all list states; the seven working filters URL-derived with page
  reset on change; **no `isActive` filter control wired to this endpoint**; tenant column always
  rendered; sortable column headers for `id`/`created_at`/`updated_at` only; every mutating control
  gated by its own permission; the active-state toggle routes only to `toggle-is-active`; export
  and import gated independently; empty vs filtered-empty distinction.
- `user-form.component.spec.ts` — tenant picker required on both create and edit; name min-length
  differs by mode (6 vs 3); phone/password client validation; blank username omitted on create;
  username field absent/no-op on edit; unchanged passwords omitted; 422 mapping onto
  `email`/`phone`/`tenant_id`; invalid avatar rejected before any request (extension and 10 MB
  cap, no svg); unsaved-changes reporting.
- `user-detail.component.spec.ts` — view-only actors get no mutating controls; permitted actors see
  every action including restore-account; 404 renders not-found without ending the session; no
  separate "detail adds fields" assumption (list and detail parse identically).
- `export-button.component.spec.ts` / `import-dialog.component.spec.ts` — reused unmodified from
  `admins.md`'s coverage; a Users-specific spec only needs to assert the `mode: 'async'` wiring and
  the `users_export_{job_id}.xlsx` filename convention (`UserService.php:318`).

## Known Limitations and Open Questions

- **`documentation/modules/user.md` is out of date on three points, verified against the live
  code:**
  1. Its Filters table lists `isActive` and `deletedByUser` as ordinary query params without
     noting that `GET /users` cannot reach them (only `/users/export` can) — see Constraints §3–4.
  2. It claims `preferable_language` casts via `LocaleEnum::class` directly
     (`documentation/modules/user.md:66`); the live model casts through
     `Modules\User\App\Casts\PreferredLanguageCast`, which wraps an internal int-backed
     `PreferredLanguageEnum` and only ever exposes the string locale code — the wire shape is
     unaffected, but the cited class is wrong.
  3. Its "Global identity uniqueness (intentional)" note (`documentation/modules/user.md:318`,
     also table on line 104) contradicts the actual schema: `username`/`email`/`phone`/
     `normalized_phone` are unique **per `tenant_id`** via composite indexes
     (`users_tenant_username_unique` etc.,
     `Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:83-86`), matching
     the tenant-scoped `Rule::unique()` in both FormRequests. Two different tenants can hold the
     same email. Do not build a "this email exists somewhere on the platform" cross-tenant warning
     — the backend does not enforce or expose that.
- **`GET /users/tenant/{tenantId}` has no confirmed screen consumer.** Included in the endpoint
  inventory for completeness (plan.md §10 lists it as a "notable endpoint"); a plausible use is a
  "Users" tab on the Tenant detail screen, but no such screen is specified here. Resolve before
  building it, or drop it from scope with only the service method covered by tests (mirroring how
  `admins.md` treats `/admins/list-dropdown`'s absent screen consumer).
- **No frontend feature-spec folder exists for Users in this backend repo.** `admins.md`/`roles.md`
  cite `specs/002-administration-roles-admins/`, which lives in the separate Angular frontend
  project; this document was written directly against backend source per the same verification
  standard, but there is no equivalent frontend-side spec to cross-reference here yet.
- **Import preview shape is not pinned** (same as Admins' OPEN-3) — `preview` is the job's raw
  `stats_snapshot`, whose keys no Resource defines. Render defensively.
- **Expired vs unowned export/import jobs are indistinguishable** (same as Admins' OPEN-4) — both
  present as a `400` with no differentiating code.
