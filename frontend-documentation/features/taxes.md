# Taxes — Catalog

## Scope

Platform-admin management of tenant-owned tax rates: full CRUD, a `list-dropdown` picker feed, a
**synchronous** Excel export, and a `toggle-is-active` switch. A tax is a `(code, rate, country)`
triple owned by a tenant — `taxes.tenant_id` is a non-nullable FK
(`2026_06_20_290300_create_taxes_table.php:16-17`) — with an optional `country_id` FK to
`countries` (`:34-37`) used by `TaxResolverService` for storefront resolution.

The platform-admin guard is global, so `tenant_id` is a **required create-body field** and
`?tenantId=` a legitimate list filter (plan §5.1, `frontend-implementation-plan.md:434-441`).
`X-Tenant-ID` is never sent (`frontend-implementation-plan.md:411`, `:442`).

**Taxes are the one feature in this trio where `tenant_id` is also accepted on UPDATE**
(`UpdateTaxRequest.php:23`, `'sometimes'`) — see Constraint 3. Brands and Categories both treat it
as immutable (`brands.md` Constraint 4, `categories.md` Constraint 5).

The model is **translatable** but only on a single attribute: `name`
(`Tax.php:37`). Locales are `en` + `ar` only (`config/laravellocalization.php:45`, `:239`).
There are **no file uploads** here (`TaxRepository.php:17-20` returns an empty `fileFields()` map),
so every write is plain JSON — no multipart branch, no `_method` spoof.

Users: platform operators holding `taxes.*` permissions. Listed in the plan's inventory as
"Taxes — 8 — CRUD + `/list-dropdown`, `/export` (sync), `/toggle-is-active` (PATCH)"
(`frontend-implementation-plan.md:921`); 8 Postman requests confirmed under the **Taxes** folder of
`documentation/postman/Admin APIs.postman_collection.json`.

Source: `Modules/Tax/routes/admin-api.php`,
`Modules/Tax/App/Http/Controllers/Admin/TaxController.php`,
`Modules/Tax/App/Http/Requests/Admin/Tax/{StoreTaxRequest,UpdateTaxRequest}.php`,
`Modules/Tax/App/resources/Admin/Tax/*.php`, `Modules/Tax/App/Models/{Tax,TaxTranslation}.php`,
`Modules/Tax/App/Filters/TaxFilter.php`, `Modules/Tax/App/Services/TaxService.php`,
`Modules/Tax/App/Repositories/TaxRepository.php`, `Modules/Tax/App/Exports/TaxesExport.php`,
`Modules/Tax/config/acl.php`, `Modules/Tax/Database/migrations/`,
`Modules/Tax/lang/{en,ar}/app.php`, plus shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.

CRUD, export-mode and permission-gating conventions are inherited from `admins.md`.

> **Docs-vs-code conflict, resolved in favour of the code.** `documentation/modules/tax.md:43` and
> `:150` state that `code` is "unique **per tenant**". That is true of the *database*
> (`UNIQUE(tenant_id, code)`, `create_taxes_table.php:55`) but **false of the request layer**,
> which still enforces a **global** `unique:taxes,code` (`StoreTaxRequest.php:24`,
> `UpdateTaxRequest.php:24`). The API rejects a code that the schema would happily accept. Build
> the UI against the **stricter, actual** behaviour — Constraint 1.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Tax/routes/admin-api.php:12-28` · Middleware: `TaxController.php:34-39`

| Operation           | Method           | Path                            | Permission middleware | Frontend method              |
| ------------------- | ---------------- | ------------------------------- | --------------------- | ---------------------------- |
| List taxes          | `GET`            | `/taxes`                        | `taxes.show`          | `list(query)`                |
| Tax dropdown        | `GET`            | `/taxes/list-dropdown`          | **`taxes.show`**      | `listDropdown(query)`        |
| Export taxes        | `GET`            | `/taxes/export`                 | `taxes.export`        | `exportSync(filters)` (blob) |
| Show tax            | `GET`            | `/taxes/{tax}`                  | `taxes.show`          | `show(id)`                   |
| Create tax          | `POST`           | `/taxes`                        | `taxes.create`        | `create(payload)`            |
| Update tax          | `PUT` \| `PATCH` | `/taxes/{tax}`                  | `taxes.update`        | `update(id, payload)`        |
| Toggle active state | **`PATCH`**      | `/taxes/{id}/toggle-is-active`  | **`taxes.update`**    | `toggleIsActive(id)`         |
| Delete tax          | `DELETE`         | `/taxes/{tax}`                  | `taxes.destroy`       | `destroy(id)`                |

- **No module route prefix here** — paths are `/taxes`, unlike Categories' `/category/categories`
  (`categories.md`) and Products' `/product/products`
  (`frontend-implementation-plan.md:543-547`). `admin-api.php:15`, `:21`.
- **`toggle-is-active` is `PATCH`, not `PUT`** (`admin-api.php:18`) — same as Brands and
  Categories; Tenants and Vendors use `PUT` (`frontend-implementation-plan.md:546`).
- **Export is SYNCHRONOUS** — `GET /taxes/export` streams the `.xlsx` directly
  (`TaxService.php:75-77`). No `202`, no `job_id`, no `/export/{job}/status`, no
  `/export/{job}/download`, and **no import**. Pattern **B** in plan §6.5
  (`frontend-implementation-plan.md:591-594`); use `<app-export-button mode="sync">`, not
  `admins.md`'s `export-job.service.ts`.
- **There is no `taxes.toggle` permission key** — `toggle-is-active` is gated by `taxes.update`
  (`TaxController.php:37`), the same situation as `admins.md:38-39`.
- **`list-dropdown` requires `taxes.show`** (`TaxController.php:35`), unlike the auth-only
  `GET /roles/list-dropdown` (`admins.md:194-196`).
- The route parameter for the apiResource routes is **`{tax}`** (`Route::apiResource('taxes', …)`,
  `admin-api.php:21`), which is why `UpdateTaxRequest::route('tax')` resolves correctly
  (`UpdateTaxRequest.php:24`) — contrast the Brand module's broken `route('id')` (`brands.md`
  Constraint 12). The **toggle** route declares `{id}` explicitly (`admin-api.php:18`); the path
  segment is the same either way.
- `Route::apiResource` here is written **without `->only([...])`** (`admin-api.php:21`), unlike
  Brands and Categories. `apiResource` already excludes `create`/`edit`, so the registered set is
  identical — index, store, show, update, destroy. No extra endpoint exists.
- The literal-segment group (`/list-dropdown`, `/export`) is registered **before** the
  `apiResource` (`admin-api.php:15-19` then `:21`), so neither resolves to `show({tax})`.

## Screens

Sidebar group **Catalog → Taxes** (plan §3.4, `frontend-implementation-plan.md:269`); entry hidden
when `taxes.show` is not permitted. Routes lazy-loaded; guard failure redirects to `/forbidden` and
never ends the session (`frontend-implementation-plan.md:418`).

| Route             | Screen      | Route permission | Other guards          |
| ----------------- | ----------- | ---------------- | --------------------- |
| `/taxes`          | List        | `taxes.show`     | —                     |
| `/taxes/new`      | Create form | `taxes.create`   | `unsavedChangesGuard` |
| `/taxes/:id`      | Detail      | `taxes.show`     | —                     |
| `/taxes/:id/edit` | Edit form   | `taxes.update`   | `unsavedChangesGuard` |

Route shape matches plan §7 (`frontend-implementation-plan.md:660-667`); route `data` carries
`{ permission, breadcrumb, title }`.

## Models

`Tax` (one shape for list **and** detail — Constraint 5), `TaxDropdownOption` (`{ id, name }` only
— no image, Constraint 9), `TaxCreatePayload` / `TaxUpdatePayload`, `TaxListQuery`.

There are **no PHP enums in this module**. `is_active` is a plain `0 | 1` tinyint
(`create_taxes_table.php:41-43`, default `1`, with an explicit `0=Inactive, 1=Active` column
comment) surfaced as `Tax::IS_INACTIVE = 0` / `Tax::IS_ACTIVE = 1` (`Tax.php:66-68`). Render it via
`status-chip` bound to a frontend-declared pair, not the generated-enum pipeline
(`frontend-implementation-plan.md:553-554`).

**`rate` is a decimal string end-to-end, never a JS number.** The column is `DECIMAL(8,4)`
(`create_taxes_table.php:28`), cast `decimal:4` (`Tax.php:61-63`), and the Resource explicitly
casts it to a string on output (`TaxResource.php:19`, `(string) $this->rate`). Plan §6.4 is
categorical: "**String end-to-end.** Never `parseFloat` for arithmetic; format for display only"
(`frontend-implementation-plan.md:556`). Type it `string`.

## Payload and Response Shapes

### Write transport

**Always JSON.** `TaxRepository::fileFields()` returns `[]` (`TaxRepository.php:17-20`), so there is
no file field, no multipart branch, and no `POST` + `_method=PUT` spoof — the conditional transport
table in `admins.md:73-83` and `brands.md` does not apply here. Update is a plain `PUT` with a JSON
body.

### Create payload

The translatable field is sent as a `{locale}.name` **top-level object**, one per supported locale
(`StoreTaxRequest.php:19-21`); plan §6.4 (`frontend-implementation-plan.md:555`) and
`<app-translatable-input>` produce exactly this shape. Note that `name` is the **only** translatable
attribute (`Tax.php:37`) — there is no translated description, slug or meta.

```jsonc
// POST /taxes
{
  "en": { "name": "Value Added Tax" },
  "ar": { "name": "ضريبة القيمة المضافة" },
  "tenant_id": 1,        // REQUIRED on create — admin surface only (plan §5.1)
  "code": "VAT",         // REQUIRED, ≤ 50, GLOBALLY unique across all tenants (Constraint 1)
  "rate": "15.0000",     // REQUIRED, numeric 0–100, at most 4 decimal places — send as a STRING
  "country_id": null,    // optional, exists:countries,id
  "is_active": 1         // REQUIRED, numeric 0|1
}
```

### Update payload

```jsonc
// PUT /taxes/{id}
{
  "en": { "name": "Value Added Tax" },
  "ar": { "name": "ضريبة القيمة المضافة" },
  "tenant_id": 2,        // OPTIONAL ('sometimes') — taxes CAN be reassigned to another tenant (Constraint 3)
  "code": "VAT",         // REQUIRED, unique ignoring this row's id
  "rate": "14.0000",     // REQUIRED
  "country_id": 12,      // optional
  "is_active": 0         // REQUIRED
}
```

Because `code`, `rate` and `is_active` are all `required` on update
(`UpdateTaxRequest.php:24-27`), the edit form must submit the **full** record — a partial `PATCH`
of one field is a 422. There is no `sometimes` on those three.

### List query and response

Query: `page`, `per_page` (snake_case, default **10** — `BaseController.php:176`), `sortBy` /
`sort_by`, `sortDirection` / `sort_direction` (Constraint 6), plus exactly the five filter keys the
controller whitelists (`TaxController.php:60-63`): `search`, `isActive`, `tenantId`, `countryId`,
`dateRange`. All five are implemented in `TaxFilter` (`TaxFilter.php:14-60`).

| Filter      | Behaviour                                                                                     | Source                |
| ----------- | ----------------------------------------------------------------------------------------------- | --------------------- |
| `search`    | `LIKE` across the translated `name` and `code`. **Note it does NOT search the tenant** — unlike `BrandFilter`, which also searches the owning tenant's name/code (`brands.md`) | `TaxFilter.php:14-20` |
| `isActive`  | exact match, cast `(int)` server-side — numeric `1`/`0`, never `true`/`false`                    | `TaxFilter.php:48-51` |
| `tenantId`  | exact `tenant_id` match — the cross-tenant list filter (plan §5.1)                               | `TaxFilter.php:36-39` |
| `countryId` | exact `country_id` match                                                                         | `TaxFilter.php:41-46` |
| `dateRange` | `whereBetween('created_at', [from, to])` — two-element array only, anything else a silent no-op   | `TaxFilter.php:53-60` |

`TaxFilter` also defines `code()` (exact match) and `name()` (translated `LIKE`)
(`TaxFilter.php:22-34`), but the controller does **not** whitelist them, so sending them does
nothing (`tucker-eric/eloquentfilter` ignores unmatched keys silently — the same dead-filter shape
`vendor-documents.md` Constraint 4 documents for `search`). Do not build controls against `code` or
`name` as filters; use `search`.

List/detail row (`GET /taxes` → `Paginated<Tax>` via `TaxCollection` — collection wrapper key is
**`data`**, not `items`, `TaxCollection.php:19-28`; matches plan §6.1,
`frontend-implementation-plan.md:466-472`):

```jsonc
{
  "id": 3,
  "tenant_id": 1,
  "code": "VAT",
  "name": "Value Added Tax",       // current-locale projection of the translated name
  "rate": "15.0000",               // STRING — cast explicitly by the Resource
  "country_id": 12,
  "country_name": "Egypt",         // present on list AND detail; null when country_id is null
  "is_active": 1,
  "updated_at": "2026-08-01T10:00:00+00:00",   // ISO-8601 with offset; null on LIST rows (Constraint 5)
  "created_at": "2026-08-01T10:00:00+00:00",
  "translations": {
    "en": { "name": "Value Added Tax" },
    "ar": { "name": "ضريبة القيمة المضافة" }
  }
  // NO "tenant" object — see Constraint 4. Only the bare tenant_id is returned.
  // NO "created_by" / "updated_by" — the Resource does not declare them at all.
}
```

`translations` comes from `getTranslationsArray()` (`Translatable.php:264-276`) keyed by locale over
`Tax::$translatedAttributes` = `['name']` (`Tax.php:37`). **Bind the edit form from `translations`,
not from the flat `name`.**

### Dropdown response

```jsonc
// GET /taxes/list-dropdown  →  paginated, same envelope as the list
{ "id": 3, "name": "Value Added Tax" }
```

Shape from `TaxDropdownResource.php:14-17` + `AdminDropdownResourceTrait.php:12-24` — called
**without** the image flag, so there is no `image_url` key (unlike the Brand and Category
dropdowns). Wrapped by `TaxDropdownCollection.php:9-22` (`data` + `pagination`). Default `per_page`
is **10** (`TaxController.php:113`); accepted filters are `search`, `isActive`, `tenantId`,
`countryId` (`TaxController.php:108`). **It is not filtered to active taxes** — pass `isActive=1`
explicitly (Constraint 9). Note the dropdown omits `code` and `rate`, which are usually the two
things that disambiguate a tax; see Known Limitations.

### Export response

`GET /taxes/export` returns a binary `.xlsx` named `taxes_export_YYYY_MM_DD_HH_ii_ss.xlsx`
(`TaxService.php:73`) **or** a JSON `400` when zero rows match (Constraint 10). Columns: ID, Code,
English Name, Arabic Name, Rate, Country English Name, Country Arabic Name, Status, Created At,
Updated At (`TaxesExport.php:19-33`). **There is no Tenant ID column** — unlike the Brands and
Categories exports, which both include one (`BrandsExport.php:22-24`,
`CategoriesExport.php:22-24`). A cross-tenant tax export is therefore ambiguous; see Known
Limitations.

## Validation Rules

Mirrors `StoreTaxRequest.php:16-30` / `UpdateTaxRequest.php:16-30`. Both extend `BaseFormRequest`,
whose `failedValidation()` override returns `{ errors, message, statusCode: 422 }` — **no `success`
key on a 422 body** (`BaseFormRequest.php:18-25`).

| Field           | Create                                              | Update                                                        | Notes |
| --------------- | ----------------------------------------------------- | -------------------------------------------------------------- | ----- |
| `{locale}.name` | **required**, string, `max:255` — for **every** locale (`en`, `ar`) | same                                                            | both locales mandatory; blank Arabic is a 422 on `ar.name` |
| `tenant_id`     | **required**, `exists:tenants,id`                     | **`sometimes`**, `exists:tenants,id` (Constraint 3)             | picker from `GET /tenants/list-dropdown`, **auth-only** (`Modules/Tenant/routes/admin-api.php:12`; not in any `permission:` `only()` list, `TenantController.php:48-53`) |
| `code`          | **required**, string, `max:50`, **`unique:taxes,code`** — globally | **required**, `max:50`, `unique:taxes,code,{id}` (ignores self) | **Constraint 1** — global, not per-tenant, despite the DB's `UNIQUE(tenant_id, code)` and the module doc's claim |
| `rate`          | **required**, `numeric`, `min:0`, `max:100`, **`decimal:0,4`** | same                                                            | `decimal:0,4` = between 0 and 4 decimal places. `"15"`, `"15.5"`, `"15.0000"` pass; `"15.00001"` is a 422. It is a **percentage**, capped at 100 — not a multiplier |
| `country_id`    | nullable, `exists:countries,id`                       | same                                                            | picker from `GET /area/countries/list-dropdown`, which **requires `countries.show`** (`Modules/Area/routes/admin-api.php:18`, `CountryController.php:36`) — Constraint 8 |
| `is_active`     | **required**, `in:0,1`                                | **required**                                                    | numeric `0`/`1` |

There is **no `withValidator()` hook** on either request — unlike Brands and Categories, which both
add per-tenant slug-collision checks. The only cross-record rule here is the `unique` on `code`.

## Verified Contract Constraints

1. **`code` uniqueness is GLOBAL at the API layer, though the database enforces it per tenant.**
   This is the most surprising part of this contract and it contradicts both the module doc and the
   migration comment. The request rule is a bare `unique:taxes,code`
   (`StoreTaxRequest.php:24`; update: `'unique:taxes,code,'.$this->route('tax')`,
   `UpdateTaxRequest.php:24`) — **no `->where('tenant_id', …)` scoping**. The schema, by contrast,
   declares `$table->unique(['tenant_id','code'])` with the comment "Tax codes (e.g. "VAT") are
   unique per tenant, not globally" (`create_taxes_table.php:54-55`), and
   `documentation/modules/tax.md:150` repeats that claim. **Follow the code:** if tenant 1 already
   has `VAT`, tenant 2's attempt to create `VAT` is a **422 on `code`**, not a success. The
   frontend must therefore:
   - present `code` as a globally-unique identifier and expect duplicate-code 422s across tenant
     boundaries;
   - **not** advertise "codes are per-tenant" in help text;
   - **not** attempt a client-side pre-flight scoped to the selected tenant, which would
     mis-predict.
   The module's own tests (`Modules/Tax/tests/Feature/TaxCodeUniquenessTest.php:40-77`) insert rows
   with raw `DB::table()` inserts and therefore **never exercise the FormRequest**, which is why
   the gap survives. Escalated below.
2. **Writes are message-only.** `store`/`update`/`destroy` delegate to
   `handleStore`/`handleUpdate`/`handleDestroy` (`TaxController.php:122-140`), which return
   `messageResponse()` with **no `data`** (`BaseController.php:211-248`); create is `201`, update
   and delete `200`. `toggle-is-active` likewise (`TaxController.php:142-155`). Treat `undefined` as
   success; never read a returned id or the resulting `is_active`; refetch. Same convention as
   `admins.md:191-193`.
3. **`tenant_id` is mutable on update — the only feature in this trio where it is.**
   `UpdateTaxRequest.php:23` declares `['sometimes', 'exists:tenants,id']`, and
   `TaxService::updateOne()` is **not overridden** (the class only overrides `createOne`,
   `TaxService.php:34-52`), so `BaseService::updateOne()` passes the validated `tenant_id` straight
   into `CustomBaseRepository::updateOne()` (`BaseService.php:62-71`,
   `CustomBaseRepository.php:104-130`) and `tenant_id` is in `$fillable` (`Tax.php:44-54`).
   **A tax can therefore be moved between tenants by an admin.** Two consequences:
   - the edit form may expose a tenant picker (unlike Brands/Categories, where it must be
     read-only) — but this doc recommends keeping it **read-only by default** and requiring an
     explicit "reassign tenant" affordance with a confirmation, because moving a tax silently
     re-points every order/product calculation that resolves through
     `TaxResolverService` (`Modules/Tax/App/Services/TaxResolverService.php`);
   - `'sometimes'` means **omitting** `tenant_id` leaves it unchanged — that is the safe default
     and what the form should send.
4. **The owning tenant is eager-loaded but NOT serialised.** `TaxController::indexWith()` and
   `showWith()` both load `['translations','country','tenant']`
   (`TaxController.php:65-68`, `:75-78`), yet `TaxResource` emits **no `tenant` key at all** — it
   is simply not in `toArray()` (`TaxResource.php:12-30`). This is different from Brands (declares
   it, never loads it) and Categories (declares it, loads it on show only). The eager load is
   wasted work, and plan §5.2's mandatory owning-tenant column
   (`frontend-implementation-plan.md:454`) **cannot** be satisfied from the response on either the
   list or the detail screen. Resolve tenant names client-side from the cached
   `GET /tenants/list-dropdown` feed (plan §6.7, `frontend-implementation-plan.md:625-626`).
   Escalated below. `country`, by contrast, **is** used — but only as a flattened
   `country_name` string via `whenLoaded('country', …)` (`TaxResource.php:21-23`); there is no
   nested country object, so a country link/chip must be built from `country_id` + `country_name`.
5. **List and detail share one Resource shape.** `resourceClass()`/`collectionClass()` both resolve
   to `TaxResource` (`TaxController.php:47-55`, `TaxCollection.php:20`). There is **no
   `BaseTaxResource`** at all — unlike Brand and Category, which each have a cross-surface base
   (`BaseBrandResource`, `BaseCategoryResource`); `TaxResource` extends `JsonResource` directly
   (`TaxResource.php:7`). Do not model a `TaxListItem` `Pick<>` the way `admins.md:59-67` does. The
   only list/detail difference is a SQL-level `select()` narrowing on index
   (`TaxController.php:70-73`: `id, tenant_id, code, rate, country_id, is_active, created_at`) —
   **`updated_at` is not selected**, so it serialises as `null` in list rows while being real on
   show.
6. **Server-side sorting EXISTS**, unlike `admins.md`'s OPEN-1 (admins.md:290-291).
   `BaseController` reads `sortBy`/`sort_by` and `sortDirection`/`sort_direction`
   (`BaseController.php:86-111`); `TaxController` does not override `indexSortableColumns()`, so
   the allowlist is the default **`id`, `created_at`, `updated_at`** only
   (`BaseController.php:77-80`). **`code`, `rate` and `name` are NOT sortable** and degrade to
   `created_at` **silently, with no 422** — a tax table sorted by rate is the obvious operator
   need and it is not available. Direction defaults to `desc`; a stable `id` tiebreaker is appended
   (`CustomBaseRepository.php:253-260`).
7. **`toggle-is-active` is `PATCH` and NOT idempotent.** `TaxRepository::toggleIsActive()` writes
   `['is_active' => ! $tax->is_active]` (`TaxRepository.php:25-30`) — a double-submit flips it
   back. Wire it to a labelled switch, disabled while in flight, refetching on success; never to a
   "Deactivate" button (the BUG-002 hazard, `admins.md:40-42`). The lookup is a bare
   `findOrFail($id)` with no tenant scoping, which is correct for this global surface but means an
   unknown id is a `404` via `handleNotFoundException` (`TaxController.php:152-154`).
8. **The country picker needs a permission the tax operator may not hold.**
   `GET /area/countries/list-dropdown` is gated by **`countries.show`**
   (`Modules/Area/App/Http/Controllers/Admin/CountryController.php:36`;
   `Modules/Area/routes/admin-api.php:18`). An operator with `taxes.create` but not `countries.show`
   gets a `403` on the picker. Handle it gracefully: render the country field as a disabled control
   with an explanatory hint rather than a crash toast, and allow the form to submit with
   `country_id: null` (which is valid). Contrast the tenant picker, which is auth-only and always
   available. This is the mirror image of `admins.md:194-196`'s role-picker note.
9. **The dropdown is not filtered to active taxes and carries only `{ id, name }`.**
   `listDropdown()` calls the generic `getAll()` with no `active()` scope
   (`TaxController.php:105-120`) — contrast `CategoryRepository::listForDropdown()`, which forces
   `->active()` (`categories.md`). Send `isActive=1` explicitly when the picker should only offer
   live taxes. The response omits `code` and `rate` (`TaxDropdownResource.php:14-17`), so two taxes
   whose translated names match are indistinguishable in the picker. It is paginated, not a flat
   array: read `data` and `pagination`, and raise `per_page` (default 10) or paginate.
10. **An export matching zero rows is an HTTP `400` JSON body, not an empty file.**
    `TaxService::export()` short-circuits with `success: false` +
    `tax::app.export.no_taxes_found` (`TaxService.php:62-70`), which `handleImportResult()` turns
    into a `400` error envelope (`BaseController.php:292-300`). Because the request is issued with
    `responseType: 'blob'`, the client must sniff the response `Content-Type` and parse a JSON error
    out of the blob before saving it. Same class of failure as `admins.md:178`, but on the
    *download* call rather than a dispatch call.
11. **`rate` is a string, and the backend echoes exactly 4 decimal places.** The `decimal:4` cast
    (`Tax.php:61-63`) normalises `15` to `"15.0000"` on read, while the request accepts `"15"`.
    Do not compare submitted and returned values for equality to detect "unchanged"; and never
    `parseFloat` for arithmetic (`frontend-implementation-plan.md:556`). Display formatting
    (e.g. `15%`) is a presentation concern applied to the string.
12. **No file uploads anywhere in this module** (`TaxRepository.php:17-20`). Plan §6.6's
    presigned-upload flow (`frontend-implementation-plan.md:601-621`) and the multipart transport
    branch from `admins.md`/`brands.md` are both irrelevant here. Every write is JSON.
13. **No `X-Tenant-ID` header, ever** (`frontend-implementation-plan.md:411`, `:442`). Admin reads
    are deliberately cross-tenant: `CustomBaseRepository::applyTenantPredicate()` detects the
    `admin-api` guard and runs the query `withoutTenancy()` **and**
    `withoutGlobalScope(ActiveScope::class)` (`CustomBaseRepository.php:293-315`), so the admin list
    legitimately contains inactive taxes from every tenant. `ActiveScope` also returns early for the
    admin guard (`app/Scopes/ActiveScope.php:38-46`).
14. **Gating is UX only.** Every control sits behind `*appHasPermission` with generated keys
    (`taxes.show|create|update|destroy|export` — `Modules/Tax/config/acl.php:3-14`); the server
    re-checks via per-action `permission:` middleware (`TaxController.php:34-39`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation; **duplicate `code` across ANY tenant** (Constraint 1); `rate` out of 0–100 or with >4 decimals; unknown `country_id`/`tenant_id` | Field-level mapping. **Translatable error keys are dotted paths** — `en.name`, `ar.name` — so `setErrors` must target the nested form group, not a flat `name` control. `code`, `rate`, `country_id`, `tenant_id`, `is_active` map normally. Body is `{ errors, message, statusCode }` with **no `success` key** (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id on show/update/delete/toggle | `handleNotFoundException()` maps `ModelNotFoundException` or a "not found" message to `404` carrying `tax::app.taxes.not-found` (`BaseController.php:321-336`, `TaxController.php:95-98`). Not-found state or toast — never a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission denied at route middleware; **also the country dropdown when `countries.show` is missing** (Constraint 8) | Toast + redirect to `/forbidden` for the tax routes themselves; for the country picker, degrade the field in place instead of navigating away |
| `400`  | export with zero matching rows (`no_taxes_found`) | Info toast, no download. Constraint 10 |
| `500`  | repository/service failure, e.g. a create that returns `false` | `{ message, success: false, statusCode: 500, errors: ["<raw exception message>"] }` (`BaseController.php:312-319`, `ApiResponseTrait.php:37-47`). `errors` is a **flat string array**, not the field-keyed map of a 422 — the error interceptor must not try to `setErrors` from it. A `DELETE` blocked by a downstream FK would surface here rather than as a clean 409 |

Never happens here: an async export job id, a returned entity after any write (Constraint 2), a
multipart-related failure (Constraint 12), an `X-Tenant-ID`-related refusal, a 403 or 404 ending the
session, or a `tenant` object anywhere in the payload (Constraint 4).

## Screen States

| Screen     | States |
| ---------- | ------ |
| Tax list   | loading · error + retry · ready: table (code, name, rate formatted from the string, `country_name` (or an em dash when `country_id` is null), tenant name resolved client-side (Constraint 4), active chip, `created_at`, actions) · sortable on `id`/`created_at`/`updated_at` only — **not** on `code` or `rate` (Constraint 6) · filter bar: `search`, `tenantId` (`<app-tenant-select>`), `countryId`, `isActive`, `dateRange` · filtered-empty vs plain empty · out-of-range page recovery · toolbar: sync export + create, each gated |
| Tax form   | loading (edit) · error + retry · not-found (bad id) · ready: per-locale tabbed `name` inputs (`en` + `ar`, both required), `code` with a "must be unique across the whole platform" hint (Constraint 1), `rate` as a decimal text input (string-bound, 0–100, ≤ 4 dp, with a `%` suffix), country picker with a **permission-degraded** state (Constraint 8), tenant picker (create: required; edit: read-only behind an explicit reassign affordance — Constraint 3), active toggle. Edit submits the **full** record because `code`/`rate`/`is_active` are all `required` on update · unsaved-changes confirm |
| Tax detail | loading · error + retry · not-found · ready: code, per-locale names from `translations`, rate, country (`country_id` + `country_name`), tenant id (name resolved client-side), active chip, `created_at`/`updated_at`. **No audit-actor section** — the Resource declares none at all (Constraint 4), consistent with `admins.md:225`'s outcome for a different reason |
| Active toggle | idle → submitting (switch disabled) → success (refetch + toast from `is-active-updated-successfully`) → failure (revert switch, toast). Never optimistic (Constraint 2) |
| Export button | `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file (Constraint 10) · failure → toast. No polling, no job phases. Warn in the UI that the file has no tenant column (Known Limitations) when a cross-tenant export is requested |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists and should be reused:
  `Modules/Tax/lang/en/app.php` and `Modules/Tax/lang/ar/app.php` under `taxes.*` (`taxes`, `show`,
  `export`, `create`, `update`, `destroy`, `created-successfully`, `updated-successfully`,
  `deleted-successfully`, `is-active-updated-successfully`, `not-found`, `created-failed`,
  `updated-failed`, `deleted-failed`) and `export.*` (`no_taxes_found`, `failed_to_start`). Both
  files are complete.
  > Note the English source strings here are lower-cased and inconsistent —
  > `'create' => 'create a Tax'`, `'destroy' => 'destroy a Tax'`
  > (`Modules/Tax/lang/en/app.php:10-12`), unlike Brand's and Category's properly cased equivalents.
  > These are **permission labels**, surfaced in the roles UI. Prefer the frontend's own casing;
  > flag the backend strings for cleanup.
- There are **no backend enums** in this module, so `vendor-documents.md`'s "English-only `label()`"
  caveat does not apply. Active/inactive chip labels are frontend copy.
- The per-locale form is the RTL-critical surface: the `ar` tab must be `dir="rtl"` and the `en`
  tab `dir="ltr"` regardless of the active UI locale.
- **`code` and `rate` are strictly LTR** and must be wrapped in `<bdi dir="ltr">` in RTL layouts —
  the same treatment `admins.md:233-234` applies to phone numbers. Without it, a rate rendered as
  `15.0000%` reorders in Arabic and the `%` sign migrates. Percent formatting should use the active
  locale's number formatting for display only, never for the submitted value (Constraint 11).
- `country_name` is the country's **translated** name (`TaxResource.php:21-23` reads
  `$this->country?->name`, the current-locale projection), so it already follows `Accept-Language`
  — no client-side mapping needed. The export, however, hardcodes both English and Arabic country
  columns (`TaxesExport.php:26-27`).
- Timestamps are ISO-8601 with offset (`toISO8601String()`, `TaxResource.php:25-26`) — a different
  format from the `…000000Z` microsecond form seen elsewhere; parse tolerantly.
- Verify light/dark, LTR/RTL, and narrow-width stacked-card table per plan §15
  (`frontend-implementation-plan.md:1243`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select`, `not-found-state` (from
`roles.md`/`admins.md`), `status-chip`, `<app-tenant-select>` fed by `/tenants/list-dropdown`
(plan §5.2, `frontend-implementation-plan.md:447-448`), `<app-translatable-input>` (introduced in
`brands.md` — here with a single translated field, `name`), and
`<app-export-button mode="sync">` (`frontend-implementation-plan.md:598-599`). It does **not**
consume `core/api/export-job.service.ts`, `shared/components/import-dialog`, or any file-upload
component (Constraint 12).

Introduces two concerns not exercised by `brands.md`/`categories.md`:

- a **decimal-string money/rate input** — a text-bound control that validates `0–100` with at most
  4 decimal places purely as strings, never round-tripping through `parseFloat`
  (`frontend-implementation-plan.md:556`);
- a **permission-degraded `entity-select`** — a picker whose feed endpoint requires a permission
  (`countries.show`) the current operator may lack, rendering disabled-with-explanation instead of
  raising the global 403 toast (Constraint 8).

## Verification

- `taxes-api.service.spec.ts` should assert: path **and verb** for all eight operations against
  `admin-api.php:12-28`, especially that `toggle-is-active` is `PATCH` and not `PUT`; every write
  is JSON with **no** `FormData` and no `_method` spoof (Constraint 12); `rate` is sent as a string
  and never coerced to a number; `tenant_id` is required on create and **omitted by default** on
  update (Constraint 3); `code` is always sent on update because it is `required`; `isActive`
  serialises as numeric `1`/`0` with a `0` filter surviving; `code`/`name` are never sent as
  filters (they are unwhitelisted no-ops); `dateRange` serialises as a two-element array; only
  `id`/`created_at`/`updated_at` are ever sent as `sortBy`; export is a single `GET` with
  `responseType: 'blob'` and no polling; a `400` JSON body inside an export blob is detected and
  surfaced rather than saved; message-only `undefined` responses count as success for all five
  mutating calls.
- `tax-list.component.spec.ts` — all list states; the five filters URL-derived with page reset;
  every mutating control gated by its own generated key; the toggle switch never wired to a
  destructive label and disabled while in flight; `rate` rendered from the string without
  arithmetic; a null `country_id` rendered as an em dash rather than "null"; the tenant column
  populated from the cached dropdown rather than a missing `tenant` object (Constraint 4);
  `updated_at` blank in list rows (Constraint 5); `code` and `rate` columns **not** offered as
  sortable (Constraint 6).
- `tax-form.component.spec.ts` — both locales required for `name`; a 422 on `ar.name` selects and
  marks the Arabic tab; a duplicate-`code` 422 rendered on `code` **even when a different tenant is
  selected** (Constraint 1); `rate` accepting `"15"`, `"15.5"`, `"15.0000"` and rejecting
  `"15.00001"`, `"-1"`, `"101"` client-side before any request; the country picker degrading to
  disabled-with-hint on a `countries.show` 403 while the form still submits with
  `country_id: null` (Constraint 8); `tenant_id` omitted from the update body unless the reassign
  affordance was used (Constraint 3); unsaved-changes reporting.
- `tax-detail.component.spec.ts` — view-only actors get no mutating controls; 404 renders not-found
  without ending the session; no `tenant` or audit-actor object is assumed (Constraint 4).

## Known Limitations and Open Questions

- **`code` uniqueness is global at the API but per-tenant in the schema and the docs
  (Constraint 1).** This is the highest-priority backend fix in this feature: `StoreTaxRequest.php:24`
  and `UpdateTaxRequest.php:24` should scope the rule with
  `Rule::unique('taxes','code')->where('tenant_id', …)` to match `create_taxes_table.php:55` and
  `documentation/modules/tax.md:150`. The same unscoped rule exists on the **tenant** surface
  (`Modules/Tax/App/Http/Requests/Tenant/Tax/StoreTaxRequest.php:26`), where it is worse: one
  tenant taking `VAT` permanently blocks every other tenant from using it. The module's tests
  bypass HTTP entirely (`TaxCodeUniquenessTest.php:40-77` uses raw `DB::table()` inserts), so the
  gap is untested. **Until it is fixed, do not tell operators codes are per-tenant.**
- **`tenant_id` is silently mutable on update (Constraint 3),** with no confirmation step and no
  guard against orphaning downstream tax resolution. Recommend either removing it from
  `UpdateTaxRequest` (matching Brands/Categories) or adding an explicit, audited reassign endpoint.
  This doc's recommendation — read-only by default behind an explicit affordance — is a client-side
  mitigation, not a fix.
- **The `tenant` relation is eager-loaded on every list and show request but never serialised
  (Constraint 4).** That is both a wasted query and a blocker for plan §5.2's owning-tenant column
  (`frontend-implementation-plan.md:454`). Adding a `tenant` block to `TaxResource.php:12-30`
  (mirroring `BrandResource.php:23-27`) would cost nothing, since the data is already loaded.
- **The export has no Tenant ID column** (`TaxesExport.php:19-33`), unlike the Brands and Categories
  exports. A cross-tenant tax export cannot be reconciled to tenants at all. Recommend adding the
  column.
- **No sort on `code`, `rate` or `name` (Constraint 6).** Sorting a tax table by rate is an obvious
  operator need; an unsupported `sortBy` degrades silently to `created_at` with no error, so a UI
  offering those columns would look broken rather than rejected. An `indexSortableColumns()`
  override on `TaxController` is a two-line fix.
- **The dropdown omits `code` and `rate` (Constraint 9)**, which are the two fields that
  disambiguate taxes with similar names; and it is not filtered to active rows. Consumers that need
  disambiguation must use the full `GET /taxes` list instead.
- **`code`/`name` filters exist in `TaxFilter` but are not whitelisted** by
  `TaxController::indexFilters()` (`TaxFilter.php:22-34` vs `TaxController.php:60-63`) — sending
  them is accepted with no 422 and filters nothing, the same dead-filter shape
  `vendor-documents.md` Constraint 4 documents. Either whitelist them or delete them; do not work
  around it client-side.
- **Delete has no dependency guard.** There is no soft delete and no check for taxes referenced by
  orders, products or `TaxResolverService`; a blocked delete would surface as a raw `500` rather
  than a clean 409 (`BaseController.php:312-319`). Guard it behind `ConfirmDialog` (plan §15,
  `frontend-implementation-plan.md:1239`), state that it cannot be undone, and confirm the
  downstream impact against `Modules/Tax/App/Services/TaxResolverService.php` and the Order module
  before the control ships.
- **No import and no bulk operations** for this resource, unlike `admins.md`.
