# Tenants — Tenancy

## Scope

Platform-level CRUD over the tenant entity itself: each row is an independent storefront/business
that the rest of the platform is scoped to. Screens cover list, create, edit, detail, active-status
toggle, the two dedicated sub-resource editors (working hours, owners), and the async export/import
workflow. Users are platform operators holding `tenants.*` permissions.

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
| Toggle active status        | `PUT`  | `/tenants/{id}/toggle-is-active`        | `tenants.update`       | `toggleIsActive(id)`              |
| Update working hours        | `PUT`  | `/tenants/update-working-hours/{id}`    | `tenants.update`       | `updateWorkingHours(id, payload)` |
| Update owners                | `PUT`  | `/tenants/update-owners/{id}`           | `tenants.update`       | `updateOwners(id, payload)`       |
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

Sidebar group **Tenancy → Tenants** (plan.md §3.2, alongside Tenant Admins, Tenant Roles, Tenant
Branches, Tenant Settings — those are separate features/docs). All routes lazy-loaded; guard
failure redirects to `/forbidden` and never ends the session.

| Route                       | Screen             | Route permission | Other guards           |
| ---------------------------- | ------------------ | ----------------- | ------------------------ |
| `/tenants`                   | Tenant list         | `tenants.show`    | —                         |
| `/tenants/new`                | Create form         | `tenants.create`  | `unsavedChangesGuard`    |
| `/tenants/:id`                 | Detail              | `tenants.show`    | —                         |
| `/tenants/:id/edit`             | Edit form           | `tenants.update`  | `unsavedChangesGuard`    |
| `/tenants/:id/working-hours`    | Working-hours editor | `tenants.update`  | `unsavedChangesGuard`    |
| `/tenants/:id/owners`            | Owners editor        | `tenants.update`  | `unsavedChangesGuard`    |

The working-hours and owners editors are modeled as their own routed screens (or dialogs launched
from detail — implementation's choice), gated identically since both share `tenants.update`
(Endpoints, above).

## Models

`Tenant` (list row — from `BaseTenantResource`: `id`, `code`, `type`, `is_active`, `email`,
`phone`, `image_url`, `name`, `slug`, `created_at`, `updated_at`, `users_count`), `TenantDetail`
(from `TenantResource` — see Verified Contract Constraints #1 for what actually arrives),
`TenantTranslation`, `TenantCreatePayload` / `TenantUpdatePayload` (writes), `TenantListQuery`
(filters), `WorkingHoursUpdatePayload` (`{ working_days: WorkingDayPayload[] }`), `WorkingHour`
(response shape from `WorkingHourResource`: `id`, `day` (int), `day_name` (localized string),
`is_open`, `slots: WorkingHourSlot[]`), `WorkingHourSlot` (`{ id, from, to }` — `H:i:s` strings),
`TenantOwnersUpdatePayload` (`{ owner_ids: number[] }`), plus the job models shared with
Admins/Roles: `ExportJobDispatch`, `ExportJobStatusResponse`, `ImportDispatch`,
`ImportPreviewDispatch`, `ExportJobStatus`, `ExportJobPhase`.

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
demote-all then promote-selected in one `DB::transaction` (`TenantAdminService.php:201-207`) — an
`owner_ids: []` payload is valid and clears every owner on the tenant.

### List query and response

Query: `page`, `per_page` (snake_case, default 10) plus exactly the three filters
`TenantFilter` whitelists (camelCase): `search` (matches translated `name`, translated `slug`,
`code`, `email`, `phone` — `TenantFilter.php:12-19`), `type` (int, `TenantTypeEnum` value),
`isActive` (`1`|`0`). **No `tenantId` filter** — see Scope. Empty filters are omitted from the
query string.

List row (`Paginated<Tenant>`, from `BaseTenantResource`): `id`, `code`, `type`, `is_active`,
`email`, `phone`, `image_url`, `name`, `slug`, `created_at`, `updated_at`, `users_count`. Note the
**list carries `users_count`** (`indexWithCount(): ['users']`, `TenantController.php:76-79`) — a
column Admins' list does not have an equivalent of; wire it as a sortable-looking but
**not actually sortable** column (no sort param exists — Constraint #9).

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

1. **The detail endpoint never returns `working_hours`, `owners`, `tenant_admins`, `created_by`,
   or `updated_by` despite `TenantResource` defining all five.** `TenantController::showWith()`
   returns `[]` (`TenantController.php:87-90`) and `showWithCount()` only adds `users`
   (`:97-100`) — none of `workingHours`, `owners`, `tenantAdmins`, `createdBy`, `updatedBy` are
   eager-loaded, so every `whenLoaded(...)` branch in `TenantResource::toArray()`
   (`TenantResource.php:36-68`) is always absent from the JSON. **There is no way to read a
   tenant's current working hours or current owners from any `admin-api` endpoint** — only to
   write them (`updateWorkingHours`, `updateOwners`) or infer owners indirectly (see #6). This is
   a genuine gap, not a frontend workaround problem: flag it rather than building a "pre-filled"
   editor that silently shows nothing.
2. **Both `updateWorkingHours` and `updateOwners` are message-only writes** — no `data` in the
   response envelope, same as every other Tenants mutation. `undefined` **is** success.
3. **`updateWorkingHours` replaces the full set, not a per-day patch.** `WorkingHoursService::
   createOrUpdate()` is invoked with the whole `working_days` array every call
   (`TenantService.php:40-46`); the form must submit all 7 days each time, not just the one edited.
4. **`updateOwners` fully replaces the owner set inside one transaction** — demote-all then
   promote-selected (`TenantAdminService.php:201-207`). Sending `owner_ids: []` is valid and clears
   every owner; there is no incremental add/remove endpoint.
5. **`exists:tenant_admins,id` on `owner_ids.*` is not tenant-scoped at the validation layer** — a
   cross-tenant admin id passes validation (422-safe) but has zero effect at the repository layer,
   which filters by `tenant_id` regardless (Payload section). Do not treat a 200 response as
   confirmation the selected ids belong to this tenant; the picker must source ids only from this
   tenant's admins.
6. **No admin-api resource ever serializes `is_owner`.** `TenantAdminResource` (Admin surface,
   `Modules/TenantAdmin/App/resources/Admin/TenantAdmin/TenantAdminResource.php`) omits it
   entirely, and `TenantAdminFilter` has no `isOwner` filter. Combined with #1, **the owners editor
   cannot determine which admins are currently owners from any documented endpoint.** The picker
   can only be built as a blind multi-select over `GET /tenant-admins?tenantId={id}` (tenant-admins
   feature) with no pre-checked state — flag this to the backend team rather than faking a
   selection.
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
| `429`  | throttled requests (export/import share the platform-wide throttle behavior, no resource-specific `throttle:` decorator was found on this controller unlike Coupons/Contact-Messages) | Cooldown affordance if the server does throttle upstream |

Never happens here: a 403/404 ending the session, an optimistic list-row update after a refused
toggle, a download link offered for an expired job. Unlike Admins, `updateOwners`'s catch-all
(`TenantController.php:290-292`) routes every non-validation exception straight to
`internalServerErrorResponse` (500) — a domain refusal from `TenantAdminService::replaceOwners()`
(if one is ever added) is not distinguished from an unexpected error today; treat any 500 from this
endpoint as a generic failure, not a mapped business rule.

## Screen States

| Screen                | States |
| ---------------------- | ------- |
| Tenant list             | loading · error + retry · ready: table (identity cell = logo/initials + name + code, type chip, phone, email, active chip, `users_count`, `created_at`, actions) · filtered-empty (search/type/isActive active → clear) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each independently gated |
| Tenant form              | loading (edit) · error + retry · not-found (bad id) · ready: per-locale name tabs, type select, active select, email/phone, image picker (15,360,000-byte preflight), `code` shown only on create · unsaved-changes confirm |
| Tenant detail            | loading · error + retry · not-found · ready: identity header, contact/type/status/`created_at`/`updated_at`/`users_count` summary, **no** working-hours or owners panel rendered from this response (Constraint #1) — those are separate editor entry points, not inline sections; audit actors never rendered (Constraint #1) |
| Working-hours editor     | loading only long enough to render 7 fixed day rows (no pre-fill possible — Constraint #1) · a day toggled closed hides/clears its slots · at least one slot required when open · submit is a full-array replace (Constraint #3) · unsaved-changes confirm |
| Owners editor             | loading the tenant-admins picker (`GET /tenant-admins?tenantId={id}`) · **no admin arrives pre-checked** (Constraint #6) — the operator must know or re-select current owners from context · empty tenant-admins list → disabled submit with explanatory copy · submit is a full-set replace (Constraint #4), including clearing all owners via an empty selection · unsaved-changes confirm |
| Export button             | phases: `starting` → `polling` → `ready` (download) · `failed` (retry) · `expired` (re-run, no download) · `timeout` (manual re-check) |
| Import dialog              | file rejected locally before any request · validation job phases as above · defensive preview rendering · dispatch confirmation ("processing in the background") |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`tenants`, `export`, `filters`, `table`, `paginator`,
  `validation` trees); `WeekDay` labels are **not** taken from the backend's `day_name`
  (server-localized string) since that field never reaches this controller's responses
  (Constraint #1) — build the day-of-week labels client-side from the generated `WeekDay` enum and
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

Consumes `data-table`, `filter-bar`, `translatable-input`, `entity-select`, `not-found-state`
(roles.md), and the async-job machinery `export-job.service.ts`, `export-button`, `import-dialog`
(admins.md). Also the source of `<app-tenant-select>` (plan.md §5.2 — fed by this feature's
`/tenants/list-dropdown`, consumed by every cross-tenant feature elsewhere in the app). Introduces
two feature-local components with no shared-block precedent: a **working-hours editor** (7 fixed
day rows, each with an open/closed toggle and a repeatable from/to slot list) and an **owners
editor** (a blind multi-select over tenant-admins, per Constraint #6 — cannot be a generic
`entity-select` with pre-checked values since there is nothing to pre-check against).

## Verification

- `tenants-api.service.spec.ts` — asserts path **and verb** for every method, including: the two
  sub-resource URLs are `/{action}/{id}` (action before id), not `/{id}/{action}`; `toggle-is-active`
  is `PUT`; `isActive` serializes as `1`/`0`; `code` is omitted from the update payload even if
  present on the form model; `owner_ids: []` is sent (not omitted) to support the "clear all owners"
  case; working-hours submits the full 7-day array; message-only `undefined` results treated as
  success for update/toggle/working-hours/owners; export carries current list filters; the 0-match
  export `400` triggers no polling; job status parser accepts `TenantExportJobStatus` name strings.
- `tenant-list.component.spec.ts` — all list states; three filters (`search`/`type`/`isActive`)
  URL-derived with page reset; every mutating control gated by its own permission; toggle control
  not wired to any other status action (there is only one); `users_count` column rendered but not
  clickable-to-sort.
- `tenant-form.component.spec.ts` — per-locale name validation; `code` field present only in create
  mode; image size preflight at 15,360,000 bytes (not Admins' 5,120,000); 422 mapping onto
  `email`/`phone`/`type`; unsaved-changes reporting.
- `tenant-detail.component.spec.ts` — confirms no working-hours/owners section renders from the
  detail payload; links out to the two dedicated editors instead; 404 renders not-found.
- `working-hours-editor.component.spec.ts` — all 7 days always rendered with no pre-filled state;
  closing a day clears/hides its slots; at least one slot enforced client-side when open;
  `H:i`-format submission; full-array payload shape on submit.
- `owners-editor.component.spec.ts` — tenant-admins list fetched via
  `GET /tenant-admins?tenantId={id}`; no admin pre-selected; empty selection is a valid submit that
  clears all owners; submit posts the full selected id set.
- Export/import specs — carried over verbatim from `admins.md`'s pattern (3 s / 40-poll / terminal-
  stop / destroy-teardown contract; expired-vs-failed-download both render the expired phase).

## Known Limitations and Open Questions

- **No admin-api endpoint returns a tenant's current working hours.** `TenantResource` defines a
  `working_hours` field but `TenantController::showWith()` never loads it (Constraint #1). Until a
  backend change adds the relation to `showWith()` (or a dedicated `GET` sub-route), the
  working-hours editor cannot be pre-filled — it can only overwrite. Recommend filing this as a
  backend gap before building the editor, so the UX ("edit" implying "starts from current state")
  is set correctly with the user.
- **No admin-api endpoint returns a tenant's current owners, or even which admins have `is_owner =
  1`.** Same root cause (`showWith()`) plus `TenantAdminResource` never serializing `is_owner`
  (Constraint #6). This is a stronger gap than working hours — even a workaround eager-load of
  `owners` on `show()` would not help the *general* tenant-admins list distinguish owners from
  non-owners elsewhere in the app. Recommend both: add `is_owner` to `TenantAdminResource`, and
  either eager-load `owners`/`tenantAdmins` on `TenantController::showWith()` or add an
  `isOwner` filter to `TenantAdminFilter`.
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
