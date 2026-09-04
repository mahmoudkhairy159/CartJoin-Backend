# Tenant Settings — Tenancy

## Scope

The Platform Admin's read/write surface over one tenant's `tenant_settings` row — currency,
shipping origin, guest checkout, vendor marketplace enablement, return-window threshold, and the
commercial-terms key (`vendor_product_auto_publish`) that only a Platform Admin may touch.
`timezone` and `tax_rate` are read-only derived values on the current backend. There is no list
screen: the resource is one row per tenant, addressed by the tenant's own id. Plus a portable
export/import pair used for tenant onboarding (clone or snapshot a tenant's configuration).

Users: platform operators holding the `settings.tenant.*` permissions. This is the **one surface**
where the target tenant is resolved from a route/body id rather than from the acting principal's
own context — a Platform Admin has no tenant of their own
(`Modules/Settings/App/Http/Controllers/Admin/TenantSettingController.php:19-25`). No request
carries `X-Tenant-ID`.

Source: `Modules/Settings/App/Http/Controllers/Admin/TenantSettingController.php`,
`Modules/Settings/App/Services/TenantSettingService.php`,
`Modules/Settings/App/Support/SettingsRegistry.php`,
`Modules/Settings/config/settings_registry.php`, `Modules/Settings/config/acl.php`. The underlying
model (`Modules/Tenant/App/Models/TenantSetting.php`) is owned by the Tenant module; Settings owns
the behavior around it.

## ⚠️ Correction to plan.md

`frontend-implementation-plan.md` §10 lists Tenant Settings' 5 endpoints simply as
`/settings/tenants/{id}` GET/PUT + `/export`, `/import`, and its §6.5 async-resource table
(§6.5-A) omits this feature — implying pattern B (synchronous download), matching Categories,
Brands, Taxes, etc. **That inference is wrong in one respect and right in another:**

- The route **is** synchronous — no job, no polling — confirmed by
  `Modules/Settings/routes/admin-api.php:38-39` and the controller docblock
  (`TenantSettingController.php:88-95`: "Served synchronously rather than through a queued Job
  ... there is no file to build and nothing to defer").
- But it is **not a file download**. `GET /export` and `POST /import` do not stream a
  `Content-Disposition` file at all — they return/accept a **JSON snapshot** of one tenant's
  settings row. Pattern B in §6.5 as written ("streams the file directly") does not literally
  apply; this is a third, undocumented micro-pattern: **synchronous JSON export/import of a single
  resource**, not a bulk file. `<app-export-button mode="sync">`/`<app-import-dialog>` are the
  wrong components here — see Screens below.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Settings/routes/admin-api.php:30-40` · Middleware: `TenantSettingController.php:39-43`

| Operation                  | Method | Path                            | Permission middleware    | Frontend method                     |
| -------------------------- | ------ | ------------------------------- | ------------------------ | ----------------------------------- |
| Show a tenant's settings   | `GET`  | `/settings/tenants/{id}`        | `settings.tenant.show`   | `show(tenantId)`                    |
| Update a tenant's settings | `PUT`  | `/settings/tenants/{id}`        | `settings.tenant.manage` | `update(tenantId, payload)`         |
| Export a snapshot          | `GET`  | `/settings/tenants/{id}/export` | `settings.tenant.export` | `exportSnapshot(tenantId)`          |
| Import/clone a snapshot    | `POST` | `/settings/tenants/{id}/import` | `settings.tenant.import` | `importSnapshot(tenantId, payload)` |

- `{id}` is constrained `whereNumber('id')` — a non-numeric id 404s at the route layer before the
  controller runs (`admin-api.php:34-39`).
- **Four distinct permission keys**, none of them plural (`settings.tenant.*`, not
  `settings.tenants.*`) — verified against `Modules/Settings/config/acl.php:35-49`. Do not invent
  `settings.tenants.show` etc.
- There is no list/index route and no `/list-dropdown` — the tenant is selected via the existing
  Tenants feature's tenant picker/detail screen, not a settings-specific one.
- A companion `Modules/Settings/App/Http/Controllers/Tenant/SettingController.php` exposes the
  same resource on the **`tenant-api`** guard (`/api/tenant/v1/settings`, no `{id}`, no `import`
  route, tenant resolved from the JWT). That surface is **out of scope** for this admin-only
  dashboard (§3.5 of the master plan) — mentioned only because its response shape differs from
  this one (see Payload and Response Shapes) and must not be confused with it.

## Screens

Not a sidebar list route. Reached from a tenant's own detail/edit screen — mirroring the plan's
"Tenants (+ working hours, owners), ... Tenant Settings" grouping under **Tenancy** (§3.2) — as a
tab or sub-route scoped to that tenant's id:

| Route                   | Screen          | Route permission       | Other guards          |
| ----------------------- | --------------- | ---------------------- | --------------------- |
| `/tenants/:id/settings` | Settings editor | `settings.tenant.show` | `unsavedChangesGuard` |

A single screen serves both read and write: it loads via `show(id)`, renders one form covering
every registry key, and gates the save action separately on `settings.tenant.manage` (an operator
with `.show` but not `.manage` sees a read-only form). Export/import are actions on this same
screen (buttons in a page-header toolbar or an "onboarding" panel), each independently gated on
`settings.tenant.export` / `settings.tenant.import` — not a separate route.

**Export is not a file download** — `exportSnapshot()` resolves to a small JSON object with a
`settings` map; the natural UI is "Copy snapshot" / "Save as onboarding template" (e.g. offered as
a downloadable `.json` blob built client-side from the JSON response, if a file artifact is
wanted) rather than the `<app-export-button>` used by Admins/Users/Tenants. **Import has two
mutually exclusive modes** — paste/upload a previously exported `settings` block, or pick another
tenant from `<app-tenant-select>` to clone directly (`source_tenant_id`) — so the import screen
needs a mode toggle, not the generic `<app-import-dialog>` (which assumes a spreadsheet upload with
`chunk_size`/`override`, neither of which this endpoint accepts).

## Models

`TenantSettingDetail` — the flattened registry read shape (see below). `TenantSettingUpdatePayload`
— a partial map of any subset of the eight writable-by-admin registry keys (see Validation Rules).
`TenantSettingExport` — `{ version, exported_at, source_tenant_id, settings }`.
`TenantSettingImportPayload` — `{ version?, settings }` **or** `{ source_tenant_id }`, never both.

**Backend drift note (verified 2026-08-24):** the current registry no longer exposes `tax_mode`,
`tax_percentage`, `marketplace_mode`, `payment_gateway`, or writable `timezone` on this surface.
`timezone` is now a read-only derived column, `tax_rate` is a second read-only derived column, and
`shipping_origin_state_id` is part of the writable shipping-origin trio.

## Payload and Response Shapes

### Show (`GET /settings/tenants/{id}` → flat detail, not nested)

Built by `BaseTenantSettingResource` (`Modules/Settings/App/resources/Admin/TenantSetting/BaseTenantSettingResource.php:24-41`)
plus audit fields added by `TenantSettingResource` (`.../TenantSettingResource.php:19-29`):

```jsonc
{
  "id": 7,
  "tenant_id": 42,
  "timezone": "Africa/Cairo", // derived, read-only
  "tax_rate": 14, // derived, read-only
  "currency_id": 3,
  "shipping_origin_country_id": 65,
  "shipping_origin_state_id": 12,
  "shipping_origin_city_id": 210,
  "allow_guest_checkout": false, // real JSON boolean, not 0/1 — see #6
  "vendor_marketplace_enabled": true,
  "return_window_days": 30,
  "vendor_product_auto_publish": true,
  "created_by_type": null,
  "created_by_id": null,
  "updated_by_type": null,
  "updated_by_id": null,
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-10T09:12:00.000000Z",
}
```

**This is a flat object, one key per registry field — not `{ tenant_id, settings: { key: {value,
...} } }`.** The nested-with-metadata shape belongs to the _tenant-api_ surface's own
`TenantSettingResource` (verified by `TenantSettingsControllerTest.php:98-99` asserting
`data.settings.timezone.value` there vs. `TenantSettingsControllerTest.php:187-189` asserting the
admin surface's flat `data.tenant_id` / implicit flat keys). Do not port that tenant-surface shape
here.

`logo`/`favicon` (and their `logo_url`/`favicon_url` accessors on the Eloquent model) are **never
in this response** — they are not registered in `SettingsRegistry`, so `BaseTenantSettingResource`
structurally cannot emit them (`BaseTenantSettingResource.php:16-18`, by design, not omission).

### Update (`PUT /settings/tenants/{id}` — JSON, partial)

```jsonc
{ "return_window_days": 21, "allow_guest_checkout": false }
```

Any subset of the eight tenant-scope registry keys. A **platform admin may write all eight**,
including `vendor_product_auto_publish`, which a Tenant Admin cannot touch on the `tenant-api`
surface. A stray `tenant_id` in the body is silently stripped and never applied
(`UpdateTenantSettingRequest.php:62-65`; regression-tested at
`TenantSettingsControllerTest.php:120-137`, which asserts tenant B's row is untouched even when
`tenant_id` in the body points at it). Response is message-only (see Verified Contract Constraints
#4).

### Export (`GET /settings/tenants/{id}/export`)

```jsonc
{
  "version": 1,
  "exported_at": "2026-08-19T12:00:00+00:00",
  "source_tenant_id": 42,
  "settings": { "currency_id": 3, "return_window_days": 30, "...": "..." },
}
```

Built by `TenantSettingService::export()` (`TenantSettingService.php:129-159`), iterating the
**registry**, not the row — so `id`, `tenant_id`, `logo`, `favicon`, and every audit column are
structurally excluded, not filtered by a blocklist (test:
`TenantSettingsExportImportTest.php:110-119`). The `settings` block is exactly what `import`
accepts under its `settings` key — a export→import round trip needs no reshaping.

### Import (`POST /settings/tenants/{id}/import`)

Two mutually exclusive modes:

```jsonc
// Mode A — replay a previous export
{ "version": 1, "settings": { "currency_id": 3, "return_window_days": 30 } }

// Mode B — clone another tenant directly (the actual onboarding flow)
{ "source_tenant_id": 7 }
```

Success response: `{ "imported_keys": ["currency_id", "return_window_days"] }` with message
`settings::app.tenant-settings.imported-successfully` — the **only** endpoint in this feature that
returns data on write (`TenantSettingController.php:141-144`).

## Validation Rules

Mirrors `UpdateTenantSettingRequest` (update) and `ImportTenantSettingRequest` (import); rules are
generated per-key from `SettingsRegistry`/`config/settings_registry.php:217-322` — there is no
fixed list hand-written in the FormRequest, so a client-side mirror must be built from the same
ten-key table, not inferred from the FormRequest class body itself.

| Field                         | Type    | Rule                                      | Admin-writable |  Tenant-writable   |
| ----------------------------- | ------- | ----------------------------------------- | :------------: | :----------------: |
| `currency_id`                 | number  | nullable, integer, `exists:currencies,id` |       ✅       |         ✅         |
| `timezone`                    | string  | derived/read-only; unknown-key if written |       ❌       |         ❌         |
| `tax_rate`                    | number  | derived/read-only; unknown-key if written |       ❌       |         ❌         |
| `shipping_origin_country_id`  | number  | nullable, integer, `exists:countries,id`  |       ✅       |         ✅         |
| `shipping_origin_state_id`    | number  | nullable, integer, `exists:states,id`     |       ✅       |         ✅         |
| `shipping_origin_city_id`     | number  | nullable, integer, `exists:cities,id`     |       ✅       |         ✅         |
| `allow_guest_checkout`        | boolean | sometimes, boolean                        |       ✅       |         ✅         |
| `vendor_marketplace_enabled`  | boolean | sometimes, boolean                        |       ✅       |         ✅         |
| `return_window_days`          | number  | sometimes, integer, min 0                 |       ✅       |         ✅         |
| `vendor_product_auto_publish` | boolean | sometimes, boolean                        |       ✅       | ❌ commercial term |

Any key not in this table is rejected 422 with `settings::app.validation.unknown-key` — there is no
free-form key/value path (`UpdateTenantSettingRequest.php:45-52`). An empty write body (after
stripping `tenant_id`) is rejected 422 with `settings::app.validation.empty-payload`
(`UpdateTenantSettingRequest.php:36-43`). `vendor_product_auto_publish` is admin-only on write
(writable here, refused on `tenant-api`), but it reads the same as every other key on this admin
surface — **no masking**. (There is a genuinely masked, encrypted field in this module,
`payment_provider_shared_secret` — but it belongs to `settings.platform.*`/Platform Settings, a
sibling feature, not this one; do not conflate the two.)

When any `shipping_origin_*` key is present, the current backend requires all three keys together.
The state must belong to the country, and the city must belong to both the selected state and
country (`ValidatesShippingOrigin.php`). Clearing the origin also sends all three keys as `null`.

Import's rules are additionally: `version` optional integer, rejected when greater than
`TenantSettingService::EXPORT_VERSION` (currently `1`) with
`settings::app.validation.import-version-unsupported`; `settings` required unless
`source_tenant_id` is present and vice versa (`required_without` pair); both present at once → 422
on `settings` with `settings::app.validation.import-ambiguous-source`
(`ImportTenantSettingRequest.php:29-59`, tested at
`TenantSettingsExportImportTest.php:247-263`). Every key inside `settings.*` is validated against
the exact same per-key registry rule as a direct `PUT` — an import can never smuggle in a value a
normal write would refuse (tested at `TenantSettingsExportImportTest.php:267-287`).

## Verified Contract Constraints

1. **This is the one admin-surface resource addressed by an id the acting principal does not own.**
   Every other admin write may carry a `tenant_id` (§5 of the master plan); this one goes further —
   the **entire resource identity** is the route's `{id}`, because a Platform Admin has no tenant
   context of its own (`TenantSettingController.php:19-25`).
2. **Four permission keys, not two.** `settings.tenant.show`, `.manage`, `.export`, `.import` —
   each middleware-gated independently per action (`TenantSettingController.php:40-43`). There is
   no combined `settings.tenant.crud` key.
3. **Export/import are synchronous JSON, not a file/job.** No `job_id`, no polling, no
   `Content-Disposition` download — confirmed by the route file having no `/status` or
   `/download` siblings for this resource (contrast with Tenants' own async export in the same
   nav group) and by the controller docblock explicitly disclaiming the queued-job pattern
   (`TenantSettingController.php:88-95`). See the plan.md correction above.
4. **Show/Update responses use two different shapes across guards for the same underlying row.**
   The admin surface (`BaseTenantSettingResource`) is flat: one JSON key per registry field. The
   tenant-api surface's own resource nests each key as `{ value, ... }` under a `settings` object.
   **Do not reuse a tenant-api-shaped model for this feature.**
5. **Update is message-only; only import returns data.** `PUT` returns no `data` — `undefined` is
   success (`TenantSettingController.php:74-78`). `POST /import` uniquely returns
   `{ imported_keys: string[] }` (`TenantSettingController.php:141-144`) — the only such case in
   this feature.
6. **Boolean fields serialize as real JSON booleans (`true`/`false`), not the project's usual
   `0`/`1` tinyint convention.** `SettingType::BOOLEAN->cast()` emits a PHP `bool`
   (`Modules/Settings/App/Enums/SettingType.php:74-79`), which is what makes an exported payload
   directly re-importable — the write side accepts `true`/`false`, `1`/`0`, or `"1"`/`"0"`
   (`normalizeForStorage()`, `SettingType.php:92-102`) and normalizes all of them to `'1'`/`'0'` in
   storage. Do not coerce `allow_guest_checkout` etc. to `0`/`1` before sending; either form works,
   but the read side will always give you a boolean. Regression-pinned at
   `TenantSettingsExportImportTest.php:176-225`.
7. **No enum-like settings are writable on this surface anymore.** The current registry removed
   `tax_mode` and `marketplace_mode`; writing either key now returns 422 unknown-key. The frontend
   must not import generated `TaxMode` or `MarketplaceMode` enums for Tenant Settings.
8. **A stray `tenant_id` in the update body is stripped, never honored** —
   `UpdateTenantSettingRequest.php:62-65`, `TenantSettingRepository.php:63`. Confirmed
   cross-tenant-safe by `TenantSettingsControllerTest.php:120-137`.
9. **Export excludes identity, audit, and file columns by construction, not by blocklist** — it
   iterates `SettingsRegistry::keys()`, which structurally cannot include `id`, `tenant_id`,
   `logo`, `favicon`, or any `*_by_*`/`*_at` column (`TenantSettingService.php:139-151`,
   `TenantSettingExportImportTest.php:110-119`). The export payload is safe to hand to another
   tenant without redaction.
10. **Import has two modes, never both, never neither** — `settings` (replay) xor
    `source_tenant_id` (clone). Both present → 422 on `settings`; neither present → 422 (the
    `required_without` pair firing on both sides) (`ImportTenantSettingRequest.php:29-59`).
11. **Cloning resolves the source tenant server-side via the same `export()` call** — the request
    never receives the source's raw settings; `settingsToApply()` calls
    `TenantSettingServiceInterface::export()` internally (`ImportTenantSettingRequest.php:113-119`).
    If the source tenant has no settings row, `settingsToApply()` returns `[]` and the controller
    maps that to **404**, not a successful no-op import (`TenantSettingController.php:129-133`).
12. **`version` is a compatibility ceiling, not an equality check.** Omitting it is fine (treated
    as compatible); a `version` **greater than** `TenantSettingService::EXPORT_VERSION` (`1`
    today) is rejected 422 — a version equal to or below the constant is accepted
    (`ImportTenantSettingRequest.php:61-73`).
13. **`GET`/`PUT` 404 when the tenant has no settings row** (not when the tenant id doesn't exist
    per se — in practice every tenant is auto-provisioned on creation via
    `Modules/Settings/App/Listeners/ProvisionTenantSettings.php`, so this in practice means "the
    tenant id doesn't exist" or "the row predates provisioning and the backfill command hasn't
    run"). `findByTenantId()` returning `null` is the single source of the 404 for show, update,
    export, and import-into (`TenantSettingController.php:51-52,71-72,101-102,137-138`).
14. **No `X-Tenant-ID`, no tenant workspace switching** — the admin surface is single-token,
    cross-tenant by nature (§4/§5 of the master plan); `{id}` in the path is how scope is
    expressed here, not a header.
15. **Gating is UX only.** All four actions are behind `*appHasPermission` with the four generated
    keys; the server re-checks every request via `permission:` middleware.

## Error Handling

| Status | Where it occurs                                                                                                                      | Rendering                                                                                                                                                                                 |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `422`  | update/import validation — unknown key, empty payload, bad enum-like string value, both/neither import source, unsupported `version` | Field-level mapping for dotted `settings.<key>` (import) and bare `<key>` (update) keys; `settings`-level errors (ambiguous source, empty payload) render as an inline form-level summary |
| `403`  | any of the four actions without its specific permission key                                                                          | Toast "You don't have permission" — never a logout                                                                                                                                        |
| `404`  | tenant has no settings row (show/update/export/import-into), or the `import` source tenant has none                                  | Not-found state on the settings screen; for import, surfaced as a dispatch failure, not a validation error — the request never reaches 422                                                |
| `500`  | unexpected service exception (all four actions wrap in try/catch)                                                                    | Generic error state with retry; the raw exception message is included server-side but should not be trusted for user-facing copy                                                          |

Never happens here: a 403/404 ending the session (only 401 triggers renewal), a `tenant_id` in the
body silently redirecting a write, or an import partially applying when validation fails (the
FormRequest validates every key before the service's single `DB::transaction()` runs).

## Screen States

| Screen          | States                                                                                                                                                                                                                                                                                                                                                                                                            |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Settings editor | loading · error + retry · not-found (tenant has no row — offer nothing to provision from this screen; provisioning is automatic on tenant creation or via the backend backfill command, not a frontend action) · ready: read-only when `.show` but not `.manage`, editable form gated on `.manage`, per-field 422 mapping, save is message-only (no returned row — refetch or optimistically apply the sent diff) |
| Export action   | idle → in-flight → result (JSON snapshot shown/offered as a copy or a client-built `.json` blob) — **no polling, no job phases** — · error (404 if the row somehow vanished mid-session, 403 if ungated by mistake)                                                                                                                                                                                               |
| Import action   | mode toggle (paste/upload previous export vs. pick a source tenant via `<app-tenant-select>`) · in-flight · success (toast + `imported_keys` optionally listed) · 422 inline (unknown key / bad value / both-or-neither source) · 404 (target row missing, or clone source tenant has no settings)                                                                                                                |

## i18n and RTL

- Field labels come from the registry's `display_name` values, which are **not** localized in the
  payload (unlike Roles' permission catalogue) — `settings_registry.php` ships plain English
  strings (e.g. `'Return Window (days)'`). The frontend must supply its own `en`/`ar` label map
  keyed by the ten registry keys rather than rendering `display_name` verbatim.
- Success/error message strings (`settings::app.tenant-settings.*`,
  `settings::app.validation.*`) are localized server-side via `Accept-Language` and rendered as
  received.
- Layout uses logical CSS properties per the shared convention; a settings form with mixed
  numeric/boolean/select fields verifies cleanly in RTL without special-casing (no phone numbers or
  other LTR-forced content on this screen).

## Shared Building Blocks

Reuses `entity-select`/`<app-tenant-select>` (import's clone-source picker, per §5.2 of the master
plan), `translatable-input` is **not** used (no translatable fields here), `status-chip` for the
boolean fields' display state, `confirm-dialog` for import (an import overwrites existing values —
confirm before dispatch, especially the clone mode which can silently replace commercial terms).
Does **not** reuse `export-job.service.ts` (async polling — wrong pattern, see Constraint #3) or
`export-button`/`import-dialog` (file-upload assumptions — wrong shape, see Screens). If a
dedicated `<app-settings-export-panel>` is built, it should be scoped to this feature rather than
promoted to `shared/` until a second synchronous-JSON-snapshot feature exists to generalize from.

## Verification

- `tenant-settings-api.service.spec.ts` should assert: path and verb for all four
  operations against the route file; the update payload never includes `tenant_id`; the read shape
  is asserted flat (no `data.settings.<key>.value` nesting); boolean fields round-trip as JS
  `boolean`, not `0`/`1`; import builds exactly one of `{ settings }` / `{ source_tenant_id }`
  depending on the selected mode; a message-only update result (`undefined`) is treated as success;
  import's `{ imported_keys }` result is read and can drive a summary toast.
- `tenant-settings-editor.component.spec.ts` should cover: loading/error/not-found
  states; read-only rendering when only `.show` is granted; per-field 422 mapping for both the
  update and import (dotted `settings.<key>`) error shapes; the export action producing no polling
  UI; the import mode toggle enforcing mutual exclusivity client-side before dispatch (to avoid a
  guaranteed 422 round trip); a confirm step before import given its overwrite semantics; every
  action independently gated by its own permission key.

## Known Limitations and Open Questions

- **No screen-level provisioning affordance.** If `GET` 404s because the tenant genuinely has no
  settings row, the frontend has no self-service "create it now" action — the backend provisions
  automatically on tenant creation (`ProvisionTenantSettings` listener) or via the
  `settings:backfill-tenant-settings` artisan command, both operator/ops-only paths. The screen can
  only show not-found and point at support/ops, not fix it.
- **`display_name` values are unlocalized English strings** at the registry source — building a
  correct `ar` label set requires a hand-maintained i18n map keyed by the eight writable fields,
  which will silently drift if the backend adds another tenant-scope key and nobody updates the
  frontend map. Unlike Roles' permission catalogue, there is no server-localized label to fall back
  on.
- **Derived setting drift risk.** `timezone` and `tax_rate` are read-only derived fields added
  explicitly by the resource, while all writable keys come from `SettingsRegistry`. Future registry
  additions need both the model/payload types and the form labels updated.
- **Export is not literally exercised through `<app-export-button>` / `<app-import-dialog>` per
  the master plan's shared-component checklist (§9.1)** — those components assume a job/file
  contract this endpoint doesn't have. Whether a new shared "JSON snapshot" pair is worth
  generalizing depends on whether Platform Settings (`settings.platform.*`, a sibling feature under
  the same module) or another module later ships an identical synchronous-JSON pattern; at one
  known consumer, building it feature-local first is the safer default.
