# Data Model: RecommendationEngine Module Implementation

> All enum columns are `tinyInteger` (Constitution Principle III — never
> database-native `enum`). First valid enum value is `1`; `0` is never an enum
> value. Booleans use `tinyInteger` restricted to 0/1. Money is `DECIMAL`.
> Every migration has a working `down()`.

## New Migrations

### `product_relations`

Product-to-product relations: nightly-computed (`similar`,
`frequently_bought`) or tenant-curated (`curated`, `bestseller` fallback rows
are not stored here — see `recommendation_rankings`).

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascadeOnDelete |
| `product_id` | bigint unsigned | subject product (soft ref; products has no FK back) |
| `related_product_id` | bigint unsigned | recommended product (soft ref) |
| `type` | tinyInteger → **`ProductRelationType`** | `similar`, `frequently_bought`, `curated` |
| `score` | decimal(8,4), default 0 | similarity/co-occurrence score; ignored/`1.0` for `curated` |
| `placement` | tinyInteger, nullable → **`RecommendationPlacement`** | for `curated` rows: where the pin applies |
| `sort_order` | integer, default 0 | manual ordering for curated pins |
| `created_at` / `updated_at` | timestamps | — |

Indexes:
- `unique (tenant_id, product_id, related_product_id, type)` — one edge per type per tenant
- `index (tenant_id, product_id, type)` — serving `forProduct()`
- `index (tenant_id, type, score)` — nightly replacement + top-N slicing

### `recommendation_exclusions`

Tenant-curated opt-outs.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascadeOnDelete |
| `product_id` | bigint unsigned | excluded product (soft ref) |
| `scope` | tinyInteger → **`RecommendationExclusionScope`** | `all`, `similar`, `fbt`, `personalized`, `trending` |
| `created_at` / `updated_at` | timestamps | — |

Indexes:
- `unique (tenant_id, product_id, scope)` — one exclusion per scope per tenant
- `index (tenant_id, scope)` — fast scope-filtering at serve time

### `recommendation_rankings`

Tenant-global ordered lists that are **not** product→product: `trending`
(global per tenant) and `bestseller` (per category, used for cold-start
fallback). One row per (rail, scope_key, product).

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascadeOnDelete |
| `rail` | tinyInteger → **`RecommendationRail`** | `trending`, `bestseller` |
| `scope_key` | string(64), nullable | for `bestseller`: the category id; `null` for `trending` |
| `product_id` | bigint unsigned | ranked product (soft ref) |
| `score` | decimal(10,4), default 0 | sales-volume / sales-velocity value |
| `rank` | integer unsigned | 1-based position within (tenant, rail, scope_key) |
| `generated_at` | timestamp | when the producing job last wrote this row |
| `created_at` / `updated_at` | timestamps | — |

Indexes:
- `unique (tenant_id, rail, scope_key, product_id)`
- `index (tenant_id, rail, scope_key, rank)` — ordered top-N reads
- `index (tenant_id, rail, rank)`

### `recommendation_metrics`

Daily impression/click rollup powering the tenant performance endpoint.
Written only by the queued beacon job (`RecordRecommendationImpressionJob`),
never synchronously in the serve path.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascadeOnDelete |
| `rail` | tinyInteger → **`RecommendationRail`** | which rail was shown/clicked |
| `product_id` | bigint unsigned | shown/clicked product (soft ref) |
| `day` | date | the UTC day being aggregated |
| `impressions` | integer unsigned, default 0 | impressions that day |
| `clicks` | integer unsigned, default 0 | clicks that day |
| `created_at` / `updated_at` | timestamps | — |

Indexes:
- `unique (tenant_id, rail, product_id, day)` — single-row upsert per beacon
- `index (tenant_id, rail, day)` — performance report queries

## New Backed Enums (4)

All native PHP 8.1+ backed enums (`int`), each re-declaring the standard
helper set verbatim from `Modules/Order/App/Enums/OrderStatus.php`
(`label()`, `getValues()`, `getNames()`, `toArray()`, `isValidValue()`,
`isValidName()`). No trait is shared — replication is the project convention.

- **`ProductRelationType`** — `SIMILAR=1`, `FREQUENTLY_BOUGHT=2`, `CURATED=3`
- **`RecommendationExclusionScope`** — `ALL=1`, `SIMILAR=2`, `FBT=3`, `PERSONALIZED=4`, `TRENDING=5`
- **`RecommendationPlacement`** — `PRODUCT_PAGE=1`, `CART_PAGE=2`, `HOMEPAGE=3`, `CHECKOUT_PAGE=4`
- **`RecommendationRail`** — `RELATED=1`, `FREQUENTLY_BOUGHT=2`, `RECENTLY_VIEWED=3`, `PERSONALIZED=4`, `TRENDING=5`, `BESTSELLER=6`

## New Contract (no schema of its own)

### `RecommendationServiceInterface` (extends `BaseServiceInterface`)

```php
// Browse rails — all live-filtered + exclusion-applied at serve time
forProduct(int $productId, int $tenantId, ?RecommendationPlacement $placement = null): Collection;
frequentlyBoughtTogether(int $productId, int $tenantId): Collection;
trending(int $tenantId, int $limit = 10): Collection;
recentlyViewed(int $tenantId, int $userId, ?string $sessionId = null): Collection;
personalized(int $userId, int $tenantId, int $limit = 10): Collection;
bestsellersForCategory(int $tenantId, int $categoryId, int $limit = 10): Collection;

// Telemetry — queued, never sync in serve path
recordView(int $productId, int $tenantId, ?int $userId, ?string $sessionId): void;
recordImpression(int $productId, int $tenantId, RecommendationRail $rail): void;

// Tenant curation — overrides computed scores; pins still live-filtered
pin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null, int $sortOrder = 0): ProductRelation;
unpin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null): void;
exclude(int $productId, RecommendationExclusionScope $scope, int $tenantId): RecommendationExclusion;
removeExclusion(int $productId, RecommendationExclusionScope $scope, int $tenantId): void;
listExclusions(int $tenantId): Collection;
performance(int $tenantId, ?RecommendationRail $rail = null, ?int $days = 30): array;
```

### `StockResolverInterface` (optional port — bound only if Inventory provides an impl)

```php
namespace Modules\RecommendationEngine\App\Contracts;

interface StockResolverInterface
{
    /** Return the on-hand qty for the product in this tenant, or null if unknown. */
    public function availableQuantity(int $productId, int $tenantId): ?int;

    /** Whether backorders are allowed for the product in this tenant. */
    public function allowsBackorder(int $productId, int $tenantId): bool;
}
```

Bound in `RecommendationEngineServiceProvider` inside a
`try { $this->app->bind(StockResolverInterface::class, ...) } catch (BindingResolutionException) {}`
guard, mirroring `OrderServiceProvider`'s optional-contract pattern. If
unbound, the stock leg of eligibility is skipped (publishability still
applies — research.md R7).

## No New Table: Recently Viewed

Recently-viewed remains a Redis list (research.md R5):

- Authenticated: `tenant:{tenantId}:user:{userId}:recently_viewed`
- Guest: `tenant:{tenantId}:guest:{sessionId}:recently_viewed`

Capped (configurable, default 50), deduped (LPUSH after LREM of any existing
entry), 30-day TTL refreshed on each push. No DB persistence.

## State / Lifecycle

- `product_relations` rows of `type = similar` are **replaced wholesale** per
  tenant on each `RelatedProductsJob` run (delete old tenant/type rows, write
  new top-N). Same for `type = frequently_bought` under
  `FrequentlyBoughtTogetherJob`. `type = curated` rows are managed by tenant
  action and **never touched** by nightly jobs.
- `recommendation_rankings` rows are replaced per `(tenant, rail, scope_key)`
  on each `TrendingJob` / `BestsellersJob` run.
- `recommendation_metrics` is append/upsert-only (single-row upsert per
  `(tenant, rail, product_id, day)` from the queued beacon job).

## Source Tables Read (read-only, never written by this module)

| Table | Owner module | Read for |
|---|---|---|
| `products`, `product_variants`, `product_category`, `product_variant_attributes`, `attribute_values` | Product | content similarity; eligibility via `Product::published` |
| `orders`, `order_items` | Order | FBT co-occurrence, trending velocity, bestseller volume, personalized taste profile |
| `vendors`, `tenant_vendors` | Vendor | two-layer vendor gating (R6) |
| `wishlists`, `wishlist_items` | Wishlist | optional interest signal (future; not required this pass) |
| Stock | Inventory (via `StockResolverInterface`) | in-stock/backorder eligibility (R7) |
