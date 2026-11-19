# Product Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — all CRUD, publish/unpublish, variant generation, media management, and attribute surfaces are live. Audited via `035-product-audit` (merged `af245c2`); vendor dual-scoping, variant/image IDOR prevention, guest storefront access, and enum helpers all verified. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Product`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`, public (guest storefront via validated `X-Tenant-ID` header)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — core catalog module; depends on Category and Brand

## New vendor-offer publication readiness

`VendorPublicationRequirementsInterface` is a Product-owned optional operations
port. MarketplaceOps implements it; Product's default binding uses `bindIf` so
provider registration order cannot replace the real gate. Product imports no
MarketplaceOps class. Existing `ProductActivationQuota` invokes it for new vendor
activation, changed vendor/store ownership or republication, alongside canonical
mode/entitlement/approved-participation and quota checks. Create, generic update,
and explicit publication share that entry point. Imports cannot approve an
external offer; an activation request is retained as a draft with a row result.

When a store has published a service policy, the vendor must have accepted its
exact current ID/hash and hold every required approved document with a nonblank
file reference, current UTC expiry, and a known expiry where required. The gate
serializes with policy publication on the tenant row and locks qualifying
document reads. It returns actionable English/Arabic `status` validation errors
without private file paths. No policy adds no universal document requirement;
canonical marketplace restrictions still apply. Tenant-owned offers are exempt
from vendor operational requirements.

Draft creation/editing, unchanged active offer corrections, inventory servicing,
unpublishing and historical orders do not acquire retroactive policy terms. A
blocked publication leaves the existing product state unchanged. This gate is
independent of the immutable review workflow below.

## Product publication review

Backend implementation is in development; dashboard and client-guide integration
is being completed. Product owns immutable `product_review_events` and a positive
`review_revision` on each product. No migration fabricates legacy approvals.
Admin and tenant product responses include the stored nullable `weight_unit`;
edit forms must preserve it rather than silently replacing it with a default.

Staff reads use `GET /api/{admin|tenant}/v1/product/products/{id}/review` and
`/review/events?before_id=...`. Vendor reads use the equivalent vendor path and
are restricted to its approved store workspace and organization. State includes
the current safe content snapshot, latest submission, review history, permitted
actions and advisory `publication_errors`. Advisory eligibility is checked again
under the tenant/product locks when publishing.

| Command | Endpoint suffix | Authority / result |
|---|---|---|
| Submit | Vendor `/{id}/submit-for-review` | `vendor.products.submit`; Under review and immutable submission |
| Approve | Admin/Tenant `/{id}/publish` | `catalog.products.publish`; current eligibility and approval receipt |
| Return for correction | Admin/Tenant `/{id}/reject` | `catalog.products.publish`; Under review → Draft with reason |
| Withdraw | Admin/Tenant `/{id}/unpublish` | `catalog.products.publish`; Inactive, even if new sales are restricted |

Submit, approve and reject require `idempotency_key` (UUID), `expected_revision`,
`content_fingerprint` and `message` (10–4000 characters after trimming). Caller
scope/identity fields are rejected422. Identical retries return their original
receipt; changed-body retries or stale content/revision return409. Wrong store or
vendor returns404. Receipt bodies never expose staged file paths, request hashes
or credentials. Vendor history omits staff IDs/names. Staff names are resolved
through scoped actor joins. History is bounded to100 with an older-page cursor.

Material vendor edits invalidate a pending/live review and return the offer to
Draft. Parent content, translations, categories, media and variant identity,
options or activation participate in the content fingerprint. Price and stock
servicing are excluded. Update-only staff cannot change live reviewable content;
authorized publisher changes record the resulting approved content. Generic
edits cannot approve or submit external offers. Reviewed product removal archives
the offer and retains receipts rather than deleting its history.

Queued imports capture the requesting staff identity in Core's import journal,
then recheck current import authority in the worker and for each row. No JWT is
stored in the job. Live material edits also require publisher authority. External
activation requests are saved as drafts and reported for explicit review. The
queue response returns `import_id`; `GET /api/tenant/v1/product/products/imports/{id}`
returns store-scoped progress and the first100 row corrections without staged
file paths. A failed run is terminal and must be deliberately retried as a new
import; completed delivery retries do not rerun its rows. Export currently streams
its workbook synchronously; there is no `ExportProductsJob` in this module.
Recognized Product correction messages render in the reader's current English
or Arabic API language, even when the queue worker used another language. The
stored journal is unchanged; unrecognized retained details remain as recorded.
SKU identifies the existing store-owned row. Missing or blank type/status/featured
cells preserve that row's values; new rows default to Simple/Draft/not featured.
Merchandising-only changes do not create an approval or invalidate review.
The queue failure hook marks only its captured store's unfinished import as
failed after middleware unwinds. A delayed failure never overwrites completion.

> The platform product cap counts active products per vendor within each tenant and applies when creating, activating, publishing, or importing products.

## Responsibility

The largest catalog module. Manages the full product lifecycle: creation,
variant generation, attribute management, media uploads, pricing, translations,
publishing workflow, and import/export. Products are always tenant-scoped and
purchasable only when active, published, priced, and in stock.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Product` | `products` | `tenant_id`, `vendor_id`, `brand_id`, `type` (simple\|variable), `status`, `sku`, `slug`, `image`, `sort_order`, `is_featured`, `weight`, `published_at` |
| `ProductTranslation` | `product_translations` | `product_id`, `locale`, `name`, `slug`, `description`, `short_description`, `meta_title`, `meta_description` |
| `ProductVariant` | `product_variants` | `product_id`, `tenant_id`, `sku`, `name`, `price`, `compare_at_price`, `cost_price`, `weight`, `image_id`, `is_active`, `sort_order` |
| `ProductImage` | `product_images` | `product_id`, `variant_id`, `path`, `alt_text`, `sort_order`, `is_primary` |
| `AttributeGroup` | `attribute_groups` | `tenant_id`, `name`, `sort_order` |
| `Attribute` | `attributes` | `tenant_id`, `attribute_group_id`, `name`, `type` (select\|text\|color\|boolean), `is_filterable`, `is_required`, `sort_order` |
| `AttributeValue` | `attribute_values` | `attribute_id`, `label`, `value`, `color_hex`, `sort_order` |
| `ProductVariantAttribute` | `product_variant_attributes` | `variant_id`, `attribute_value_id` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ProductServiceInterface` | `ProductService` |
| `ProductReviewServiceInterface` | `ProductReviewService` |
| `ProductReviewRepositoryInterface` | `ProductReviewRepository` |
| `ProductImportServiceInterface` | `ProductImportService` |
| `ProductImportRepositoryInterface` | `ProductImportRepository` |
| `ProductVariantServiceInterface` | `ProductVariantService` |
| `ProductMediaServiceInterface` | `ProductMediaService` |
| `AttributeServiceInterface` | `AttributeService` |
| `AttributeGroupServiceInterface` | `AttributeGroupService` |
| `AttributeValueServiceInterface` | `AttributeValueService` |

All interfaces are bound in `ProductServiceProvider::registerServices()`.

### Key Service Methods — ProductService
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): Product`
- `update(Product $product, array $data): Product`
- `delete(Product $product): bool`
- Review commands live in `ProductReviewServiceInterface`; CRUD has no alternative publish/submit method.

### Key Service Methods — ProductVariantService
- `generate(Product $product, array $matrix): Collection` — auto-generates all variant combinations from an attribute-value matrix
- `updateVariant(int $productId, int $variantId, array $data): Model` — verifies `variant->product_id === $productId` before mutating
- `deleteVariant(int $productId, int $variantId): bool` — verifies `variant->product_id === $productId` before deleting

### Key Service Methods — ProductMediaService
- `upload(int $productId, UploadedFile $file, array $meta = []): Model` — uploads to S3; first image auto-becomes primary
- `reorder(int $productId, array $orderedIds): void`
- `delete(int $productId, int $imageId): bool` — verifies `image->product_id === $productId` before deleting

## Price Resolution Order

```
1. Active flash_sale_products for this variant (time-boxed, stock-limited)
2. product_prices tier match (wholesale / member price)
3. product_variants.price (regular price)
```

Price is always resolved server-side in `FlashSalePriceResolver`. Never trust
a client-submitted price.

## Product Publishability Rules

A product is storefront-visible only when ALL of the following are true:
- `products.status = active`
- `products.published_at IS NOT NULL AND published_at <= NOW()`
- At least one `product_variants.is_active = true` with `price > 0`
- `tenant_id` matches current tenant (enforced by `BelongsToTenant` trait)

## ACL Permission Keys (`config/acl.php`)

```
catalog.products.show
catalog.products.create
catalog.products.update
catalog.products.destroy
catalog.products.publish
catalog.products.export
catalog.products.import
catalog.attributes.manage
```

## API Endpoints

The tenant and vendor APIs generate omitted product slugs from the translated names on creation. Storefront URLs use the canonical slug. Renaming a product preserves its slug when the update omits it.

Duplicate product SKUs return a field-level `422` error under `errors.sku`.
Vendor product updates accept the same dimensions, sort order, and featured
flag as vendor product creation.

All routes are registered inside a `v1` prefix group and a `product/` resource
prefix. The full URL structure is shown below.

### Admin API Endpoints (`auth:admin-api`)

Platform-admin cross-tenant moderation surface. Prefixed `api/admin/v1/`.

```
GET    /api/admin/v1/product/products              — list all products (cross-tenant)
POST   /api/admin/v1/product/products              — create a product (admin-initiated)
GET    /api/admin/v1/product/products/{id}         — show a product
PUT    /api/admin/v1/product/products/{id}         — update a product
DELETE /api/admin/v1/product/products/{id}         — delete a product
```

### Tenant API Endpoints (`auth:tenant-api`)

Tenant admins manage their own tenant-scoped catalog. Prefixed `api/tenant/v1/`.

```
// Products
GET    /api/tenant/v1/product/products                          — list products (paginated)
GET    /api/tenant/v1/product/products/list-dropdown            — lightweight id+name list for select inputs
GET    /api/tenant/v1/product/products/export                   — export products (async job)
POST   /api/tenant/v1/product/products/import                   — import products (async job)
POST   /api/tenant/v1/product/products                          — create a product
GET    /api/tenant/v1/product/products/{id}                     — show a product
PUT    /api/tenant/v1/product/products/{id}                     — update a product
DELETE /api/tenant/v1/product/products/{id}                     — delete a product
POST   /api/tenant/v1/product/products/{id}/publish             — publish a product
POST   /api/tenant/v1/product/products/{id}/unpublish           — unpublish a product

// Variants (nested under product)
GET    /api/tenant/v1/product/products/{productId}/variants                         — list variants
POST   /api/tenant/v1/product/products/{productId}/variants/generate                — auto-generate variants from attribute matrix
PUT    /api/tenant/v1/product/products/{productId}/variants/{variantId}             — update a variant
DELETE /api/tenant/v1/product/products/{productId}/variants/{variantId}             — delete a variant

// Images (nested under product)
POST   /api/tenant/v1/product/products/{productId}/images                           — upload an image
PUT    /api/tenant/v1/product/products/{productId}/images/reorder                   — reorder images
DELETE /api/tenant/v1/product/products/{productId}/images/{imageId}                 — delete an image

// Attributes
GET    /api/tenant/v1/product/attributes                        — list attributes
POST   /api/tenant/v1/product/attributes                        — create an attribute
GET    /api/tenant/v1/product/attributes/{id}                   — show an attribute
PUT    /api/tenant/v1/product/attributes/{id}                   — update an attribute
DELETE /api/tenant/v1/product/attributes/{id}                   — delete an attribute

// Attribute Groups
GET    /api/tenant/v1/product/attribute-groups                  — list attribute groups
POST   /api/tenant/v1/product/attribute-groups                  — create an attribute group
GET    /api/tenant/v1/product/attribute-groups/{id}             — show an attribute group
PUT    /api/tenant/v1/product/attribute-groups/{id}             — update an attribute group
DELETE /api/tenant/v1/product/attribute-groups/{id}             — delete an attribute group

// Attribute Values
GET    /api/tenant/v1/product/attribute-values                  — list attribute values
POST   /api/tenant/v1/product/attribute-values                  — create an attribute value
GET    /api/tenant/v1/product/attribute-values/{id}             — show an attribute value
PUT    /api/tenant/v1/product/attribute-values/{id}             — update an attribute value
DELETE /api/tenant/v1/product/attribute-values/{id}             — delete an attribute value
```

The tenant product detail includes the vendor name for vendor-supplied products.
`vendor.tenant_vendor_id` identifies the acting tenant's vendor association
when it exists. The vendor detail route uses this association ID.

### Vendor API Endpoints (`auth:vendor-api`)

Vendor admins manage their own dual-scoped products (`vendor_id + tenant_id`).
Prefixed `api/vendor/v1/`.

```
GET    /api/vendor/v1/product/products                          — list own products for current tenant
POST   /api/vendor/v1/product/products                          — create a product
GET    /api/vendor/v1/product/products/{id}                     — show a product
PUT    /api/vendor/v1/product/products/{id}                     — update a product
DELETE /api/vendor/v1/product/products/{id}                     — delete a product
POST   /api/vendor/v1/product/products/{id}/submit-for-review   — submit draft for tenant moderation
```

### User API Endpoints (`auth:user-api`)

Storefront read-only browsing. Prefixed `api/user/v1/`.

```
GET    /api/user/v1/product/products                — list published products (paginated, filterable)
GET    /api/user/v1/product/products/{slug}         — product detail with variants and images
```

> **Note:** A `GET /api/user/search?q=keyword` full-text search endpoint is **not yet implemented**.

### Public Product List Filters
`category_id`, `brand_id`, `vendor_id`, `min_price`, `max_price`,
`attributes[color]=Red`, `in_stock=true`,
`sort=price_asc|price_desc|newest|popular`

## Database Tables

### `attribute_groups`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `attributes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `attribute_group_id` | bigint unsigned | nullable; FK → attribute_groups, set null |
| `name` | varchar | — |
| `type` | enum(select, text, color, boolean) | default `select` |
| `is_filterable` | tinyint unsigned | default `0` |
| `is_required` | tinyint unsigned | default `0` |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(attribute_group_id)`

---

### `attribute_values`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `attribute_id` | bigint unsigned | FK → attributes, cascade |
| `label` | varchar | — |
| `value` | varchar | — |
| `color_hex` | varchar(7) | nullable |
| `sort_order` | integer | default `0` |

Indexes: `INDEX(attribute_id)`

---

### `products`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | nullable; soft ref (no FK) |
| `brand_id` | bigint unsigned | nullable; soft ref (no FK) |
| `type` | enum(simple, variable) | default `simple` |
| `status` | enum(draft, active, inactive, archived, under_review) | default `draft` |
| `sku` | varchar | nullable |
| `slug` | varchar | nullable |
| `image` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_featured` | tinyint unsigned | default `0` |
| `weight` | decimal(10,3) | nullable |
| `weight_unit` | enum(g, kg, lb) | default `kg` |
| `width` | decimal(10,3) | nullable |
| `height` | decimal(10,3) | nullable |
| `depth` | decimal(10,3) | nullable |
| `dimension_unit` | varchar(10) | nullable |
| `tax_class_id` | bigint unsigned | nullable; soft ref (no FK) |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |
| `published_at` | timestamp | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, status)`, `INDEX(tenant_id, is_featured)`, `INDEX(tenant_id, vendor_id)`

---

### `product_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | FK → products, cascade |
| `locale` | varchar(10) | — |
| `name` | varchar | — |
| `slug` | varchar | nullable |
| `description` | longtext | nullable |
| `short_description` | text | nullable |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |

Unique: `(product_id, locale)`. Indexes: `INDEX(product_id)`

---

### `product_category`

| Column | Type | Notes |
|---|---|---|
| `product_id` | bigint unsigned | PK (composite); FK → products, cascade |
| `category_id` | bigint unsigned | PK (composite); soft ref (no FK) |
| `is_primary` | tinyint unsigned | default `0` |

Primary key: `(product_id, category_id)`. Indexes: `INDEX(category_id)`

---

### `product_images`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | FK → products, cascade |
| `variant_id` | bigint unsigned | nullable; soft ref (no FK) |
| `path` | varchar | — |
| `alt_text` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_primary` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(product_id)`

---

## Import/Export

| Operation | Endpoint | Job | Queue |
|---|---|---|---|
| Import | `POST /api/tenant/v1/product/products/import` | `ImportProductsJob` | `imports` |
| Import result | `GET /api/tenant/v1/product/products/imports/{id}` | Store-scoped Core import journal | — |
| Export | `GET /api/tenant/v1/product/products/export` | Workbook response | Synchronous |

## Observers

`ProductObserver` handles:
- Auto-generate default variant on `simple` product creation
- Bust catalog cache on status or published_at change
- Dispatch `SyncProductSearchIndexJob` on any catalog-visible change
- Dispatch `ProductPublished` / `ProductUnpublished` events on status transitions

## Dependencies

`Core`, `Tenant`, `Category`, `Brand`, `Vendor`

---

## Product — Business Feature Brief

### Problem & outcome

The catalog is the marketplace's inventory of things to sell; today there is schema but no behavior. Outcome: tenant- and vendor-authored products with translations, media, publishing workflow, and (for vendor submissions) tenant moderation — the foundation every commerce module depends on.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Full product CRUD, publish, moderate vendor submissions | Own tenant |
| Vendor Admin | `auth:vendor-api` | CRUD own products; submit for approval; see moderation status | Own vendor + current tenant (dual-scoped) |
| Platform Admin | `auth:admin-api` | Cross-tenant moderation, policy takedowns | All tenants |
| User / Guest | `auth:user-api` / public | Browse published + active products | One tenant |

### Vendor-admin user stories (MVP)

- As a **vendor admin**, I want to create a product in my current tenant workspace and submit it for approval, so that I can sell on that marketplace.
  - Acceptance: row saved with `vendor_id = mine, tenant_id = workspace`; status `draft → pending_review` on submit; visible to no buyer until approved+published; other vendors' products → **404** on any write.
- As a **vendor admin**, I want to edit an approved product and understand whether edits re-trigger review, so that compliance is predictable.
  - Acceptance: per-tenant policy flag decides re-moderation on "material" fields (title, images, category); price/stock edits never re-moderate.
- As a **tenant admin**, I want slug uniqueness per tenant with auto-suffixing, so that URLs never collide.
  - Acceptance: `UNIQUE(tenant_id, slug)`; same slug on another tenant is fine.

### Marketplace-specific scenarios

- **Single-seller tenant** — `vendor_id` null on tenant-owned products; moderation machinery skipped entirely.
- **Multi-vendor tenant** — vendor submissions flow through tenant review; tenant-owned and vendor-owned products coexist in one catalog.
- **Vendor on multiple tenants** — one product row per tenant (no shared global product); vendor may duplicate-from-workspace as a convenience (Phase 2).

### Notifications & audit

Notify vendor admin on approve/reject; tenant admin on new submission. Audit: status transitions, ownership changes, policy takedowns.

### KPIs / reports

Time-to-first-publish per vendor, catalog size per tenant, rejection rate, published-vs-draft ratio.

### Risks & edge cases

Unpublishing a product with items in open carts (cart re-validation must surface it); category/brand deleted under a product (restrict FK or detach policy); translation fallback when a locale is missing (fall back to tenant default locale, never 500).

### Open decisions

1. Re-moderation policy defaults: which fields are "material"?
2. Do tenant admins edit vendor products directly (with audit) or only through reject-with-feedback?

---

## Compliance Audit (`035-product-audit`, merged `af245c2`)

### Vendor dual-scoping (Critical, Principle IV)

The vendor Product surface (`vendor-api`) now routes through the shared
`ResolveVendorTenantMiddleware` (from `030-vendor-audit`) at the route-group
level. The bug existed in **three sites**: the controller, `ProductService`,
and both Vendor FormRequests — all reading the nonexistent
`VendorAdmin.tenant_id`. All three now read `request()->input('tenant_id')`,
which the middleware merges from the validated `X-Tenant-ID` header.
A missing/invalid/non-approved header → **404** (anti-enumeration).
The controller resolves `tenant_id` lazily per-action, never in the constructor.

### Variant & Image IDOR prevention (Critical + High, Principle I)

- **Variants:** `updateVariant()` and `deleteVariant()` now accept `$productId`
  as the first parameter and verify `(int) $variant->product_id === $productId`
  before mutating. Mismatched IDs → 404.
- **Images:** `delete()` now accepts `$productId` and verifies
  `(int) $image->product_id === $productId` before deleting. Mismatched IDs → 404.
- Also fixed: `ProductImageController`'s `getService()` return type was
  incompatible with `BaseController`, causing `php artisan route:list` to
  fatal-crash repo-wide. The controller now drops `BaseController` inheritance
  and uses `ApiResponseTrait` directly.

### Guest storefront access (High)

The User ProductController no longer enforces `auth:user-api` in its constructor.
Guests browse by sending a valid `X-Tenant-ID` header (ctype_digit, positive,
tenant exists, `is_active=1`). Authenticated users are resolved from their
own `user()->tenant_id`. Missing/invalid header → 404.

> **Spec deviation:** the original module doc suggested domain/subdomain-based
> tenant resolution. The implemented fallback uses `X-Tenant-ID` (matching the
> Vendor surface pattern). Domain resolution is deferred to a future Storefront
> module.

### Enum helpers (Medium)

All four catalog enums (`ProductStatus`, `ProductType`, `AttributeType`,
`WeightUnit`) now have the standard helper set (`getValues`, `getNames`,
`toArray`, `isValidValue`, `isValidName`, `label()`).

### Test coverage (written, not executed)

5 test files in `Modules/Product/tests/Feature/` registered in `phpunit.xml`:
- `ProductVendorDualScopingTest` (13 tests)
- `ProductVariantOwnershipTest` (7 tests)
- `ProductImageOwnershipTest` (6 tests)
- `ProductStorefrontGuestAccessTest` (8 tests)
- `ProductControllerTest` (12 tests)

## Tenancy Ownership (Feature 077)

Attribute groups, attributes, products, and variants are `T`; values, images, and translations are `P→T` through those roots.

## Store/Marketplace roadmap integration — 18 November 2026

The canonical commerce policy and versioned subscription entitlements now apply to new sales and capacity writes. Existing servicing and tenant-private records remain available under their existing permissions. See [Subscription and onboarding](subscription.md) for the implemented state machine, quota counts, exception recovery and test-only provider boundary.

For a selected catalog spreadsheet, send up to 100 distinct positive IDs as
`product_ids[]` to `GET /api/tenant/v1/product/products/export`. These IDs
replace ordinary search filters. A missing or foreign ID returns 404 for the
whole selection. The same export permission and package feature control apply
to both full and selected exports.


## Recorded merchant catalog milestone (in development)

`MerchantLifecycleOfferReadInterface` returns the first retained eligible-offer
observation for the frozen tenant or tenant/vendor scope at an exclusive UTC
knowledge cutoff. This is canonical public catalog eligibility plus active sales
entitlement, including an active positive-priced variant; it does not certify
stock, checkout, payment, delivery or a live provider. Source receipts and original
product ownership remain immutable after product deletion or reassignment.

Actual Product and variant observers capture forward origins and positive
eligibility inside the producer transaction. Unrelated edits cannot invent an
onset. `products:observe-merchant-offers` queues bounded tenant-aware maintenance
pages hourly to observe scheduled publication and recovered eligibility; delayed
observations retain their actual observation clock and never claim an earlier
first-ever onset. Rollout legacy-scope counts are frozen so deleting an old
product cannot erase uncertain history. Trusted server test origins are excluded
without poisoning a later genuine offer. Scoped earliest reads do not scan or
cap the merchant's lifetime event stream.

Local acceptance: eight focused source tests /31 assertions passed, including
strict microsecond cutoffs, transaction rollback, scheduled observations, source
immutability, wrong-tenant404 and retained legacy uncertainty. The initial six
source cases plus existing review workflow and guest storefront regressions
passed52 tests /194 assertions; these overlapping runs are not additive totals.
Whole-feature Reports, dashboard, schema and bilingual media acceptance remain
pending in [planning35](../planning/35-merchant-lifecycle-analytics.md).
