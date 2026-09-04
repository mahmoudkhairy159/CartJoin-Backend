# Products — Catalog

## Scope

Platform-admin **cross-tenant catalog moderation**. Every product row in the platform belongs to
exactly one tenant (and optionally one vendor); this surface is the only one that reads and writes
across all of them. Five endpoints, no publish action, no export, no import, no dropdown, no
variant/image/attribute management — those live on the tenant and vendor surfaces only
(`Modules/Product/routes/tenant-api.php`, `Modules/Product/App/Http/Controllers/Tenant/`).

The route file is prefixed **`product/products`**, not `products` — one of the two module-prefixed
resources the plan calls out (`frontend-implementation-plan.md:544-547`,
`frontend-implementation-plan.md:917`). Permission keys are three-segment
(`catalog.products.show`), which is one of the verified "never parse a permission key" exceptions
(`frontend-implementation-plan.md:367-371`).

Users: platform operators holding `catalog.products.*`. Nav group **Catalog**
(`frontend-implementation-plan.md:268`), built in Phase 7 (`frontend-implementation-plan.md:1055`).

Because this is a cross-tenant list, §5.2 applies in full: a `?tenantId=` filter, an owning-tenant
column on every row, and the "All tenants" header badge
(`frontend-implementation-plan.md:447-454`, `frontend-implementation-plan.md:1238`).
**`X-Tenant-ID` is never sent** (`frontend-implementation-plan.md:442`), but `tenant_id` **is** a
required create-body field here — the sanctioned admin carve-out
(`frontend-implementation-plan.md:434-438`; `StoreProductRequest.php:16-18`, `:29`).

Source: `Modules/Product/routes/admin-api.php`,
`Modules/Product/App/Http/Controllers/Admin/ProductController.php`,
`Modules/Product/App/Http/Requests/Admin/Product/{Store,Update}ProductRequest.php`,
`Modules/Product/App/resources/Admin/Product/{ProductResource,ProductCollection}.php`,
`Modules/Product/App/Services/ProductService.php`,
`Modules/Product/App/Repositories/ProductRepository.php`,
`Modules/Product/App/Models/Product.php`,
`Modules/Product/App/Enums/{ProductStatus,ProductType,WeightUnit}.php`,
`Modules/Product/App/Filters/ProductFilter.php`,
`Modules/Product/App/Observers/ProductObserver.php`, `Modules/Product/config/acl.php`,
`Modules/Product/Database/migrations/2026_06_20_050300_create_products_table.php`,
`Modules/Product/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`,
`Modules/BaseModule/App/Services/BaseService.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.
Cross-checked against the `Products (cross-tenant moderation)` Postman folder in
`documentation/postman/Admin APIs.postman_collection.json` and `documentation/modules/product.md:101-111`
(the prose and the code agree on the admin surface).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Product/routes/admin-api.php:15-22` · Middleware: `ProductController.php:27-31`

| Operation      | Method   | Path                       | Permission middleware      | Frontend method       |
| -------------- | -------- | -------------------------- | -------------------------- | --------------------- |
| List products  | `GET`    | `/product/products`        | `catalog.products.show`    | `list(query)`         |
| Show product   | `GET`    | `/product/products/{id}`   | `catalog.products.show`    | `show(id)`            |
| Create product | `POST`   | `/product/products`        | `catalog.products.create`  | `create(payload)`     |
| Update product | `PUT`    | `/product/products/{id}`   | `catalog.products.update`  | `update(id, payload)` |
| Delete product | `DELETE` | `/product/products/{id}`   | `catalog.products.destroy` | `destroy(id)`         |

- **The path segment is `product/products`.** `Route::apiResource('product/products', …)`
  (`admin-api.php:15`). A service whose `path` is `'products'` 404s on every call. The route
  *names* are `admin-api.products.*` (`:16-21`) — do not derive the URL from the route name.
- **Update is `PUT`-only.** `apiResource(...)->only([...'update'...])` registers `PUT`/`PATCH` on
  `/{id}` but the collection declares no `POST` + `_method=PUT` spoof route the way `admins` does
  (`admins.md:26`). See Constraint 3 for the consequence when an `image` file is involved.
- **There is no `/publish`, `/unpublish`, `/submit-for-review`, `/export`, `/import`,
  `/list-dropdown`, `/{id}/variants` or `/{id}/images` on this guard.** `ProductService` implements
  `publish()`, `unpublish()`, `submitForReview()`, `export()` and `import()`
  (`ProductService.php:98-189`) and `config/acl.php` registers `catalog.products.publish`,
  `catalog.products.export`, `catalog.products.import` and `catalog.attributes.manage`
  (`Modules/Product/config/acl.php:13-16`) — **but no admin route reaches any of them**
  (`admin-api.php` declares five actions and nothing else). Those four permission keys are
  currently unreachable from this app; see Known Limitations.
- Postman's folder contains exactly these five requests — no extras.

## Screens

Sidebar group **Catalog → Products**; group/entry hidden when `catalog.products.show` is not
permitted. Routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the session
(`frontend-implementation-plan.md:669-674`, same convention as `admins.md`/`vendor-documents.md`).

| Route                 | Screen      | Route permission           | Other guards          |
| --------------------- | ----------- | -------------------------- | --------------------- |
| `/products`           | List        | `catalog.products.show`    | —                     |
| `/products/new`       | Create form | `catalog.products.create`  | `unsavedChangesGuard` |
| `/products/:id`       | Detail      | `catalog.products.show`    | —                     |
| `/products/:id/edit`  | Edit form   | `catalog.products.update`  | `unsavedChangesGuard` |

The Angular route path stays `/products` (readable) while the API path stays `/product/products`;
the plan's "route paths match the backend resource segment" guidance
(`frontend-implementation-plan.md:234-235`) is deliberately relaxed here for the module prefix,
exactly as the plan itself models Categories/Geo (`frontend-implementation-plan.md:544-547`).

The list header carries the **"All tenants"** badge whenever no `tenantId` filter is set
(`frontend-implementation-plan.md:449-450`).

## Models

`Product` (list and detail share one Resource — Constraint 6), `ProductCreatePayload` /
`ProductUpdatePayload` (writes), `ProductListQuery` (filters).

Generated enums (`frontend-implementation-plan.md:846-849`), all **int-backed** (C3):

- `ProductStatus` — `1 DRAFT`, `2 ACTIVE`, `3 INACTIVE`, `4 ARCHIVED`, `5 UNDER_REVIEW`
  (`ProductStatus.php:9-13`); DB default `1` (`…create_products_table.php:19`).
- `ProductType` — `1 SIMPLE`, `2 VARIABLE` (`ProductType.php:9-10`); DB default `1` (`:18`).
- `WeightUnit` — `1 G`, `2 KG`, `3 LB` (`WeightUnit.php:9-11`); DB default `2` (`:20`).

`is_featured` is a `0|1` tinyint in the DB (`…create_products_table.php:26`) but is cast to a PHP
boolean on the model (`Product.php:84`) **and** re-cast by the Resource (`ProductResource.php:23`),
so it arrives as a JSON `true`/`false`, not `1`/`0` — the one place this feature departs from the
plan's `0|1` boolean rule (`frontend-implementation-plan.md:554`).

## Payload and Response Shapes

### Create

```jsonc
// POST /product/products   (JSON; multipart only if an image is attached — Constraint 3)
{
  "tenant_id": 7,            // REQUIRED — the admin carve-out; exists:tenants,id
  "type": 1,                 // ProductType, optional (DB default 1 SIMPLE)
  "status": 1,               // ProductStatus, optional (DB default 1 DRAFT)
  "sku": "ACME-001",         // optional, unique per tenant — Constraint 4
  "slug": "acme-widget",     // optional, auto-suffixed on collision — Constraint 5
  "weight_unit": 2,          // WeightUnit, optional

  "en": { "name": "Acme Widget", "slug": "acme-widget", "description": "<p>…</p>" },
  "ar": { "name": "ويدجت أكمي", "slug": "acme-widget-ar", "description": "…" }
}
```

The translatable block is the **locale-keyed** shape `{locale}.{field}`
(`StoreProductRequest.php:23-27`) — `<app-translatable-input>` per
`frontend-implementation-plan.md:555`. Note there are **two different slugs**: a top-level
`products.slug` column and a per-locale `product_translations.slug`. Both are accepted and they are
distinct fields; only the top-level one is de-duplicated by the service (Constraint 5).

### Update

```jsonc
// PUT /product/products/{id}
{
  "type": 2,
  "status": 2,
  "sku": "ACME-001",
  "slug": "acme-widget",
  "weight_unit": 2,
  "en": { "name": "Acme Widget v2", "slug": "acme-widget-v2", "description": "…" },
  "ar": { "name": "…" }
}
```

**`tenant_id` is not in `UpdateProductRequest`** (`UpdateProductRequest.php:18-29`) — it is dropped
by `validated()`, so a product can never be reassigned to another tenant from this surface. The
create form collects it; the edit form renders it read-only.

### List query and response

Query: `page`, `per_page` (**default 10**, not 15 — `BaseController.php:176`), `sortBy` /
`sortDirection` (Constraint 8), plus exactly the filters the controller whitelists
(`ProductController.php:52`): `search`, `status`, `type`, `tenantId`, `vendorId`, `brandId`,
`categoryId`, `isFeatured`, `dateRange`. All nine are implemented in `ProductFilter`
(`ProductFilter.php:13,27,32,37,42,47,52,59,123`) — unlike `vendor-documents`, there is no dead
filter key here. `search` matches `sku`, `slug`, translated `name`/`slug`, **and the owning
tenant's translated name/code** (`ProductFilter.php:13-25`), which makes it usable as a
"find everything for tenant X" free-text box. `dateRange` must be a **two-element array**
(`ProductFilter.php:123-130`); a `{from,to}` object silently filters nothing.

`ProductFilter` also implements `published`, `minPrice`, `maxPrice`, `inStock`, `sort`,
`searchContent` and `relevance` (`ProductFilter.php:67-191`) — these are **storefront/search-module
filters and are not whitelisted by the admin controller**, so sending them does nothing.

List/detail row (`ProductResource.php:11-42`):

```jsonc
{
  "id": 91,
  "tenant_id": 7,
  "vendor_id": 12,             // nullable
  "brand_id": 3,               // nullable
  "type": 1,
  "type_label": "Simple",      // server-rendered, locale-dependent — Constraint 9
  "status": 1,
  "status_label": "Draft",
  "sku": "ACME-001",
  "slug": "acme-widget",
  "image_url": "https://…s3…?X-Amz-Signature=…",  // temporary signed URL — Constraint 10
  "is_featured": false,        // boolean, not 0|1
  "published_at": "2026-08-01T10:00:00+00:00",     // nullable
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-01T10:00:00+00:00",

  "tenant": { "id": 7, "name": "Acme Store", "code": "ACME" },  // whenLoaded
  "vendor": { "id": 12 },                                       // whenLoaded — ID ONLY
  "brand":  { "id": 3, "name": "Acme" },                        // whenLoaded

  "name": "Acme Widget"        // active-locale translated name (Astrotomic accessor)
}
```

`tenant`, `vendor` and `brand` are eager-loaded on **both** index and show
(`ProductController.php:55-63`), so the owning-tenant column needs no second request. `categories`
is additionally eager-loaded on show (`:62`) but **is not rendered by the Resource** — see
Constraint 7.

Envelope and pagination are the standard C1 shape: `ProductCollection` emits
`{ data: [...], pagination: {...} }` (`ProductCollection.php:11-21`) wrapped by
`successResponse()` (`ApiResponseTrait.php:17-27`) — `data.data[]`, not `data.items[]`
(`frontend-implementation-plan.md:466-472`).

## Validation Rules

Mirrors `StoreProductRequest` / `UpdateProductRequest`.

| Field                  | Create                                              | Update                                     | Notes |
| ---------------------- | --------------------------------------------------- | ------------------------------------------ | ----- |
| `tenant_id`            | **required**, integer, `exists:tenants,id` (`:29`)   | **not accepted** (absent from rules)       | `<app-tenant-select>` fed by `GET /tenants/list-dropdown` (`frontend-implementation-plan.md:447-448`) |
| `{locale}.name`        | `nullable`, string, max 255 (`:24`)                  | `sometimes`, string, max 255 (`:19`)       | **Client-side required on create — Constraint 1** |
| `{locale}.slug`        | `nullable`, string, max 255 (`:25`)                  | `nullable`, string, max 255 (`:20`)        | per-locale slug, not de-duplicated server-side |
| `{locale}.description` | `nullable`, string (`:26`)                           | `nullable`, string (`:21`)                 | rich text (`ngx-quill`, `frontend-implementation-plan.md:769`) |
| `type`                 | `nullable`, integer, `in:1,2` (`:30`)                | `sometimes`, integer, `in:1,2` (`:24`)     | select bound to `ProductType` |
| `status`               | `nullable`, integer, `in:1..5` (`:31`)               | `sometimes`, integer, `in:1..5` (`:25`)    | select bound to `ProductStatus` |
| `sku`                  | `nullable`, string, max 255 (`:32`)                  | `nullable`, string, max 255 (`:26`)        | uniqueness enforced **only in the service**, and it returns **500** — Constraint 4 |
| `slug`                 | `nullable`, string, max 255 (`:33`)                  | `nullable`, string, max 255 (`:27`)        | auto-suffixed on collision — Constraint 5 |
| `weight_unit`          | `nullable`, integer, `in:1,2,3` (`:34`)              | `nullable`, integer, `in:1,2,3` (`:28`)    | select bound to `WeightUnit` |

`core()->getSupportedLanguagesKeys()` drives the locale loop (`:23`, `:18`), i.e. `en` + `ar`
(`frontend-implementation-plan.md:1205`).

422 bodies come from `BaseFormRequest::failedValidation()` (`BaseFormRequest.php:18-25`) and are
`{ errors, message, statusCode }` — **there is no `success` key on a 422**, matching the plan's
recorded auth correction (`frontend-implementation-plan.md:330-332`). Nested keys arrive dotted
(`en.name`), so the 422 mapper must resolve `setErrors` through the translatable form group.

## Verified Contract Constraints

1. **`{locale}.name` is `nullable` in the request but `NOT NULL` in the database.**
   `StoreProductRequest.php:24` allows a missing/blank name, while
   `2026_06_20_050400_create_product_translations_table.php:15` declares `name` as a non-nullable
   `string`. A create with a locale block that omits `name` therefore passes validation, fails at
   insert, is swallowed by `CustomBaseRepository::createOne()`'s `catch (\Throwable)`
   (`CustomBaseRepository.php:90-95`), returns `false`, and surfaces as
   `BaseService::createOne()`'s `create-failed` exception (`BaseService.php:44-48`) →
   **HTTP 500**, not a 422 on `en.name`. **The frontend must make `name` required per locale
   client-side.** This is the single most likely way to produce a 500 on this endpoint.
2. **Most product columns are not writable from this surface.** `Product::$fillable` covers 22
   columns (`Product.php:53-75`), but the admin request rules cover only `tenant_id`, `type`,
   `status`, `sku`, `slug`, `weight_unit` and the translatable block. `brand_id`, `vendor_id`,
   `is_featured`, `sort_order`, `is_returnable`, `weight`, `width`, `height`, `depth`,
   `dimension_unit`, `tax_class_id`, `meta_title`, `meta_description` and `published_at` are
   **silently dropped by `validated()`** — no error, no effect. Do not render inputs for them on
   this surface; render them read-only on the detail screen where the Resource exposes them
   (`is_featured`, `published_at`).
3. **`image` is an undeclared multipart field that the repository still uploads.**
   `ProductRepository::fileFields()` returns `['image' => 'image']`
   (`ProductRepository.php:22-25`) and `CustomBaseRepository` reads it straight off the raw request
   (`request()->hasFile('image')`, `CustomBaseRepository.php:78-85`, `:109-119`) — **bypassing
   `validated()` entirely**. So a product image can be uploaded, but there is **no `mimes`/`max`
   rule and no `image` rule at all** on the admin surface, and no 422 will ever mention it. Two
   consequences: (a) enforce mime/size client-side yourself (mirror the tenant surface's limits or
   the presigned-upload defaults, `frontend-implementation-plan.md:618-621`), and (b) because the
   update route is `PUT`-only and **PHP does not populate `$_FILES` for a `PUT` body**
   (`admins.md:78`), a multipart image on edit is at high risk of being silently dropped unless the
   HTTP layer issues a true multipart `PUT`. Recommended: **do not ship image editing on this
   surface** until a `POST` + `_method=PUT` route exists; treat `image_url` as read-only here and
   leave media management to the tenant surface's `/{productId}/images` endpoints.
4. **Duplicate SKU within a tenant is a `500`, not a `422`.**
   `ProductService::ensureUniqueSkuAndSlug()` throws a plain `Exception` carrying
   `product::app.products.sku-already-taken` (`ProductService.php:201-205`;
   `Modules/Product/lang/en/app.php:36`). On create that reaches
   `BaseController::handleStore()`'s catch → `internalServerErrorResponse()` → **500** with
   `message: "Something went wrong"` and the real message hidden inside `errors: [ … ]`
   (`BaseController.php:211-219`, `:312-319`). On update it reaches `handleNotFoundException()`,
   whose message does not contain "not found", so it also becomes a **500** (`:321-336`). The DB
   additionally enforces `unique(['tenant_id','sku'])`
   (`…create_products_table.php:54`). **Treat a 500 on save whose `errors[0]` mentions the SKU as a
   duplicate-SKU condition and map it onto the `sku` field**, but do not pattern-match the string
   (it is localized) — prefer a client-side pre-check via `?tenantId=&search=<sku>` before submit,
   and surface the generic 5xx error state otherwise. Flagged to backend in Known Limitations.
5. **The top-level `slug` is silently rewritten on collision.**
   `ProductRepository::uniqueSlugForTenant()` is applied via
   `ProductService::ensureUniqueSkuAndSlug()` (`ProductService.php:207-209`), so a colliding slug
   is **auto-suffixed rather than rejected**. The value the operator typed is not necessarily the
   value stored — always refetch after save and re-render `slug` from the response rather than from
   the form model. The per-locale `{locale}.slug` gets no such treatment.
6. **List and detail share one Resource.** `ProductResource` backs both index and show
   (`ProductController.php:39-47`); there is no `Base…Resource`/`…Resource` split and no field
   present on show and absent from list. The only difference is which relations are loaded
   (`indexWith()` vs `showWith()`, `:55-63`).
7. **Categories are read-only show summaries.** The authorized 2026-09-02 read-path patch
   serializes `categories: {id, name}[]` with eagerly loaded translations. Product detail displays
   the complete collection in its Categories tab; categories remain absent from admin write rules.

8. **Sorting is limited to three columns.** `BaseController::indexSortableColumns()` defaults to
   `['id', 'created_at', 'updated_at']` (`BaseController.php:77-80`) and `ProductController` does
   **not** override it. `sortBy` accepts camelCase or snake_case (`sortBy`/`sort_by`,
   `:86-99`) and `sortDirection` accepts `asc`/`desc` with anything else coerced to `desc`
   (`:105-111`). **A non-whitelisted `sortBy` (e.g. `sku`, `name`, `status`) is silently ignored and
   the list falls back to `created_at`** (`CustomBaseRepository.php:212-215` region /
   `applyDefaultSorting`) — no 422, no signal. Mark only ID / Created / Updated as sortable columns
   in `data-table`; leave every other header inert rather than lying to the operator.
9. **`type_label` / `status_label` are server-rendered and locale-dependent.** They come from the
   enums' `label()` (`ProductStatus.php:15-24`, `ProductType.php:12-…`) which resolve
   `product::app.products.status.*` through Laravel's translator using the request's
   `Accept-Language` (the `locale` interceptor, `frontend-implementation-plan.md:407`). They are
   therefore usable, unlike `vendor-documents`' English-only labels — but the plan still requires
   chips to be driven by the **generated** enum maps, not by server strings
   (`frontend-implementation-plan.md:553`, `:1243`). **Render `status`/`type` through
   `<app-status-chip>` and ignore the `_label` fields**; keep them only as a debugging aid.
10. **`image_url` is a temporary signed S3 URL, not a stable link.**
    `Product::getImageUrlAttribute()` calls `getFileUrl()` (`Product.php:102-105`) which uses the
    trait default `expirationDays = 6` (`UploadFileTrait.php:49-65`). Do not cache or persist it;
    refetch the entity for a fresh link. A failed URL generation resolves to `null` rather than
    throwing (`UploadFileTrait.php:60-64`) — render a placeholder, not an error.
11. **Cross-tenant reads are explicitly widened for the admin guard.** `Product` uses
    `BelongsToCurrentTenant` (`Product.php:31`), whose Stancl scope is inert without initialized
    tenancy; `CustomBaseRepository::applyTenantPredicate()` therefore takes the
    `Auth::guard('admin-api')->check()` branch and runs the query `withoutTenancy()` and
    `withoutGlobalScope(ActiveScope::class)` (`CustomBaseRepository.php:293-321`). Practical
    consequences: the admin list **does** include products of every status (nothing is hidden), and
    a missing/failed admin session fails **closed** (`whereRaw('1 = 0')`, `:321`) — an empty list
    rather than a leak. An empty list right after a token refresh hiccup is therefore possible;
    the empty state should offer a retry.
12. **`tenant_id` is required at the model level too.** `BelongsToCurrentTenant::creating()` throws
    `TenantContextMissing` when `tenant_id` is null (`BelongsToCurrentTenant.php:17-21`). Omitting
    it is already a 422 from the request rule, so this is only a backstop — but it means a future
    relaxation of the rule would produce a 500, not a default.
13. **Creating a `SIMPLE` product auto-creates a default variant.** `ProductObserver::created()`
    inserts a `ProductVariant` with `price = 0`, `is_active = 1` and SKU `"<sku>-DEFAULT"`
    (`ProductObserver.php:22-46`). It stamps `created_by` only from the `tenant-api`/`vendor-api`
    guards (`:25`), so **admin-created products get a variant with null audit actors**. The variant
    has `price = 0`, which means the product can never satisfy `scopePublished()`
    (`Product.php:111-120`, requires `price > 0`) — an admin-created product is not
    storefront-visible until a tenant sets a variant price. Say so in the create-success message.
14. **Status changes fire domain events.** `ProductObserver::updated()` dispatches `ProductPublished`
    / `ProductUnpublished` on a `status` transition (`ProductObserver.php:51-62`). Nothing is
    broadcast to the browser (no `ShouldBroadcast` events exist anywhere,
    `frontend-implementation-plan.md:1191`), so this is invisible client-side — but it means a
    status edit has side effects beyond the row and should sit behind `ConfirmDialog`
    (`frontend-implementation-plan.md:1241`).
15. **Writes are message-only.** Create → `201` with `{ message, statusCode, success }` and **no
    `data`**; update/delete → `200`, same shape (`BaseController.php:211-248`,
    `ApiResponseTrait.php:57-66`). Treat `undefined` as success; never read a returned id. Create
    uses the **generic** `basemodule::app.created-successfully` ("Created successfully") and update
    the generic `updated-successfully` because `ProductController` overrides only
    `notFoundMessage()` and `deletedMessage()` (`ProductController.php:65-73`) — use local i18n copy
    for success toasts, as `admins.md` does.
16. **Deletes are hard deletes.** `products` has no `deleted_at` column
    (`…create_products_table.php:11-61`) and `Product` uses no `SoftDeletes`. Translations,
    variants, images and `product_category` rows cascade
    (`…create_product_translations_table.php:22` and siblings). There is no restore. The confirm
    dialog must say "permanently".
17. **Gating is UX only.** Every control sits behind `*appHasPermission` with generated keys
    (`catalog.products.show|create|update|destroy`, `Modules/Product/config/acl.php:9-12`); the
    server re-checks per action (`ProductController.php:28-31`)
    (`frontend-implementation-plan.md:376-377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation | Field mapping via dotted keys (`tenant_id`, `en.name`, `ar.name`, `type`, `status`, `sku`, `slug`, `weight_unit`); body has **no `success` key** (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id, or an id outside any resolvable scope, on show/update/delete | `handleNotFoundException` maps `ModelNotFoundException` **or** a message containing "not found" to 404 (`BaseController.php:321-336`); message is `product::app.products.not-found` (`ProductController.php:65-68`). Not-found state or toast — **never** a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission middleware | Toast, redirect to `/forbidden`; never ends the session (`frontend-implementation-plan.md:418`) |
| `500`  | **duplicate SKU** (Constraint 4), **missing translated `name`** (Constraint 1), any repository failure | `{ message: "Something went wrong", success: false, statusCode: 500, errors: ["<real message>"] }` (`BaseController.php:312-319`, `ApiResponseTrait.php:37-47`). Note `errors` here is a **numeric-indexed list**, not the `{field: [msg]}` map a 422 uses — the 422 mapper must not be pointed at it. Render the generic error state plus, on a save, a "check SKU / name" hint |
| `401`  | expired token | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:417`) |

Never happens here: a publish/unpublish refusal (no such endpoint), a `409`, a tenant-side refusal
(no `X-Tenant-ID`), a `429` (no throttle on these five routes), or a returned entity after a write.

## Screen States

| Screen | States |
| ------ | ------ |
| Product list | loading · error + retry · ready: table (image thumb, translated name, SKU, **owning tenant** (`tenant.name`/`tenant.code`), vendor id, brand name, type chip, status chip, featured flag, `created_at`, actions) · "All tenants" badge when no `tenantId` filter · filtered-empty (clear filters) vs plain empty (→ create when permitted) · out-of-range page recovery · only ID/Created/Updated headers sortable (Constraint 8) |
| Product form | loading (edit) · error + retry · not-found (bad id) · ready: tenant select (create-only, disabled on edit — Constraint 2), translatable name/slug/description tabs per locale with **name required client-side** (Constraint 1), type/status/weight-unit selects, SKU and slug inputs with a duplicate-SKU pre-check hint · unsaved-changes confirm · save failure: 422 field map, or the 5xx state with the duplicate-SKU hint |
| Product detail | loading · error + retry · not-found · ready: image (from `image_url`, placeholder when `null`), identity block, tenant/vendor/brand, type + status chips, `is_featured`, `published_at`, timestamps. **No categories, no variants, no images gallery** (Constraint 7 / not in the contract) |
| Delete | confirm dialog wording "permanently delete" (Constraint 16) → submitting → refetch list → toast |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists for this feature in
  `Modules/Product/lang/{en,ar}/app.php` under `products.*` and `acl.products.*`
  (`created-successfully`, `updated-successfully`, `deleted-successfully`, `not-found`,
  `sku-already-taken`, `status.*`, `type.*`, `weight_unit.*`) — reuse those English/Arabic pairs for
  consistent wording rather than inventing new copy.
- Enum chips render from the **generated** enum maps wired through the i18n service
  (`frontend-implementation-plan.md:864-866`), not from the response's `type_label`/`status_label`
  (Constraint 9).
- `name` in the response is the **active-locale** translated value resolved by Astrotomic from the
  `Accept-Language` header set by the `locale` interceptor
  (`frontend-implementation-plan.md:407`); switching language changes list content, so the list
  must refetch on locale change rather than re-render cached rows.
- SKU and slug are strictly LTR identifiers — wrap them in `<bdi dir="ltr">` in the Arabic layout,
  same treatment `admins.md:233-234` gives phone numbers.
- Prices/money do not appear on this surface (variants are out of scope), so the
  `DECIMAL(10,2)`-as-string rule (`frontend-implementation-plan.md:556`) is not exercised here.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and the stacked-card table below
  768 px (`frontend-implementation-plan.md:795`).

## Shared Building Blocks

Consumes `data-table` (server-side paging/sort/filter), `filter-bar`, `status-chip`,
`translatable-input`, `entity-select` (brand/vendor/category filter pickers),
**`tenant-select`** (the `?tenantId=` filter and the create form's `tenant_id`),
`date-range-picker` (serializing `dateRange` as a **two-element array**, Constraint on
`ProductFilter.php:123-130`), `confirm-dialog`, `empty-state`, `error-state`, `skeleton` and
`not-found-state` (`frontend-implementation-plan.md:809-812`). Reuses the rich-text editor
(`ngx-quill`) for the translated `description` (`frontend-implementation-plan.md:769`).

**Not used:** `export-button` and `import-dialog` (no admin export/import route),
`image-upload` (Constraint 3 recommends not shipping image editing here), `permission-matrix`.

Screen inspiration: Tagus `pages/ecommerce-page/create-product` for the form
(`frontend-implementation-plan.md:786`).

## Verification

- `products-api.service.spec.ts` should assert: every path is `/product/products…` (a `products`
  path is a regression); update issues `PUT` and never `POST`+`_method`; `tenant_id` is present on
  create and **absent** from every update payload; translatable fields serialize as
  `{ en: {...}, ar: {...} }` and never as `{ name: { en: … } }`; `dateRange` serializes as a
  two-element array; only `search`/`status`/`type`/`tenantId`/`vendorId`/`brandId`/`categoryId`/
  `isFeatured`/`dateRange` are sent as filters; `sortBy` is only ever `id`/`created_at`/
  `updated_at`; `per_page` defaults to 10; `data.data[]` unwraps to `Paginated.items`
  (`frontend-implementation-plan.md:1106`); message-only `undefined` counts as success for all
  three mutating calls.
- `product-form.component.spec.ts` should cover: `name` required per locale before any request
  (Constraint 1); the tenant select is required on create and disabled on edit; a 500 whose
  `errors[0]` is the SKU message renders the duplicate-SKU hint on the `sku` field without
  attempting `{field:[msg]}` mapping; 422 dotted keys (`en.name`) map onto the right nested
  control; the returned `slug` replaces the typed value after save (Constraint 5).
- `product-list.component.spec.ts` should cover: the owning-tenant column is always rendered; the
  `tenantId` filter round-trips through the URL query (`frontend-implementation-plan.md:451-452`,
  `:1140`); the "All tenants" badge shows only when unfiltered; non-whitelisted column headers are
  not clickable; every mutating control is gated by its own generated key; no request carries
  `X-Tenant-ID` (`frontend-implementation-plan.md:1141`).

## Known Limitations and Open Questions

- **Duplicate SKU returns 500 instead of 422 (Constraint 4).** The uniqueness check lives in the
  service and throws a bare `Exception`, so it can never reach the validation contract. Backend
  follow-up: move it into `StoreProductRequest`/`UpdateProductRequest` as a tenant-scoped
  `Rule::unique('products','sku')->where('tenant_id', …)`, exactly as `Coupon` already does for
  `code` (`Modules/Coupon/App/Http/Requests/Admin/Coupon/StoreCouponRequest.php:68-93`). Until then
  the frontend can only pre-check and degrade gracefully.
- **`{locale}.name` nullable-vs-NOT NULL mismatch (Constraint 1)** is the same class of bug and
  should be fixed in the same pass — `required` on the default locale at minimum.
- **Category assignment is unreachable from this surface (Constraint 7).** `categories` is handled
  by the service but never validated, and the Resource never renders it. Either add
  `categories` / `categories.*` to the admin requests and a `categories` block to
  `ProductResource`, or drop the eager-load from `showWith()`. Documented as a backend follow-up
  rather than worked around client-side.
- **Four registered permission keys have no admin route** — `catalog.products.publish`,
  `catalog.products.export`, `catalog.products.import`, `catalog.attributes.manage`
  (`Modules/Product/config/acl.php:13-16`). They will appear in the role editor's permission matrix
  (which lists every generated key, `frontend-implementation-plan.md:1033`) while granting nothing
  on this app. Either the routes are missing or the keys are premature — worth confirming with
  backend before Phase 7 so the matrix is not misleading.
- **No async export/import for products on the admin guard**, unlike `admins`/`users`/`tenants`
  (`frontend-implementation-plan.md:565`). `ProductService::export()` (sync, xlsx) and
  `import()` (queued job) exist and are wired on the tenant surface only
  (`documentation/modules/product.md:121-122`). If platform-wide catalog export is wanted, it is a
  backend route addition, not a frontend one.
- **Image editing is deliberately out of scope on this surface (Constraint 3)** pending either a
  `POST` + `_method=PUT` route or an explicit `image` validation rule. Revisit if product
  moderation turns out to need artwork takedown.
- **Sorting covers only `id`/`created_at`/`updated_at` (Constraint 8).** The base controller
  supports translated-column sorting (`CustomBaseRepository::applyTranslatedSorting`), so adding
  `name`, `sku` or `status` is a one-line `indexSortableColumns()` override on the backend — worth
  requesting, since a catalog list sorted only by date is hard to work with.

## Implementation record (2026-08-31)

Implemented per this contract. UI composed from the app's Tagus-derived primitives
(`entity-card`, `filter-bar`, `data-table`, dot-menu, `status-chip`, `translatable-input`,
`entity-select`, `detail-page`/`detail-header`/`info-card`). No new visual design; no image
editing shipped (Constraint 3).

### Files

- `src/app/domain/models/product.model.ts` — read/write models with the three generated enums.
- `src/app/features/products/products.permissions.ts` — the four reachable three-segment keys.
- `src/app/features/products/models/product-filters.model.ts` — filter spec + enum-aware value
  parsers + sortable allowlist.
- `src/app/features/products/services/products-api.service.ts` + `product-query.util.ts` — the
  five operations on `product/products`; PUT-only update; no export/dropdown/toggle overrides.
- `pages/product-list-view.ts` — columns/filters/sort from generated enum maps (never
  `type_label`/`status_label`).
- `pages/product-list`, `pages/product-form` (+ `product-form-payload.ts`),
  `pages/product-detail` — the three screens.
- `src/app/features/products/products.routes.ts` — four CRUD routes under `/products`; Catalog
  nav group gains Products.

### Notable behaviors encoded

- **"All tenants" badge** on the list when no `tenantId` filter is set (plan §5.2).
- Owning tenant rendered from the row's own `tenant` object (eager-loaded on index AND show —
  no client-side join, unlike Brands/Categories).
- `{locale}.name` **required client-side** in both locales (a blank name is a server 500,
  Constraint 1); the create-success toast mentions the price-0 default variant (Constraint 13).
- A 5xx on save surfaces the SKU/name save hint instead of a crash toast (Constraints 1 & 4) —
  no string pattern-matching on the localized message.
- `weight_unit`/`type`/`status` selects default to the DB defaults (KG / SIMPLE / DRAFT).
- Delete dialog says "permanently" and mentions variant/image cascade (Constraint 16).

### Tests

- `services/products-api.service.spec.ts` — module prefix on every path; PUT-only update;
  `tenant_id` create-only; locale-keyed translatable serialization; sortable allowlist; no
  export/dropdown/toggle overrides exist on the service.
- `products.routes.spec.ts` — route shape, three-segment permission guards, unsaved-changes.
- `pages/product-list/product-list.component.spec.ts` — columns from row tenant, seven filters,
  all-tenants badge logic, URL round-trip with page reset, five list states, confirm-delete,
  create navigation carrying the tenant filter.
- `pages/product-form/product-form.component.spec.ts` — payload mappers (locale-keyed shapes,
  blank-optional omission, enum carriage), tenant prefill with DB-default enums,
  translation-based patch, 404, per-locale required name, 422 dotted-key mapping, 500→save-hint
  fallback, unsaved-changes.

### Deviations

1. `dateRange` filter not exposed (shared scalar URL pipeline; same decision as previous
   features). `vendorId` filter is whitelisted by the backend but not rendered — no
   vendor-scoped dropdown source exists on this surface yet; can be added when a vendor
   dropdown feed is wired.
2. Rich text for `description` uses the multiline textarea, not ngx-quill — the plan defers the
   editor; the field accepts HTML either way.

TypeScript gates: app + spec both pass clean. `ng test` not run (per instruction).

## Relationship navigation update (2026-09-02)

See `relationship-navigation.md` for horizontal tabs, permission-aware entity links, and the
authorized backend read-projection patch required by the new related table.
