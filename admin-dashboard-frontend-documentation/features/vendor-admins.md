# Vendor Admins — Marketplace

## Implementation status

Implemented in `src/app/features/vendor-admins/` with lazy CRUD routes at `/vendor-admins`,
Marketplace nav integration, cross-vendor and vendor-scoped list modes, URL-backed
`search`/`vendorId`/`roleId`/`isActive`/`isOwner` filters, JSON create/update payloads with optional
role/profile/address sections, `PUT` toggle-active, restore/delete actions, and explicit
dispatch-only export handling because the backend exposes no status/download routes.

## Scope

Platform-administrator **oversight** of vendor-organization admin accounts, via the `admin-api`
guard. This is the Platform Admin's cross-vendor view into the `VendorAdmin` module's staff
records — creating, listing, editing, deactivating, and restoring the accounts that belong to each
vendor. It is **not** the vendor-api guard's own self-service surface
(`Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php`, routes in
`Modules/VendorAdmin/routes/vendor-api.php`), which this app never authenticates as (plan.md
§3.5).

A vendor admin belongs to exactly one vendor (`vendor_id`, a global organization — **not** a
tenant) and one vendor role (`role_id`, scoped to that same vendor). Vendors themselves are
approved onto one or more tenants elsewhere (the Tenant-Vendors state machine, `vendors.md`); a
vendor admin's own record carries no `tenant_id` at all — there is no tenant-scoping concept on
this model. Screens cover list (cross-vendor and vendor-scoped), create, edit, detail, one
toggle-active action, one restore-account action, and export/import. Users are platform operators
holding `vendor-admins.*` permissions.

Per plan.md §5, `vendor_id` is a real create/update payload field and a `/vendor/{vendorId}`
sub-resource route exists (mirroring the tenant-admins `/tenant/{tenantId}` pattern). **`vendorId`
is one of exactly five whitelisted filters on the paginated `GET /vendor-admins` list** (see
Endpoints/Payload sections), so the cross-vendor list scopes itself through the query string and
the `/vendor/{vendorId}` route is used only by the vendor-scoped detail tab. No request carries
`X-Tenant-ID`.

Source: `Modules/VendorAdmin/routes/admin-api.php`,
`Modules/VendorAdmin/App/Http/Controllers/Admin/VendorAdminController.php`,
`Modules/VendorAdmin/App/Http/Controllers/Admin/VendorRoleController.php` (role picker source),
`Modules/Vendor/routes/admin-api.php` (vendor picker source).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/VendorAdmin/routes/admin-api.php:11-23` · Middleware:
`VendorAdminController.php:33-39`

| Operation                                 | Method   | Path                                   | Permission middleware      | Frontend method                  |
| ----------------------------------------- | -------- | -------------------------------------- | -------------------------- | -------------------------------- |
| List vendor admins (cross-vendor)         | `GET`    | `/vendor-admins`                       | `vendor-admins.show`       | `list(query)`                    |
| List for one vendor                       | `GET`    | `/vendor-admins/vendor/{vendorId}`     | `vendor-admins.show`       | `listByVendor(vendorId, query)`  |
| Show                                      | `GET`    | `/vendor-admins/{id}`                  | `vendor-admins.show`       | `show(id)`                       |
| Create                                    | `POST`   | `/vendor-admins`                       | `vendor-admins.create`     | `create(payload)`                |
| Update                                    | `PUT`    | `/vendor-admins/{id}`                  | `vendor-admins.update`     | `update(id, payload)`            |
| Delete (soft — sets `deleted_by_user_at`) | `DELETE` | `/vendor-admins/{id}`                  | `vendor-admins.destroy`    | `destroy(id)`                    |
| Toggle active status                      | `PUT`    | `/vendor-admins/{id}/toggle-is-active` | **`vendor-admins.update`** | `toggleActive(id)`               |
| Restore self-deleted account              | `POST`   | `/vendor-admins/{id}/restore-account`  | **`vendor-admins.update`** | `restoreAccount(id)`             |
| Start export                              | `POST`   | `/vendor-admins/export`                | `vendor-admins.export`     | `startExport(filters)`           |
| Import                                    | `POST`   | `/vendor-admins/import`                | `vendor-admins.import`     | `startImport(payload)`           |
| Import validation (dry-run)               | `POST`   | `/vendor-admins/import/validate`       | `vendor-admins.import`     | `startImportValidation(payload)` |

That is the module's **entire** admin-api route inventory
(`Modules/VendorAdmin/routes/admin-api.php:11-23`) — 11 endpoints on this controller (matches
plan.md §10's count of 11 for "Vendor Admins"). There is:

- **No `list-dropdown` route**, unlike Admins/TenantAdmin. `VendorAdminController.php:34` gates
  `['permission:vendor-admins.show']->only(['index', 'show', 'listDropdown', 'indexVendorAdmins'])`
  — `listDropdown` is named in the middleware whitelist but **no controller method and no route
  named `listDropdown` exist anywhere in `Modules/VendorAdmin/routes/admin-api.php`**. This is
  dead configuration with zero runtime effect on this guard (the string is inert unless a matching
  action method is later added); do not build a frontend call against it. (A `listDropdown` route
  _does_ exist on the `vendor-api` guard's own controller — out of scope, see Scope.)
- **No export or import-validate status/download route** — see Constraint 6.
- `Delete` routes through a **soft removal**, not a hard delete — see Constraint 3.
- `toggle-is-active` is **`PUT`**, not `POST` like Admins'/TenantAdmin's status actions — verify
  the verb when wiring the frontend service (Constraint 1).

## Screens

Sidebar group **Marketplace → Vendor Admins**; group hidden when no `vendor-admins.*` permission
is held. All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the
session.

| Route                     | Screen              | Route permission       | Other guards          |
| ------------------------- | ------------------- | ---------------------- | --------------------- |
| `/vendor-admins`          | List (cross-vendor) | `vendor-admins.show`   | —                     |
| `/vendor-admins/new`      | Create form         | `vendor-admins.create` | `unsavedChangesGuard` |
| `/vendor-admins/:id`      | Detail              | `vendor-admins.show`   | —                     |
| `/vendor-admins/:id/edit` | Edit form           | `vendor-admins.update` | `unsavedChangesGuard` |

Per plan.md §5.2 (adapted: owning **vendor**, not tenant), every row on the cross-vendor list shows
its owning vendor as a column so two rows from different vendors are distinguishable. **Unlike
Tenant Admins, this list carries no `?vendorId=` URL-persisted filter option backed by a shared
`<app-vendor-select>`** — `vendorId` is a real query filter on `GET /vendor-admins` (see Payload
section), so the frontend _can_ build one exactly the way `tenant-admins.md` built
`<app-tenant-select>`, but nothing in the plan or the route inventory mandates a distinct
`/vendor/{vendorId}` screen the way `/tenant-admins/tenant/{tenantId}` was documented as a
completeness-only route. `GET /vendor-admins/vendor/{vendorId}` (`indexVendorAdmins`,
`VendorAdminController.php:102-120`) exists and is documented here for completeness; the
query-filtered `/vendor-admins?vendorId=` list covers the same need and stays URL-shareable,
mirroring the tenant-admins precedent.

## Models

`VendorAdmin` (detail and list use the **same resource class**, `VendorAdminResource` — see
Constraint 4 for what the list omits), `VendorAdminCreatePayload` / `VendorAdminUpdatePayload` /
`ImportVendorAdminsPayload` (writes), `VendorAdminListQuery` (filters), `VendorAdminProfile`
(nested 1:1, `profile` object — **loaded and writable on this admin surface, unlike the TenantAdmin
sibling**, see Constraint 5), `VendorAdminAddress` (nested 1:1, `address` object), `VendorRole`
(role picker source: `id`, `vendor_id`, localized `name` / `description`,
`permission_type`, `permissions`, `admins_count`, optional `translations` — same bilingual
shape as Tenant Roles). Nested admin resources expose role `name` via `BaseVendorRoleResource`.

Surfaces that render a role — list column, role filter, form picker, detail field — prefer
`role.name` through `vendorRoleLabel()`
(`src/app/features/vendor-roles/vendor-role-label.ts`), falling back to id + access level only
when name is absent.

`Gender` (`Modules/VendorAdmin/App/Enums/Gender.php`) is a **real, in-scope field on this
screen** — `profile.gender` is accepted by both `StoreVendorAdminRequest` and
`UpdateVendorAdminRequest` (`StoreVendorAdminRequest.php:37`, `UpdateVendorAdminRequest.php:33`)
and rendered in `VendorAdminProfileResource` (`VendorAdminProfileResource.php:23`). This is a
direct correction to how `tenant-admins.md` resolved the plan's flagged `Gender` name collision:
there, profile/gender turned out to be entirely out of scope for the admin-oversight feature. Here
it is in scope. The codegen's module-prefixed symbol for this feature is `VendorAdminGender`
(plan.md §9.3/§12.2) — use it, not a bare `Gender` import, since `TenantAdminGender` is a distinct
generated symbol for the sibling feature.

`VendorAdmin` has **no avatar/image field at all** — `vendor_admins` has no `image` column
(`Modules/VendorAdmin/Database/migrations/2026_06_20_040200_create_vendor_admins_table.php:11-26`),
`VendorAdminRepository::fileFields()` returns `[]` (`VendorAdminRepository.php:21-24`), and neither
FormRequest declares an `image` rule. Do not port the Admins/TenantAdmin multipart-avatar upload
flow to this feature; every create/update on this screen is plain JSON, never `multipart/form-data`.

## Payload and Response Shapes

### Write transport — plain JSON always

Unlike Admins and Tenant Admins, there is **no multipart exception** here: no avatar field exists,
so create and update are always JSON `POST`/`PUT` with no `_method` spoofing ever required.

### Create/update payload (JSON)

```jsonc
{
  "vendor_id": 7, // REQUIRED on both create and update
  "role_id": 3, // nullable; must belong to vendor_id (server-validated)
  "name": "Regional Ops Lead",
  "email": "ops@vendor.com",
  "password": "Str0ng!Pass", // required on create, optional on update
  "password_confirmation": "Str0ng!Pass",
  "is_active": 1, // optional, numeric 0|1
  "is_owner": 0, // optional, numeric 0|1
  "profile": {
    // optional nested object, written to vendor_admin_profiles
    "preferred_locale": "en",
    "bio": "Handles regional fulfillment.",
    "preferences": { "theme": "dark" },
    "additional_information": {},
    "date_of_birth": "1988-02-10", // nullable, must be before today
    "gender": 1, // 1=MALE, 2=FEMALE (VendorAdminGender)
    "nationality": "Egyptian",
    "national_id": "29001010112233",
  },
  "address": {
    // optional nested object, written to vendor_admin_addresses
    "type": 1, // 1=HOME, 2=WORK, 3=OFFICE, 4=OTHER
    "label": "Warehouse office",
    "phone": "+201234567890",
    "address": "12 Industrial Zone", // required only if `address` is sent at all
    "latitude": 30.0444,
    "longitude": 31.2357,
    "city_id": 3,
    "state_id": 1,
    "country_id": 1,
    "postal_code": "11511",
  },
}
```

There is **no `username`, `phone` (at the admin-record level), `birth_date`, or `blocked` field**
in either FormRequest — `blocked` exists as a `vendor_admins` column
(`create_vendor_admins_table.php:20`) but has no validation rule in
`StoreVendorAdminRequest`/`UpdateVendorAdminRequest`, so it can never be set through this surface's
create/update payload (it is not `$fillable`-blocked, just never validated/passed through). Do not
build a `blocked` form field for this screen.

`vendor_id`/`role_id` are re-sent on update (both accepted every time); the server re-validates
`role_id` belongs to the submitted `vendor_id` on every write (`StoreVendorAdminRequest.php:25`,
`UpdateVendorAdminRequest.php:21`) — identical correlation pattern to Tenant Admins' `role_id` ↔
`tenant_id` check.

### List query and response

Query: `page`, `per_page` (snake_case) plus exactly five filters the backend `VendorAdminFilter`
whitelists (camelCase): `search` (name/email LIKE, plus vendor name/email LIKE via a nested
`whereHas`), `vendorId`, `roleId`, `isActive` (`1`|`0`), `isOwner` (truthy/falsy). Source:
`VendorAdminController::indexFilters()` (`VendorAdminController.php:57-60`),
`VendorAdminFilter.php:9-51`. `VendorAdminFilter` also declares a `dateRange()` method
(`VendorAdminFilter.php:43-50`) that is **not** in the controller's whitelist — dead filter, never
reachable from this endpoint, mirroring the `tenant-admins.md`/`roles.md` no-consumer pattern.
There is no sort parameter.

**List row fields are restricted, but by a smaller margin than Tenant Admins.**
`VendorAdminController::indexSelected()` (`VendorAdminController.php:67-70`) selects only:
`id, vendor_id, role_id, name, email, is_active, is_owner`. The **same** `VendorAdminResource` (no
separate `Base…Resource` is wired — `BaseVendorAdminResource` exists in the module but
`resourceClass()` returns `VendorAdminResource` for both `index` and `show`,
`VendorAdminController.php:47-50`) also declares `created_at`/`updated_at`
(`VendorAdminResource.php:24-25`), which are **not** in `indexSelected()` — those two fields come
back `null` on the list for the same reason `tenant-admins.md` Constraint 4 flags: Eloquent returns
`null` for an attribute that was never selected, not because the Resource class differs. Only two
fields are affected here (versus ten for Tenant Admins), because `VendorAdminResource` itself
never declares `blocked`, `login_attempts`, `last_login_at`, `last_failed_login_at`, or
`deleted_by_user_at` at all (`VendorAdminResource.php:14-46`) — those columns exist on the model
but are simply absent from the Resource's `toArray()`, so they never leak as misleading `null`
values on either list or detail. Do not render `created_at`/`updated_at` from the list response.

List row (`Paginated<VendorAdmin>`): usable fields are `id`, `vendor_id`, `role_id`, `name`,
`email`, `is_active`, `is_owner`, plus nested `role` and `vendor` (from
`indexWith(): ['role', 'vendor']`, `VendorAdminController.php:62-65`). The nested `vendor` object
on the list is a hand-picked subset (`id`, `name`, `slug`, `logo_url` —
`VendorAdminResource.php:31-38`), not a full `Vendor` resource. `profile`/`address` are never
eager-loaded on the list and render as absent keys.

**Detail** (`GET /vendor-admins/{id}`, `showWith(): ['role', 'vendor', 'profile', 'address']`,
`VendorAdminController.php:72-75`): full `VendorAdminResource` with real values for `created_at`/
`updated_at`, plus loaded `role`, `vendor` (same hand-picked subset as the list), `profile`
(`VendorAdminProfileResource`), and `address` (`VendorAdminAddressResource`). This is the only
place `profile`/`gender` render — confirming Constraint 5/Models section above.

### Export / import

Identical response envelope pattern to Tenant Admins, verified independently against
`VendorAdminService`:

Dispatch response is **`200`, not `202`** — `VendorAdminController::exportVendorAdmins()` calls
`handleExport(1000)` (`VendorAdminController.php:212-215`), routing through
`BaseController::handleExportResult()` → `handleImportResult()` →
`ApiResponseTrait::successResponse()` with no explicit status, defaulting to `200`. Body:
`{ success: true, statusCode: 200, data: { job_id, estimated_count }, message }`. An export
matching zero rows returns `success: false`, `data: { estimated_count: 0 }`, no `job_id`
(`VendorAdminService.php:290-297`), rendered as `400` by `handleImportResult()`
(`BaseController.php:292-300`).

Import dispatch (`POST /import`) and import-validate dispatch (`POST /import/validate`) return the
same `200` envelope: `{ job_id, file_name, file_size }` for the real import
(`VendorAdminService.php:341-350`); the parsed preview object directly (via
`ImportPreviewResponse::fromImportStats()`) for validate — **validate is synchronous**, not a
pollable job: `VendorAdminService::validateImport()` runs `Excel::import()` inline and returns the
preview in the same response (`VendorAdminService.php:360-389`). There is no `job_id` to poll for
validate.

## Validation Rules

Mirrors `StoreVendorAdminRequest` / `UpdateVendorAdminRequest`
(`Modules/VendorAdmin/App/Http/Requests/Admin/VendorAdmin/`).

| Field                          | Create                                                                                                                                              | Update                                | Notes                                                                                                                                                                                    |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `vendor_id`                    | required, `exists:vendors,id`                                                                                                                       | required, `exists:vendors,id`         | drives every other rule's scoping                                                                                                                                                        |
| `role_id`                      | nullable, exists in `vendor_roles` **where `vendor_id` = submitted `vendor_id`**                                                                    | same                                  | **nullable, not required** — unlike Tenant Admins' required `role_id`; a vendor admin may be created with no role                                                                        |
| `name`                         | required, string, min 3, max 255                                                                                                                    | same                                  |                                                                                                                                                                                          |
| `email`                        | required, email, max 255, **unique globally** (`unique:vendor_admins,email`)                                                                        | same, ignoring self                   | **not per-vendor unique** — unlike Tenant Admins' per-tenant `(tenant_id, email)` uniqueness, this is a bare global unique constraint; two different vendors cannot share an admin email |
| `password`                     | `VendorAdminPasswordRules::rules(required: true, confirmed: true)`: required, string, min 8, max 256, regex ≥1 lower+upper+digit+special, confirmed | same but `required: false` (nullable) | shared policy constant also used by the vendor-api self-service surface and the importer (`VendorAdminPasswordRules.php`)                                                                |
| `is_active`                    | nullable, `in:0,1`                                                                                                                                  | same                                  |                                                                                                                                                                                          |
| `is_owner`                     | nullable, `in:0,1`                                                                                                                                  | same                                  |                                                                                                                                                                                          |
| `profile.date_of_birth`        | nullable, date, `before:today`                                                                                                                      | same                                  | same "no confirmed client-side check" caveat as `admins.md`/`tenant-admins.md`                                                                                                           |
| `profile.gender`               | nullable, integer, `Rule::enum(Gender::class)`                                                                                                      | same                                  | `VendorAdminGender`: 1 MALE, 2 FEMALE                                                                                                                                                    |
| `profile.preferred_locale`     | nullable, string, max 10                                                                                                                            | same                                  |                                                                                                                                                                                          |
| `profile.bio`                  | nullable, string, max 1000                                                                                                                          | same                                  |                                                                                                                                                                                          |
| `profile.nationality`          | nullable, string, max 100                                                                                                                           | same                                  |                                                                                                                                                                                          |
| `profile.national_id`          | nullable, string, max 50                                                                                                                            | same                                  |                                                                                                                                                                                          |
| `address.type`                 | nullable, integer, `in:1,2,3,4`                                                                                                                     | same                                  | `VendorAdminAddressType`: 1 HOME, 2 WORK, 3 OFFICE, 4 OTHER                                                                                                                              |
| `address.address`              | required only if `address` object present (`required_with:address`)                                                                                 | same                                  | every other `address.*` key is optional                                                                                                                                                  |
| `address.latitude`/`longitude` | nullable, numeric, `-90..90` / `-180..180`                                                                                                          | same                                  |                                                                                                                                                                                          |

No `image`, `username`, `phone` (admin-level), `birth_date` (top-level), or `blocked` rule exists
on either request — see Payload section.

Import file: `mimes:xlsx,xls,csv`, `max:10240` KB (same ceiling as Admins/Tenant Admins);
`chunk_size` optional integer 10–1000 (default 500); `override` accepts
`true|false|1|0` string or int forms (default true) — `ImportVendorAdminsRequest.php:16-29`.

## Verified Contract Constraints

1. **`toggle-is-active` is a genuine toggle (not idempotent), exactly like Tenant Admins' single
   `/deactivate` route — but it is `PUT`, not `POST`.**
   `Route::put('/{id}/toggle-is-active', 'toggleIsActive')` (`admin-api.php:20`).
   `VendorAdminController::toggleIsActive()` calls `VendorAdminService::toggleIsActive()`, which
   flips the current value: `updateOne(['is_active' => ! $vendorAdmin->is_active], $id)`
   (`VendorAdminService.php:243-258`). There is no separate reactivate route. A second click
   re-activates the admin. **Verb differs from every sibling status action in this codebase**
   (Admins' `/deactivate`/`/reactivate`/`/toggle-status` and Tenant Admins' `/deactivate` are all
   `POST`) — model this endpoint's frontend method as a `PUT` call, not a copy-pasted `POST` helper.
2. **The controller's success/failure branching on this endpoint is driven by "did the update
   succeed," not "is the account now active" — despite the response variable being named
   `$isActive`.** `VendorAdminController::toggleIsActive()` (`VendorAdminController.php:142-163`):
   `$isActive = $this->vendorAdminService->toggleIsActive($id);` — but
   `VendorAdminService::toggleIsActive()` returns the **boolean result of the repository update
   call** (`(bool) $this->vendorAdminRepository->updateOne(...)`), not the resulting `is_active`
   column value. In practice this means: a successful toggle in _either_ direction (activating or
   deactivating) returns `200` with message key `is-active-updated-successfully`; only a failed DB
   write (should not normally occur after `findOrFail`) would hit the `400` "deactivated-failed"
   branch. **The i18n key name (`deactivated-failed`) is misleading regardless of which direction
   the toggle was attempting** — do not infer the resulting state from which branch fired; the
   response is message-only (Constraint 8), so the frontend must refetch to learn the new
   `is_active` value either way, exactly as `tenant-admins.md` Constraint 1 recommends.
3. **`toggle-is-active` and `restore-account` are both gated by `vendor-admins.update`, not a
   dedicated key** (`VendorAdminController.php:36`; `config/acl.php` declares exactly six keys:
   `show`, `create`, `update`, `destroy`, `export`, `import` — no `deactivate`/`toggle` key exists).
   Never invent a `vendor-admins.deactivate` or `vendor-admins.toggle` permission.
4. **`DELETE /vendor-admins/{id}` is a soft removal, not a hard delete**, despite the HTTP verb.
   `VendorAdminService::deleteOne()` routes through
   `VendorAdminRepository::deleteAccount()`, which sets `deleted_by_user_at = now()`
   (`VendorAdminRepository.php:105-114`) rather than issuing a SQL `DELETE` — the nullable-timestamp
   "soft removal" convention (CLAUDE.md). The row remains selectable via
   `VendorAdmin::scopeWithRemoved()`/`scopeOnlyRemoved()` (`VendorAdmin.php:43-54`) but is excluded
   from every default query by the model's `NotRemovedScope` global scope
   (`VendorAdmin.php:34-37`). `/restore-account` reverses this by clearing
   `deleted_by_user_at` **and** setting `is_active = 1` in the same call
   (`VendorAdminService::restoreVendorAdminAccount()`, `VendorAdminService.php:275-280`) — **this
   differs from Tenant Admins' `/restore-account`, which only clears `deleted_by_user_at` and
   never touches `is_active`.** A vendor admin restored via this endpoint is unconditionally
   reactivated regardless of what `is_active` held before the soft-delete; do not assume the two
   sibling `/restore-account` endpoints behave identically.
5. **`profile` (including `gender`) loads and is writable on this admin surface — the opposite
   resolution from Tenant Admins.** `showWith()` includes `'profile'`
   (`VendorAdminController.php:72-75`), and both FormRequests accept a full `profile.*` sub-object
   (Validation Rules). This directly narrows the plan's §9.3/§12.2 flagged `Gender` collision: on
   the `TenantAdmin` side the field never surfaces on the admin-oversight screen
   (`tenant-admins.md` Constraint 5); on this `VendorAdmin` side it is a real, documented field.
   Use the generated `VendorAdminGender` symbol.
6. **There is no export status/download route and no import-validate status route anywhere in this
   module** — `Modules/VendorAdmin/routes/admin-api.php:11-23` declares only `POST /export`,
   `POST /import`, `POST /import/validate`. Compare to the sibling `Vendors` feature in the same
   Marketplace nav section (`Modules/Vendor/routes/admin-api.php:16-21`), which _does_ declare
   `GET /export/{job}/status`, `GET /export/{job}/download`, and
   `GET /import/validate/{job}/status`. `ExportVendorAdminsJob` writes a real `.xlsx` to
   `vendor_admin_exports/{job_id}/…xlsx` (`ExportVendorAdminsJob.php:66-69`) with **no HTTP surface
   that ever exposes that path** — verified no controller method or route under
   `Modules/VendorAdmin/` references job status or download. **The export button cannot be built
   as an async-job-with-polling widget for this feature**, exactly like `tenant-admins.md`'s
   Constraint 6/Known Limitations finding — this is the same backend gap repeating on a second
   sibling module, not a one-off. Plan.md §6.5's "Pattern A" async-job list (line 565) omits Vendor
   Admins entirely (it lists "Admins, Users, Tenants, Tenant Branches, Tenant Admins, Vendors") —
   that omission is now explained: Vendor Admins dispatches a real job but exposes no way to
   retrieve it, so it fits neither Pattern A (no poll/download route) nor Pattern B (no synchronous
   `GET /export` — the endpoint is `POST` and always dispatches a job). Treat it as a **third,
   undocumented pattern**: "dispatch-only, unretrievable" — flag this explicitly to the backend
   team rather than filing it under either existing pattern.
7. **Export dispatch is HTTP `200`, not `202`** — same `successResponse()` default-status behavior
   as every other message-only write in this codebase (`ApiResponseTrait.php:17`).
8. **Import-validate is synchronous.** `VendorAdminService::validateImport()` runs `Excel::import()`
   inline and returns the parsed preview in the same response body
   (`VendorAdminService.php:360-389`) — no `job_id` worth polling. The real import (`POST /import`)
   _is_ dispatched to the `imports` queue and remains fire-and-forget with no status route.
9. **The role picker cannot be filtered by vendor on either route — a strictly worse version of
   `tenant-admins.md` Constraint 10.** `VendorRoleController` does not override `indexFilters()`,
   so the paginated `GET /vendor-roles` inherits `BaseController`'s **default** filter whitelist
   (`search, status, blocked, tenantId, verified, createdBetween, createdBy, updatedBy,
deletedBy` — `BaseController.php:42-52`), which contains `tenantId`, not `vendorId`; and
   `GET /vendor-roles/all` (`getAllWithoutPagination`) hardcodes its filter array to
   `['permissionType']` only (`VendorRoleController.php:88-98`). **Neither admin-api route for
   vendor roles accepts a `vendorId` filter at all**, even though `VendorRoleFilter::vendorId()`
   exists and is used by the vendor-portal surface (`VendorRoleFilter.php:16-19`). Contrast with
   Tenant Admins, where the _paginated_ `/tenant-roles` list at least honors `tenantId` (only
   `/tenant-roles/all` was broken there). For this feature, `VendorRoleResource` does include
   `vendor_id` on every row (`VendorRoleResource.php:15`), so the only workable frontend strategy is
   to fetch the unfiltered role set (`GET /vendor-roles/all` or a large-`per_page`
   `GET /vendor-roles`) and filter client-side by `vendor_id === selectedVendorId` before rendering
   the picker — there is no server-side scoping to lean on. This should be raised with the backend
   team as a missing filter, not worked around silently forever.
10. **Both admin-api routes require `vendor-roles.show`** — an operator with `vendor-admins.create`
    but not `vendor-roles.show` cannot populate the role picker at all (no auth-only dropdown exists
    for vendor roles, matching the Tenant Admins situation, unlike Admins' `/roles/list-dropdown`).
11. **`email` uniqueness is global, not per-vendor.** `unique:vendor_admins,email`
    (`StoreVendorAdminRequest.php:27`) has no vendor-scoping clause — this is the opposite of Tenant
    Admins' `(tenant_id, email)` composite uniqueness. Two different vendors cannot register admins
    sharing the same email address; do not port the "scoped uniqueness" assumption from
    `tenant-admins.md` to this feature's email field.
12. **`role_id` is nullable, not required, on both create and update** — a vendor admin can exist
    with no role at all (e.g. immediately after vendor reassignment clears it — see Constraint 13).
    Do not mark the role picker as a required form control.
13. **A `vendor_id` reassignment on update silently nulls `role_id` if a new one is not also
    submitted.** `VendorAdminService::updateOne()`: if `vendor_id` changes and the payload does not
    also include `role_id`, the service sets `role_id = null` before persisting
    (`VendorAdminService.php:171-175`, comment tag `TENANCY-002`) — this prevents a staff row from
    silently pointing at a role owned by the previous vendor. The edit form must either force a role
    re-selection whenever the vendor field changes, or accept that a bare vendor change clears the
    role with no confirmation prompt from the backend.
14. **`address`/`profile` writes re-stamp `vendor_id` from the (possibly just-reassigned) target
    admin, never from the request body directly** — `VendorAdminService::createOne()`/`updateOne()`
    always derive the nested address row's `vendor_id` from the admin's own (post-write) vendor,
    protecting against a payload attempting to write an address under a different vendor
    (`VendorAdminService.php:131-137`, `183-199`).
15. **Writes are message-only.** Create (`201`)/update/delete/toggle/restore return no `data` key
    via `BaseController::handleStore/handleUpdate/handleDestroy`; an `undefined` result is success.
16. **No `X-Tenant-ID`, ever, and no `tenant_id` field anywhere on this feature** — vendor admins
    are scoped to a vendor, not a tenant; this feature carries none of plan.md §5's tenant-specific
    machinery.
17. **Gating is UX only.** Every control is behind `*appHasPermission`; the server re-checks.
18. **`GET /vendor-admins/vendor/{vendorId}` requires `vendor-admins.show`**, same gating as the
    cross-vendor list (`VendorAdminController.php:34` includes `indexVendorAdmins` in the
    `permission:vendor-admins.show` group).

## Error Handling

| Status | Where it occurs                                                                                                                                                                                                          | Rendering                                                                                           |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                                                                                                                                                                                                 | Field-level mapping (`vendor_id`, `role_id`, `name`, `email`, `password`, `profile.*`, `address.*`) |
| `404`  | unknown id (show/update/destroy/toggle-is-active/restore-account); `handleNotFoundException` also catches `ModelNotFoundException` from `findOrFail`                                                                     | Not-found state or toast; never a logout                                                            |
| `400`  | zero-match export (`estimated_count: 0`, no `job_id`); import/import-validate failure envelopes (`handleImportResult` on `success: false`); the (effectively unreachable) toggle-is-active failure branch (Constraint 2) | Message shown; export starts no polling because there is nothing to poll (Constraint 6)             |
| `429`  | throttled requests                                                                                                                                                                                                       | Cooldown with retry affordance                                                                      |

Never happens here: a `403` anywhere in this controller (no privilege-refusal exceptions are
thrown by `VendorAdminService`/`VendorAdminRepository` on the admin-api path — the
`VendorAdminPrivilegePolicy` grant-ceiling checks in `createOne()`/`updateOne()`/`deleteOne()`/
`toggleIsActive()` only run when an `$actor` is supplied, and the Platform Admin surface never
supplies one); a session-ending redirect on `404`; an export "ready to download" state (Constraint
6 makes this state unreachable for this feature).

## Screen States

| Screen                | States                                                                                                                                                                                                                                                                                                                                                                                                              |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Vendor Admin list     | loading · error + retry · ready: table (identity cell = name + email — no avatar exists, active chip, owner chip, role, owning-vendor column per plan.md §5.2 adapted, actions) · filtered-empty (search/vendorId/roleId/isActive/isOwner active → clear filters) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: create only — export/import are deferred per Constraint 6/D-004                              |
| Vendor Admin form     | loading (edit) · error + retry · not-found · ready: vendor picker (`GET /vendors/list-dropdown`) drives the role picker's client-side `vendor_id` filter (Constraint 9), no avatar control (Models section), optional profile sub-form (incl. gender/date-of-birth), optional address sub-form, password optional on edit, role re-selection prompted when vendor changes (Constraint 13) · unsaved-changes confirm |
| Vendor Admin detail   | loading · error + retry · not-found · ready: identity header (this is the only place `created_at`/`updated_at` are trustworthy per Constraint on list restriction above), owning vendor, role, profile block (bio/gender/nationality/etc. — real here, unlike Tenant Admins), address block                                                                                                                         |
| Toggle-active control | single button; confirm-then-refetch (never optimistic) per Constraint 1/2 — no separate reactivate control exists                                                                                                                                                                                                                                                                                                   |
| Export button         | **cannot reach a "ready/download" phase** for this feature (Constraint 6) — realistic phases are `starting` → dispatched-confirmation (job id shown, no polling) · zero-match `400` message · `429` cooldown. Do not wire the shared `export-job.service.ts` polling state machine here without a status route to poll                                                                                              |
| Import dialog         | file rejected locally (extension/size) · **validate is synchronous** — the defensive preview renders directly from the dispatch response, no polling phase (Constraint 8) · real import dispatch confirmation ("processing in the background", no status route) · dispatch failure surfaced                                                                                                                         |

## i18n and RTL

- Strings from `public/i18n/{en,ar}.json` under a `vendorAdmins` tree (mirrors `tenantAdmins`),
  plus the shared `filters`, `table`, `paginator`, `validation` trees.
- `profile.date_of_birth` is a date-only ISO string; pin `UTC` on display exactly as
  `admins.md`/`tenant-admins.md` do for their equivalent date fields.
- Address fields (`label`, `address`) are free text and should flow with document direction, not be
  forced LTR. This feature has no admin-level `phone` field, so the `<bdi dir="ltr">` phone-isolation
  pattern used by Admins/Tenant Admins applies only to `address.phone`, not an identity-header
  phone number.
- Logical CSS properties throughout; verified pattern carried over from roles.md/admins.md/
  tenant-admins.md.

## Shared Building Blocks

Reuses `data-table`, `filter-bar`, `entity-select`, `not-found-state` from roles.md, and
`import-dialog` from admins.md (validate is synchronous here, so the dialog's polling branch never
activates — renders the preview the instant the dispatch call resolves, same as tenant-admins.md).
Feeds `<app-vendor-select>` (analogous to plan.md §5.2's `<app-tenant-select>`, backed by
`GET /vendors/list-dropdown`) as both an optional list filter and the create/edit form's vendor
field. **Does not fully reuse `export-button`/`export-job.service.ts`** as designed for Admins —
that component assumes a pollable job; this feature's export has no status/download route to poll
(Constraint 6), matching the reduced "dispatched, check back later" treatment `tenant-admins.md`
already had to adopt for the same reason.

## Verification

Covered by `vendor-admins-api.service.spec.ts`, `vendor-admins.routes.spec.ts`,
`vendor-admin-actions.spec.ts`, and component specs for the list, form and detail screens.
What they assert:

- `vendor-admins-api.service.spec.ts`: path/verb per the Endpoints table — in particular that
  `toggle-is-active` is a **`PUT`**, not a `POST` (Constraint 1); `/restore-account` clears
  `deleted_by_user_at` **and** sets `is_active = 1` in the same call, unlike the Tenant Admins
  equivalent (Constraint 4); export dispatch is parsed as `200` with `data.job_id`/
  `data.estimated_count` and the service does **not** attempt to start polling (no status endpoint
  exists); import-validate response is parsed as an immediate preview, not a job handle; no request
  ever attaches `FormData`/multipart (no avatar field exists on this model).
- `vendor-admin-list.component.spec.ts`: list rows never render `created_at`/`updated_at` from the
  list payload; owning-vendor column present; the toggle-active action confirms and refetches
  rather than optimistically flipping a switch, and never assumes the resulting `is_active` from
  which HTTP branch fired (Constraint 2).
- `vendor-admin-form.component.spec.ts`: role picker fetches the full/unfiltered role set and
  filters client-side by `vendor_id`, never assuming a server-side `vendorId` filter exists on
  either `/vendor-roles` or `/vendor-roles/all` (Constraint 9); changing the vendor field clears/
  re-prompts for a role selection (Constraint 13); `role_id` submitted as `null` is accepted (not
  required); no avatar control rendered; `profile`/`address` sub-forms omitted entirely (not sent
  as `{}`) when left blank.

## Known Limitations and Open Questions

- **Export is effectively non-functional for this feature as currently specified** — the same gap
  `tenant-admins.md` already flagged for its sibling module, now confirmed independently for Vendor
  Admins (Constraint 6). The dispatch endpoint queues real work
  (`ExportVendorAdminsJob` writes a real `.xlsx` to local storage), but nothing under
  `Modules/VendorAdmin/routes/admin-api.php` or any controller exposes job status or download —
  contrast directly with the sibling `Vendors` feature's three extra routes in the same nav
  section. Because two independently-audited modules now show this identical gap, it is worth
  raising as a systemic backend pattern (the export job/route pairing is inconsistently applied
  across modules) rather than a one-off fix.
- **The vendor-role picker has no server-side vendor scoping on either route** (Constraint 9) — a
  more severe version of the Tenant Admins role-picker gap, since Tenant Admins at least had a
  working `tenantId` filter on its _paginated_ role list. Recommend a backend fix adding `vendorId`
  to `VendorRoleController::indexFilters()` (override the `BaseController` default) and to
  `getAllWithoutPagination()`'s filter whitelist, rather than shipping the client-side-filter
  workaround indefinitely — especially since fetching every vendor's roles to filter client-side
  does not scale as the vendor count grows.
- **The single toggle-only active-status action is a UX risk**, same category as
  `tenant-admins.md`'s equivalent finding — recommend a backend follow-up splitting
  `toggle-is-active` into idempotent activate/deactivate routes.
- **The `toggle-is-active` controller's success/failure logic is built on a misnamed variable**
  (Constraint 2) — `$isActive` actually holds "did the repository update succeed," not "is the
  account now active." This does not currently cause an observable frontend bug (both toggle
  directions succeed identically), but the naming is a maintenance trap if the backend is ever
  refactored to genuinely branch on resulting state; flag for a backend cleanup pass.
- **No client-side date-of-birth-before-today check** — same gap `admins.md`/`tenant-admins.md`
  flag for their equivalent fields: the backend enforces `before:today` on `profile.date_of_birth`
  but nothing suggests a matching Angular validator exists yet.
- **`email` uniqueness is global** (Constraint 11) — worth surfacing in the create/edit form's
  error copy so an operator does not assume per-vendor scoping the way they might after having
  built the Tenant Admins screen first.
- **`deactivateAdmin()` is dead code across the entire module.** `VendorAdminServiceInterface`
  declares it, `VendorAdminService::deactivateAdmin()` implements it (calling
  `VendorAdminRepository::deactivateAdmin()`), but **no controller method on either the `admin-api`
  or `vendor-api` guard ever calls it** — verified by searching the whole module for the symbol.
  This is not a frontend concern (nothing to wire against), but it is worth flagging to the backend
  team as unreachable code that could be safely removed or that hints at a half-finished distinct
  "deactivate" endpoint that was never wired to a route.
