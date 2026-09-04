# Categories — Catalog

## Scope

Platform-admin management of tenant-owned product categories: full CRUD, a `list-dropdown` picker
feed, a **nested tree** endpoint, a **synchronous** Excel export, and a `toggle-is-active` switch.
Categories form a self-referencing adjacency-list hierarchy (`parent_id` → `categories.id`) capped
at **5 levels** by the service (`CategoryService.php:25`, `:146-181`).

Categories are **tenant-owned** (`categories.tenant_id`, non-nullable FK,
`2026_06_20_020000_create_categories_table.php:13`, `:23`), but the platform-admin guard is global:
`tenant_id` is a **required create-body field** and `?tenantId=` a legitimate list filter
(plan §5.1, `frontend-implementation-plan.md:434-441`). `X-Tenant-ID` is never sent
(`frontend-implementation-plan.md:411`, `:442`).

**This feature sits behind a module route prefix — `/category/categories`, not `/categories`**
(`Modules/Category/routes/admin-api.php:15`, `:21`). Plan §6.3 flags exactly this
(`frontend-implementation-plan.md:543-547`).

The model is **translatable** (locales `en` + `ar` only, `config/laravellocalization.php:45`,
`:239`) and — unlike Brands — **the slug is client-supplied and required per locale**
(`StoreCategoryRequest.php:25`). There is no `eloquent-sluggable` on `CategoryTranslation`.

Users: platform operators holding `categories.*` permissions. Listed in the plan's inventory as
"Categories — 9 — `/category/categories` CRUD + `/list-dropdown`, `/tree`, `/export` (sync),
`/toggle-is-active` (PATCH)" (`frontend-implementation-plan.md:919`); 9 Postman requests confirmed
under the **Categories** folder of `documentation/postman/Admin APIs.postman_collection.json`.

Source: `Modules/Category/routes/admin-api.php`,
`Modules/Category/App/Http/Controllers/Admin/CategoryController.php`,
`Modules/Category/App/Http/Requests/Admin/Category/{StoreCategoryRequest,UpdateCategoryRequest}.php`,
`Modules/Category/App/resources/BaseCategoryResource.php`,
`Modules/Category/App/resources/Admin/Category/*.php`,
`Modules/Category/App/Models/{Category,CategoryTranslation}.php`,
`Modules/Category/App/Filters/CategoryFilter.php`, `Modules/Category/App/Services/CategoryService.php`,
`Modules/Category/App/Repositories/CategoryRepository.php`,
`Modules/Category/App/Exports/CategoriesExport.php`, `Modules/Category/config/acl.php`,
`Modules/Category/Database/migrations/`, `Modules/Category/lang/{en,ar}/app.php`, plus shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.

CRUD, export-mode and permission-gating conventions are inherited from `admins.md`; the two-image
upload and the tree endpoint are new here.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Category/routes/admin-api.php:12-28` · Middleware: `CategoryController.php:34-39`

| Operation           | Method           | Path                                                | Permission middleware   | Frontend method               |
| ------------------- | ---------------- | --------------------------------------------------- | ----------------------- | ----------------------------- |
| List categories     | `GET`            | `/category/categories`                              | `categories.show`       | `list(query)`                 |
| Category dropdown   | `GET`            | `/category/categories/list-dropdown`                | **`categories.show`**   | `listDropdown(query)`         |
| Category tree       | `GET`            | `/category/categories/tree?tenant_id=…`             | **`categories.show`**   | `tree(tenantId)`              |
| Export categories   | `GET`            | `/category/categories/export`                       | `categories.export`     | `exportSync(filters)` (blob)  |
| Show category       | `GET`            | `/category/categories/{category}`                   | `categories.show`       | `show(id)`                    |
| Create category     | `POST`           | `/category/categories`                              | `categories.create`     | `create(payload)`             |
| Update category     | `PUT` \| `PATCH` | `/category/categories/{category}`                   | `categories.update`     | `update(id, payload)`         |
| Toggle active state | **`PATCH`**      | `/category/categories/{id}/toggle-is-active`        | **`categories.update`** | `toggleIsActive(id)`          |
| Delete category     | `DELETE`         | `/category/categories/{category}`                   | `categories.destroy`    | `destroy(id)`                 |

- **Module route prefix.** Every path carries `category/` before `categories`
  (`admin-api.php:15`, `:21`). The service's `path` is `'category/categories'`, not `'categories'`.
  The *permission keys* and *route names* stay `categories.*` (`config/acl.php:5-30`,
  `admin-api.php:15`) — prefix and key namespace do not match, which is the trap.
- **`toggle-is-active` is `PATCH`, not `PUT`** (`admin-api.php:19`) — same as Brands and Taxes;
  Tenants and Vendors use `PUT` (`frontend-implementation-plan.md:546`).
- **Export is SYNCHRONOUS** — `GET …/export` streams the `.xlsx` directly
  (`CategoryService.php:117-119`). No `202`, no `job_id`, no polling, and **no import**. Pattern
  **B** in plan §6.5 (`frontend-implementation-plan.md:591-594`); use
  `<app-export-button mode="sync">`, not `admins.md`'s `export-job.service.ts`.
- **There is no `categories.toggle` permission key** — `toggle-is-active` is gated by
  `categories.update` (`CategoryController.php:37`), the same situation as `admins.md:38-39`.
- **`list-dropdown` and `tree` both require `categories.show`** (`CategoryController.php:35`).
  Unlike `GET /roles/list-dropdown` (auth-only, `admins.md:194-196`), an operator with
  `categories.create` but not `categories.show` cannot populate the parent picker.
- **`tree` takes `tenant_id` as a snake_case *query* parameter**, not `tenantId`
  (`CategoryController.php:158`) — inconsistent with every list filter on this surface, which is
  camelCase. See Constraint 4.
- `Route::apiResource` registers update as `match(['PUT','PATCH'])`
  (`ResourceRegistrar.php:394-403`). Prefer `PUT`, matching Postman.
- Because the resource name contains a slash, Laravel's `prefixedResource()` splits it: the route
  parameter is **`{category}`**, not `{category/category}` — which is why
  `UpdateCategoryRequest::route('category')` (`UpdateCategoryRequest.php:21`) resolves correctly
  here (contrast the Brand module's broken `route('id')`, see `brands.md` Constraint 12).

## Screens

Sidebar group **Catalog → Categories** (plan §3.4, `frontend-implementation-plan.md:269`); entry
hidden when `categories.show` is not permitted. Routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (`frontend-implementation-plan.md:418`).

| Route                  | Screen      | Route permission     | Other guards          |
| ---------------------- | ----------- | -------------------- | --------------------- |
| `/categories`          | List        | `categories.show`    | —                     |
| `/categories/tree`     | Tree view   | `categories.show`    | —                     |
| `/categories/new`      | Create form | `categories.create`  | `unsavedChangesGuard` |
| `/categories/:id`      | Detail      | `categories.show`    | —                     |
| `/categories/:id/edit` | Edit form   | `categories.update`  | `unsavedChangesGuard` |

The **frontend** route path stays `/categories` (plan §3, "routes live at the root",
`frontend-implementation-plan.md:246-247`); only the **API** path carries the `category/` prefix.
The tree view is an extra screen beyond plan §7's four-route shape
(`frontend-implementation-plan.md:660-667`) because the tree endpoint is tenant-mandatory and
cannot share the list's filter state — see Constraint 4.

## Models

`Category` (one shape for list **and** detail — Constraint 8), `CategoryTreeNode` (`Category` plus a
recursive `children: CategoryTreeNode[]`), `CategoryDropdownOption` (`{ id, name, image_url }`),
`CategoryCreatePayload` / `CategoryUpdatePayload`, `CategoryListQuery`.

There are **no PHP enums in this module**. `is_active` is a plain `0 | 1` tinyint
(`create_categories_table.php:18`, default `1`) surfaced as `Category::IS_INACTIVE = 0` /
`Category::IS_ACTIVE = 1` (`Category.php:33-35`) — render it with `status-chip` bound to a
frontend-declared pair, not through the generated-enum pipeline
(`frontend-implementation-plan.md:553-554`).

`sort_order` is a signed `integer`, DB default `1` (`create_categories_table.php:17`), cast to
`integer` (`Category.php:64-66`), used as the sibling ordering key by `children()`
(`Category.php:101-105`) and by the tree/dropdown queries (`CategoryRepository.php:86`, `:104`).

## Payload and Response Shapes

### Write transport

There are **two** file fields — `image` and `icon` (`CategoryRepository.php:23-29`) — both optional
on create and update. Apply the `admins.md` conditional-transport rule (admins.md:73-83), keyed on
whether **either** file is present:

| Scenario                 | Request                                                  | Body                  | Why                                                                                                                                                    |
| ------------------------ | -------------------------------------------------------- | --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Create, no files         | `POST /category/categories`                              | JSON                  | Default transport                                                                                                                                       |
| Create, with image/icon  | `POST /category/categories`                              | `multipart/form-data` | Only multipart carries files                                                                                                                            |
| Update, no files         | `PUT /category/categories/{id}`                          | JSON                  | The route's declared verb                                                                                                                               |
| Update, with image/icon  | `POST /category/categories/{id}` + `_method=PUT` in the form data | `multipart/form-data` | PHP does not populate `$_FILES` for a `PUT` body, and each upload is gated on `request()->hasFile($inputKey)` (`CustomBaseRepository.php:109-119`) — without the spoof the file is **silently dropped** while everything else saves. Laravel resolves `_method` before routing (`public/index.php:20` → `Request::capture()`) |

Each file is handled independently: uploading a new `image` leaves an existing `icon` untouched,
and vice versa (`CustomBaseRepository.php:109-119` loops the `fileFields()` map).

### Create payload (JSON form)

```jsonc
// POST /category/categories
{
  "en": {
    "name": "Electronics",
    "slug": "electronics",          // REQUIRED — client-supplied, unlike Brands (Constraint 2)
    "meta_title": null,             // optional, ≤ 255
    "meta_description": null,       // optional, TEXT
    "description": null             // optional, TEXT
  },
  "ar": {
    "name": "إلكترونيات",
    "slug": "electronics-ar",
    "meta_title": null, "meta_description": null, "description": null
  },
  "tenant_id": 1,        // REQUIRED on create — admin surface only (plan §5.1)
  "parent_id": null,     // optional; MUST belong to the same tenant_id (Constraint 3)
  "sort_order": 1,       // optional, integer ≥ 1
  "is_active": 1         // REQUIRED, numeric 0|1
  // "image": <File>, "icon": <File>  — optional FormData parts named exactly `image` / `icon`
}
```

### Update payload

```jsonc
// PUT /category/categories/{id}   (or POST + _method=PUT when replacing image/icon)
{
  "en": { "name": "Electronics", "slug": "electronics", "meta_title": null, "meta_description": null, "description": null },
  "ar": { "name": "إلكترونيات", "slug": "electronics-ar", "meta_title": null, "meta_description": null, "description": null },
  "parent_id": 4,        // optional; same tenant, and MUST NOT be this category's own id
  "sort_order": 2,
  "is_active": 0
  // NO tenant_id — not in UpdateCategoryRequest::rules(); immutable (Constraint 5)
}
```

### List query and response

Query: `page`, `per_page` (snake_case, default **10** — `BaseController.php:176`), `sortBy` /
`sort_by`, `sortDirection` / `sort_direction` (Constraint 9), plus exactly the five filter keys the
controller whitelists (`CategoryController.php:57-60`): `search`, `isActive`, `tenantId`,
`parentId`, `dateRange`. All five are implemented in `CategoryFilter` (`CategoryFilter.php:11-54`).

| Filter      | Behaviour                                                                                  | Source                     |
| ----------- | -------------------------------------------------------------------------------------------- | -------------------------- |
| `search`    | `LIKE` across translated `name`, translated `slug`, and the **parent's** translated `name`     | `CategoryFilter.php:11-20` |
| `isActive`  | exact `is_active` match — numeric `1`/`0`, never `true`/`false`                                | `CategoryFilter.php:32-35` |
| `tenantId`  | exact `tenant_id` match — the cross-tenant list filter (plan §5.1)                             | `CategoryFilter.php:22-25` |
| `parentId`  | exact `parent_id` match. **Note:** it uses `where('parent_id', $id)`, so `parentId=null` in a query string arrives as the string `"null"` and matches nothing — there is **no "roots only" filter** | `CategoryFilter.php:27-30` |
| `dateRange` | `whereBetween('created_at', [from, to])` — two-element array only, anything else a silent no-op | `CategoryFilter.php:47-54` |

`CategoryFilter` also defines unwhitelisted `active()` / `status()` aliases
(`CategoryFilter.php:37-45`) — the controller drops them, so sending them does nothing.

List/detail row (`GET /category/categories` → `Paginated<Category>` via `CategoryCollection` —
collection wrapper key is **`data`**, not `items`, `CategoryCollection.php:19-28`; matches plan
§6.1, `frontend-implementation-plan.md:466-472`):

```jsonc
{
  "id": 12,
  "parent_id": null,
  "name": "Electronics",              // current-locale projection
  "slug": "electronics",              // current-locale projection
  "description": null,                // current-locale projection
  "image_url": "https://…s3…?X-Amz-Signature=…",  // temporary signed URL — Constraint 10
  "icon_url": null,                                // same, for the icon
  "sort_order": 1,
  "tenant_id": 1,
  "image": "categories/ab12cd.png",   // raw storage key — do not render directly
  "icon": null,
  "meta_title": null,                 // current-locale projection
  "meta_description": null,           // current-locale projection
  "is_active": 1,
  "updated_at": "2026-08-01T10:00:00+00:00",   // ISO-8601 with offset; null on LIST rows (Constraint 8)
  "created_at": "2026-08-01T10:00:00+00:00",
  "parent": { "id": 4, "name": "Root" },        // present on list AND detail; null for a root category
  "tenant": { "id": 1, "name": "Acme", "code": "ACME" },  // DETAIL ONLY (Constraint 6)
  "translations": {
    "en": { "name": "Electronics", "slug": "electronics", "meta_title": null, "meta_description": null, "description": null },
    "ar": { "name": "إلكترونيات",  "slug": "electronics-ar", "meta_title": null, "meta_description": null, "description": null }
  }
  // "children"   — ABSENT on list and detail; present only on /tree (Constraint 7)
  // "created_by" / "updated_by" — never present on this surface (Constraint 6)
}
```

`translations` comes from `getTranslationsArray()`
(`Translatable.php:264-276`) keyed by locale over `Category::$translatedAttributes` = `name`,
`slug`, `meta_title`, `meta_description`, `description` (`Category.php:41-47`). **Bind the edit form
from `translations`, not from the flat projections.**

### Tree response

`GET /category/categories/tree?tenant_id=1` returns a **flat, unpaginated array** of root
categories, each with a recursive `children` array of the same `CategoryResource` shape
(`CategoryController.php:155-168` → `CategoryResource::collection($tree)`;
`CategoryRepository.php:95-106`). The admin surface passes `activeOnly: false`
(`CategoryController.php:161`), so **inactive categories are included at every level**.

```jsonc
// data is a plain array — NO pagination wrapper
[
  { "id": 4, "parent_id": null, "name": "Root", …,
    "children": [
      { "id": 12, "parent_id": 4, "name": "Electronics", …, "children": [] }
    ] }
]
```

Root ordering and sibling ordering are both `sort_order asc` (`CategoryRepository.php:104`,
`Category.php:101-105`). `parent` and `tenant` are **absent** in tree nodes — `getTree()`
eager-loads only `translations` + the recursive children relation, so those `whenLoaded` keys are
stripped.

### Dropdown response

```jsonc
// GET /category/categories/list-dropdown  →  paginated, same envelope as the list
{ "id": 12, "name": "Electronics", "image_url": "https://…s3…" }
```

Shape from `CategoryDropdownResource.php:14-17` + `AdminDropdownResourceTrait.php:12-24`, wrapped by
`CategoryDropdownCollection.php:9-22` (`data` + `pagination`). Default `per_page` is **10**
(`CategoryController.php:108`). Accepted filters: `search`, `isActive`, `tenantId`, `parentId`
(`CategoryController.php:105`). **Unlike the Brand dropdown, this one is hard-filtered to active
rows** — `listForDropdown()` chains `->active()` (`CategoryRepository.php:84`), so an inactive
category can never be selected as a parent from the picker even though the API would accept it.

### Export response

`GET …/export` returns a binary `.xlsx` named `categories_export_YYYY_MM_DD_HH_ii_ss.xlsx`
(`CategoryService.php:115`) **or** a JSON `400` when zero rows match (Constraint 12). Columns: ID,
Tenant ID, Parent ID, English Name, Arabic Name, English Slug, Arabic Slug, Sort Order, Status,
Created At, Updated At (`CategoriesExport.php:19-34`).

## Validation Rules

Mirrors `StoreCategoryRequest.php:16-39` / `UpdateCategoryRequest.php:16-46`. Both extend
`BaseFormRequest`, whose `failedValidation()` override returns
`{ errors, message, statusCode: 422 }` — **no `success` key on a 422 body**
(`BaseFormRequest.php:18-25`).

| Field                       | Create                                                        | Update                                                                | Notes |
| --------------------------- | --------------------------------------------------------------- | ---------------------------------------------------------------------- | ----- |
| `{locale}.name`             | **required**, string, `max:255` — for **every** locale (`en`, `ar`) | same                                                                   | both locales mandatory |
| `{locale}.slug`             | **required**, string, `max:255`                                  | **required**                                                            | client-supplied (Constraint 2); no format rule — any string ≤ 255 passes, including spaces and Arabic script |
| `{locale}.meta_title`       | nullable, string, `max:255`                                      | same                                                                    | SEO |
| `{locale}.meta_description` | nullable, string                                                 | same                                                                    | `TEXT` column |
| `{locale}.description`      | nullable, string                                                 | same                                                                    | `TEXT` column |
| `tenant_id`                 | **required**, integer, `exists:tenants,id`                       | **absent from the rule set** (Constraint 5)                             | picker from `GET /tenants/list-dropdown`, which is **auth-only** (`Modules/Tenant/routes/admin-api.php:12`; not in any `permission:` `only()` list, `TenantController.php:48-53`) |
| `parent_id`                 | nullable, integer, `Rule::exists('categories','id')->where('tenant_id', $tenantId)` | nullable, integer, same **plus `->whereNot('id', $categoryId)`** (self-parent guard) | Constraint 3 |
| `image`                     | nullable, `image`                                                | same                                                                    | **`image` in Laravel 12 = `jpg,jpeg,png,gif,bmp,webp` — SVG NOT allowed** without `allow_svg` (`ValidatesAttributes.php:1490-1499`). **No `max:` size rule** — Constraint 11 |
| `icon`                      | nullable, `image`                                                | same                                                                    | same rule as `image`; ironically SVG — the natural icon format — is rejected |
| `sort_order`                | nullable, integer, `min:1`                                       | same                                                                    | omit → DB default `1`; `0`/negatives are 422 |
| `is_active`                 | **required**, `in:0,1`                                           | **required**                                                            | numeric `0`/`1`; multipart stringifies to `"1"`, still accepted |

**Cross-field rule (both create and update):** `withValidator()` rejects a `(tenant, locale, slug)`
collision with a 422 on `{locale}.slug` carrying `category::app.categories.slug-already-taken`
(`StoreCategoryRequest.php:44-68`, `UpdateCategoryRequest.php:64-90`; update excludes the current
id). Cross-tenant slug reuse is allowed. **Unlike Brands, this check works on update too** — the
request reads the correct route parameter (`UpdateCategoryRequest.php:21`).

**Not a validation rule:** the 5-level nesting cap is enforced in the *service*, not the request,
and it does **not** produce a 422 — see Constraint 1.

## Verified Contract Constraints

1. **The nesting-depth violation returns `500`, not `422`.** This is the single most surprising
   part of this contract. `CategoryService` throws
   `ValidationException::withMessages(['parent_id' => …max-nesting-depth-exceeded])`
   (`CategoryService.php:258-263`) from `enforceDepthOnCreate`/`enforceDepthOnUpdate`
   (`:146-181`), but `BaseController::handleStore()` wraps the service call in
   `catch (Exception $e) { return $this->internalServerErrorResponse($e); }`
   (`BaseController.php:211-220`) — and `ValidationException` **is** an `Exception`, so it is
   swallowed. The client receives:

   ```jsonc
   { "message": "…something went wrong", "success": false, "statusCode": 500,
     "errors": ["Maximum nesting depth of 5 levels exceeded."] }
   ```

   `errors` is a **flat string array**, not the field-keyed `{ parent_id: [...] }` map a 422 would
   carry, so the standard 422→`setErrors` path (plan §4.5, `frontend-implementation-plan.md:420`)
   cannot map it. On update the path is `handleUpdate` → `handleNotFoundException`
   (`BaseController.php:225-234`, `:321-336`); the message does not contain "not found", so it
   also lands on 500. **Mitigation:** enforce the depth client-side before submit, using the
   `/tree` response to compute the target parent's depth, and additionally surface any `500` whose
   `errors[0]` is non-empty as an inline form-level message rather than a generic crash toast.
   Escalated below.
2. **`slug` is client-supplied and required per locale** — the opposite of Brands
   (`brands.md` Constraint 3), where `eloquent-sluggable` generates it and the client must never
   send it. `CategoryTranslation` has no `Sluggable` trait; `StoreCategoryRequest.php:25` and
   `UpdateCategoryRequest.php:26` both require `{locale}.slug`. There is **no format validation** —
   the backend accepts `"My Category!"` verbatim. The frontend should auto-derive a slug from the
   name as a convenience, keep it editable, and apply its own kebab-case/charset normalisation
   before submit, because nothing server-side will.
3. **`parent_id` is validated against the same tenant, and (on update) against self.** Create:
   `Rule::exists('categories','id')->where('tenant_id', $tenantId)` where `$tenantId` is read from
   the **request body** (`StoreCategoryRequest.php:21`, `:32`) — a cross-tenant parent is a 422 on
   `parent_id`. Update: the tenant is resolved from the **existing record**, not the body
   (`UpdateCategoryRequest.php:54-59`), and `->whereNot('id', $categoryId)` blocks self-parenting
   (`:36-39`). **Deeper cycles are NOT blocked** — making a category a child of its own descendant
   passes validation; only `computeAncestorDepth()`'s visited-set cycle guard
   (`CategoryService.php:194-199`) stops the server from hanging. See Known Limitations.
   Practical rule: the parent picker must be filtered to the selected tenant **and** must exclude
   the category itself and its whole descendant subtree, using `/tree`.
4. **`/tree` takes `tenant_id` (snake_case) as a mandatory query parameter, and a missing or bad
   value returns `500`.** `CategoryController::tree()` calls
   `$request->validate(['tenant_id' => 'required|integer|exists:tenants,id'])`
   (`CategoryController.php:158`) — a bare `$request->validate()`, **not** a `BaseFormRequest`, so
   the project's `failedValidation()` 422 override never runs; and the surrounding
   `catch (\Exception $e)` (`:165-167`) converts the thrown `ValidationException` into
   `internalServerErrorResponse()` → **500**. Never call `/tree` without a tenant. The tree screen
   must therefore require a tenant selection *before* its first request, rather than loading
   "all tenants" and filtering. Note the parameter casing: **`tenant_id`**, while every list filter
   on this surface is camelCase `tenantId` (`CategoryController.php:57-60`). Do not "tidy" this.
5. **`tenant_id` is create-only and immutable.** `StoreCategoryRequest.php:31` requires it;
   `UpdateCategoryRequest` has no `tenant_id` rule (`:16-46`), so `$request->validated()` never
   carries it into `updateOne()` — a client-supplied `tenant_id` on update is silently dropped,
   not rejected. (`CategoryService::updateOne()` only strips it for *non*-admin guards,
   `CategoryService.php:63-68`; on the admin surface the request layer has already removed it.)
   The edit form must render the owning tenant read-only.
6. **`tenant` is detail-only; `created_by`/`updated_by` never appear.** `CategoryResource` declares
   all four via `whenLoaded` (`CategoryResource.php:28-42`), but the controller eager-loads
   `['translations','parent']` on index and `['translations','parent','tenant']` on show
   (`CategoryController.php:62-65`, `:72-75`). Unloaded `whenLoaded` values are `MissingValue`,
   which Laravel **strips from the payload** (`ConditionallyLoadsAttributes.php:73-93`) — so
   `tenant` is **absent** (not `null`) on list rows and `created_by`/`updated_by` are absent
   everywhere. Plan §5.2's owning-tenant column
   (`frontend-implementation-plan.md:454`) must therefore be resolved client-side on the **list**
   from the cached `/tenants/list-dropdown` feed (plan §6.7,
   `frontend-implementation-plan.md:625-626`), even though the detail screen gets a real
   `{ id, name, code }`. Note this is *better* than Brands, where `tenant` is absent on both.
7. **`children` is absent on list and detail; it exists only on `/tree`.** The key is emitted from
   `childrenRecursive` / `activeChildrenRecursive` (`CategoryResource.php:43-47`), and neither is
   eager-loaded by `indexWith()`/`showWith()`. The resulting `AnonymousResourceCollection` wraps a
   `MissingValue` and is stripped by the same mechanism as Constraint 6
   (`ConditionallyLoadsAttributes.php:73-93`). **Do not type `children` as required** on the list
   model; model it as optional and treat the tree as a separate query.
8. **List and detail share one Resource shape** — `resourceClass()`/`collectionClass()` both
   resolve to `CategoryResource` (`CategoryController.php:47-55`, `CategoryCollection.php:20`).
   `BaseCategoryResource` is a *cross-surface* base (Admin/Tenant/Vendor/User),
   **not** a list-vs-detail split (`BaseCategoryResource.php:7-15`) — do not model a
   `CategoryListItem` `Pick<>` the way `admins.md:59-67` does. The only difference is a SQL-level
   `select()` narrowing on index (`CategoryController.php:67-70`: `id, tenant_id, parent_id, image,
   icon, sort_order, is_active, created_at`) — **`updated_at` is not selected**, so it serialises
   as `null` in list rows while being real on show. `meta_title` / `meta_description` /
   `description` still arrive on list rows because they come from the eager-loaded translations,
   not the narrowed parent select.
9. **Server-side sorting EXISTS**, unlike `admins.md`'s OPEN-1 (admins.md:290-291).
   `BaseController` reads `sortBy`/`sort_by` and `sortDirection`/`sort_direction`
   (`BaseController.php:86-111`); `CategoryController` does not override
   `indexSortableColumns()`, so the allowlist is the default **`id`, `created_at`, `updated_at`**
   only (`BaseController.php:77-80`). `sort_order` and `name` are **not** sortable and degrade to
   `created_at` **silently, with no 422**. Direction defaults to `desc`; a stable `id` tiebreaker is
   appended (`CustomBaseRepository.php:253-260`). Make only those three columns sortable.
10. **`image_url` and `icon_url` are temporary signed S3 URLs.** Both accessors call `getFileUrl()`
    (`Category.php:81-89`) → `Storage::disk('s3')->temporaryUrl()` with the trait default
    `expirationDays = 6` (`UploadFileTrait.php:49-65`). Do not cache or persist beyond the current
    screen session; re-fetch to refresh. Failure resolves to `null` rather than throwing
    (`UploadFileTrait.php:60-64`) — render a placeholder, not an error. The sibling `image`/`icon`
    fields are raw storage keys and must never be rendered as URLs.
11. **Neither file field has a server-side size limit.** `['nullable','image']`
    (`StoreCategoryRequest.php:33-34`) declares **no `max:`** — the only ceiling is PHP's
    `upload_max_filesize`/`post_max_size`, which surfaces as a `413` or a truncated request rather
    than a mappable 422. This is **not** the presigned-upload flow: uploads go through
    `CustomBaseRepository` → `uploadFile()` → `Storage::disk('s3')->put()`
    (`CustomBaseRepository.php:74-96`, `:104-130`; `UploadFileTrait.php:15-22`), never
    `resolveUploadedOrPresignedFile()`, so plan §6.6's 5 MB / 10-minute / 10-file limits
    (`frontend-implementation-plan.md:618-621`) **do not apply**. Use the shared image-upload
    component in **direct multipart mode** for both fields, and enforce the 6-mime whitelist plus a
    chosen size cap client-side.
12. **An export matching zero rows is an HTTP `400` JSON body, not an empty file.**
    `CategoryService::export()` short-circuits with `success: false` +
    `category::app.export.no_categories_found` (`CategoryService.php:104-112`), which
    `handleImportResult()` turns into a `400` error envelope (`BaseController.php:292-300`). Because
    the request is issued with `responseType: 'blob'`, the client must sniff the response
    `Content-Type` and parse a JSON error out of the blob before saving it. Same class of failure as
    `admins.md:178`, but on the *download* call rather than a dispatch call.
13. **Writes are message-only.** `store`/`update`/`destroy` delegate to
    `handleStore`/`handleUpdate`/`handleDestroy` (`CategoryController.php:117-135`), which return
    `messageResponse()` with **no `data`** (`BaseController.php:211-248`); create is `201`, update
    and delete `200`. `toggle-is-active` likewise (`CategoryController.php:137-150`). Treat
    `undefined` as success; never read a returned id or the resulting `is_active`. Same convention
    as `admins.md:191-193`.
14. **`toggle-is-active` is `PATCH` and NOT idempotent.** `CategoryRepository::toggleIsActive()`
    writes `['is_active' => ! $category->is_active]` (`CategoryRepository.php:62-69`) — a
    double-submit flips it back. Wire it to a labelled switch, disabled while in flight, refetching
    on success; never to a "Deactivate" button (the BUG-002 hazard, `admins.md:40-42`).
    The admin path passes `$tenantId = null` (`CategoryController.php:140` →
    `CategoryService.php:76-79`), so the lookup is unscoped `findOrFail` — cross-tenant toggling is
    intentional on this surface. Toggling a **parent inactive does not cascade to children**;
    nothing in the service or repository touches descendants.
15. **No `X-Tenant-ID` header, ever** (`frontend-implementation-plan.md:411`, `:442`). Admin reads
    are deliberately cross-tenant: `CustomBaseRepository::applyTenantPredicate()` detects the
    `admin-api` guard and runs the query `withoutTenancy()` **and**
    `withoutGlobalScope(ActiveScope::class)` (`CustomBaseRepository.php:293-315`), so the admin list
    legitimately contains inactive categories from every tenant. `ActiveScope` also returns early
    for the admin guard (`app/Scopes/ActiveScope.php:38-46`).
16. **Gating is UX only.** Every control sits behind `*appHasPermission` with generated keys
    (`categories.show|create|update|destroy|export` — `Modules/Category/config/acl.php:5-30`); the
    server re-checks via per-action `permission:` middleware (`CategoryController.php:34-39`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation; `(tenant, locale, slug)` collision; cross-tenant or self `parent_id` | Field-level mapping. **Translatable error keys are dotted paths** — `en.name`, `ar.slug`, `en.meta_title` — so `setErrors` must target the nested form group, not a flat control. Non-translatable keys (`tenant_id`, `parent_id`, `image`, `icon`, `sort_order`, `is_active`) map normally. Body is `{ errors, message, statusCode }` with **no `success` key** (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id on show/update/delete/toggle | `handleNotFoundException()` maps `ModelNotFoundException` or a "not found" message to `404` carrying `category::app.categories.not-found` (`BaseController.php:321-336`, `CategoryController.php:92-95`). Not-found state or toast — never a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission denied at route middleware | Toast + redirect to `/forbidden`; never ends the session |
| `400`  | export with zero matching rows (`no_categories_found`) | Info toast, no download. Constraint 12 |
| **`500`** | **max-nesting-depth exceeded on create/update (Constraint 1)**; **missing/invalid `tenant_id` on `/tree` (Constraint 4)**; any repository failure | `{ message, success: false, statusCode: 500, errors: ["<message>"] }` (`BaseController.php:312-319`, `ApiResponseTrait.php:37-47`). `errors` is a **flat string array**, never a field map. Render `errors[0]` as an inline form-level message when present, falling back to a generic retry state — do **not** treat every 500 here as an unrecoverable crash |

Never happens here: an async export job id, a returned entity after any write (Constraint 13), an
`X-Tenant-ID`-related refusal, a 403 or 404 ending the session, a `422` for exceeding the nesting
depth (it is a 500 — Constraint 1), or a `children` array on a list/detail row (Constraint 7).

## Screen States

| Screen         | States |
| -------------- | ------ |
| Category list  | loading · error + retry · ready: table (image/icon thumbs with placeholder fallback, name, slug, parent name from the embedded `parent` object, tenant name resolved client-side (Constraint 6), `sort_order`, active chip, `created_at`, actions) · sortable on `id`/`created_at`/`updated_at` only (Constraint 9) · filter bar: `search`, `tenantId` (`<app-tenant-select>`), `parentId`, `isActive`, `dateRange` · filtered-empty vs plain empty · out-of-range page recovery · toolbar: sync export + create + "Tree view" link, each gated |
| Category tree  | **tenant-required gate first** — no request until a tenant is chosen (Constraint 4) · loading · error + retry · ready: expandable nodes ordered by `sort_order`, inactive nodes visibly dimmed (the admin tree includes them, `CategoryController.php:161`) · empty (tenant has no roots) · doubles as the source of truth for the parent picker's descendant exclusion (Constraint 3) |
| Category form  | loading (edit) · error + retry · not-found (bad id) · ready: per-locale tabs (`en` + `ar`) each with name / slug / meta title / meta description / description, name→slug auto-derivation that stays editable (Constraint 2), tenant picker (create only; read-only on edit — Constraint 5), parent picker filtered to the selected tenant and excluding self + descendants, `sort_order`, active toggle, **two** independent file pickers (`image`, `icon`) with mime/size preflight (Constraint 11), client-side depth pre-check before submit (Constraint 1) · unsaved-changes confirm (dirty form **or** a chosen file) |
| Category detail | loading · error + retry · not-found · ready: image + icon, per-locale name/slug/meta/description from `translations`, parent link, tenant `{ id, name, code }` (detail only), sort order, active chip, timestamps. **No audit-actor section** — `created_by`/`updated_by` never arrive (Constraint 6), same as `admins.md:225`. **No children list** — link to the tree view instead (Constraint 7) |
| Active toggle  | idle → submitting (switch disabled) → success (refetch + toast from `is-active-updated-successfully`) → failure (revert, toast). Never optimistic (Constraint 13). Copy must not imply children are affected (Constraint 14) |
| Export button  | `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file (Constraint 12) · failure → toast. No polling, no job phases |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists and should be reused:
  `Modules/Category/lang/en/app.php` and `Modules/Category/lang/ar/app.php` under `categories.*`
  (`categories`, `show`, `create`, `update`, `destroy`, `export`, `created-successfully`,
  `updated-successfully`, `deleted-successfully`, `is-active-updated-successfully`, `not-found`,
  `slug-already-taken`, `created-failed`, `updated-failed`, `deleted-failed`,
  `max-nesting-depth-exceeded`) and `export.*` (`no_categories_found`, `failed_to_start`). Both
  files are fully translated — no gaps.
- `max-nesting-depth-exceeded` arrives inside a **500** `errors[0]` (Constraint 1) already localised
  by the server per `Accept-Language`; render it verbatim rather than matching on its English text.
- There are **no backend enums** in this module, so `vendor-documents.md`'s "English-only `label()`"
  caveat does not apply. Active/inactive chip labels are frontend copy.
- The per-locale form is the RTL-critical surface: the `ar` tab must be `dir="rtl"` and the `en` tab
  `dir="ltr"` regardless of the active UI locale.
- `slug` is an LTR-ish token but may legitimately contain Arabic (nothing validates its charset —
  Constraint 2); wrap it in `<bdi>` rather than forcing `dir="ltr"`, unlike `admins.md:233-234`'s
  phone treatment.
- The tree view's indentation must mirror in RTL: use logical CSS (`padding-inline-start`), and
  expand/collapse chevrons must flip direction.
- Timestamps are ISO-8601 with offset (`toISO8601String()`, `CategoryResource.php:21-22`) — a
  different format from the `…000000Z` microsecond form seen elsewhere; parse tolerantly.
- Verify light/dark, LTR/RTL, and narrow-width stacked-card table per plan §15
  (`frontend-implementation-plan.md:1243`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select`, `not-found-state` (from
`roles.md`/`admins.md`), `status-chip`, `<app-tenant-select>` fed by `/tenants/list-dropdown`
(plan §5.2, `frontend-implementation-plan.md:447-448`), `<app-translatable-input>` (introduced in
`brands.md`), the shared image-upload component in **direct multipart** mode — instantiated
**twice**, for `image` and `icon` (Constraint 11) — and `<app-export-button mode="sync">`
(`frontend-implementation-plan.md:598-599`). It does **not** consume
`core/api/export-job.service.ts` or `shared/components/import-dialog`.

Introduces a **tree-view** concern not exercised by any earlier feature: an expandable hierarchy
component fed by the flat-array `/tree` response, reused by the parent picker to compute the
descendant set that must be excluded from selection (Constraint 3) and the depth used for the
client-side nesting pre-check (Constraint 1).

## Verification

- `categories-api.service.spec.ts` should assert: every path carries the **`category/`** module
  prefix; `toggle-is-active` is `PATCH`, not `PUT`; create/update send JSON with no files and
  `FormData` with either file; update-with-files posts to `/category/categories/{id}` with
  `_method=PUT`; `tenant_id` present on create and **absent** on update; `/tree` sends
  **`tenant_id`** (snake_case) and is never called without one; `isActive` serialises as numeric
  `1`/`0` with a `0` filter surviving; `dateRange` serialises as a two-element array; only
  `id`/`created_at`/`updated_at` are ever sent as `sortBy`; export is a single `GET` with
  `responseType: 'blob'` and no polling; a `400` JSON body inside an export blob is detected and
  surfaced rather than saved; a `500` whose `errors[0]` is present is mapped to a form-level
  message (Constraint 1); message-only `undefined` responses count as success for all five mutating
  calls.
- `category-list.component.spec.ts` — all list states; the five filters URL-derived with page reset;
  every mutating control gated by its own generated key; the toggle switch never wired to a
  destructive label and disabled while in flight; the tenant column populated from the cached
  dropdown rather than a missing `tenant` object (Constraint 6); `updated_at` blank in list rows
  (Constraint 8).
- `category-form.component.spec.ts` — both locales required for `name` **and** `slug`; a 422 on
  `ar.slug` selects and marks the Arabic tab; slug auto-derivation from name that stops overriding
  once the operator edits it; `tenant_id` present on create and absent on edit; the parent picker
  excluding self and descendants and filtered to the selected tenant; a depth-6 parent rejected
  client-side **before** any request, with the server's 500 handled as a fallback (Constraint 1);
  an SVG rejected client-side for both `image` and `icon` (Constraint 11); unsaved-changes
  reporting.
- `category-tree.component.spec.ts` — no request fires before a tenant is selected (Constraint 4);
  inactive nodes rendered dimmed rather than hidden; children ordered by `sort_order`; RTL
  indentation and chevron direction.
- `category-detail.component.spec.ts` — view-only actors get no mutating controls; a `null`
  `image_url`/`icon_url` renders the placeholder, not an error (Constraint 10); no `children` key
  is assumed (Constraint 7); 404 renders not-found without ending the session.

## Known Limitations and Open Questions

- **Depth violations are `500`s, not `422`s (Constraint 1).** The service throws a
  `ValidationException` that `BaseController`'s blanket `catch (Exception)` converts to a 500. This
  is the highest-value backend fix in this feature: `handleStore`/`handleUpdate` should let
  `ValidationException` propagate (or catch it explicitly and re-emit a 422 with the field map).
  Until then the frontend must pre-check depth from `/tree` and treat a `500` carrying `errors[0]`
  as a soft, inline error.
- **`/tree` returns `500` for a missing or invalid `tenant_id` (Constraint 4)** for the same reason,
  compounded by the endpoint using a bare `$request->validate()` instead of a `BaseFormRequest`.
  Recommend converting it to a FormRequest so the project's `failedValidation()` 422 convention
  applies, and aligning the parameter to camelCase `tenantId` to match every other filter on this
  surface.
- **Cycle creation is only partially blocked (Constraint 3).** `whereNot('id', $categoryId)`
  prevents self-parenting, but nothing prevents attaching a category beneath one of its own
  descendants. `computeAncestorDepth()`'s visited-set guard (`CategoryService.php:194-199`) stops
  an infinite loop but does not reject the move, so an orphaned cycle can be persisted. The client
  must exclude the descendant subtree from the parent picker; a server-side ancestry check is
  recommended.
- **Slugs have no format validation (Constraint 2).** Any string ≤ 255 is accepted, including
  spaces and punctuation, which will produce broken storefront URLs. Recommend a backend
  `regex`/`alpha_dash` rule; enforce normalisation client-side in the meantime.
- **The owning tenant is not on list rows (Constraint 6).** `indexWith()` loads
  `['translations','parent']` but not `'tenant'`, so plan §5.2's mandatory owning-tenant column
  (`frontend-implementation-plan.md:454`) needs a client-side join. A one-line backend change
  (`CategoryController.php:62-65`) would fix it and match `showWith()`.
- **`updated_at` is absent from the index `select()` (Constraint 8)** and serialises as `null` in
  list rows even though the column is populated.
- **No sort on `name` or `sort_order` (Constraint 9),** even though the repository can sort
  translated attributes via a correlated subquery (`CustomBaseRepository.php:266-284`) and
  `sort_order` is a plain column. An unsupported `sortBy` degrades silently with no error. A
  `indexSortableColumns()` override would fix it. **There is also no reorder/drag endpoint** — the
  only way to change ordering is editing `sort_order` per category, one `PUT` at a time. (Contrast
  FAQs, which do have `/reorder`, `frontend-implementation-plan.md:970`.)
- **No `max:` on either upload (Constraint 11)**, and the `image` rule **rejects SVG** — an odd
  constraint for the `icon` field specifically. Recommend `image:allow_svg` plus an explicit `max:`
  for `icon`.
- **Delete cascade behaviour toward children and products is unverified.** The FK on
  `category_translations` cascades (`create_category_translations_table.php:24`), but `parent_id`
  has **no FK constraint at all** (`create_categories_table.php:14` declares a bare
  `unsignedBigInteger`, and no `foreign()` is added for it) — so deleting a parent leaves its
  children pointing at a non-existent `parent_id` rather than being cascaded or blocked. What this
  does to products referencing the category is **not** established in this module and must be
  confirmed against `Modules/Product` before the delete control ships. Guard delete behind
  `ConfirmDialog` (plan §15, `frontend-implementation-plan.md:1239`) and warn explicitly about
  orphaned children.
- **No import and no bulk operations** for this resource, unlike `admins.md`.

## Implementation record (2026-08-31)

Implemented per this contract, in Angular 22 standalone + zoneless + signals style. UI composed
from the app's Tagus-derived primitives (`entity-card`, `filter-bar`, `data-table`, dot-menu,
`status-chip`, `translatable-input`, `entity-select`, `avatar-field` in direct-multipart mode,
`detail-page`/`detail-header`/`info-card`, Tagus accordion tokens for the tree rows). No new
visual design introduced.

### Files

- `src/app/domain/models/category.model.ts` — read/write models, tree node, dropdown option.
- `src/app/features/categories/categories.permissions.ts` — generated-key constants.
- `src/app/features/categories/models/category-filters.model.ts` — filter spec + sortable allowlist.
- `src/app/features/categories/models/category-image.validator.ts` — 6-mime whitelist (SVG
  rejected), 5 MB client cap (backend declares no `max:`).
- `src/app/features/categories/services/categories-api.service.ts` + `category-query.util.ts` —
  the eight operations with the module-prefixed path, PATCH toggle, snake_case `tenant_id` tree
  param, sync export, JSON/multipart conditional transport.
- `src/app/features/categories/category-actions.ts` — shared confirm/toggle factory + tree depth
  and subtree math (`CATEGORY_MAX_DEPTH`, `categoryDepthUnderParent`, `categorySubtreeIds`).
- `src/app/features/categories/components/category-tree-node/` — recursive tree row (Tagus
  accordion tokens, `padding-inline-start` RTL-mirrored depth, inactive dimming).
- `pages/category-list`, `pages/category-form` (+ `category-form-payload.ts`),
  `pages/category-detail`, `pages/category-tree` — the five screens.
- `src/app/features/categories/categories.routes.ts` — `tree` route declared **before** the CRUD
  routes so `:id` cannot capture the literal segment; wired in `app.routes.ts` under `/categories`.
- `layout/navigation/nav.config.ts` — new `nav.catalog` group → Categories (`categories.show`).
- `public/i18n/{en,ar}.json` — full `categories.*` tree + `nav.catalog`/`nav.categories`
  (2398/2398 leaf parity).

### Tests

- `services/categories-api.service.spec.ts` — module prefix on every path; PATCH toggle; JSON vs
  FormData create; POST + `_method=PUT` update-with-file; `tenant_id` create-only;
  snake_case tree param; sortable allowlist; blob export; dropdown feed.
- `categories.routes.spec.ts` — route order, guards, unsaved-changes protection.
- `pages/category-list/category-list.component.spec.ts` — columns incl. client-side tenant
  resolution, the three filters, URL round-trip with page reset, five list states, toggle/delete,
  create navigation carrying the tenant filter.
- `pages/category-form/category-form.component.spec.ts` — payload mappers (tenant create-only,
  trimming/null-collapse, file carriage), `deriveSlug`, tenant prefill, translation-based patch,
  404 not-found, per-locale required name+slug, slug auto-derive stop-on-edit, depth-6
  client-side rejection before any request, SVG rejection both fields, 422 `ar.slug` mapping.

### Deviations from the contract doc above

1. **`dateRange` list filter not exposed.** The endpoint accepts it, but the shared
   URL-query list pipeline (`FilterSpec`) carries scalar filters and no shared Tagus date-pair
   control exists yet; taxes made the same call. Revisit when a shared date-range control lands.
2. **Parent picker exclusion is client-side.** The picker fetches the dropdown scoped by
   `tenantId` and additionally filters out the edited category's subtree (from `/tree`) locally —
   the dropdown endpoint has no exclusion parameter.
3. **Tree expansion state** lives in the root screen (`Set<number>` of open ids) rather than per
   node; each row reports toggles upward.

TypeScript gates: `tsc -p tsconfig.app.json --noEmit` and `tsc -p tsconfig.spec.json --noEmit`
both pass clean. `ng test` not run (per instruction).
