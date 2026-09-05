# Vendors — Marketplace

## Implementation status

Implemented in `src/app/features/vendors/` with lazy CRUD routes at `/vendors`, Marketplace nav
integration, URL-backed `search`/`isActive` filters, Tagus-derived list/form/detail screens,
multipart logo create/update handling, `PUT` active-toggle, async export/import wiring, a
read-only approved-tenants panel on detail, a vendor-scoped Vendor Admins tab on detail, and a
vendor-scoped **Orders** tab on detail (`GET /orders?vendor_id=:id` — exact on the backend's
`orders.vendor_id` column since 2026-09-05; see `features/orders.md` rev 3.2 and
`features/relationship-navigation.md`).

Covered by `vendors-api.service.spec.ts`, `vendors.routes.spec.ts`, `vendor-actions.spec.ts`, and
component specs for the list, form, detail and approved-tenants panel.

## Scope

Platform-admin CRUD over the **vendor organization entity itself**: the global businesses (e.g.
"Nike", "Samsung Egypt") that later get approved onto one or more tenant storefronts. Screens
cover list, create, edit, detail, the active-status toggle, and the async export/import workflow.
Users are platform operators holding `vendors.*` permissions.

**Vendors are architecturally global, not tenant-scoped — the mirror image of Tenants.**
`Modules\Vendor\App\Models\Vendor.php` has no `tenant_id` column, no `BelongsToCurrentTenant`
trait, and no tenant-scoped predicate anywhere in `VendorRepository`
(`Modules/Vendor/App/Repositories/VendorRepository.php`). Consequently:

- There is no `?tenantId=` filter on `GET /vendors` and no `tenant_id` field on the create/update
  payload — a vendor is not "in" a tenant.
- The vendor-to-tenant relationship is a **separate join resource**, `tenant_vendors`
  (`Modules\Vendor\App\Models\TenantVendor.php`, `tenant_id` + `vendor_id` + a guarded
  `status` state machine: pending/approved/suspended/rejected). That relationship, its approval
  workflow, and its dedicated `tenant-vendors.*` permissions are documented separately in
  `tenant-vendors.md` — this document only establishes that the relationship exists and is not
  part of the Vendor entity's own payload.
- `VendorResource` (detail) exposes the vendor's `tenant_vendors` collection as a **read-only,
  eager-loaded relationship** (`tenantVendors` on the model), not as an editable field — see
  Verified Contract Constraints and Payload and Response Shapes.
- No `X-Tenant-ID` header is ever sent — this is the `admin-api` guard, platform-scoped, same as
  Admins/Roles/Tenants (plan.md §3.5).

Vendor Addresses, Vendor Documents, and Vendor Payout Accounts are **separate top-level features**
(their own folders per plan.md §2: `vendor-addresses/`, `vendor-documents/`,
`vendor-payout-accounts/`), not sub-resources edited from this screen the way Tenants' working
hours/owners are — this document does not cover their endpoints.

Source: `Modules/Vendor/routes/admin-api.php`,
`Modules/Vendor/App/Http/Controllers/Admin/VendorController.php`,
`Modules/Vendor/App/Http/Requests/Admin/Vendor/{Store,Update,ImportVendors}Request.php`,
`Modules/Vendor/App/resources/Admin/Vendor/**`, `Modules/Vendor/App/Models/Vendor.php`,
`Modules/Vendor/App/Services/VendorService.php`, `Modules/Vendor/App/Repositories/VendorRepository.php`,
`Modules/Vendor/App/Filters/VendorFilter.php`, `Modules/Vendor/App/Enums/VendorExportJobStatus.php`,
`Modules/Vendor/config/{acl,config}.php`. Frontend target: `src/app/features/vendors/` (plan.md §2).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Vendor/routes/admin-api.php:13-27` · Middleware: `VendorController.php:37-43`

| Operation                | Method   | Path                                    | Permission middleware | Frontend method                  |
| ------------------------ | -------- | --------------------------------------- | --------------------- | -------------------------------- |
| List vendors             | `GET`    | `/vendors`                              | `vendors.show`        | `list(query)`                    |
| Vendor dropdown          | `GET`    | `/vendors/list-dropdown`                | `vendors.show`        | `listDropdown(search?)`          |
| Start export             | `POST`   | `/vendors/export`                       | `vendors.export`      | `startExport(filters)`           |
| Export status            | `GET`    | `/vendors/export/{job}/status`          | `vendors.export`      | `exportStatus(jobId)`            |
| Export download          | `GET`    | `/vendors/export/{job}/download`        | `vendors.export`      | `downloadExport(jobId)` (blob)   |
| Import                   | `POST`   | `/vendors/import`                       | `vendors.import`      | `startImport(payload)`           |
| Import validation        | `POST`   | `/vendors/import/validate`              | `vendors.import`      | `startImportValidation(payload)` |
| Import validation status | `GET`    | `/vendors/import/validate/{job}/status` | `vendors.import`      | `importValidationStatus(jobId)`  |
| Create vendor            | `POST`   | `/vendors`                              | `vendors.create`      | `create(payload)`                |
| Update vendor            | `PUT`    | `/vendors/{id}`                         | `vendors.update`      | `update(id, payload)`            |
| Delete vendor            | `DELETE` | `/vendors/{id}`                         | `vendors.destroy`     | `destroy(id)`                    |
| Toggle active status     | `PUT`    | `/vendors/{id}/toggle-is-active`        | **`vendors.update`**  | `toggleIsActive(id)`             |
| Show vendor              | `GET`    | `/vendors/{id}`                         | `vendors.show`        | `show(id)`                       |

- **`toggle-is-active` is `PUT`, gated by `vendors.update`.** There is no `vendors.toggle` key
  (`VendorController.php:40`: `permission:vendors.update` covers both `update` and
  `toggleIsActive`) — matches plan.md §6.3's note "Tenants and Vendors use PUT" for this action,
  confirmed directly against the route file. It is a flip (`1 ⇄ 0`), not idempotent — same
  double-click risk documented for Admins/Tenants; there is no separate deactivate/reactivate pair
  to fall back on, so a confirm dialog is the only mitigation.
- **`/vendors/list-dropdown` is gated by `vendors.show`** (`VendorController.php:38`:
  `permission:vendors.show` applies to `index`, `show`, **and** `listDropdown`). This is different
  from Admins/Roles/Tenants, whose `/list-dropdown` routes are auth-only with no permission
  middleware at all — do not assume the vendor picker is available to an actor who lacks
  `vendors.show`.
- **The dropdown's default page size is 10, not 100.** `listDropdown()`
  (`VendorController.php:106-125`) calls `AdminDropdown::perPageFromRequestDefault(10)` — Roles'
  equivalent picker defaults to 100 (roles.md). Do not assume a uniform dropdown page size across
  features; request a larger `per_page` explicitly if the vendor picker needs to show more than 10
  options before the operator types a search term.
- Exports/imports follow plan.md §6.5 pattern **A (async job)** — confirmed directly against the
  route file: `export`, `export/{job}/status`, `export/{job}/download`, `import`,
  `import/validate`, `import/validate/{job}/status`, all present. This matches the plan's summary
  table for Vendors.
- **Export filters are unrestricted, unlike list filters.** `VendorController` does not override
  `exportFilters()`, so `BaseController::exportFilters()`'s default (`$request->all()`,
  `BaseModule/App/Http/Controllers/BaseController.php:254-257`) applies — every query parameter on
  the export request reaches `VendorFilter`, not just the `search`/`isActive` pair `indexFilters()`
  whitelists for the list (`VendorController.php:63`). In practice this means an export can also be
  scoped by `dateRange` (`VendorFilter::dateRange()`, `VendorFilter.php:26-33`), which the list
  screen's filter bar has no control for — a deliberate asymmetry to account for if the export
  button ever offers a date-range option beyond "export current list filters".

## Screens

Sidebar group **Marketplace → Vendors** (plan.md §3.3, alongside Vendor Admins, Vendor Roles,
Tenant-Vendors, Vendor Documents, Vendor Payout Accounts, Vendor Addresses — those are separate
features/docs). All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the
session.

| Route               | Screen      | Route permission | Other guards          |
| ------------------- | ----------- | ---------------- | --------------------- |
| `/vendors`          | Vendor list | `vendors.show`   | —                     |
| `/vendors/new`      | Create form | `vendors.create` | `unsavedChangesGuard` |
| `/vendors/:id`      | Detail      | `vendors.show`   | —                     |
| `/vendors/:id/edit` | Edit form   | `vendors.update` | `unsavedChangesGuard` |

Tenant-Vendors approval is reached from elsewhere (its own nav entry / the vendor detail screen may
link out to "tenants this vendor is on"), never edited inline here.

## Models

`Vendor` (list row — from `BaseVendorResource`: `id`, `name`, `slug`, `email`, `phone`,
`logo_url`, `website`, `is_active`, `created_at`, `updated_at`), `VendorDetail` (from
`VendorResource` — adds `description`, `translations[]`, and the read-only `tenant_vendors[]` /
`addresses[]` relationships — see Constraints for which of these actually arrive),
`VendorTranslation`, `VendorCreatePayload` / `VendorUpdatePayload` (writes), `VendorListQuery`
(filters), `VendorDropdownOption` (from `VendorDropdownResource` via `AdminDropdownResourceTrait`
— `{ id, name, is_active_or_similar_flag, logo_url }` shape shared with every other admin dropdown
resource), plus the job models shared with Admins/Tenants: `ExportJobDispatch`,
`ExportJobStatusResponse`, `ImportDispatch`, `ImportPreviewDispatch`, `ExportJobStatus`
(`VendorExportJobStatus`-backed), `ExportJobPhase`.

There is **no `permission_type`-style dual representation and no int-backed status enum on the
Vendor entity itself** — `is_active` is a plain `0|1` tinyint, same as Tenants' `is_active`. (The
`tenant_vendors` join row has its own `status` enum — out of scope here, see Scope.)

## Payload and Response Shapes

### Write transport — the same multipart exception as Admins/Tenants

| Scenario          | Request                                               | Body                                    | Why                                                                                                                                                                                                                                                                                                                                                                                    |
| ----------------- | ----------------------------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Create, no logo   | `POST /vendors`                                       | JSON                                    | Default transport                                                                                                                                                                                                                                                                                                                                                                      |
| Create, with logo | `POST /vendors`                                       | `multipart/form-data` (`logo` appended) | Only multipart carries files                                                                                                                                                                                                                                                                                                                                                           |
| Update, no logo   | `PUT /vendors/{id}`                                   | JSON                                    | The route's declared verb                                                                                                                                                                                                                                                                                                                                                              |
| Update, with logo | `POST /vendors/{id}` + `_method=PUT` in the form data | `multipart/form-data`                   | Laravel's global `_method` override matches the request to the same `PUT` route (`admin-api.php:23` declares only `PUT`; no separate POST route exists — the spoofing works against it regardless), but PHP does not populate `$_FILES` for a true `PUT` body, so `request()->hasFile('logo')` (`VendorService.php:104`) would be false and the logo silently dropped without spoofing |

### Create / update payload

```jsonc
// POST /vendors or PUT /vendors/{id}
{
  "en": { "name": "Nike", "description": "Athletic apparel and footwear" },
  "ar": { "name": "نايكي", "description": null },
  "slug": "nike", // optional; server-generated from the name when omitted
  "email": "partners@nike.example", // required, unique
  "phone": "+201234567890", // optional, ^\+\d{10,15}$, unique when present
  "website": "https://nike.example", // optional, url
  "is_active": 1, // optional, 0|1 — see note below
  "logo": "<file>", // sometimes; multipart only when present
}
```

`slug` **is accepted on both create and update** (`StoreVendorRequest.php:27`,
`UpdateVendorRequest.php:26`), unlike Tenants where `code` is create-only and `slug` cannot be sent
at all — do not copy Tenants' "omit slug" rule here. When omitted, `VendorService::createOne()`
derives a unique slug from the translated name (`VendorService.php:67`,
`generateUniqueSlug()` at `:457-468`, appending `-1`, `-2`, … on collision).

`is_active` is `['nullable', 'in:0,1']` on **both** create and update
(`StoreVendorRequest.php:32`, `UpdateVendorRequest.php:31`) — nullable, not required, unlike
Admins/Tenants where the equivalent field is `required`. A create/update payload that omits
`is_active` entirely is valid; confirm with product what the resulting DB default is before
assuming the form must always send it.

### List query and response

Query: `page`, `per_page` (snake_case, default 10) plus exactly the two filters `VendorFilter`
whitelists via `indexFilters()` (camelCase): `search` (matches `email`, `phone`, `website` LIKE,
plus translated `name` via `whereTranslationLike` — `VendorFilter.php:11-19`), `isActive`
(`1`|`0`). **No `tenantId` filter** — see Scope. A third filter, `dateRange`, exists on
`VendorFilter` (`:26-33`) but is **not** in `indexFilters()`'s whitelist
(`VendorController.php:63`: `only(['search', 'isActive'])`), so it is reachable on export
(see Endpoints) but not on the list screen. Empty filters are omitted from the query string.

List row (`Paginated<Vendor>`, from `BaseVendorResource`): `id`, `name`, `slug`, `email`, `phone`,
`logo_url`, `website`, `is_active`, `created_at`, `updated_at`.

> **`updated_at` is requested in the resource but not selected by the query, so it renders as
> `null` on every list row.** `indexSelected()` (`VendorController.php:71-74`) whitelists
> `['id', 'slug', 'email', 'phone', 'logo', 'website', 'is_active', 'created_at']` — `updated_at`
> is absent. `BaseVendorResource::toArray()` (`BaseVendorResource.php:22`) still references
> `$this->updated_at` unconditionally; Eloquent returns `null` for an attribute excluded from the
> `select()` list rather than lazily reloading it. **Do not render a list column for `updated_at`
> expecting real data** — it will silently show `null`/blank for every row. `logo_url` is safe
> (its backing column `logo` **is** selected) and `name` is safe (a translated accessor, populated
> via the eager-loaded `translations` relation regardless of column selection).

### Detail response

`GET /vendors/{id}` eager-loads `['translations', 'tenantVendors']`
(`VendorController.php:76-79`, `showWith()`) — **not** `addresses`, despite `VendorResource`
defining an `addresses` field (`VendorResource.php:33-35`, `whenLoaded('addresses', …)`).
Because the relation is never eager-loaded on this endpoint, `whenLoaded()` always resolves to
"missing" and **the `addresses` key never appears in the detail response** — same class of gap as
Tenants' D-1/working-hours/owners omission. Manage vendor addresses through the separate
Vendor Addresses feature, not from this detail screen.

The `tenant_vendors` array **does** arrive on detail (eager-loaded), each entry shaped by
`TenantVendorResource` (`Modules/Vendor/App/resources/Admin/TenantVendor/TenantVendorResource.php`):
`id`, `tenant_id`, `vendor_id`, `status`, `commission_percentage`, `approved_by_id`,
`approved_by_type`, `approved_at`, `first_approved_by_id`, `first_approved_by_type`,
`first_approved_at`, `notes`, `created_at`, `updated_at`, plus nested `vendor` (`id`, `name`,
`slug`, `logo_url`) and `tenant` (`id`, `name`) when those relations are themselves loaded. This is
a **read-only** view for "which tenants has this vendor been approved on" — mutating it (approve,
suspend, reject, mark pending, update commission) is out of scope for this feature; see
`tenant-vendors.md`.

### Export / import job payloads

Identical shape and semantics to Admins/Tenants (see `admins.md`), backed by
`VendorExportJobStatus` (`Modules/Vendor/App/Enums/VendorExportJobStatus.php`, int-backed `1..5`,
name strings `QUEUED|PROCESSING|COMPLETED|FAILED|EXPIRED`, `isTerminal()` helper at `:45-48`).
Export dispatch (`202`) returns `{ job_id, status: "QUEUED", estimated_count }`
(`VendorService.php:241-249`); a `0`-match export returns a **`400`** with message
`vendor::app.export.no_vendors_found` and no job (`VendorService.php:222-228`) — same
"surface the message, start no polling" handling as Admins/Tenants. Completed status adds
`expires_at` + `row_count`; failed adds `error`; import-validate completed adds `preview` (the
job's `stats_snapshot`, shape not pinned — same caveat as Admins' OPEN-3). Job expiry is
**24 hours** (`Modules/Vendor/config/config.php:13`, `export_job_expiry_hours`). The real import
(`POST /vendors/import`) is fire-and-forget exactly like Admins/Tenants: returns
`{ job_id, file_name, file_size }` (`VendorService.php:376-384`) with no status route — only
`import/validate/{job}/status` is pollable.

## Validation Rules

Mirrors `StoreVendorRequest` / `UpdateVendorRequest` / `ImportVendorsRequest`; client validators
run before any request.

| Field                  | Create                                                                       | Update                                               | Notes                                                                                                                                                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `{locale}.name`        | required, string, max 255 (per active locale)                                | same                                                 | one control per supported locale (`en`/`ar`)                                                                                                                                                                                                           |
| `{locale}.description` | nullable, string, max 5000                                                   | same                                                 |                                                                                                                                                                                                                                                        |
| `slug`                 | nullable, string, max 255, unique                                            | nullable, string, max 255, unique ignoring self      | accepted on **both** create and update — unlike Tenants' create-only `code`                                                                                                                                                                            |
| `email`                | required, valid email, max 255, unique                                       | required, valid email, max 255, unique ignoring self |                                                                                                                                                                                                                                                        |
| `phone`                | nullable, `^\+\d{10,15}$`, max 255, unique                                   | same ignoring self                                   | optional here — Admins/Tenants require phone                                                                                                                                                                                                           |
| `website`              | nullable, string, max 255, `url`                                             | same                                                 |                                                                                                                                                                                                                                                        |
| `is_active`            | nullable, `0`\|`1`                                                           | nullable, `0`\|`1`                                   | **not required** on either verb, unlike Admins/Tenants                                                                                                                                                                                                 |
| `logo`                 | sometimes, image, `jpeg,png,jpg,svg,webp`, max `15000` KB = 15,360,000 bytes | same                                                 | matches Tenants' 15,000 KB limit; **3× Admins' 5,000 KB avatar limit** — do not reuse the Admins avatar validator's max unmodified. `webp` is accepted here (and on Tenants) but not on Admins' avatar rule — confirm the allowed-MIME set per feature |

Import file: extension `xlsx`/`xls`/`csv`, max `10240` KB = 10,485,760 bytes
(`ImportVendorsRequest.php:16-21`); `chunk_size` optional integer 10–1000 (default 500);
`override` accepted as `true`/`false`/`1`/`0`/`1`(int)/`0`(int)
(`ImportVendorsRequest.php:28` — matches Tenants' wider accepted set, not Admins' plain `1`/`0`),
default `true` (`getOverride()` at `:45-48`).

## Approved-tenants panel

`VendorController::showWith()` returns `['translations', 'tenantVendors']`, so the detail response
carries the vendor's `tenant_vendors` rows but **not** the nested `tenant` — `TenantVendorResource`
only emits `tenant` under `whenLoaded`, and this controller never loads it. The panel therefore
labels each row by `tenant_id` and links to `/tenants/{id}` rather than rendering a name the
payload does not contain.

Every field it shows comes from `TenantVendorResource`: `status` (the generated
`TenantVendorStatus`), `commission_percentage` (a `DECIMAL` string, rendered verbatim and never
parsed), `approved_at`, and `notes`. It is strictly read-only: approve / suspend / reject /
pending / commission all live on `/tenant-vendors` behind `tenant-vendors.*` permissions and are
documented in `tenant-vendors.md`.

## Verified Contract Constraints

1. **Vendor has no `tenant_id` anywhere** — not on the model, not on the create/update payload,
   not as a list filter. The vendor-to-tenant relationship lives exclusively in the separate
   `tenant_vendors` join resource (see Scope, and `tenant-vendors.md`).
2. **`toggle-is-active` is `PUT`, gated by `vendors.update`** — there is no `vendors.toggle` key
   (`VendorController.php:40`). It is a flip, not idempotent — same double-click risk as Tenants'
   equivalent action, and Vendors likewise has no separate deactivate/reactivate pair.
3. **`/vendors/list-dropdown` requires `vendors.show`** (`VendorController.php:38`) — different
   from every other feature's `/list-dropdown` route audited so far (Admins, Roles, Tenants are
   all auth-only). An operator who can create a vendor-referencing resource but lacks
   `vendors.show` cannot populate a vendor picker fed by this endpoint.
4. **The dropdown defaults to `per_page=10`** (`VendorController.php:117`,
   `AdminDropdown::perPageFromRequestDefault(10)`), not Roles' 100.
5. **List rows never carry a real `updated_at`.** `indexSelected()` excludes the column
   (`VendorController.php:71-74`) while `BaseVendorResource` still serializes it, so every list row
   reports `updated_at: null`. Do not build a "last modified" column from the list response.
6. **Detail never returns `addresses` despite `VendorResource` defining the field.**
   `showWith()` (`VendorController.php:76-79`) loads `['translations', 'tenantVendors']` only —
   `addresses` is never eager-loaded, so `whenLoaded('addresses', …)` always resolves to absent.
   There is no way to read a vendor's addresses from this endpoint; use the separate Vendor
   Addresses feature (`GET /vendor-addresses?vendorId={id}`, out of scope here).
7. **Detail _does_ return `tenant_vendors`**, read-only, via the eager-loaded `tenantVendors`
   relation — useful for an "approved on N tenants" summary panel, but mutating any entry (approve/
   suspend/reject/pending/commission) must go through the `tenant-vendors.*` endpoints, not this
   feature's `update`.
8. **`slug` is writable on both create and update** — the opposite of Tenants, where `code` is
   create-only and `slug` cannot be sent at all. Do not port Tenants' "hide slug on edit" UI
   decision here; render a slug input on both forms, pre-filled with the current value on edit.
9. **`is_active` is optional (`nullable`) on both create and update**, not `required` as it is for
   Admins/Tenants. Confirm the server-side default with the backend before assuming the create
   form must always submit it.
10. **`email` is required; `phone` is optional.** Admins and Tenants both require `phone`; Vendors
    does not (`StoreVendorRequest.php:29`: `phone` is `nullable`).
11. **Export filters are not whitelisted** — `exportFilters()` is not overridden, so the export
    request forwards every query parameter (including a `dateRange` the list filter bar has no
    control for) to `VendorFilter`, unlike the list's `search`/`isActive`-only whitelist. Building
    the export button by "reuse the current list filters" therefore under-uses what the endpoint
    actually accepts.
12. **Logo upload on update requires the same POST + `_method=PUT` multipart spoof as Admins'
    avatar** — the route file declares only `PUT /vendors/{id}` (`admin-api.php:23`), but Laravel's
    global method-override parameter matches a spoofed POST to that same route, and PHP does not
    populate `$_FILES` on a genuine `PUT` body. Send JSON `PUT` when no logo changes; send
    multipart `POST` with `_method=PUT` when a new logo is attached.
13. **An export matching zero vendors is a `400`** with `vendor::app.export.no_vendors_found` and
    **no job** (`VendorService.php:222-228`) — identical handling to Admins'/Tenants' equivalent.
14. **The real import is fire-and-forget** — `POST /vendors/import` returns a job id with no status
    route; only `import/validate/{job}/status` is pollable. Same dialog treatment as Admins/Tenants.
15. **Job status is the enum NAME string** (`VendorExportJobStatus`'s `->name`, not its int value)
    — same C4 pattern as every other async-job feature in this app.
16. **Writes are message-only.** Create/update/delete/toggle return no `data`
    (`BaseController::handleStore/handleUpdate/handleDestroy`, `BaseController.php:211-248`); an
    `undefined` result **is** success.
17. **No `X-Tenant-ID`, no `tenant_id` field anywhere on this surface** — Vendor is a global
    org entity; see Scope.
18. **Gating is UX only.** Every mutating control is behind `*appHasPermission`; the server
    re-checks via `permission:vendors.*` middleware.

## Error Handling

| Status | Where it occurs                                                                                                                                       | Rendering                                                                                                                                                           |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                                                                                                                              | Field-level mapping onto `email`/`phone`/`website`/`slug`/`is_active`/`{locale}.name`/`{locale}.description`; unmapped keys (e.g. `logo`) become the inline summary |
| `404`  | unknown id (`show`, `update`/`destroy`/`toggleIsActive` via `handleNotFoundException`)                                                                | Not-found state or toast; never a logout                                                                                                                            |
| `400`  | empty export (`no_vendors_found`); failed `toggleIsActive` (repository's `findOrFail` throws before the flip, or the service otherwise returns falsy) | Message shown; for export, no polling starts                                                                                                                        |
| `429`  | throttled requests (no resource-specific `throttle:` decorator was found on this controller, unlike Coupons)                         | Cooldown affordance if the server does throttle upstream                                                                                                            |

Never happens here: a 404 ending the session, an optimistic list-row update after a refused
toggle, a download link offered for an expired job.

## Screen States

| Screen        | States                                                                                                                                                                                                                                                                                                                                                                                  |
| ------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Vendor list   | loading · error + retry · ready: table (identity cell = logo/initials + name + slug, email, phone, website, active chip, `created_at`, actions — **no usable `updated_at` column**, Constraint #5) · filtered-empty (search/isActive active → clear) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each independently gated |
| Vendor form   | loading (edit) · error + retry · not-found (bad id) · ready: per-locale name/description tabs, slug input (pre-filled on edit — Constraint #8), email, phone, website, `is_active` toggle (optional — Constraint #9), logo picker (15,360,000-byte preflight) · unsaved-changes confirm                                                                                                 |
| Vendor detail | loading · error + retry · not-found · ready: identity header, contact/status/`created_at`/`updated_at` summary, translations, and a read-only "approved tenants" panel from `tenant_vendors` (Constraint #7) — **no addresses panel** (Constraint #6); links out to the separate Vendor Addresses / Tenant-Vendors features rather than rendering them inline                           |
| Export button | phases: `starting` → `polling` (status label) → `ready` (download) · `failed` (server message + retry; 429 → cooldown copy) · `expired` (message + re-run, no download) · `timeout` (manual re-check resumes polling)                                                                                                                                                                   |
| Import dialog | file rejected locally before any request (extension/size) · validation job phases as above · preview rendered defensively as labelled key/value rows · import dispatch confirmation ("processing in the background") · dispatch failure surfaced                                                                                                                                        |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`vendors`, `export`, `filters`, `table`,
  `paginator`, `validation` trees); job status labels map through `export.status.*` keys, same as
  every other async-job feature.
- Phone numbers wrapped in `<bdi dir="ltr">` on list/detail, same rationale as Admins/Tenants.
- `<app-translatable-input>` renders the `en`/`ar` name/description tabs with correct `dir` per
  panel.
- `website` is a URL and should render/edit LTR regardless of UI direction, same rationale as
  phone numbers — wrap in `<bdi dir="ltr">` or an equivalent isolation if it is shown inline with
  RTL text.
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (the data table becomes stacked cards under 768 px, matching Admins/Tenants/Roles).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `translatable-input`, `entity-select`, `not-found-state`
(roles.md), `image-upload` (multipart + the same `_method=PUT` spoof plumbing as Admins), and the
async-job machinery `export-job.service.ts`, `export-button`, `import-dialog` (admins.md). No
feature-local shared components are introduced by Vendors — unlike Tenants (working-hours/owners
editors), the sub-resources that would otherwise need bespoke editors (addresses, documents,
payout accounts, tenant-vendors) are separate features with their own screens.

## Verification

- `vendors-api.service.spec.ts` — asserts path **and verb** for every method, including:
  `toggle-is-active` is `PUT`; `isActive` serializes as `1`/`0`; `slug` is sent on both create and
  update (not stripped, unlike Tenants' `code`); `is_active` may be omitted from a payload without
  client-side error (it is `nullable` server-side); update without a logo is `PUT` JSON; update
  with a logo is `POST` `FormData` carrying `_method=PUT`; the dropdown request defaults to
  `per_page=10`; export carries **unfiltered** query params (not the list's `search`/`isActive`
  whitelist); the 0-match export `400` triggers no polling; job status parser accepts
  `VendorExportJobStatus` name strings; message-only `undefined` results treated as success for
  create/update/delete/toggle.
- `vendor-list.component.spec.ts` — all list states; two filters (`search`/`isActive`)
  URL-derived with page reset; every mutating control gated by its own permission; toggle control
  not wired to any other status action; `updated_at` column either omitted or clearly not rendered
  as a sortable/meaningful field, per Constraint #5.
- `vendor-form.component.spec.ts` — per-locale name/description validation; slug field present and
  pre-filled on both create and edit; `email` required, `phone` optional (contrast Admins/Tenants);
  logo size preflight at 15,360,000 bytes; 422 mapping onto `email`/`phone`/`website`/`slug`;
  unsaved-changes reporting.
- `vendor-detail.component.spec.ts` — confirms no addresses section renders from the detail
  payload (Constraint #6); renders the read-only `tenant_vendors` panel when present; 404 renders
  not-found.
- Export/import specs — carried over verbatim from `admins.md`'s pattern (3 s / 40-poll / terminal-
  stop / destroy-teardown contract; expired-vs-failed-download both render the expired phase);
  additionally assert the export request is **not** limited to the list's filter whitelist.

## Known Limitations and Open Questions

- **No admin-api endpoint returns a vendor's addresses from this feature's detail response.**
  `VendorResource` defines an `addresses` field but `VendorController::showWith()` never loads the
  relation (Constraint #6). The Vendor Addresses feature (`vendor-addresses.md`, out of scope here)
  is the only way to read or manage them; do not build an inline "addresses" panel on the vendor
  detail screen expecting the current endpoint to populate it.
- **`updated_at` is unusable on the list.** `indexSelected()` never selects the column, so every
  list row's `updated_at` is `null` (Constraint #5). A backend fix (add `updated_at` to
  `indexSelected()`) would be needed before a "last modified" column is meaningful; flag rather
  than silently rendering a blank/zero date.
- **`/vendors/list-dropdown` is permission-gated on `vendors.show`**, unlike the equivalent
  dropdown on Admins/Roles/Tenants (auth-only). If a future cross-feature form (e.g. a
  vendor-referencing field on another entity's create screen) needs this dropdown, its operator
  must also hold `vendors.show`, which may not be obvious from that other feature's own permission
  requirements — worth flagging in that feature's own doc when it is written.
- **`is_active` is optional on write** (Constraint #9) where the equivalent field is required on
  every other audited CRUD feature (Admins, Tenants). The resulting default when omitted was not
  traced to a migration default in this audit — confirm before relying on omission producing a
  predictable state.
- **No resource-specific throttle was found on `VendorController`** — unlike Coupons/Contact-
  Messages, which decorate their export routes with `throttle:N,1`. A 429 here would come from a
  global/platform-level throttle only, if any; the export button's cooldown handling should still
  be wired defensively even though no per-route limit was confirmed in source.
- **Export filters bypassing the list's whitelist (Constraint #11) was not exercised by any
  existing test** in `Modules/Vendor/Tests/Feature/VendorControllerTest.php` — this was inferred
  directly from `exportFilters()` not being overridden, not confirmed by a passing test asserting
  `dateRange` reaches an export. Verify behavior against a live backend before building UI that
  relies on it.
