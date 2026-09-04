# Tenants — Tenancy

## Feature status (implementation 003 → amended by 004 → read-path correction)

- **R-001 — the list does not return `email`, `phone` or `updated_at`.** `indexSelected()` never selects
  those columns, so every list row serializes them as `null`. They are detail-only fields; the list screen
  renders neither column, and the search field carries a hint noting that search still matches both
  server-side. Follow-up **OPEN-5** asks the backend to populate or stop advertising them.
- **R-002 — the detail response always carries `translations`.** `TenantResource` emits `translations`
  unconditionally (not behind a `whenLoaded()`), so the edit form pre-fills both locale names reliably.
- **D-003 corrected (2026-08-22).** Feature 004 shipped blind editors because
  `TenantController::showWith()` then returned `[]`. `TenantResource` had always declared both relations;
  the backend now eager-loads `workingHours.slots` and `owners`, so tenant show returns the current values
  and both replace-all editors pre-fill. The old **B-003** conclusion was also false: the owners request
  accepts an empty array, so a zero-owner set and removal of the last owner are supported.
- **D-002 — tenant deletion has no dependent-record safeguard on the backend.** The client guards it with a
  typed-name confirmation whose copy states the deletion is irreversible and that no safeguard applies to the
  tenant's users, branches or administrators. Follow-up filed with the backend team.
- **US3 (004/005 follow-up) — tenant detail is tabbed.** Overview holds the previous content;
  Branches, Admins, and Roles tabs lazily mount their canonical lists fixed to that tenant and
  pre-fill tenant-scoped create flows.

## Scope

Platform-level CRUD over the tenant entity itself: each row is an independent storefront/business
that the rest of the platform is scoped to. Screens cover list, create, edit, detail, active-status
toggle, the async export/import workflow, and pre-filled replace-all working-hours and owners
editors plus a Branches tab on the detail screen. Users are platform operators holding `tenants.*`
permissions (branch tab also requires `tenant-branches.show`).

**Tenants is architecturally different from every cross-tenant-filtered resource** (Users, FAQs,
Categories, …) described in plan.md §5. Those resources *carry* a `tenant_id` column and are
optionally filtered by `?tenantId=`. `Tenant` itself has no `tenant_id` — it **is** the scope other
rows point at. Consequently:

- There is no `?tenantId=` filter here and no `tenant_id` field on the payload — `id` is the tenant
  identifier everywhere else in the app.
- `<app-tenant-select>` (plan.md §5.2) is *fed by* this feature's `/tenants/list-dropdown`, not the
  other way around.
- No `X-Tenant-ID` header is ever sent — this is the `admin-api` guard, platform-scoped, same as
  Admins/Roles (plan.md §3.5).

Source: `Modules/Tenant/routes/admin-api.php`, `Modules/Tenant/App/Http/Controllers/Admin/TenantController.php`,
`Modules/Tenant/App/Http/Requests/Admin/{Tenant,WorkingHours}/**`,
`Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/UpdateTenantOwnerRequest.php`,
`Modules/Tenant/App/Models/Tenant.php`, `Modules/Core/App/Models/{WorkingHour,WorkingHourSlot}.php`,
`Modules/Tenant/App/resources/Admin/Tenant/**`, `Modules/Core/App/resources/Admin/WorkingHour/WorkingHourResource.php`,
`Modules/Tenant/App/Services/TenantService.php`, `Modules/TenantAdmin/App/Services/TenantAdminService.php`
(`replaceOwners`), `Modules/Tenant/App/Filters/TenantFilter.php`, `Modules/Tenant/config/acl.php`.
Frontend target: `src/app/features/tenants/` (plan.md §2, feature-folder shape).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Tenant/routes/admin-api.php:9-27` · Middleware: `TenantController.php:47-53`

| Operation                | Method | Path                                    | Permission middleware | Frontend method                  |
| ------------------------ | ------ | ---------------------------------------- | ---------------------- | --------------------------------- |
| List tenants              | `GET`  | `/tenants`                              | `tenants.show`         | `list(query)`                     |
| Tenant dropdown           | `GET`  | `/tenants/list-dropdown`                | auth only               | `listDropdown(search?)`           |
| Create tenant              | `POST` | `/tenants`                              | `tenants.create`       | `create(payload)`                 |
| Show tenant                | `GET`  | `/tenants/{id}`                         | `tenants.show`         | `show(id)`                        |
| Update tenant               | `PUT`  | `/tenants/{id}`                         | `tenants.update`       | `update(id, payload)`             |
| Delete tenant               | `DELETE` | `/tenants/{id}`                       | `tenants.destroy`      | `destroy(id)`                     |
| Toggle active status        | `PUT`  | `/tenants/{id}/toggle-is-active`        | `tenants.update`       | `toggleActive(id)`                |
| Update working hours          | `PUT`  | `/tenants/update-working-hours/{id}`    | `tenants.update`       | `updateWorkingHours(id, payload)` — replace-all |
| Update owners                 | `PUT`  | `/tenants/update-owners/{id}`           | `tenants.update`       | `updateOwners(id, payload)` — replace-all; empty array valid |
| Start export                | `POST` | `/tenants/export`                       | `tenants.export`       | `startExport(filters)`            |
| Export status                | `GET`  | `/tenants/export/{job}/status`          | `tenants.export`       | `exportStatus(jobId)`             |
| Export download              | `GET`  | `/tenants/export/{job}/download`        | `tenants.export`       | `downloadExport(jobId)` (blob)    |
| Import                       | `POST` | `/tenants/import`                       | `tenants.import`       | `startImport(payload)`            |
| Import validation             | `POST` | `/tenants/import/validate`              | `tenants.import`       | `startImportValidation(payload)`  |
| Import validation status      | `GET`  | `/tenants/import/validate/{job}/status` | `tenants.import`       | `importValidationStatus(jobId)`   |

- **All four sub-actions — `update`, `updateWorkingHours`, `updateOwners`, `toggleIsActive` — share
  one permission key, `tenants.update`** (`TenantController.php:50`). There is no dedicated
  `tenants.toggle` or `tenants.update-working-hours` key; do not invent one.
- **Toggle-active is `PUT`, not `POST`.** Unlike Admins' three-endpoint status model
  (`deactivate`/`reactivate`/`toggle-status`), Tenants has exactly one status action —
  `PUT /{id}/toggle-is-active` — matching plan.md §6.3's note that "Tenants and Vendors use PUT"
  where Categories/Brands/Taxes use `PATCH`. It is a flip (`1 ⇄ 0`), not idempotent — same
  double-click risk as Admins' `toggle-status`; there is no separate deactivate/reactivate pair to
  fall back on here, so the confirm dialog is the only guard against an accidental re-toggle.
- **Working hours and owners are both `PUT`, both under the *singular* segment `/tenants/{action}/{id}`
  — not `/tenants/{id}/{action}`.** Verified path shape: `PUT /tenants/update-working-hours/{id}` and
  `PUT /tenants/update-owners/{id}` (`admin-api.php:23-24`). Every other tenant sub-route
  (`toggle-is-active`) puts `{id}` first; these two put it last. Get the URL builder for these two
  right — a naive `${id}/update-working-hours` 404s.
- **The ACL catalogue (`Modules/Tenant/config/acl.php`) declares two keys with no route behind
  them: `tenants.act-as` and `tenants.cross-tenant`.** Neither appears in `admin-api.php`. Do not
  wire any control to them — they exist in the permission catalogue (so they render in the Roles
  permission matrix, see roles.md) but back no functionality on this surface today.
- Exports/imports follow plan.md §6.5 pattern **A (async job)** — confirmed directly against the
  route file: `export`, `export/{job}/status`, `export/{job}/download`, `import`,
  `import/validate`, `import/validate/{job}/status`, all present. This matches the plan's summary
  table for Tenants.
- `TenantController` has **no `destroy` guard beyond `tenants.destroy`** — no super-admin-style
  "cannot delete tenant 1" protection exists in the controller/service (contrast Roles' hidden
  delete for id 1). `Tenant::booted()` cascades a `workingHours()->delete()` on tenant deletion
  (`Tenant.php:74-78`); no cascade guard for owners/branches/users is visible in this controller.

## Screens

Sidebar group **Tenancy → Tenants** (alongside Tenant Branches and Tenant Admins; Tenant Roles is
available only from tenant detail and direct deep links). All routes lazy-loaded; guard
failure redirects to `/forbidden` and never ends the session.

| Route                       | Screen             | Route permission | Other guards           |
| ---------------------------- | ------------------ | ----------------- | ------------------------ |
| `/tenants`                   | Tenant list         | `tenants.show`    | —                         |
| `/tenants/new`                | Create form         | `tenants.create`  | `unsavedChangesGuard`    |
| `/tenants/:id`                 | Detail              | `tenants.show`    | —                         |
| `/tenants/:id/edit`             | Edit form           | `tenants.update`  | `unsavedChangesGuard`    |
| `/tenants/:id/working-hours`    | Pre-filled working-hours editor | `tenants.update` | `unsavedChangesGuard` |
| `/tenants/:id/owners`           | Pre-filled owners editor | `tenants.update` | `unsavedChangesGuard` |

The editors share `tenants.update`, initialize from the optional `working_hours` and `owners` fields
on tenant show, retain an honest replace-all notice and confirmation, and save through the inverted
action-before-id PUT paths. List payloads omit both optional relations.

## Models

`TenantListItem` (list row — from `BaseTenantResource` constrained by `indexSelected()`:
`id`, `code`, `type`, `is_active`, `image_url`, `name`, `slug`, `created_at`, `users_count`; **no
`email`, `phone` or `updated_at` — they serialize as `null` on every row and are omitted from the
type entirely, R-001**), `Tenant` (detail — from `TenantResource`, adds `email`, `phone`,
`updated_at` and an always-present `translations` array, R-002), `TenantTranslation`,
`TenantCreatePayload` / `TenantUpdatePayload` (writes — update never declares `code`, FR-021),
`TenantListQuery` (filters), `WorkingHour`/`WorkingHourSlot` (show reads), `WorkingDay`/`WorkingSlot`
(replace-all writes), `TenantOwner` (nested show read), plus the job models shared with
Admins/Roles: `ExportJobDispatch`, `ExportJobStatusResponse`, `ImportDispatch`,
`ImportPreviewDispatch`, `ExportJobStatus`, `ExportJobPhase`. Read hours include persistence fields
(`id`, `day_name`, slot ids); write hours deliberately do not.

`permission_type`-style dual representation does **not** apply here — `type` (`TenantTypeEnum`,
1–6, `RETAILER` default) is a plain int on both read and write; no string form exists (contrast
Roles' `permission_type`).

## Payload and Response Shapes

### Create / update payload

```jsonc
// POST /tenants or PUT /tenants/{id}
{
  "en": { "name": "Acme Storefront" },
  "ar": { "name": "أكمي" },
  "code": "acme-01",              // create only — nullable, unique; NOT accepted on update
  "type": 1,                      // required int, TenantTypeEnum 1-6
  "is_active": 1,                 // required, 0|1
  "email": "ops@acme.com",        // nullable, unique
  "phone": "+201234567890",       // required, ^\+\d{10,15}$, unique (ignoring self on update)
  "image": "<file>"               // sometimes; multipart only when present
}
```

`code` has no rule at all in `UpdateTenantRequest` — sending it on update is silently ignored by
validation (not in the rule set, so unvalidated) but the update path is `PUT` and
`TenantResource`/`BaseTenantResource` do not expose a way to change it after creation through this
controller. Treat `code` as create-only in the form.

There is **no `slug` field in either request** — `slug` is a translated attribute
(`$translatedAttributes = ['name', 'slug']` on the model) but neither `StoreTenantRequest` nor
`UpdateTenantRequest` validates it, meaning it is either server-generated or simply unset; do not
render a slug input.

### Working-hours update payload

```jsonc
// PUT /tenants/update-working-hours/{id}
{
  "working_days": [
    {
      "day": 1,                          // WeekDay enum: 1=Sunday … 7=Saturday
      "is_open": 1,                      // 0|1, required
      "slots": [                         // required only when is_open is truthy
        { "from": "09:00", "to": "13:00" },  // H:i (24h, no seconds) — validated with date_format:H:i
        { "from": "16:00", "to": "20:00" }
      ]
    },
    { "day": 7, "is_open": 0, "slots": [] }
  ]
}
```

Response is message-only (`messageResponse`, no `data`) — see Constraint #2. The **read shape**
(what a `WorkingHourResource` looks like, for reference — it does not currently reach this
controller's responses, see Constraint #1) uses `from`/`to` `H:i:s` strings sourced from
`start_time`/`end_time` columns, plus a server-localized `day_name`.

### Owners update payload

```jsonc
// PUT /tenants/update-owners/{id}
{ "owner_ids": [14, 27] }
```

`owner_ids.*` must `exist:tenant_admins,id` — **the request does not scope the existence check to
the target tenant** (`UpdateTenantOwnerRequest.php:15`: `'owner_ids.*' => ['integer',
'exists:tenant_admins,id']` — no `where('tenant_id', …)` on the rule). The service-layer
`replaceOwners()` still only ever mutates rows already filtered by `tenant_id` (`clearOwners`/
`setOwners` in `TenantAdminRepository.php:119-134` both `where('tenant_id', $tenantId)`), so a
cross-tenant id passed here is validated as "exists" but silently has **no effect** rather than
promoting an admin on the wrong tenant — do not rely on the 422 to catch a wrong-tenant id; the
picker (see Constraints #6) is the actual guard.

Response is message-only, same envelope as working hours. `replaceOwners()` is transactional:
demote-all then promote-selected in one `DB::transaction` (`TenantAdminService.php:201-207`).
Feature 004 blocks `owner_ids: []` before dispatch; the operator cannot remove every owner from
this screen.

### List query and response

Query: `page`, `per_page` (snake_case, default 10) plus exactly the three filters
`TenantFilter` whitelists (camelCase): `search` (matches translated `name`, translated `slug`,
`code`, `email`, `phone` — `TenantFilter.php:12-19`), `type` (int, `TenantTypeEnum` value),
`isActive` (`1`|`0`). **No `tenantId` filter** — see Scope. Empty filters are omitted from the
query string.

List row (`Paginated<TenantListItem>`, from `BaseTenantResource`): `id`, `code`, `type`,
`is_active`, `image_url`, `name`, `slug`, `created_at`, `users_count`. **The list does not carry
`email`, `phone` or `updated_at`** — `indexSelected()` omits the columns, so the resource emits them
as `null` on every row (R-001); they are detail-only. Note the **list carries `users_count`**
(`indexWithCount(): ['users']`, `TenantController.php:76-79`) — a column Admins' list does not have
an equivalent of; it renders as a plain, **not sortable** column (no sort param exists —
Constraint #9).

### Export / import job payloads

Identical shape and semantics to Admins (see `admins.md`), driven by the same
`showExportJob()`/`AdminExportJobStatus`-style pattern but backed by `TenantExportJobStatus`
(`Modules/Tenant/App/Enums/TenantExportJobStatus.php`, int-backed `1..5`, name strings
`QUEUED|PROCESSING|COMPLETED|FAILED|EXPIRED`). Export dispatch (`202`) returns
`{ job_id, status: "QUEUED", estimated_count }`; a `0`-match export returns a **`400`** with
message `tenant::app.export.no_tenants_found` and no job (`TenantService.php:70-76`) — same
"surface the message, start no polling" handling as Admins. Completed status adds `expires_at` +
`row_count`; failed adds `error`; import-validate completed adds `preview` (the job's
`stats_snapshot`, shape not pinned — same caveat as Admins' OPEN-3). Job expiry is **24 hours**
(`Modules/Tenant/config/config.php:11`, `export_job_expiry_hours`). The real import
(`POST /tenants/import`) is fire-and-forget exactly like Admins: returns
`{ job_id, file_name, file_size }` with no status route.

## Validation Rules

Mirrors `StoreTenantRequest` / `UpdateTenantRequest` / `UpdateWorkingHoursRequest` /
`UpdateTenantOwnerRequest`; client validators run before any request.

| Field                | Create                                    | Update                                    | Notes |
| --------------------- | ------------------------------------------ | -------------------------------------------- | ----- |
| `{locale}.name`         | required, string, max 255 (per active locale) | same                                          | one control per supported locale (`en`/`ar`) |
| `code`                   | nullable, string, max 255, unique          | **not validated / not sent**                | create-only field |
| `type`                   | required, int, `in:` `TenantTypeEnum` values (1–6) | same                                    | select bound to the generated enum |
| `is_active`              | required, `0`\|`1`                          | required                                      | select |
| `email`                  | nullable, valid, unique                     | nullable, valid, unique ignoring self        | |
| `phone`                  | required, `^\+\d{10,15}$`, unique          | required, unique ignoring self                | same E.164-ish pattern as Admins' phone |
| `image`                  | optional file; jpeg/png/jpg/svg; max `15000` KB = 15,360,000 bytes | same | **3× Admins' 5,000 KB avatar limit** — do not reuse the Admins avatar validator's max unmodified |
| `working_days`           | required, array                            | (working-hours endpoint, not create/update)  | |
| `working_days[].day`     | required, int, `in:1..7` (`WeekDay`)       | | |
| `working_days[].is_open` | required, `0`\|`1`                          | | |
| `working_days[].slots`   | array; **required when `is_open` is truthy** (`required_if`) | | omit or send `[]` when closed |
| `working_days[].slots[].from`/`.to` | required with slots, `H:i` format | | 24h, no seconds — do not send `H:i:s` |
| `owner_ids`              | required, array                             | (owners endpoint)                            | |
| `owner_ids[].*`          | integer, `exists:tenant_admins,id` (unscoped — see Payload section) | | |

Import file: extension `xlsx`/`xls`/`csv`, max `10240` KB = 10,485,760 bytes; `chunk_size` optional
integer 10–1000 (default 500); `override` accepted as `true`/`false`/`1`/`0`/`1`(int)/`0`(int)
(`ImportTenantsRequest.php:28` — a wider accepted set than Admins' plain `1`/`0`), default `true`.

## Verified Contract Constraints

1. **Tenant show returns `working_hours` and `owners`; list does not.**
   `TenantController::showWith()` now returns `['workingHours.slots', 'owners']`, activating those
   two `whenLoaded()` branches. `working_days`, `day_off`, `tenant_admins`, `created_by`, and
   `updated_by` remain absent because their relations are not eager-loaded. The two returned fields
   are therefore optional on the shared `Tenant` TypeScript model.
2. **Both `updateWorkingHours` and `updateOwners` are message-only writes** — no `data` in the
   response envelope, same as every other Tenants mutation. `undefined` **is** success.
3. **`updateWorkingHours` replaces the full set, not a per-day patch.** `WorkingHoursService::
   createOrUpdate()` is invoked with the whole `working_days` array every call
   (`TenantService.php:40-46`); the form must submit all 7 days each time, not just the one edited.
4. **`updateOwners` fully replaces the owner set inside one transaction** — demote-all then
   promote-selected (`TenantAdminService.php:201-207`). There is no incremental endpoint.
   `UpdateTenantOwnerRequest` has `required|array` but no `min:1`, so `owner_ids: []` is valid.
5. **`exists:tenant_admins,id` on `owner_ids.*` is not tenant-scoped at the validation layer** — a
   cross-tenant admin id passes validation (422-safe) but has zero effect at the repository layer,
   which filters by `tenant_id` regardless (Payload section). Do not treat a 200 response as
   confirmation the selected ids belong to this tenant; the picker must source ids only from this
   tenant's admins.
6. **The nested owners relation uses `BaseTenantAdminResource`.** It identifies each current owner
   with `id`, `tenant_id`, `role_id`, `name`, `email`, `image_url`, active/blocked/owner flags,
   deletion marker, and timestamps. The owners editor uses those rows for preselection and the
   tenant-admin list only for additional candidates.
7. **`updateWorkingHours` and `updateOwners` are gated by the same `tenants.update` key as the
   plain `update` action** (`TenantController.php:50`) — there is no `tenants.update-working-hours`
   or `tenants.update-owners` key. An operator who can edit a tenant's name can always edit its
   hours and owners; do not add finer-grained gating client-side that the backend doesn't enforce.
8. **`toggle-is-active` is `PUT`** (not `POST` as in Admins' three status endpoints) and is
   **not idempotent** — same "don't wire the deactivate-style button to it and double-click" risk
   documented in admins.md, but Tenants has no separate deactivate/reactivate pair to prefer
   instead; the confirm dialog is the only mitigation.
9. **There is no sort parameter** on `GET /tenants` (mirrors Admins' OPEN-1 and Roles' OPEN-1) —
   ordering is fixed; `users_count` is not sortable despite looking like a natural sort column.
10. **`code` is create-only.** `UpdateTenantRequest` has no `code` rule; do not render or submit
    a `code` field on the edit form.
11. **Two ACL keys exist with no backing route** — `tenants.act-as`, `tenants.cross-tenant`
    (`Modules/Tenant/config/acl.php:34-41`). They render in the Roles permission matrix (a role can
    be granted them) but no `tenants.*` control in this feature should ever check them.
12. **An export matching zero tenants is a `400`** with `tenant::app.export.no_tenants_found` and
    **no job** — identical handling to Admins' `no_admins_found`.
13. **The real import is fire-and-forget** — `POST /tenants/import` returns a job id with no status
    route; only `import/validate/{job}/status` is pollable. Same dialog treatment as Admins.
14. **Job status is the enum NAME string** (`TenantExportJobStatus`'s `->name`, not its int value) —
    same C4 pattern as every other async-job feature in this app.
15. **No `X-Tenant-ID`, no `tenant_id` field anywhere on this surface** — Tenant *is* the scope;
    see Scope section.
16. **Gating is UX only.** Every mutating control is behind `*appHasPermission`; the server
    re-checks via `permission:tenants.*` middleware.

## Error Handling

| Status | Where it occurs                                            | Rendering |
| ------ | ------------------------------------------------------------ | ---------- |
| `422`  | create/update validation; working-hours validation (wrapped in a try/catch that re-throws as a structured 422, `TenantController.php:268-274`) | Field-level mapping onto `code`/`email`/`phone`/`type`/`is_active`/`{locale}.name`; nested `working_days.*.slots.*.from` style keys map onto the matching repeater row |
| `404`  | unknown id (`show`, `update` via `handleNotFoundException`, `destroy`), unowned/unknown export job | Not-found state or toast; never a logout |
| `400`  | empty export (`no_tenants_found`); failed `toggle-is-active` (service returns `false`, e.g. tenant not found at repository layer) | Message shown; for export, no polling starts |
| `429`  | throttled requests (export/import share the platform-wide throttle behavior, no resource-specific `throttle:` decorator was found on this controller unlike Coupons) | Cooldown affordance if the server does throttle upstream |

Never happens here: a 403/404 ending the session, an optimistic list-row update after a refused
toggle, a download link offered for an expired job. Unlike Admins, `updateOwners`'s catch-all
(`TenantController.php:290-292`) routes every non-validation exception straight to
`internalServerErrorResponse` (500) — a domain refusal from `TenantAdminService::replaceOwners()`
(if one is ever added) is not distinguished from an unexpected error today; treat any 500 from this
endpoint as a generic failure, not a mapped business rule.

## Screen States

| Screen                | States |
| ---------------------- | ------- |
| Tenant list             | loading · error + retry · ready: table (identity cell = logo/initials + name, code column, type chip, active chip, `users_count`, `created_at`, actions — **no email or phone column**, R-001) · filtered-empty (search/type/isActive active → clear) · plain empty (→ create when permitted) · out-of-range page recovery · search-field hint noting search also matches email and phone · toolbar: export + import + create, each independently gated |
| Tenant form              | loading (edit) · error + retry · not-found (bad id) · ready: per-locale name tabs, type select, active select, email/phone, logo picker (15,360,000-byte preflight — **not** the admin avatar's 5,120,000), `code` shown only on create · unsaved-changes confirm |
| Tenant detail            | loading · error + retry · not-found · ready: identity header, stats, contact/classification/names cards, current seven-day hours and current owners cards, permission-gated Branches/Admins/Roles tabs, and update actions; audit actors remain absent because they are not eager-loaded |
| Working-hours editor | loading/error/not-found · replace-all notice · current values pre-filled in `WeekDay` order · missing API days filled closed · never-configured empty state with a seven-day closed editor · client slot/range validation · confirmation · unsaved guard |
| Owners editor         | loading/error/not-found · replace-all notice · current owners pre-selected as name/email chips · zero-owner empty state · candidates from `/tenant-admins/tenant/{tenantId}` · existing-owner removal including the last owner · no-admins/cannot-view-candidates states · confirmation |
| Export button             | phases: `starting` → `polling` → `ready` (download) · `failed` (retry) · `expired` (re-run, no download) · `timeout` (manual re-check) |
| Import dialog              | file rejected locally before any request · validation job phases as above · defensive preview rendering · dispatch confirmation ("processing in the background") |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`tenants`, `export`, `filters`, `table`, `paginator`,
  `validation` trees); `WeekDay` labels are **not** taken from the backend's `day_name`
  because runtime language switching should not depend on the locale used for the earlier request —
  build the labels client-side from the generated `WeekDay` enum and
  wire them through the app's own i18n, exactly as plan.md §9.3 prescribes for every enum
  ("Labels are not generated... wire it through the i18n service").
- Phone numbers wrapped in `<bdi dir="ltr">` on list/detail, same rationale as Admins.
- `<app-translatable-input>` renders the `en`/`ar` name tabs with correct `dir` per panel.
- Time-of-day inputs (`working_days[].slots[].from/to`) are `H:i` 24-hour values — locale-neutral,
  no AM/PM formatting needed, but confirm the time picker widget emits `H:i` and not `H:i:s` before
  submit (Validation Rules).
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (data table becomes stacked cards under 768 px, matching Admins/Roles).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `translatable-input`, `avatar-field`, `not-found-state`
(roles.md), `type-to-confirm-dialog` (D-002 delete), and the async-job machinery
`export-job.service.ts`, `export-button`, `import-dialog` (admins.md). Also the source of
`<app-tenant-select>` (plan.md §5.2 — fed by this feature's `/tenants/list-dropdown`, consumed by
every cross-tenant feature elsewhere in the app).

Feature 003 added no new shared component (R-004) because it cloned the Admins blueprint. It does
add four *optional, defaulted* inputs to existing shared blocks, each because the block hard-coded
an admins-only assumption: `avatar-field` takes a `validator` and a `hintKey` (the tenant logo
ceiling is 15,000 KB, not the avatar's 5,000), `import-dialog` takes `titleKey`/`overrideLabelKey`
(it said "administrators"), `confirm-dialog` takes `bodyParams` (the flip copy names the record),
and `filter-bar` takes `searchHint` (search matches columns the tenants list does not show). It also
adds `type-to-confirm-action.ts` beside the pre-existing `type-to-confirm-dialog`, mirroring
`confirm-action.ts`. Every default preserves the previous behaviour, and the admins/profile/import
call sites are unchanged.

Feature 004 added the reusable `working-hours-editor` shared component and uses the existing
autocomplete/chips primitives for the feature-local owners editor. Both now hydrate from tenant show.

Feature-local shared code: `tenant-actions.ts` holds the confirmed delete and active-flip flows used
by both the list and the detail screen, so the dialog copy, the in-flight guard and the toast keys
cannot drift between them. Payload-to-body conversion lives in `@core/api/request-body.util.ts`,
shared with Admins.

## Verification

- `tenants-api.service.spec.ts` — asserts path **and verb** for every method, including:
  `toggle-is-active` is `PUT` (not `PATCH`, not `POST`); a logo-carrying update method-spoofs with
  `POST` + `_method=PUT`; `isActive` serializes as `1`/`0`; `code` is omitted from the update
  payload even when present on the input; the list sends `per_page` snake_case and the three
  filters camelCase, omits empty values, and never sends `sortBy`/`sortDirection`; export carries
  current list filters; the 0-match export `400` surfaces the message with no job; job status
  parser accepts `TenantExportJobStatus` name strings and rejects int-backed values; import files
  are rejected client-side before any request.
- `tenant-list.component.spec.ts` — all list states; three filters (`search`/`type`/`isActive`)
  URL-derived with page reset; every mutating control gated by its own permission; `users_count`
  column rendered but not sortable; **no email or phone column** (R-001 regression guard); the
  search hint; typed-name delete dispatch; toggle confirm/dismiss/in-flight/failure; export phases
  including expired, poll-budget exhaustion and destroy teardown; import dialog copy.
- `tenant-form.component.spec.ts` — per-locale name validation; `code` present only in create mode;
  edit pre-filled from `translations` (R-002); logo preflight at the 15,360,000-byte boundary (not
  Admins' 5,120,000); 422 mapping onto `email`/`phone`/`type`/`{locale}.name`; unsaved-changes
  reporting.
- `tenant-detail.component.spec.ts` — renders identity/contact/type/state/count/timestamps, plus
  the slug and both locale names with per-locale `dir`; 404
  renders not-found without ending the session; renders Branches as a permission-gated tab and
  working-hours/owners as `tenants.update` actions; per-permission gating; toggle
  confirm/dismiss/in-flight/failure; typed-name delete.
- `type-to-confirm-dialog.component.spec.ts` — the confirm stays disabled on near-matches
  (trailing space, case mismatch) and dispatches only on an exact match (D-002).
- `tenants.routes.spec.ts` — all four routes carry `permissionGuard` with the correct key; both
  form routes carry `unsavedChangesGuard`; the permission allowlist never references
  `tenants.act-as` or `tenants.cross-tenant` (FR-067).
- `working-hours-editor.component.spec.ts` and `tenant-working-hours.component.spec.ts` cover
  populated prefill, seven-day enum ordering/gap fill, never-configured fallback, client-side
  validation and replacement confirmation. `tenant-owners.component.spec.ts` covers populated
  preselection, identifiable chips, zero-owner state, removal through an empty replacement, and additions.

## Known Limitations and Open Questions

- **D-003/OPEN-7 are resolved by the show eager loads.** The historical decision remains in
  `specs/004-tenancy-completion/` with an explicit correction so the original false premise and
  backend fix are auditable.
- **`tenants.act-as` and `tenants.cross-tenant` are ACL keys with no implementation.** They likely
  correspond to planned-but-unbuilt features (an admin "acting as" a tenant, or a cross-tenant
  bulk-view mode). Do not build UI against them; flag to product/backend if their absence is a
  surprise.
- **No server-side sorting** on `GET /tenants` (Constraint #9) — `users_count`, `created_at`, etc.
  are all display-only columns.
- **`owner_ids.*`'s `exists` rule is not tenant-scoped** (Constraint #5) — a latent validation gap;
  the frontend's own picker is the only thing preventing a cross-tenant id from being submitted
  (harmlessly, since the repository re-filters, but the 200 response gives false confidence).
- **`updateOwners`'s error handling has no domain-specific mapping** — any exception, expected or
  not, becomes a 500 (Error Handling section). If the backend later adds business-rule refusals
  (e.g. "cannot remove the last owner"), the frontend will need a corresponding backend change to
  surface them as anything other than a generic failure.
- **`working_days[].slots` validation was not exercised against overlapping-slot or
  `from > to` edge cases in this audit** — `UpdateWorkingHoursRequest` only checks format
  (`date_format:H:i`) and presence, not that `from < to` or that slots within a day don't overlap.
  Confirm server behavior before assuming the client validator is a complete backstop; consider
  adding a client-side `from < to` check regardless, since the backend does not enforce it.
