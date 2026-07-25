# Data Model: RecommendationEngine Module Implementation

## New Migrations

### `product_relations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | — |
| `product_id` | bigint unsigned (soft ref) | — |
| `related_product_id` | bigint unsigned (soft ref) | — |
| `type` | enum → **`ProductRelationType`** | similar/frequently_bought/curated |
| `score` | decimal | Nightly-job-computed; ignored for `curated` rows (always shown, subject to serve-time re-validation) |

Indexes: `(tenant_id, product_id, type)`.

### `recommendation_exclusions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | — |
| `product_id` | bigint unsigned (soft ref) | — |
| `scope` | enum → **`RecommendationExclusionScope`** | all/similar/fbt |

Indexes: `(tenant_id, product_id, scope)`.

## New Backed Enums

- **`ProductRelationType`**, **`RecommendationExclusionScope`** — with the standard helper set.

## New Contract (no additional schema)

### `RecommendationServiceInterface`

```php
forProduct(int $productId, int $tenantId): Collection          // related products, live-filtered (REQ-070-001)
recentlyViewed(int $tenantId, int $userId): Collection          // Redis-backed (REQ-070-002)
frequentlyBoughtTogether(int $productId, int $tenantId): array  // always {available: false} (REQ-070-004)
personalized(int $userId, int $tenantId): array                 // always {available: false} (REQ-070-004)
pin(int $productId, int $relatedProductId, int $tenantId): ProductRelation   // curated type (REQ-070-003)
exclude(int $productId, RecommendationExclusionScope $scope, int $tenantId): RecommendationExclusion
recordView(int $productId, int $tenantId, int $userId): void    // pushes to Redis (REQ-070-002)
```

## No New Table

Recently-viewed remains a Redis list
(`tenant:{tenantId}:user:{userId}:recently_viewed`), capped (e.g. 50
entries) with a 30-day TTL, per the doc's own design (research.md R4).

## State / Lifecycle

`ProductRelation` rows are replaced wholesale per tenant on each nightly
`RelatedProductsJob` run for `type = similar` (old rows for that tenant/type
deleted, new top-N written) — `curated` rows are managed independently by
Tenant Admin action, never touched by the nightly job.
