# Brands — Catalog

## Scope

Platform-admin management of tenant-owned product brands: full CRUD, a `list-dropdown` picker
feed, a **synchronous** Excel export, and a `toggle-is-active` switch. A brand is
**tenant-owned** — `brands.tenant_id` is a non-nullable FK to `tenants`
(`2026_06_20_030000_create_brands_table.php:13`, `:22`) — but the platform-admin guard is global
and reads across every tenant, so `tenant_id` is a **legitimate request-body field on create**
(plan §5.1, `frontend-implementation-plan.md:434-438`) and `?tenantId=` is a legitimate list
filter (`frontend-implementation-plan.md:439-441`). `X-Tenant-ID` is never sent
(`frontend-implementation-plan.md:411`, `:442`).

The model is **translatable** (`astrotomic/laravel-translatable`, locales `en` + `ar` only —
`config/laravellocalization.php:45`, `:239`) and its slug is **server-generated** by
`cviebrock/eloquent-sluggable` — the client never sends `slug`
(`BrandTranslation.php:31-39`; plan §6.4 "Slugs are server-generated … Never send `slug` there",
`frontend-implementation-plan.md:557`).

Users: platform operators holding `brands.*` permissions. Listed in the plan's feature inventory
as "Brands — 8 — CRUD + `/list-dropdown`, `/export` (sync), `/toggle-is-active` (PATCH)"
(`frontend-implementation-plan.md:920`); 8 Postman requests confirmed under the **Brands** folder
of `documentation/postman/Admin APIs.postman_collection.json`.

Source: `Modules/Brand/routes/admin-api.php`,
`Modules/Brand/App/Http/Controllers/Admin/BrandController.php`,
`Modules/Brand/App/Http/Requests/Admin/Brand/{StoreBrandRequest,UpdateBrandRequest}.php`,
`Modules/Brand/App/resources/BaseBrandResource.php`,
`Modules/Brand/App/resources/Admin/Brand/*.php`, `Modules/Brand/App/Models/{Brand,BrandTranslation}.php`,
`Modules/Brand/App/Filters/BrandFilter.php`, `Modules/Brand/App/Services/BrandService.php`,
`Modules/Brand/App/Repositories/BrandRepository.php`, `Modules/Brand/App/Exports/BrandsExport.php`,
`Modules/Brand/config/acl.php`, `Modules/Brand/Database/migrations/`,
`Modules/Brand/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.

There is **no `Base…Resource` / `…Resource` list-vs-detail split** the way `admins.md` describes
(admins.md:119-122) — see Constraint 6.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Brand/routes/admin-api.php:12-27` · Middleware: `BrandController.php:34-39`

| Operation           | Method          | Path                              | Permission middleware | Frontend method             |
| ------------------- | --------------- | --------------------------------- | --------------------- | --------------------------- |
| List brands         | `GET`           | `/brands`                         | `brands.show`         | `list(query)`               |
| Brand dropdown      | `GET`           | `/brands/list-dropdown`           | **`brands.show`**     | `listDropdown(query)`       |
| Export brands       | `GET`           | `/brands/export`                  | `brands.export`       | `exportSync(filters)` (blob) |
| Show brand          | `GET`           | `/brands/{brand}`                 | `brands.show`         | `show(id)`                  |
| Create brand        | `POST`          | `/brands`                         | `brands.create`       | `create(payload)`           |
| Update brand        | `PUT` \| `PATCH` | `/brands/{brand}`                | `brands.update`       | `update(id, payload)`       |
| Toggle active state | **`PATCH`**     | `/brands/{id}/toggle-is-active`   | **`brands.update`**   | `toggleIsActive(id)`        |
| Delete brand        | `DELETE`        | `/brands/{brand}`                 | `brands.destroy`      | `destroy(id)`               |

- **`toggle-is-active` is `PATCH`, not `PUT`** (`admin-api.php:18`). Tenants and Vendors use `PUT`
  for the same concept (`frontend-implementation-plan.md:546`); Brands, Categories and Taxes use
  `PATCH`. Model the verb per feature.
- **Export is SYNCHRONOUS** — `GET /brands/export` streams the `.xlsx` directly
  (`BrandService.php:75-77`). There is **no** `POST /export` → `202` + `job_id`, no
  `/export/{job}/status`, no `/export/{job}/download`, and **no import at all**. This is pattern
  **B** in plan §6.5 (`frontend-implementation-plan.md:591-594`); use
  `<app-export-button mode="sync">`, never the `export-job.service.ts` polling machinery that
  `admins.md` introduces.
- **There is no `brands.toggle` permission key.** `toggle-is-active` is gated by `brands.update`
  (`BrandController.php:37`) — the same "never invent a key" situation as `admins.md:38-39`.
- **`list-dropdown` requires `brands.show`** (`BrandController.php:35`). This is the opposite of
  `admins.md:194-196`, where `GET /roles/list-dropdown` is auth-only so an operator without
  `roles.show` can still populate the picker. An operator with only `brands.create` **cannot**
  load a brand dropdown.
- `Route::apiResource` registers update as `match(['PUT','PATCH'])`
  (`vendor/laravel/framework/src/Illuminate/Routing/ResourceRegistrar.php:394-403`), so both verbs
  reach `update()`. Prefer `PUT` for consistency with the Postman collection.
- The literal-segment group (`/list-dropdown`, `/export`) is registered **before** the
  `apiResource` (`admin-api.php:15-20` then `:20-26`), so neither ever resolves to `show({brand})`.

## Screens

Sidebar group **Catalog → Brands** (plan §3.4, `frontend-implementation-plan.md:269`); entry hidden
when `brands.show` is not permitted. Routes lazy-loaded; guard failure redirects to `/forbidden`
and never ends the session (plan §4.5, `frontend-implementation-plan.md:418`; same convention as
`admins.md`/`vendor-documents.md`).

| Route              | Screen      | Route permission | Other guards          |
| ------------------ | ----------- | ---------------- | --------------------- |
| `/brands`          | List        | `brands.show`    | —                     |
| `/brands/new`      | Create form | `brands.create`  | `unsavedChangesGuard` |
| `/brands/:id`      | Detail      | `brands.show`    | —                     |
| `/brands/:id/edit` | Edit form   | `brands.update`  | `unsavedChangesGuard` |

Route shape matches plan §7 (`frontend-implementation-plan.md:660-667`); route `data` carries
`{ permission, breadcrumb, title }`.

## Models

`Brand` (one shape for list **and** detail — Constraint 6), `BrandDropdownOption`
(`{ id, name, image_url }`), `BrandCreatePayload` / `BrandUpdatePayload` (writes) and
`BrandListQuery` (filters).

There are **no PHP enums in this module** — `is_active` is a plain `0 | 1` tinyint
(`create_brands_table.php:16`, default `1`), exposed via the model constants
`Brand::IS_INACTIVE = 0` / `Brand::IS_ACTIVE = 1` (`Brand.php:79-81`). Render it with the shared
`status-chip` bound to a frontend-declared active/inactive pair, not through the generated-enum
pipeline (plan §6.4, `frontend-implementation-plan.md:553-554`).

`sort_order` is a plain signed `integer` with DB default `1` (`create_brands_table.php:17`) and an
`integer` cast (`Brand.php:74-76`) — it is **not** a nested-tree position, just a display order.

## Payload and Response Shapes

### Write transport

`image` is the only file field (`BrandRepository.php:21-24`), and it is optional on both create and
update. Follow the `admins.md` conditional-transport rule (admins.md:73-83):

| Scenario           | Request                                       | Body                  | Why                                                             |
| ------------------ | --------------------------------------------- | --------------------- | --------------------------------------------------------------- |
| Create, no image   | `POST /brands`                                | JSON                  | Default transport                                                |
| Create, with image | `POST /brands`                                | `multipart/form-data` | Only multipart carries files                                     |
| Update, no image   | `PUT /brands/{id}`                            | JSON                  | The route's declared verb                                        |
| Update, with image | `POST /brands/{id}` + `_method=PUT` form field | `multipart/form-data` | PHP does not populate `$_FILES` for a `PUT` body, and the repository gates the upload on `request()->hasFile('image')` (`CustomBaseRepository.php:109-119`) — without the spoof the logo is **silently dropped** while every other field saves. Laravel resolves `_method` before routing (`public/index.php:20` → `Request::capture()`), so the spoofed `POST` matches the registered `PUT|PATCH` route. |

### Create payload (JSON form)

Translatable fields are sent as `{locale}.field` **top-level objects**, one per supported locale
(`StoreBrandRequest.php:18-24`); plan §6.4 (`frontend-implementation-plan.md:555`) and
`<app-translatable-input>` produce exactly this shape.

```jsonc
// POST /brands
{
  "en": { "name": "Nike", "description": "Sportswear" },   // description optional/nullable
  "ar": { "name": "نايكي", "description": null },
  "tenant_id": 1,          // REQUIRED on create — admin surface only (plan §5.1)
  "website_url": "https://nike.com",  // optional, must be a valid URL, ≤ 255
  "sort_order": 1,         // optional, integer ≥ 1
  "is_active": 1           // REQUIRED, numeric 0|1
  // "image": <File>       // optional; appended as a FormData part named exactly `image`
  // NEVER send "slug" — generated server-side (Constraint 3)
}
```

### Update payload

```jsonc
// PUT /brands/{id}   (or POST + _method=PUT when replacing the image)
{
  "en": { "name": "Nike", "description": "Sportswear" },
  "ar": { "name": "نايكي", "description": null },
  "website_url": "https://nike.com",
  "sort_order": 2,
  "is_active": 0
  // NO tenant_id — not in UpdateBrandRequest::rules() and not in the update path (Constraint 4)
  // NO slug
}
```

### List query and response

Query: `page`, `per_page` (snake_case, default **10** — `BaseController.php:176`), `sortBy` /
`sort_by`, `sortDirection` / `sort_direction` (Constraint 7), plus exactly the five filter keys the
controller whitelists (`BrandController.php:57-61`): `search`, `isActive`, `tenantId`,
`websiteUrl`, `dateRange`. All are implemented in `BrandFilter` (`BrandFilter.php:11-56`) — unlike
`vendor-documents.md`'s dead `search`, every whitelisted key here does something.

| Filter        | Behaviour                                                                                               | Source                  |
| ------------- | -------------------------------------------------------------------------------------------------------- | ----------------------- |
| `search`      | `LIKE` across `website_url`, translated `name`, translated `slug`, and the owning tenant's translated `name` / `code` | `BrandFilter.php:11-22` |
| `isActive`    | exact `is_active` match — send numeric `1`/`0`, never `true`/`false`                                      | `BrandFilter.php:34-37` |
| `tenantId`    | exact `tenant_id` match — the cross-tenant list filter (plan §5.1)                                        | `BrandFilter.php:24-27` |
| `websiteUrl`  | `LIKE %value%` on `website_url`                                                                           | `BrandFilter.php:29-32` |
| `dateRange`   | `whereBetween('created_at', [from, to])` — **two-element array only**, anything else is a silent no-op    | `BrandFilter.php:49-56` |

`BrandFilter` also defines `active()` and `status()` aliases (`BrandFilter.php:39-47`), but the
controller does not whitelist them, so sending them does nothing. Do not use them.

List/detail row (`GET /brands` → `Paginated<Brand>` via `BrandCollection` — collection wrapper key
is **`data`**, not `items`, `BrandCollection.php:19-28`; matches plan §6.1's real shape,
`frontend-implementation-plan.md:466-472`):

```jsonc
{
  "id": 7,
  "image_url": "https://…s3…?X-Amz-Signature=…", // temporary signed URL — Constraint 8
  "website_url": "https://nike.com",
  "name": "Nike",              // current-locale value from the translation
  "slug": "nike",              // current-locale value, server-generated
  "description": "Sportswear", // current-locale value
  "sort_order": 1,
  "tenant_id": 1,
  "image": "brands/ab12cd.png", // raw storage key — do not render directly
  "is_active": 1,
  "updated_at": "2026-08-01T10:00:00+00:00",   // ISO-8601 (toISO8601String, not the ...000000Z form)
  "created_at": "2026-08-01T10:00:00+00:00",
  "translations": {                             // ALWAYS present on list and detail
    "en": { "name": "Nike", "slug": "nike", "description": "Sportswear" },
    "ar": { "name": "نايكي", "slug": "nike-1", "description": null }
  }
  // "tenant"      — present ONLY on… neither list nor detail. See Constraint 5.
  // "created_by"  — never present on this surface (Constraint 5)
  // "updated_by"  — never present on this surface (Constraint 5)
}
```

`translations` comes from `getTranslationsArray()`
(`vendor/astrotomic/laravel-translatable/src/Translatable/Translatable.php:264-276`) and is keyed
by locale over `Brand::$translatedAttributes` = `name`, `slug`, `description`
(`Brand.php:39-43`). **Bind the edit form from `translations`, not from the flat `name`/`slug`/
`description`** — the flat trio is only the active-locale projection.

### Dropdown response

```jsonc
// GET /brands/list-dropdown  →  paginated, same envelope as the list
{ "id": 7, "name": "Nike", "image_url": "https://…s3…" }
```

Shape from `BrandDropdownResource.php:14-17` + `AdminDropdownResourceTrait.php:12-24`, wrapped by
`BrandDropdownCollection.php:9-22` (also `data` + `pagination`). Default `per_page` here is **10**
(`BrandController.php:111`, `AdminDropdown::perPageFromRequestDefault(10)`); accepted filters are
`search`, `isActive`, `tenantId` only (`BrandController.php:106`). **It is not filtered to active
brands** — pass `isActive=1` explicitly if the picker should hide disabled brands (Constraint 9).

### Export response

`GET /brands/export` returns either a binary `.xlsx` (filename
`brands_export_YYYY_MM_DD_HH_ii_ss.xlsx`, `BrandService.php:73`) **or** a JSON `400` envelope when
zero rows match (Constraint 10). Columns: ID, Tenant ID, Website URL, Image, English Name, Arabic
Name, English Slug, Arabic Slug, Sort Order, Status, Created At, Updated At
(`BrandsExport.php:19-35`).

## Validation Rules

Mirrors `StoreBrandRequest.php:16-33` / `UpdateBrandRequest.php:16-32`. Both extend
`BaseFormRequest`, whose `failedValidation()` override throws an `HttpResponseException` returning
`{ errors, message, statusCode: 422 }` — **note there is no `success` key on a 422 body**
(`BaseFormRequest.php:18-25`; plan §4.1 note N-series, `frontend-implementation-plan.md:330-333`).

| Field                  | Create                                              | Update                                | Notes |
| ---------------------- | ----------------------------------------------------- | ------------------------------------- | ----- |
| `{locale}.name`        | **required**, string, `max:255` — for **every** supported locale (`en` and `ar`) | same | Both locales are mandatory; an Arabic-blank save is a 422 on `ar.name`, not a silent copy of `en` |
| `{locale}.description` | nullable, string (no max — `TEXT` column, `create_brand_translations_table.php:17`) | same | free text / rich text |
| `{locale}.slug`        | **not accepted** — no rule, not fillable from the client | same                                | server-generated (Constraint 3) |
| `tenant_id`            | **required**, `exists:tenants,id`                     | **absent from the rule set** (Constraint 4) | picker from `GET /tenants/list-dropdown`, which is **auth-only** (`Modules/Tenant/routes/admin-api.php:12`; not in any `permission:` `only()` list, `TenantController.php:48-53`) |
| `website_url`          | nullable, `url`, `max:255`                            | same                                  | Laravel's `url` rule requires a scheme — `nike.com` fails, `https://nike.com` passes |
| `image`                | nullable, `image`                                     | same                                  | **`image` in Laravel 12 = `jpg,jpeg,png,gif,bmp,webp` — SVG is NOT allowed** without `allow_svg` (`ValidatesAttributes.php:1490-1499`), unlike the admins avatar which explicitly lists `svg` (admins.md:151). **There is no `max:` size rule** — see Constraint 11 |
| `sort_order`           | nullable, integer, `min:1`                            | same                                  | omit → DB default `1`; `0` and negatives are 422 |
| `is_active`            | **required**, `in:0,1`                                | **required**                          | numeric `0`/`1`; multipart stringifies to `"1"`, which `in:0,1` still accepts |

**Cross-field rule (create only in practice):** `withValidator()` slugifies each locale's `name`
via `MySlugHelper::slug()` and rejects a within-tenant collision with a 422 on `{locale}.name`
carrying `brand::app.brands.slug-already-taken` (`StoreBrandRequest.php:49-81`). Cross-tenant
duplicates are allowed by design (`BrandTranslation.php:53-63`). The update-side equivalent is
inert — Constraint 12.

## Verified Contract Constraints

1. **Writes are message-only.** `store`/`update`/`destroy` delegate to
   `handleStore`/`handleUpdate`/`handleDestroy` (`BrandController.php:120-138`), which return
   `messageResponse()` with **no `data`** (`BaseController.php:211-248`); create is `201`, update
   and delete are `200`. `toggle-is-active` likewise returns only a message
   (`BrandController.php:140-153`). Treat `undefined` as success, never read a returned id or the
   resulting `is_active`; refetch instead. Same convention as `admins.md:191-193` and
   `vendor-documents.md`'s Constraint 3.
2. **`toggle-is-active` is `PATCH` and is NOT idempotent.** `BrandRepository::toggleIsActive()`
   writes `['is_active' => ! $brand->is_active]` (`BrandRepository.php:34-39`) — a double-submit
   flips the brand back. Wire it to a labelled switch that disables while in flight and refetches
   on success; never to a "Deactivate" button (the same BUG-002 hazard `admins.md:40-42` calls
   out). Note also that the PHP `!` produces a boolean, which Eloquent persists as `1`/`0` into the
   `unsignedTinyInteger` column — the response after refetch is still numeric.
3. **`slug` is server-generated and never regenerated.** `BrandTranslation` uses
   `cviebrock/eloquent-sluggable` with `source => ['name','id']` (`BrandTranslation.php:31-39`),
   and the global config sets `'onUpdate' => false` (`config/sluggable.php:141`). Consequences the
   UI must reflect: (a) never send `slug`; (b) **renaming a brand does not change its slug** — show
   the slug read-only on the edit form with a hint that it is fixed at creation; (c) a within-tenant
   name collision that slips past the request-level check gets a numeric suffix (`nike-1`) rather
   than an error, because uniqueness is scoped per tenant by
   `BrandTranslation::scopeWithUniqueSlugConstraints()` (`BrandTranslation.php:53-63`).
4. **`tenant_id` is create-only and immutable.** `StoreBrandRequest.php:26` requires it;
   `UpdateBrandRequest` has no `tenant_id` rule at all (`UpdateBrandRequest.php:16-32`), so
   `$request->validated()` never carries it into `updateOne()` — a client-supplied `tenant_id` on
   update is silently dropped, not rejected. The edit form must render the owning tenant as a
   read-only value. (Contrast: Taxes **do** accept `tenant_id` on update — see `taxes.md`.)
5. **`tenant`, `created_by`, `updated_by` are declared on the Resource but never populated on this
   surface.** `BrandResource` emits them via `whenLoaded('tenant' | 'createdBy' | 'updatedBy')`
   (`BrandResource.php:23-37`), but the admin controller eager-loads **only `['translations']`** on
   both index and show (`BrandController.php:63-66`, `:73-76`). `whenLoaded` yields a `MissingValue`
   which Laravel strips from the payload
   (`ConditionallyLoadsAttributes.php:73-93`), so those three keys are **absent**, not `null`.
   **Consequence:** plan §5.2's rule that "every row on a cross-tenant list shows its owning tenant
   as a column" (`frontend-implementation-plan.md:454`) cannot be satisfied from `tenant_id` alone —
   the frontend must resolve tenant names client-side from the cached `GET /tenants/list-dropdown`
   feed (plan §6.7 caches `list-dropdown` calls with `shareReplay(1)`,
   `frontend-implementation-plan.md:625-626`). Filed as a backend follow-up below.
6. **List and detail share one Resource shape.** `resourceClass()` and `collectionClass()` both
   resolve to `BrandResource` (`BrandController.php:47-55`, `BrandCollection.php:20`). There is no
   detail-only field. `BaseBrandResource` is a *cross-surface* base (Admin/Tenant/Vendor/User),
   **not** a list-vs-detail split (`BaseBrandResource.php:9-26`) — do not model an
   `BrandListItem` `Pick<>` type the way `admins.md:59-67` does; one interface serves both.
   The only list/detail difference is a `select()` narrowing at the SQL level
   (`BrandController.php:68-71` selects `id, tenant_id, image, website_url, is_active, sort_order,
   created_at` — note **`updated_at` is not selected on index**, so `updated_at` serializes as
   `null` in list rows while being a real timestamp on show).
7. **Server-side sorting EXISTS here** — unlike `admins.md`'s OPEN-1 (admins.md:290-291).
   `BaseController` reads `sortBy`/`sort_by` and `sortDirection`/`sort_direction`
   (`BaseController.php:86-111`), and Brand does not override `indexSortableColumns()`, so the
   allowlist is the default **`id`, `created_at`, `updated_at`** only
   (`BaseController.php:77-80`). Anything else — including `sort_order` and `name` — falls back to
   `created_at` **silently, with no 422**. Direction is `asc`/`desc`, anything else becomes `desc`
   (`BaseController.php:105-111`). A stable `id` tiebreaker is appended automatically
   (`CustomBaseRepository.php:253-261`). Make only those three columns sortable in the data table.
8. **`image_url` is a temporary signed S3 URL, not a stable link.** `Brand::getImageUrlAttribute()`
   calls `getFileUrl()` (`Brand.php:121-124`), which issues `Storage::disk('s3')->temporaryUrl()`
   with the trait default `expirationDays = 6` (`UploadFileTrait.php:49-65`). Do not cache or
   persist it beyond the current screen session; re-fetch to refresh. Generation failure returns
   `null` rather than throwing (`UploadFileTrait.php:60-64`) — render a placeholder, not an error.
   The sibling `image` field is the raw storage key and must never be rendered as a URL.
9. **The dropdown is not filtered to active brands.** `listDropdown()` calls the generic
   `getAll()` with no `active()` scope (`BrandController.php:103-118`) — contrast
   `CategoryRepository::listForDropdown()`, which forces `->active()` (see `categories.md`). Send
   `isActive=1` explicitly when the picker should only offer live brands. It is paginated, not a
   flat array: read `data` and `pagination`, and raise `per_page` (default 10) or paginate the
   picker.
10. **An export matching zero rows is an HTTP `400` JSON body, not an empty file.**
    `BrandService::export()` short-circuits with `success: false` +
    `brand::app.export.no_brands_found` (`BrandService.php:62-70`), which `handleImportResult()`
    turns into a `400` error envelope (`BaseController.php:292-300`). Because the request is issued
    with `responseType: 'blob'`, the client must **sniff the response `Content-Type`** and parse a
    JSON error out of the blob before saving it — otherwise the operator downloads a file
    containing an error message. Same class of failure as `admins.md:178` (`no_admins_found`), but
    that one is a `400` on the *dispatch* call and this one is on the *download* call.
11. **The image field has no server-side size limit.** `['nullable','image']`
    (`StoreBrandRequest.php:28`, `UpdateBrandRequest.php:27`) declares **no `max:` rule** — the only
    ceiling is PHP's `upload_max_filesize`/`post_max_size`, which surfaces as a `413` or a truncated
    request rather than a mappable 422. Enforce a client-side ceiling explicitly. This is **not**
    the presigned-upload flow: `CustomBaseRepository::createOne()`/`updateOne()` call
    `uploadFile()` → `Storage::disk('s3')->put()` directly
    (`CustomBaseRepository.php:74-96`, `:104-130`; `UploadFileTrait.php:15-22`), never
    `resolveUploadedOrPresignedFile()`, so plan §6.6's 5 MB / 10-minute / 10-file limits
    (`frontend-implementation-plan.md:618-621`) **do not apply**. Use the shared image-upload
    component in **direct multipart mode** and enforce the 6-mime whitelist plus a chosen size cap
    before submit.
12. **`UpdateBrandRequest::withValidator()` is dead code — twice over.** It reads
    `$this->route('id')` (`UpdateBrandRequest.php:50`), but `Route::apiResource('brands', …)`
    registers the parameter as **`{brand}`**, so `route('id')` is `null`, `Brand::find(null)` is
    `null`, and the callback returns immediately (`UpdateBrandRequest.php:52-54`). Even with the
    parameter name fixed it could never fire, because `onUpdate => false` means the persisted slug
    never changes (the class's own docblock says so, `UpdateBrandRequest.php:34-46`).
    **Practical consequence:** renaming brand A to brand B's exact name inside the same tenant
    returns `200`, not `422`. Do not build the UI around an expected duplicate-name error on edit;
    only *create* enforces it. Escalated below.
13. **Replacing the image deletes the old S3 object before the transaction commits.**
    `CustomBaseRepository::updateOne()` deletes the previous file, then uploads the new one, then
    updates inside one transaction (`CustomBaseRepository.php:104-130`) — the DB rolls back on
    failure but the **deleted file is not restored**. Delete removes all files then the row
    (`:138-158`). None of this is client-visible, but a failed save can leave a live brand with a
    dangling `image` key whose `image_url` resolves to `null`; the placeholder state from
    Constraint 8 covers it. The frontend must not attempt any cleanup of its own.
14. **No `X-Tenant-ID` header, ever** (`frontend-implementation-plan.md:411`, `:442`). Admin reads
    are deliberately cross-tenant: `CustomBaseRepository::applyTenantPredicate()` detects the
    `admin-api` guard and runs the query `withoutTenancy()` **and**
    `withoutGlobalScope(ActiveScope::class)` (`CustomBaseRepository.php:293-315`), so the admin list
    legitimately contains **inactive** brands from **every** tenant. `ActiveScope` also returns
    early for the admin guard (`app/Scopes/ActiveScope.php:38-46`).
15. **Gating is UX only.** Every control sits behind `*appHasPermission` with generated keys
    (`brands.show|create|update|destroy|export` — `Modules/Brand/config/acl.php:3-30`); the server
    re-checks via the constructor's per-action `permission:` middleware
    (`BrandController.php:34-39`). Plan §4.2: "A hidden button is not access control"
    (`frontend-implementation-plan.md:376-377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation; create-side slug collision | Field-level mapping. **The error keys are dotted paths** — `en.name`, `ar.name`, `en.description` — so `setErrors` must target the nested form group, not a flat `name` control. Non-translatable keys (`tenant_id`, `website_url`, `image`, `sort_order`, `is_active`) map normally. Body is `{ errors, message, statusCode }` with **no `success` key** (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id on show/update/delete/toggle | `handleNotFoundException()` maps `ModelNotFoundException` (or a message containing "not found") to a `404` carrying `brand::app.brands.not-found` (`BaseController.php:321-336`, `BrandController.php:93-96`). Not-found state or toast — never a logout (plan §4.5, `frontend-implementation-plan.md:419`) |
| `403`  | permission denied at route middleware | Toast + redirect to `/forbidden`; never ends the session (`frontend-implementation-plan.md:418`) |
| `400`  | export with zero matching rows (`no_brands_found`) | Surface the server message as an info toast, not a download. See Constraint 10 |
| `500`  | repository/service failure, e.g. a create that returns `false` | `internalServerErrorResponse()` → `{ message: "…something went wrong", success: false, statusCode: 500, errors: ["<raw exception message>"] }` (`BaseController.php:312-319`, `ApiResponseTrait.php:37-47`). Note `errors` here is a **flat string array**, not the field-keyed map of a 422 — the error interceptor must not try to `setErrors` from it |

Never happens here: an async export job id (Constraint on §6.5 pattern B), a returned entity after
any write (Constraint 1), an `X-Tenant-ID`-related refusal, a 403 or 404 ending the session, or a
duplicate-name 422 on **update** (Constraint 12).

## Screen States

| Screen      | States |
| ----------- | ------ |
| Brand list  | loading · error + retry · ready: table (logo thumb from `image_url` with placeholder fallback, name, slug, tenant name resolved client-side (Constraint 5), `website_url` as an external link, `sort_order`, active chip, `created_at`, actions) · sortable on `id`/`created_at`/`updated_at` only (Constraint 7) · filter bar: `search`, `tenantId` (`<app-tenant-select>`), `isActive`, `websiteUrl`, `dateRange` · filtered-empty (→ clear filters) vs plain empty (→ create when permitted) · out-of-range page recovery · toolbar: sync export + create, each independently gated |
| Brand form  | loading (edit) · error + retry · not-found (bad id) · ready: per-locale tabbed name/description inputs (`en` + `ar`, both required for `name`), tenant picker (create only; read-only on edit — Constraint 4), read-only slug on edit with "fixed at creation" hint (Constraint 3), website URL with scheme hint, `sort_order`, active toggle, logo picker with client-side mime/size preflight (Constraint 11) · unsaved-changes confirm (dirty form **or** a chosen file) |
| Brand detail | loading · error + retry · not-found · ready: logo, per-locale name/slug/description from `translations`, tenant id (name resolved client-side), website link, sort order, active chip, `created_at`/`updated_at`. **No audit-actor section** — `created_by`/`updated_by` never arrive (Constraint 5), same situation as `admins.md:225` |
| Active toggle | idle → submitting (switch disabled) → success (refetch + toast from `is-active-updated-successfully`) → failure (revert switch, toast). Never optimistic — the response carries no state (Constraint 1) |
| Export button | `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file (Constraint 10) · failure → toast. **No polling, no job phases** |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists and should be reused
  rather than re-invented: `Modules/Brand/lang/en/app.php` and `Modules/Brand/lang/ar/app.php`
  under `brands.*` (`brands`, `show`, `create`, `update`, `destroy`, `export`,
  `created-successfully`, `updated-successfully`, `deleted-successfully`,
  `is-active-updated-successfully`, `not-found`, `created-failed`, `updated-failed`,
  `deleted-failed`, `slug-already-taken`) and `export.*` (`no_brands_found`, `failed_to_start`).
  Both files are fully translated — no gaps.
- `slug-already-taken` is a **parameterised** message (`:slug`, `:locale`) already interpolated
  server-side; render it verbatim, do not re-template it client-side.
- There are **no backend enums** in this module, so `vendor-documents.md`'s "English-only
  `label()`" caveat does not apply. The active/inactive chip labels are purely frontend copy.
- The per-locale form is the RTL-critical surface: the `ar` tab's inputs must be `dir="rtl"`
  regardless of the active UI locale, and the `en` tab `dir="ltr"` — an operator editing Arabic
  content while the dashboard is in English is the normal case.
- `website_url` and `slug` are LTR tokens; wrap them in `<bdi dir="ltr">` inside RTL layouts, the
  same treatment `admins.md:233-234` applies to phone numbers.
- Timestamps are ISO-8601 with offset (`toISO8601String()`, `BrandResource.php:20-21`) — note the
  format differs from the `…000000Z` microsecond form seen elsewhere; parse with a tolerant ISO
  parser.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and the narrow-width stacked-card
  table, per plan §15 (`frontend-implementation-plan.md:1243`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select`, `not-found-state` (introduced by
`roles.md`/`admins.md`), `status-chip`, `<app-tenant-select>` fed by `GET /tenants/list-dropdown`
(plan §5.2, `frontend-implementation-plan.md:447-448`), the shared image-upload component in
**direct multipart** mode (Constraint 11 — the same code path as the `admins` avatar,
admins.md:151), and `<app-export-button mode="sync">` (plan §6.5,
`frontend-implementation-plan.md:598-599`). It does **not** consume
`core/api/export-job.service.ts` or `shared/components/import-dialog` — there is no async job and
no import here.

Introduces (shared with `categories.md` and `taxes.md`) `<app-translatable-input>`: a per-locale
tabbed control that emits `{ en: {...}, ar: {...} }` and maps dotted 422 keys
(`en.name`, `ar.name`) back onto the correct locale tab, marking the tab as errored.

## Verification

- `brands-api.service.spec.ts` should assert: path **and verb** for all eight operations against
  `admin-api.php:12-27`, especially that `toggle-is-active` is `PATCH` and not `PUT`; create/update
  send JSON when no file is attached and `FormData` when one is; update-with-image posts to
  `/brands/{id}` with `_method=PUT` in the form data; `slug` and `tenant_id` are never present in
  an update body; `isActive` serialises as numeric `1`/`0` and a `0` filter survives serialisation;
  `dateRange` serialises as a two-element array; only `id`/`created_at`/`updated_at` are ever sent
  as `sortBy`; export is a single `GET` with `responseType: 'blob'` and **no** polling; a `400`
  JSON body inside an export blob is detected and surfaced as a message instead of being saved;
  message-only `undefined` responses count as success for all five mutating calls.
- `brand-list.component.spec.ts` — all list states; the five filters URL-derived with page reset on
  change; every mutating control gated by its own generated key; the toggle switch never wired to a
  destructive label and disabled while in flight; the tenant column populated from the cached
  dropdown rather than a missing `tenant` object (Constraint 5); `updated_at` rendered as blank in
  list rows (Constraint 6).
- `brand-form.component.spec.ts` — both locales required for `name`; a 422 on `ar.name` selects and
  marks the Arabic tab; `tenant_id` present on create and absent on edit; `slug` read-only and
  never submitted; an SVG rejected client-side before any request (Constraint 11); the
  slug-collision 422 rendered on create and **not expected** on edit (Constraint 12);
  unsaved-changes reporting for both a dirty field and a chosen file.
- `brand-detail.component.spec.ts` — view-only actors get no mutating controls; a `null`
  `image_url` renders the placeholder, not an error (Constraint 8); 404 renders not-found without
  ending the session.

## Known Limitations and Open Questions

- **The owning tenant is not resolvable from the response.** `tenant` is never eager-loaded on the
  admin surface (Constraint 5), so plan §5.2's mandatory owning-tenant column
  (`frontend-implementation-plan.md:454`) has to be satisfied by a client-side join against
  `/tenants/list-dropdown`. Recommend a backend change adding `'tenant'` to `indexWith()`/
  `showWith()` in `BrandController.php:63-76` — a one-line fix that would also let the export's
  "Tenant ID" column be labelled. Until then, a tenant created after the dropdown was cached
  renders as a bare id.
- **Duplicate brand names are rejected on create but accepted on update** (Constraint 12) —
  `UpdateBrandRequest::withValidator()` reads the wrong route parameter (`route('id')` instead of
  `route('brand')`). Two brands in one tenant can end up with the same displayed name while
  holding different slugs. This is a backend bug worth filing; do **not** compensate with a
  client-side pre-flight uniqueness query, which would race.
- **No `max:` on the image upload** (Constraint 11) means the failure mode for a large logo is a
  transport-level error rather than a mappable 422. Recommend the backend add an explicit
  `max:` KB rule matching whatever ceiling the frontend enforces.
- **`updated_at` is absent from the index `select()`** (Constraint 6) and therefore serialises as
  `null` in list rows even though the column is populated. Either accept a `created_at`-only list
  column or ask for `updated_at` to be added to `BrandController::indexSelected()`.
- **No sort on `name` or `sort_order`.** The repository *can* sort translated attributes via a
  correlated subquery (`CustomBaseRepository.php:266-284`) and `sort_order` is a plain column, but
  neither is in the default allowlist and `BrandController` does not override
  `indexSortableColumns()`. An unsupported `sortBy` degrades silently to `created_at` with no
  error — a UI that offered those columns would appear broken rather than rejected. Adding them
  backend-side is a two-line override.
- **No import, no bulk operations, no soft delete.** Delete is permanent and cascades the
  translation rows (`create_brand_translations_table.php:22`). Guard it behind `ConfirmDialog`
  (plan §15, `frontend-implementation-plan.md:1239`) and state in the dialog copy that it cannot be
  undone. What a brand deletion does to products referencing it is **not** verified in this module
  and should be confirmed against `Modules/Product` before the delete control ships.

## Implementation record (2026-08-31)

Implemented per this contract. UI composed from the app's Tagus-derived primitives
(`entity-card`, `filter-bar`, `data-table`, dot-menu, `status-chip`, `translatable-input`,
`entity-select`, `avatar-field` direct-multipart, `detail-page`/`detail-header`/`info-card`).
No new visual design.

### Files

- `src/app/domain/models/brand.model.ts` — read/write models, dropdown option.
- `src/app/features/brands/brands.permissions.ts` — generated-key constants.
- `src/app/features/brands/models/brand-filters.model.ts` — filter spec + sortable allowlist.
- `src/app/features/brands/models/brand-image.validator.ts` — 6-mime whitelist (SVG rejected),
  5 MB client cap (backend declares no `max:`).
- `src/app/features/brands/services/brands-api.service.ts` + `brand-query.util.ts` — the eight
  operations on the bare `/brands` path, PATCH toggle, sync export, JSON/multipart conditional
  transport.
- `src/app/features/brands/brand-actions.ts` — shared confirm/toggle factory (delete copy:
  permanent, cannot be undone).
- `pages/brand-list`, `pages/brand-form` (+ `brand-form-payload.ts`), `pages/brand-detail`.
- `src/app/features/brands/brands.routes.ts` — standard four CRUD routes; wired under
  `/brands` in `app.routes.ts`; Catalog nav group gains Brands.

### Notable behaviors encoded

- Slugs are **never submitted** and shown read-only on the edit form with a "fixed at
  creation" hint (`onUpdate => false`).
- `website_url` client-validated with a scheme-required pattern (Laravel `url` rule) and
  collapsed to `null` when blank.
- Owning tenant resolved client-side on list and detail (`tenant` never arrives on this
  surface); edit form renders it read-only as `#id` — Brand detail has no tenant object.
- The dropdown is **not** active-filtered server-side; callers pass `isActive: 1` when needed.

### Tests

- `services/brands-api.service.spec.ts` — bare path, PATCH toggle, JSON vs FormData create,
  POST + `_method=PUT` update-with-image, `tenant_id`/`slug` never on update, sortable
  allowlist, blob export, dropdown with active pinning.
- `brands.routes.spec.ts` — route shape, guards, unsaved-changes protection.
- `pages/brand-list/brand-list.component.spec.ts` — columns incl. client-side tenant
  resolution, three filters, URL round-trip with page reset, five list states, toggle/delete,
  create navigation carrying the tenant filter.
- `pages/brand-form/brand-form.component.spec.ts` — payload mappers (tenant create-only,
  no-slug invariant, blank-website → null), tenant prefill, translation-based patch with
  read-only slugs, 404 not-found, per-locale required name, scheme-less URL rejection, SVG
  rejection, update without tenant_id, 422 `ar.name` mapping, unsaved-changes reporting.

### Deviations

1. **`dateRange` list filter not exposed** — same scalar-filter decision as categories/taxes.
2. **`websiteUrl` filter** is exposed as a text filter (LIKE %value% server-side).

TypeScript gates: `tsc -p tsconfig.app.json --noEmit` and `tsc -p tsconfig.spec.json --noEmit`
both pass clean. `ng test` not run (per instruction).
