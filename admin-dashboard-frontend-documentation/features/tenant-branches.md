# Tenant Branches — Tenancy

## Feature status (implementation 004)

- **B-001 — phone, email and timestamps are never returned on list *or* detail.** Both
  `indexSelected()` and `showSelected()` return only `['id', 'tenant_id']`, so the resource still
  emits `phone`, `email`, `created_at` and `updated_at` as `null` everywhere. The list and detail
  screens render none of those four fields. The create/edit forms still accept phone and email, and
  each field carries a visible "not returned by the platform" note (FR-028). Backend follow-up
  **OPEN-6** (004).
- **B-004 — three of five accepted list filters do nothing.** The controller accepts
  `createdBetween`, `createdBy` and `updatedBy`, but `TenantBranchFilter` implements only `search()`
  and `tenantId()`. The client never builds, parses or sends the three discarded keys (FR-008).
  Backend follow-up **OPEN-14** (004).
- **R-105 — no active state.** Branches have no `is_active` and no `toggle-is-active` route. The API
  service is constructed without `toggleActiveVerb`.

## Scope

Platform-admin view of tenant physical locations (stores, warehouses, pickup counters,
fulfillment branches) for the `admin-api` guard. A branch is tenant-owned: it carries a
required `tenant_id` and exactly one physical address (1:1, enforced by
`UNIQUE(branch_id)` on `branch_addresses`). Screens cover list, create, edit, detail, a
tenant-scoped browse view, and the async export/import workflow. There is **no status
field and no status action** on a branch (no `is_active`, no toggle/deactivate/reactivate
route) — this is a real difference from Admins and Tenants.

Branch is a sub-domain of the **Tenant module**, not a standalone module — there is no
`Modules/Branch/`. Source: `Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php`,
`Modules/Tenant/App/Http/Requests/Admin/TenantBranch/`,
`Modules/Tenant/App/resources/Admin/TenantBranch/`,
`Modules/Tenant/App/resources/Admin/BranchAddress/`, `Modules/Tenant/App/Services/TenantBranchService.php`,
`Modules/Tenant/App/Repositories/TenantBranchRepository.php`,
`Modules/Tenant/App/Filters/TenantBranchFilter.php`, `Modules/Tenant/App/Models/{TenantBranch,BranchAddress}.php`.
Business brief: `documentation/modules/branch.md` (branch is documented as a Tenant
sub-feature there too; `documentation/modules/tenant.md` is named as the canonical route/
resource source but the actual admin contract used below was read directly from the
controller, requests, resources, filter, service, repository, and enums — code is ground
truth per the task brief).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Tenant/routes/admin-api.php:30-45` · Middleware:
`TenantBranchController.php:43-49`

| Operation                | Method   | Path                                          | Permission middleware      | Frontend method                |
| ------------------------ | -------- | ---------------------------------------------- | --------------------------- | ------------------------------- |
| List branches            | `GET`    | `/tenant-branches`                              | `tenant-branches.show`      | `list(query)`                   |
| Branch dropdown          | `GET`    | `/tenant-branches/list-dropdown`                | `tenant-branches.show`      | `listDropdown(search?)`         |
| Branches by tenant       | `GET`    | `/tenant-branches/tenant/{tenantId}`            | `tenant-branches.show`      | `listByTenant(tenantId, query)` |
| Show branch               | `GET`    | `/tenant-branches/{id}`                         | `tenant-branches.show`      | `show(id)`                      |
| Create branch             | `POST`   | `/tenant-branches`                              | `tenant-branches.create`    | `create(payload)`               |
| Update branch             | `PUT`    | `/tenant-branches/{id}`                         | `tenant-branches.update`    | `update(id, payload)`           |
| Delete branch             | `DELETE` | `/tenant-branches/{id}`                         | `tenant-branches.destroy`   | `destroy(id)`                   |
| Start export              | `POST`   | `/tenant-branches/export`                       | `tenant-branches.export`    | `startExport(filters)`          |
| Export status             | `GET`    | `/tenant-branches/export/{job}/status`          | `tenant-branches.export`    | `exportStatus(jobId)`           |
| Export download           | `GET`    | `/tenant-branches/export/{job}/download`        | `tenant-branches.export`    | `downloadExport(jobId)` (blob)  |
| Import                    | `POST`   | `/tenant-branches/import`                       | `tenant-branches.import`    | `startImport(payload)`          |
| Import validation         | `POST`   | `/tenant-branches/import/validate`              | `tenant-branches.import`    | `startImportValidation(payload)`|
| Import validation status  | `GET`    | `/tenant-branches/import/validate/{job}/status` | `tenant-branches.import`    | `importValidationStatus(jobId)` |

- **`tenant-branches.*` are distinct permission keys from `tenants.*`** — branch
  management can be granted independently of tenant management
  (`TenantBranchController.php:40-42` comment, `Modules/Tenant/config/acl.php:50-76`).
  There is no `tenant-branches.deactivate`/`reactivate`/`toggle` key — branches have no
  status action at all (confirmed: no such route exists in `admin-api.php:30-45`, and
  `TenantBranch` has no boolean/status column in `TenantBranch.php:34-42`).
- **`list-dropdown` is gated by `tenant-branches.show`** (`TenantBranchController.php:44`),
  unlike Admins' and Roles' dropdown routes which are auth-only. An operator who can create
  a branch but cannot list branches will **not** be able to use the branch picker.
- **`/tenant-branches/tenant/{tenantId}`** returns branches scoped to one tenant, cross-tenant
  browsing intended for Platform Admin (`documentation/modules/branch.md:138-144` — the
  equivalent tenant-guard/user-guard routes were removed for leaking cross-tenant data; admin
  keeps this route deliberately).
- Update is `PUT` (not `POST` + spoof) and **branches never send multipart** — there is no
  file/image field anywhere in the branch payload (`TenantBranchRepository.php:25-28`
  explicitly opts branches out of file handling).

## Screens

Sidebar group **Tenancy → Tenant Branches**; hidden unless `tenant-branches.show` is
granted. All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the
session (project-wide convention, consistent with admins.md/roles.md).

| Route                        | Screen             | Route permission        | Other guards           |
| ----------------------------- | ------------------ | ------------------------ | ----------------------- |
| `/tenant-branches`             | Branch list         | `tenant-branches.show`   | —                        |
| `/tenant-branches/new`         | Create form         | `tenant-branches.create` | `unsavedChangesGuard`    |
| `/tenant-branches/:id`         | Detail              | `tenant-branches.show`   | —                        |
| `/tenant-branches/:id/edit`    | Edit form           | `tenant-branches.update` | `unsavedChangesGuard`    |
| Tenant detail Branches tab     | Tenant-scoped list  | `tenant-branches.show`   | consumes `/tenant/{tenantId}` and opens `/tenant-branches/new?tenantId={id}` |

The tenant-detail tab lazily mounts the same canonical branch list as `/tenant-branches`, fixed
to its parent tenant. It therefore retains id, identity/address columns, search, server paging,
states, row actions, and create CTA while removing only the redundant tenant filter/column and
bulk controls. Create/detail/edit/back navigation preserves the tenant context.

## Models

`TenantBranch` (detail/list — identical shape, see Constraint 3), `BranchAddress` (nested
1:1 sub-object), `TenantBranchCreatePayload` / `TenantBranchUpdatePayload` /
`ImportTenantBranchesPayload` (writes), `TenantBranchListQuery` (filters), and the job
models shared with the export/import machinery: `ExportJobDispatch`,
`ExportJobStatusResponse`, `ImportDispatch`, `ImportPreviewDispatch`. `BranchAddressType`
reads as the generated int enum (`1`=STORE, `2`=WAREHOUSE, `3`=OFFICE, `4`=OTHER,
`Modules/Tenant/App/Enums/BranchAddressType.php:5-10`) — see Constraint 6 for why the
frontend imports it rather than hand-writing wire values.

## Payload and Response Shapes

### Create payload (JSON only — no multipart variant exists)

```jsonc
{
  "en": { "name": "Downtown Store" },
  "ar": { "name": "متجر وسط البلد" },
  "tenant_id": 7,                       // required on create — see Constraint 1
  "phone": "+201234567890",             // optional
  "email": "downtown@tenant.com",       // optional
  "address": {
    // Only the street address is translatable; metadata stays flat.
    "en": { "address": "12 Main St, Cairo" },
    "ar": { "address": "١٢ شارع رئيسي، القاهرة" },
    "type": 1,
    "phone": "+2025550100",
    "country_id": 1,
    "state_id": 2,
    "city_id": 3,
    "postal_code": "11511",
    "latitude": 30.0444,                // required, -90..90
    "longitude": 31.2357                // required, -180..180
  }
}
```

Both requests build their address rules from the shared
`Modules/Tenant/App/Http/Requests/Concerns/ValidatesBranchAddress` trait, so the admin and
tenant surfaces cannot drift. It validates the per-locale `address`, coordinates, type,
phone, geography ids and postal code; Laravel 422 keys map directly to the nested form.

`StoreTenantBranchRequest::rules()` (`StoreTenantBranchRequest.php:15-51`) builds one
`{locale}.name` rule per `core()->getSupportedLanguagesKeys()` locale (translatable, like
Roles' `en.name`/`ar.name`), each backed by a closure that checks name uniqueness scoped to
`tenant_id` (`StoreTenantBranchRequest.php:27-38`). There is no `slug` input field —
`TenantBranchTranslation.slug` exists on the model but no Store/Update rule references it,
so the frontend must not attempt to set it directly.

### Update payload

Identical to create **except `tenant_id` is never sent and cannot be changed** —
`UpdateTenantBranchRequest::rules()` has no `tenant_id` rule
(`UpdateTenantBranchRequest.php:16-58`); the tenant is resolved server-side from the
existing branch (`$tenantBranch->tenant_id`, line 27) purely to scope the name-uniqueness
check. A branch can never move between tenants through this endpoint.

**`phone` and `email` are omitted on update unless the operator edits them.** The platform
never returns either field (Constraint B-001), so the edit form renders both blank whatever
is stored. Sending the blank back would erase a real value the operator never saw, so
`toTenantBranchUpdatePayload()` includes each key only when its control is `dirty` — an
absent key is left untouched by Laravel's `update()`. The form field carries the
`tenantBranches.form.hints.writeOnly` hint saying exactly that.

### List query and response

Query: `page`, `per_page` (default 10) plus the filters the admin controller forwards
(`TenantBranchController::indexFilters`, lines 97-107): `search`, `tenantId`, `tenant_id`,
`createdBetween`, `createdBy`, `updatedBy`. **Only `search` and `tenantId` actually filter
anything** — see Constraint 4. Feature 004 deliberately offers no sortable columns and sends no
sort parameter.

List row and detail (`TenantBranchResource` / `BaseTenantBranchResource`, both files are
byte-for-byte identical field lists — `TenantBranchResource.php:16-53`,
`BaseTenantBranchResource.php:16-55`): `id`, `tenant_id`, `name`, `slug`, `address` (nested
`BranchAddressResource`, only when `address` relation is loaded), `phone`, `email`,
`translations` (array keyed differently between the two — the detail resource calls
`getTranslationsArray()`, the base/list resource returns the raw `whenLoaded('translations')`
collection; do not assume identical shapes for this one field), `created_by`/`updated_by`
(`{id, name, type}`, only when loaded), `tenant` (`{id, name, slug, email, phone,
image_url}`, only when loaded), `created_at`, `updated_at`. The admin index/show controller
hooks always load `tenant`, `address`, `createdBy`, `updatedBy`
(`TenantBranchController.php:67-95`), so in practice every admin list/detail response
carries all of these.

`BranchAddressResource` (`BranchAddressResource.php:14-30`): `id`, `tenant_id`, `branch_id`,
`type` (raw int, e.g. `1`), `type_label`, `phone`, `address`, `latitude`, `longitude`,
`city_id`, `state_id`, `country_id`, nested `country`/`state`/`city` resources when loaded,
`postal_code`, `translations`, `created_at`, `updated_at`. `label` is not part of the model,
translation, request, resource, filter, import/export or seed contract.

### Export / import job payloads

Dispatch (`202`): `{ job_id, status: "QUEUED", estimated_count }` — status is the enum
**NAME string** from `TenantBranchExportJobStatus` (`QUEUED|PROCESSING|COMPLETED|FAILED|EXPIRED`,
`TenantBranchExportJobStatus.php:9-13`), not the int backing — same C4-style contract as
Admins. Status responses add `requested_at`, `completed_at`, and per state `expires_at` +
`row_count` (COMPLETED export job) or `preview` (COMPLETED import-validation job,
`TenantBranchService.php:231-235`), or `error` (FAILED, line 238). Import dispatch returns
`{ job_id, file_name, file_size }` with **no status route** for the real import — only
`import/validate/{job}/status` exists (`TenantBranchService.php:317-325` vs. the route list).

## Validation Rules

Mirrors `StoreTenantBranchRequest` / `UpdateTenantBranchRequest`
(`Modules/Tenant/App/Http/Requests/Admin/TenantBranch/`).

| Field                     | Create                                   | Update                              | Notes |
| -------------------------- | ----------------------------------------- | ------------------------------------ | ----- |
| `en.name` / `ar.name`      | required, string, max 255, unique per tenant per locale | same, excludes current branch id | one rule per `core()->getSupportedLanguagesKeys()` locale |
| `tenant_id`                | required, `exists:tenants,id`             | **never sent / not a field**         | immutable after create — Constraint 1 |
| `address` (object)         | required, array                            | required, array                      | whole object required even when unchanged |
| `address.{locale}.address` | required, string, max 5000                 | same                                  | one entry per supported locale |
| `address.latitude`         | required, numeric, between -90 and 90      | same                                  | DB column is nullable — mismatch, see Known Limitations |
| `address.longitude`        | required, numeric, between -180 and 180    | same                                  | DB column is nullable — mismatch, see Known Limitations |
| `address.type/phone/city_id/state_id/country_id/postal_code` | accepted and validated by `ValidatesBranchAddress` | same | writable metadata; 422 keys map to the nested address form |
| `phone`                    | nullable, `^\+\d{10,15}$`, max 255          | same                                  | E.164-style, same pattern family as Admins' phone |
| `email`                    | nullable, email, max 255                    | same                                  | |

Import file (`ImportTenantBranchesRequest.php:15-30`): `mimes:xlsx,xls,csv`, max `10240` KB;
`chunk_size` optional integer 10–1000 (default 500, `getChunkSize()` line 40-42); `override`
one of `'true'|'false'|'1'|'0'|1|0` (default true via `filter_var`, `getOverride()` line 45-47).

## Verified Contract Constraints

1. **`tenant_id` is create-only and comes from the request body — legitimately.** This is
   the documented exception to the tenant-isolation rule: an admin operator creating a
   branch on behalf of a tenant must supply `tenant_id` (`StoreTenantBranchRequest.php:20,42`),
   and it is validated with `exists:tenants,id`. `UpdateTenantBranchRequest` has no
   `tenant_id` rule at all — the tenant is resolved from the existing row
   (`UpdateTenantBranchRequest.php:26-27`), so a branch cannot be reassigned to a different
   tenant through this endpoint. The edit form must never render a tenant picker.
2. **No sort UI is shipped in feature 004.** The branch table presents name, owning tenant and
   address only; the fields that would naturally be sorted (`created_at`, `updated_at`) are not
   populated by the current selected-column set and are intentionally absent from the screen.
3. **List and detail resources are the same shape.** Unlike Admins (which hides sign-in
   fields from the list), `TenantBranchResource` and `BaseTenantBranchResource` render
   identical field sets, so do not special-case the list row as a reduced type. As of
   2026-08-21 both emit `translations` through `getTranslationsArray()`.

4. **`translations` is a locale-keyed OBJECT, not a list.** Astrotomic's
   `getTranslationsArray()` emits `{"en": {"name": …, "slug": …}, "ar": {…}}`. Reading it
   with `Array.prototype.find` throws at runtime. Use `translationField()` from
   `@shared/utils/translations`. The same shape applies to `address.translations`
   (`{"en": {"address": …}}`).

5. **Only the street address is translatable.** Reads carry the current-locale `address`
   and the full `address.translations` map; writes take the nested per-locale form shown
   above. `type`, `phone`, `postal_code`, coordinates and geo foreign keys stay on the base
   table and are all writable. `label` was removed end-to-end.
4. **Filters are effectively only `search` and `tenantId`.** The admin controller forwards
   `search`, `tenantId`, `tenant_id`, `createdBetween`, `createdBy`, `updatedBy`
   (`TenantBranchController.php:99-106`), but `TenantBranchFilter` implements only
   `tenantId()` and `search()` (`TenantBranchFilter.php:17-42`) — `tucker-eric/eloquentfilter`
   silently skips any input key with no matching method on the filter class, so `tenant_id`
   (snake_case duplicate), `createdBetween`, `createdBy`, `updatedBy` are accepted by the
   controller but have **zero effect** on the query. Build the filter bar with only `search`
   and `tenantId`; do not wire the other four to controls that imply they work.
5. **The full branch address payload is writable.** `ValidatesBranchAddress` now covers
   `type`, `phone`, `city_id`, `state_id`, `country_id` and `postal_code` in addition to
   coordinates and per-locale address text. The service whitelist persists the same set.
6. **Omitting `address.type` on create leaves the DB default (`STORE` = 1), not `null`.**
   Because `extractAddressData()` uses `array_intersect_key`, an absent key is dropped from
   the payload entirely rather than sent as `null`, so the migration's
   `default(BranchAddressType::STORE->value)` (`create_branch_addresses_table.php:16`)
   applies. If the create form omits a type selector, every branch silently becomes a STORE.
7. **`list-dropdown` requires `tenant-branches.show`**, unlike Admins'/Roles' auth-only
   dropdown routes (`TenantBranchController.php:44`). An operator holding only
   `tenant-branches.create` cannot use the branch picker anywhere it appears.
8. **No status/active field and no status action exists on a branch.** `TenantBranch`'s
   fillable list has no boolean/status column (`TenantBranch.php:34-42`), and no
   deactivate/reactivate/toggle route exists in `admin-api.php:30-45`. Do not build a status
   chip, filter, or action button for this resource.
9. **Branches never use multipart.** There is no image/file field in the branch payload;
   `TenantBranchRepository::fileFields()` returns `[]` explicitly
   (`TenantBranchRepository.php:25-28`). Update is always `PUT` JSON.
10. **Writes are message-only.** Create (201)/update (200)/delete (200) return no `data`
    (`TenantBranchController.php:170-252`); an `undefined` result **is** success and no
    returned id may be read.
11. **An export matching zero branches is a `400`** with `no_tenant_branches_found` and no
    job dispatched (`TenantBranchService.php:163-169`, mirrors Admins' `no_admins_found`
    pattern) — surface the message, start no polling.
12. **The real import is fire-and-forget**, exactly like Admins: `POST /tenant-branches/import`
    returns a job id (`TenantBranchService.php:317-325`) with no pollable status route; only
    `import/validate/{job}/status` exists. Do not poll after the real import dispatch.
13. **Job status is the enum NAME string** (`TenantBranchExportJobStatus`, int-backed
    generated enum cannot parse it) — same C4-style contract as Admins.
14. **Job ownership is enforced server-side and presents as 404, not 403.**
    `findOwnedExportJob()` (`TenantBranchService.php:290-298`) returns `null` for a job that
    exists but belongs to a different admin, and the controller/service turn that into a
    generic not-found — never leaking that the job exists.
15. **`getByTenantId` (admin) does an unscoped cross-tenant lookup by design** — it is a
    deliberate Platform Admin capability, not a tenant-isolation bug
    (`documentation/modules/branch.md:138-144` explains the tenant-guard/user-guard
    equivalents were removed for exactly the leak this admin route is allowed to have).
16. **`X-Tenant-ID` is not required and `tenant_id` legitimately appears in the create
    body** — this is the documented plan.md §5 exception for tenant-owned resources created
    by a Platform Admin; do not flag it as a tenant-isolation violation the way a bare
    `tenant_id` in a request body normally would be.
17. **Gating is UX only.** Every control should be behind `*appHasPermission` with the six
    `tenant-branches.*` keys (`show`, `create`, `update`, `destroy`, `export`, `import`);
    the server re-checks via the six `permission:` middleware entries
    (`TenantBranchController.php:44-49`).

## Error Handling

| Status | Where it occurs                                    | Rendering |
| ------ | --------------------------------------------------- | --------- |
| `422`  | create/update validation                             | Field-level mapping onto `en.name`/`ar.name`, `tenant_id` (create only), `address.address`/`address.latitude`/`address.longitude`, `phone`, `email`; unmapped keys become the inline summary |
| `404`  | unknown id (show/update/destroy), another admin's export/import-preview job, `downloadExported` for a missing/unowned/unfinished/expired job | Not-found state or toast; never a logout |
| `400`  | delete failure (`deleted-failed` message), empty export (`no_tenant_branches_found`), import file errors (invalid type/too large/upload failure) surfaced via `handleImportResult` | Message shown; for export, no polling starts |
| `403`  | permission denial on any of the six `tenant-branches.*` middleware entries | Standard forbidden handling — redirect to `/forbidden` on direct navigation, toast on an in-page action; never signs out |

Never happens here: a status/toggle action (none exists), a delete refusal for "last branch"
or similar business-rule 400 body (unlike Admins' privilege refusals, `TenantBranchController`
has no analogous domain-refusal branch beyond the generic `deleted-failed`), or a download
link offered for an expired/failed export job (falls back to not-found treatment, Constraint 14).

## Screen States

| Screen             | States |
| -------------------- | ------ |
| Branch list          | loading · error + retry · ready: table (name, owning tenant, address summary, actions) · filtered-empty (search/tenant filter active → clear filters) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each independently gated · no sortable columns and no phone/email/timestamp columns (B-001) |
| Branch form          | loading (edit) · error + retry · not-found (bad id) · ready: translatable name (en/ar), tenant picker (create only; disabled and preselected when reached with `?tenantId=`; read-only context on edit — Constraint 1), full address sub-form (per-locale street, type, address phone, postal code, country/state/city cascade and required location), branch phone/email, inline summary + field errors · unsaved-changes confirm |
| Branch detail        | loading · error + retry · not-found · ready: identity header, tenant summary, full address block with `type_label` and nested geography names, names by language, audit actors; no branch phone/email/timestamps (B-001) |
| Tenant detail Branches tab (`GET /tenant-branches/tenant/{tenantId}`) | same states as the main list, no owning-tenant column, first fetch deferred until the tab is selected, add action opens create with the tenant fixed |
| Export button         | phases: `starting` → `polling` (status label) → `ready` (download) · `failed` (server message + retry) · `expired`/`not-found` (message + re-run, no download — job ownership and expiry both present as 404, Constraint 14) · `timeout` (manual re-check resumes polling) |
| Import dialog         | file rejected locally before any request (extension/size) · validation job phases as above · preview rendered defensively as labelled key/value rows (`stats_snapshot`, no fixed shape) · import dispatch confirmation ("processing in the background") · dispatch failure surfaced |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`tenantBranches`, `export`, `filters`,
  `table`, `paginator`, `validation` trees); job status labels map through
  `export.status.*` keys (shared machinery with Admins/Tenants).
- Name is translatable per-locale (`en.name`/`ar.name`) via the same `translatable-input`
  block introduced in roles.md; Arabic name entry is right-to-left regardless of UI
  direction.
- Phone numbers are strictly LTR; wrap in `<bdi dir="ltr">` on both list and detail, same
  rationale as Admins.
- `address.address` is free text and may itself be entered in Arabic; no special bidi
  handling is applied beyond the field's own `dir` (inherits UI direction).
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at
  narrow widths (stacked cards under 768 px), consistent with the rest of the CRUD blueprint.

## Shared Building Blocks

Consumes the blocks introduced by roles.md/admins.md: `data-table`, `filter-bar`,
`translatable-input`, `entity-select` (tenant picker, sourced from `GET /tenants/list-dropdown`
per the Tenants feature — not documented here), `not-found-state`, and the async-job
machinery (`core/api/export-job.service.ts`, `shared/components/{export-button,import-dialog}`)
carried over unchanged from admins.md, including its 3 s / 40-poll / terminal-stop /
destroy-teardown polling contract. Feature 004 extends `filter-bar` with the reusable remote
entity filter needed for the owning-tenant picker.

Since the 2026-08-21 hardening pass the feature also consumes:

| Block | Why |
|---|---|
| `shared/components/location-picker/location-picker-field` | The "Select location" control. Its form value is the `{latitude, longitude}` pair; it opens a Google Maps dialog and emits reverse-geocoded per-locale addresses separately. |
| `shared/components/location-picker/location-map` | Read-only marker map on the detail screen. |
| `shared/components/translatable-input` | Separate locale groups carry branch `name` and address `address`; the removed `label` control is no longer rendered or submitted. |
| `features/geo/components/geo-cascade` | Correlated country/state/city selectors for the writable address ids. |
| `shared/utils/crud-adapters` | `exportButtonApi()` / `importDialogApi()` replace the five-line adapters each list used to repeat. |
| `shared/utils/route-params` | `numericRouteId()` — one definition, previously copied into ten components. |
| `shared/utils/page-status` | `PageStatus` — replaces the eight local `DetailStatus`/`FormStatus` aliases. |
| `shared/utils/text` | `normalizeOptionalText()`. |
| `shared/utils/translations` | `translationField()` for the locale-keyed map. |

**Maps configuration.** The picker reads `environment.googleMapsApiKey`, which ships blank.
`GoogleMapsLoader` loads the SDK on demand (Maps JavaScript + Places + Geocoding) and
reports `unconfigured` when the key is empty — in that state the picker degrades to two
plain latitude/longitude number inputs so a branch can still be created. Nothing about the
payload changes either way.

## Verification

Ground-truth backend test coverage exists at
`Modules/Tenant/Tests/Feature/TenantBranchControllerTest.php`: unauthenticated index is
rejected (`test_admin_branch_index_unauthenticated_is_rejected`), `tenant-branches.show` is
enforced separately from `tenants.*` (`test_admin_branch_index_requires_tenant_branches_show`),
authorized index returns 200, store returns 201, show on a missing id returns 404, and update
succeeds without throwing. No admin-guard export/import/import-validate feature tests were
found in this file — those endpoints are covered only by the service/job unit-level code read
above, not by a feature test; treat the export/import contract as verified from source but not
from an executed test, and flag this gap to backend if end-to-end coverage matters before
building the export/import screens.

Frontend spec coverage should mirror admins.md's list: `tenant-branches-api.service.spec.ts`
(path + verb per endpoint; `tenant_id` present only on create; `address` object always sent
on update; status parser accepts enum name strings; message-only writes treated as success),
`tenant-branch-list.component.spec.ts` (all list states; only `search`/`tenantId` filters
affect results — assert the discarded query params are absent; no sortable columns), `
tenant-branch-form.component.spec.ts` (tenant picker create-only, fixed from `?tenantId=`, and absent
on edit; address required-subfield validation; 422 mapping onto nested `address.*` keys), `
tenant-branch-detail.component.spec.ts` (404 handling, no status controls rendered),
`export-button`/`import-dialog` specs reused from admins.md's machinery.

## Known Limitations and Open Questions

- **Latitude/longitude are `required` in the form but nullable in the schema.** The DB
  columns (`create_branch_addresses_table.php:20-21`) allow `null`, but both Store and
  Update rules make them `required`. There is no code path today (through this admin
  surface) that can create a branch address with a null lat/lng, even though the schema
  permits it — likely reserved for a future import path or a relaxed rule; do not build a
  "no location yet" state for the admin form.
- **No admin-guard feature test for export/import.** `TenantBranchControllerTest.php` covers
  only index/store/show/update for the admin surface; export/import/import-validate
  correctness is verified from source (service + job classes) but has no executed test at
  time of writing.
- **`slug` exists on the model but has no writable field.** `TenantBranchTranslation.slug`
  is readable in the resource's `translations` payload but neither Store nor Update rules
  expose a way to set it — presumably server-generated from `name`; do not add a slug input
  to the form without confirming generation behavior with backend.
- **No `tenant-branches.deactivate`/`reactivate`/`toggle` key and no status field** —
  confirmed absent, not merely undocumented (Constraint 8). If a future spec adds branch
  deactivation, expect a new column and new permission keys, not a repurposed existing one.
- **`getByTenantId`'s tenant-guard and user-guard siblings were removed for tenant-isolation
  leaks** (`documentation/modules/branch.md:138-144`); the admin version is intentionally
  kept unscoped. If this module is ever refactored, do not "fix" the admin route to match
  the removed ones — cross-tenant browsing is the intended Platform Admin capability here.
