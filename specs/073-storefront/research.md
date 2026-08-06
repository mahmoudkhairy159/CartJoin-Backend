# Research: Storefront Module Implementation

> Replanned 2026-08-07 against the live `Modules/` tree, the
> fully-implemented CMS (043), and the actual state of every dependency
> the Business Feature Brief names.

## R1 — Duplicate-ownership: CMS is canonical for pages/menus

**Decision**: Drop `StorefrontPage` / `StorefrontPageTranslation` /
`StorefrontMenu` / `StorefrontMenuItem` tables, models, and filters.
Consume CMS's (043) real implementation; seed default pages as
`CmsPage` rows.

**Evidence** (read directly this session):
- `Modules/Cms/App/Models/{CmsPage,CmsPageTranslation,NavigationMenu,
  NavigationMenu,NavigationMenuItem,ContentBlock}.php` and their
  migrations are real and shipped (043-cms, "103 Cms tests pass").
- `Modules/Cms/App/Contracts/` ships three working service interfaces:
  - `CmsPageServiceInterface::findPublishedBySlug(int $tenantId, string $slug): ?CmsPage`
  - `NavigationMenuServiceInterface::findActiveByLocation(int $tenantId, string $location): ?NavigationMenu`
  - `ContentBlockServiceInterface::findActiveByKey(int $tenantId, string $key): ?ContentBlock`
- `Modules/Cms/App/Http/Controllers/User/CmsController.php` already
  exposes the public routes the doc's "API Endpoints" lists:
  `GET /api/user/v1/cms/pages`, `.../pages/{slug}`,
  `.../navigation-menus/{location}`, `.../content-blocks[/{key}]`.
- `Modules/Cms/App/Support/StorefrontTenantResolver.php` already
  implements the exact auth-claim → host-subdomain → `X-Tenant-Id`
  chain Storefront needs.
- `Modules/Storefront/App/Models/StorefrontPage.php` describes the same
  concept (static page + translation + `is_published`), and its
  `StorefrontMenu`/`StorefrontMenuItem` mirror `NavigationMenu*` 1:1.

**Rationale**: Building a second, parallel pages/menus CRUD would create
the dual-source-of-truth drift the rollout has already resolved twice
(import-job tables 066/067; earlier). The doc's *intent* (default pages,
nav menus, public read surface) is fully met by consuming CMS and
provisioning `CmsPage` rows on tenant creation.

**Why drop rather than leave unbuilt** (user-confirmed): the empty
tables/models are an ongoing trap — a future contributor reading
`storefront.md`'s main section would reasonably build against them. A
clean removal with hard-down migrations eliminates that risk for good;
no production data exists in these tables (the module is scaffold).

## R2 — Route-files header is stale; `user-api.php` is in scope

**Decision**: `user-api.php` and public routes are in scope, despite the
doc main section's terse "Route files: `admin-api.php`, `tenant-api.php`".

**Evidence**: The same doc's "API Endpoints" section documents
`/api/user/pages/{slug}`, `/api/user/menus/{handle}`,
`/api/user/storefront/settings`; the Business Feature Brief's entire
premise is "the public-in-`user-api` composition layer." Three parts of
the doc assume a public surface; only the one-line header omits it. The
header is the stale outlier.

## R3 — Composition aggregates real dependencies only

**Decision**: `home()` / `productDetail()` / `productListing()` compose
from already-real modules via their service contracts — no direct Eloquent
imports of sibling models (Principle II).

**Verified dependency surface** (read directly this session):

| Need | Contract method (real, bound) |
|---|---|
| Featured/listed products | `ProductServiceInterface::getAll(array $filters, …): LengthAwarePaginator` (`ProductFilter` accepts `tenantId`, `published`, `search`, `categoryId`, `brandId`, `minPrice`, `maxPrice`, `sort`) |
| Product detail (variants, images, attrs) | `Product::published()->with([...])` (mirrors `User\ProductController::show()`) |
| Active banners by placement | `BannerServiceInterface::getActiveBanners(string $placement, int $tenantId): Collection` |
| PDP rating summary | `ReviewServiceInterface::ratingSummary(int $tenantId, int $productId): array` (avg + count + histogram; lazy-recompute) |
| Related products | `RecommendationServiceInterface::forProduct(int $productId, int $tenantId, ?Placement, ?int $limit): Collection` (real, eligibility-filtered) |
| SEO meta | `SeoServiceInterface::getMeta(SeoEntityType, int $entityId, int $tenantId): array` |
| SEO JSON-LD | `SeoStructuredDataServiceInterface::forProductJsonLd(Product): array` / `forBreadcrumbJsonLd(array): array` |
| CMS content (pages/menus/blocks) | `CmsPageServiceInterface` / `NavigationMenuServiceInterface` / `ContentBlockServiceInterface` (all real) |
| Stock status per variant | `InventoryServiceInterface::getBalance(int $variantId, int $tenantId): ?InventoryBalance` (fail-open when null, per Cart's existing usage) |

Every dependency named in the Brief is real code by this point in the
rollout — the full documented MVP is buildable as specified.

## R4 — Cache invalidation needs a Vendor event that does not exist

**Decision**: Add `Modules\Vendor\App\Events\TenantVendorStatusChanged`
(additive), dispatched from `TenantVendorService::transition()` on every
status transition (approve / suspend / reject / reset-to-pending).
Storefront listens and flushes the affected tenant's composed-page cache.

**Evidence**:
- `documentation/modules/storefront.md` Marketplace scenarios:
  "vendor suspension purges cached pages containing their products
  (event-driven invalidation)."
- `Modules/Vendor/App/Services/TenantVendorService.php` — `suspend()`,
  `approve()`, `reject()`, `resetToPending()` all funnel through
  `transition()`, which mutates the row and dispatches **nothing**
  (verified by grep: the only `dispatch` in `Modules/Vendor/App/` is
  `ImportVendorsJob::dispatch`).

**Rationale**: A cache keyed only by `(tenant, locale, currency, page)`
with no invalidation hook would serve stale suspended-vendor content
until natural expiry — contradicting the doc and the constitution's
expectation that suspended content doesn't linger in a customer surface.
The event is additive (Vendor's behavior is unchanged); the listener is
in Storefront (Constitution Principle II — Vendor must not know
Storefront exists). The flush is **tenant-scoped** (flush tenant A's
cache never touches tenant B's), satisfying Principle I.

**Why flush the whole tenant and not "only pages containing that
vendor's products"**: a vendor→cache-key index is more state to keep
correct than it's worth, and a partial flush risks leaving a page that
*partially* contained the vendor's products still half-stale. A full
tenant re-warm on the rare event of a vendor suspension is cheap and
correct. (Edge case: a no-cache-yet tenant no-ops cleanly.)

## R5 — Home-page configuration needs storage

**Decision**: Add a nullable `home_config` JSON column to
`storefront_settings` storing the tenant admin's ordered home sections.

**Evidence**: Brief user story — "As a **tenant admin**, I want a
configurable home page (hero banners, featured categories/products), so
that merchandising doesn't need deploys." No storage for this exists
today.

**Shape** (small, well-defined for MVP):
```json
{
  "sections": [
    {"type": "banner_placement", "placement": "homepage_hero"},
    {"type": "featured_category", "category_id": 12, "limit": 8},
    {"type": "featured_products", "label": "Trending", "limit": 10},
    {"type": "featured_category", "category_id": 7, "limit": 4}
  ]
}
```
`StorefrontCompositionService::home()` reads it and resolves each
section to real content via the contracts in R3. A null/empty
`home_config` yields a default composition (banner placements + a small
featured-products rail), never an error. A full visual builder is out of
scope (front-end work); this ships the JSON schema + the composition
that consumes it.

## R6 — Default-page provisioning follows the Settings precedent

**Decision**: A `ProvisionDefaultPages` listener on
`eloquent.created: Modules\Tenant\App\Models\Tenant` seeds four default
draft `CmsPage`s + a default `NavigationMenu` through CMS's services.

**Evidence**:
- `documentation/modules/storefront.md` lines 163–171 require it.
- `Modules/Settings/App/Listener/ProvisionTenantSettings.php` is the
  canonical precedent: synchronous, `handle(string|Tenant $event, array
  $payload = [])`, swallow-and-`Log::error` on failure, registered in
  the module's own `EventServiceProvider` against
  `'eloquent.created: '.Tenant::class`.
- `Modules/Tenant/App/Models/Tenant.php` fires no custom events; the
  `TenantObserver` only fills `code` on `creating` — so downstream
  modules hook Eloquent's built-in `eloquent.created:` event (exactly
  what Settings does).
- `CmsPageService::createOne()` already forces `status = DRAFT` and
  strips `published_at`, so the seeded pages cannot go live by accident
  (REQ-043-001 invariant preserved).

**Rationale**: A buyer-facing storefront with no Terms / Privacy /
About / Contact is non-compliant on day one; the doc explicitly lists
these as pre-seeded. Seeding as `draft` lets the tenant admin review and
publish; idempotency (skip-if-slug-exists) makes re-runs safe.
