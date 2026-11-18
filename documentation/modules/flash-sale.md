# FlashSale Module

The pricing quote includes the enrolled flash-sale product ID. Cart lines carry it into the immutable order line at placement. Order confirmation counts each attributed line at most once under a row lock. Historical lines without attribution are excluded. Sale prices use decimal strings from the resolver.


> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — fully functional across Admin (read/update), Tenant (CRUD + activate/end/cancel + product enrollment), and User (active storefront) surfaces, with scheduled activation/expiration, cache-busting listeners, and a `FlashSalePriceResolverInterface` consumed by Pricing's `FlashSaleStage`. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\FlashSale`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public (storefront requires resolvable tenant via authenticated guard or validated `X-Tenant-ID` header)
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P2 — build in the promotions phase; integrates into Product price resolution

## Responsibility

Manages time-limited promotional campaigns where specific product variants
are sold at a discounted price. Flash sales are schedule-bound, may have a
per-product stock limit, and are auto-activated/ended by scheduled jobs.
Flash sale pricing is applied server-side during price resolution at browse
time, cart time, and checkout via `FlashSalePriceResolverInterface`.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `FlashSale` | `flash_sales` | `tenant_id`, `status` (FlashSaleStatus backed enum), `starts_at`, `ends_at`, `image`; `name`, `slug`, `description` live on `flash_sale_translations` (Translatable) |
| `FlashSaleProduct` | `flash_sale_products` | `flash_sale_id`, `tenant_id`, `variant_id`, `sale_price`, `stock_limit`, `sold_count`, `is_active`. **No timestamps** (`$timestamps = false`). |
| `FlashSaleTranslation` | `flash_sale_translations` | `flash_sale_id`, `locale`, `name`, `slug`, `description`. No timestamps. |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `FlashSaleServiceInterface` | `FlashSaleService` (extends `BaseService`) |
| `FlashSaleProductServiceInterface` | `FlashSaleProductService` (standalone, no BaseService) |
| `FlashSalePriceResolverInterface` | `FlashSalePriceResolver` |

### Key Service Methods — FlashSaleService
- `list(array $filters): LengthAwarePaginator` (via BaseService)
- `createOne(array $data): FlashSale` (via BaseService)
- `updateOne(FlashSale $flashSale, array $data): FlashSale` (via BaseService)
- `findOneById(int $id): ?FlashSale` (via BaseService)
- `activate(FlashSale $flashSale): FlashSale` — race-safe (`DB::transaction` + `lockForUpdate`), fires `FlashSaleStarted` after commit
- `end(FlashSale $flashSale): FlashSale` — race-safe, fires `FlashSaleEnded` after commit
- `cancel(FlashSale $flashSale): FlashSale` — race-safe; fires `FlashSaleEnded` after commit only if was ACTIVE
- `activateScheduled(): void` — batch-activates DRAFT sales at `starts_at`, each row in its own transaction
- `endExpired(): void` — batch-ends ACTIVE sales past `ends_at`, each row in its own transaction

### Key Service Methods — FlashSaleProductService
- `getProductsByFlashSale(int $flashSaleId, ...): LengthAwarePaginator`
- `addProduct(FlashSale $flashSale, array $data): FlashSaleProduct` — checks duplicate + tenant-level variant ownership
- `removeProduct(FlashSale $flashSale, int $variantId): bool`
- `incrementSoldCount(int $flashSaleProductId, int $quantity): bool` — atomic conditional `UPDATE` enforcing `stock_limit`; null `stock_limit` = unlimited; returns false if `quantity < 1` or cap would be exceeded

### FlashSalePriceResolver
```php
FlashSalePriceResolver::resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice
```
Returns a `FlashSalePrice` DTO (`salePrice`, `flashSaleId`, `flashSaleProductId`) for the active, in-window, under-cap flash sale on a variant, or `null` if none applies. Used by `Pricing\FlashSaleStage` as the highest-priority pricing source.

**Note:** An ACTIVE sale must have both `starts_at` and `ends_at` set (non-null) to resolve a price. A sale with a null `starts_at` or `ends_at` resolves `null` — the resolver requires `starts_at <= evaluatedAt AND ends_at >= evaluatedAt`.

### FlashSalePrice DTO
```php
readonly class FlashSalePrice
{
    public function __construct(
        public float $salePrice,
        public int $flashSaleId,
        public int $flashSaleProductId,
    ) {}
}
```

## Business Rules

- A flash sale price must be less than the variant's regular price
- Only one active flash sale can apply to a variant at any moment
- `sold_count` is incremented atomically when an order is confirmed via the `IncrementFlashSaleSoldCount` listener reacting to the documented `OrderConfirmed` event contract. **This listener is currently inert** — `Modules/Order` does not yet emit `OrderConfirmed` (contract: `documentation/planning/10-events-jobs-queues.md`). End-to-end checkout re-verification / billing fallback is **blocked on the Order module**.
- When `sold_count >= stock_limit`, the resolver returns `null` and the sale price no longer applies for that variant
- `ActivateScheduledFlashSalesJob` runs every minute to start sales at `starts_at`
- `EndExpiredFlashSalesJob` runs every minute to end sales at `ends_at`
- Flash sale cache is busted when status changes (`BustFlashSaleStartedCache` / `BustFlashSaleEndedCache` listeners)
- Status transitions (activate/end/cancel) are race-safe — wrapped in `DB::transaction()` with `lockForUpdate()`, re-checking status after acquiring the lock; lifecycle events dispatched only after commit

## ACL Permission Keys

Keys use **kebab-case** `flash-sales.*` (not snake_case `flash_sales.*`).

### `config/acl.php` (Admin guard)

```
flash-sales.show
flash-sales.update
```

### `config/tenant_acl.php` (Tenant guard)

```
flash-sales.show
flash-sales.create
flash-sales.update
flash-sales.destroy
flash-sales.activate
flash-sales.end
flash-sales.cancel
```

## API Endpoints

The tenant API generates omitted flash sale slugs from the locale names on creation. A rename without a slug preserves the existing slug.

All endpoints are under a `v1` prefix.

```
// Admin surface (auth:admin-api)
GET              /api/admin/v1/flash-sales
GET|PUT          /api/admin/v1/flash-sales/{flashSale}

// Tenant admin surface (auth:tenant-api)
GET|POST         /api/tenant/v1/flash-sales
GET|PUT|DELETE   /api/tenant/v1/flash-sales/{flashSale}
POST             /api/tenant/v1/flash-sales/{flashSale}/activate
POST             /api/tenant/v1/flash-sales/{flashSale}/end
POST             /api/tenant/v1/flash-sales/{flashSale}/cancel
GET|POST         /api/tenant/v1/flash-sale/flash-sale-products?flashSaleId={id}
DELETE           /api/tenant/v1/flash-sale/flash-sale-products/{variant}?flashSaleId={id}

Note: There is NO update route for enrolled flash sale products (only index/store/destroy).

// User surface (public, requires resolvable tenant)
GET              /api/user/v1/flash-sales/active
```

## Flash Sale Status Lifecycle

```
draft → active   (manual or scheduled job at starts_at)
active → ended   (manual or scheduled job at ends_at)
active → cancelled
draft  → cancelled
```

Status transitions are race-safe (DB::transaction + lockForUpdate).

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ActivateScheduledFlashSalesJob` | Every minute | Start flash sales at `starts_at` (each row in its own transaction) |
| `EndExpiredFlashSalesJob` | Every minute | End flash sales at `ends_at` (each row in its own transaction) |

## Events

| Event | Fired When | Listener Action |
|---|---|---|
| `FlashSaleStarted` | Sale activated (after commit) | Bust cache (push notification stub for future) |
| `FlashSaleEnded` | Sale ended/expired or cancelled from active (after commit) | Bust cache (reporting/notification stub for future) |

### Order Confirmation Listener (inert until Order ships)

| Listener | Registered Against | Purpose |
|---|---|---|
| `IncrementFlashSaleSoldCount` | `Modules\Order\App\Events\OrderConfirmed` (string FQCN, class does not exist yet) | Re-resolves flash sale eligibility and atomically increments `sold_count` per line item |

**Known limitation:** `order_items` has no `flash_sale_product_id` snapshot column. The listener re-resolves eligibility by `variant_id` + `tenant_id` and compares the resolved `salePrice` to `item->unit_price` as a heuristic. This can miss when a variant's regular price equals the sale price, or when the sale changed between placement and confirmation. The correct fix — snapshotting `flash_sale_product_id` on `order_items` at placement — is **Order's schema and Order's spec**.

## Database Tables

### `flash_sales`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `status` | tinyint unsigned | default `1` (DRAFT); backed by `FlashSaleStatus: int` enum |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `image` | varchar | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

**Note:** `name`, `slug`, `description` are **not** columns on this table — they live on `flash_sale_translations` (the model uses `astrotomic/laravel-translatable`).

Indexes: `INDEX(tenant_id, status)`

---

### `flash_sale_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `flash_sale_id` | bigint unsigned | FK → flash_sales, cascade |
| `locale` | varchar(10) | indexed |
| `name` | varchar | — |
| `slug` | varchar | indexed |
| `description` | text | nullable |

Unique: `(flash_sale_id, locale, slug)`. Index on `slug`.

---

### `flash_sale_products`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `flash_sale_id` | bigint unsigned | FK → flash_sales, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `sale_price` | decimal(10,2) | — |
| `stock_limit` | integer | nullable (null = unlimited) |
| `sold_count` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |

**No timestamps** — the model sets `$timestamps = false`.

Unique: `(flash_sale_id, variant_id)`. Indexes: `INDEX(tenant_id, flash_sale_id)`

---

## Clarifications

### Session 2026-07-04

- Q: Should Vendor Admin endpoints be implemented in this phase? → A: Deferred — implement Admin + Tenant + User surfaces only; Vendor directory stubs left in place pending `auth:vendor-api` guard module.
- Q: Should `FlashSalePriceResolverInterface` / `FlashSalePriceResolver` be created in the FlashSale module, or is the existing `FlashSaleStage` in Pricing sufficient? → A: Create `FlashSalePriceResolverInterface` + `FlashSalePriceResolver` in FlashSale module; refactor `FlashSaleStage` to inject and delegate to it.
- Q: Where should `ActivateScheduledFlashSalesJob` and `EndExpiredFlashSalesJob` be registered? → A: Register both in `FlashSaleServiceProvider::boot()` via the `Schedule` contract (module-local, not in `Kernel.php`).
- Q: Should `FlashSaleStarted` / `FlashSaleEnded` event listeners include full push notification wiring? → A: Listeners bust cache only; push notification call is a stub/comment for future Notification module wiring.
- Q: How should Admin vs Tenant ACL permission keys be structured? → A: Two separate config files — `config/acl.php` for admin RBAC (`flash-sales.show`, `flash-sales.update`) and `config/tenant_acl.php` for tenant RBAC (full set: `show`, `create`, `update`, `destroy`, `activate`, `end`, `cancel`).

## Implementation Decisions

- `status` field on `flash_sales` is stored as `tinyInteger` (not DB enum); backed enum `FlashSaleStatus: int` with cases 1=DRAFT, 2=ACTIVE, 3=ENDED, 4=CANCELLED. Exposes standard helpers: `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`, `label()`, `values()`, `labels()`.
- `is_active` on `flash_sale_products` remains `tinyInteger unsigned` (boolean 0/1); no separate enum class needed.
- Vendor Admin surface (`auth:vendor-api`) is out of scope — `vendor-api.php` is an intentionally empty stub.

## Dependencies

`Core`, `Tenant`, `Product`, `Notification` (stub), `Pricing` (consumes `FlashSalePriceResolverInterface`), `Order` (listener waits for `OrderConfirmed` event)

## Tests

Feature tests are written under `Modules/FlashSale/tests/Feature/` covering stock caps, transition locking, tenant scoping, storefront tenant resolution, and CRUD. Registered as the `FlashSale` testsuite in `phpunit.xml`. **Tests were written but not executed** during the 040-flash-sale-audit session per human direction.

## Open Items

- **Order integration:** `IncrementFlashSaleSoldCount` listener is inert until `Modules/Order` emits `OrderConfirmed`. End-to-end checkout billing fallback is blocked on Order.
- **`order_items.flash_sale_product_id` snapshot:** The listener uses a price-match heuristic because `order_items` lacks a flash sale reference column. The correct fix is Order's schema/spec.
- **Open-ended sales:** An ACTIVE sale with null `starts_at` or `ends_at` resolves no price (the resolver requires both timestamps). This is by design for now — changing it would alter pricing semantics.
- **Cache-busting listeners:** `BustFlashSaleStartedCache` and `BustFlashSaleEndedCache` contain TODO stubs for actual cache invalidation.

---

## FlashSale — Business Feature Brief

### Problem & outcome

Time-boxed price overrides with limited quantities drive urgency — and race conditions. Outcome: tenant-scoped campaigns with per-variant sale prices and stock caps, winning the PriceResolver priority (flash → tier → regular), with atomic sale-stock decrement.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Campaign CRUD, variant enrollment, caps | Own tenant |
| Vendor Admin | `auth:vendor-api` | **None** (routes stubbed, intentionally inert) | N/A |
| User | public (resolvable tenant) | Sees sale price + remaining qty | One tenant |

**MVP stories:** tenant runs "24h, 100 units at −40%" — acceptance: unit 101 pays regular price (atomic `UPDATE ... WHERE sold < cap`); price at checkout re-verifies the campaign is still live; expiry mid-cart surfaces explicitly (Cart issues[]).

**Marketplace scenarios:** vendor enrollment needs tenant approval when campaign is tenant-funded; commission uses the sale price as gross (confirm with Commission).

**KPIs / risks / open decisions:** sell-through rate, cache stampede at start (pre-warm, staggered TTLs), clock skew on countdowns (server time authoritative). Open: who funds the discount when vendors enroll — vendor, tenant, or split?

## Tenancy Ownership (Feature 077)

Flash sales and their product rows are `T`; translations are `P→T`. Activation and expiry are fan-out tenant jobs.
