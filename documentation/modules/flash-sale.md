# FlashSale Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\FlashSale`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — build in the promotions phase; integrates into Product price resolution

## Responsibility

Manages time-limited promotional campaigns where specific product variants
are sold at a discounted price. Flash sales are schedule-bound, may have a
per-product stock limit, and are auto-activated/ended by scheduled jobs.
Flash sale pricing is applied server-side during price resolution at browse
time, cart time, and checkout.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `FlashSale` | `flash_sales` | `tenant_id`, `name`, `description`, `status` (draft\|active\|ended\|cancelled), `starts_at`, `ends_at`, `banner_image` |
| `FlashSaleProduct` | `flash_sale_products` | `flash_sale_id`, `tenant_id`, `variant_id`, `sale_price`, `stock_limit`, `sold_count`, `is_active` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `FlashSaleServiceInterface` | `FlashSaleService` |
| `FlashSalePriceResolverInterface` | `FlashSalePriceResolver` |

### Key Service Methods
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): FlashSale`
- `update(FlashSale $flashSale, array $data): FlashSale`
- `activate(FlashSale $flashSale): FlashSale` — manual or via scheduled job
- `end(FlashSale $flashSale): FlashSale` — manual or via scheduled job
- `cancel(FlashSale $flashSale): FlashSale`

### FlashSalePriceResolver
```php
FlashSalePriceResolver::resolve(int $variantId, int $tenantId): ?float
```
Returns the active flash sale price for a variant, or `null` if no active sale applies.
Used by Product, Cart, and Checkout services as the first step in price resolution.

## Business Rules

- A flash sale price must be less than the variant's regular price
- Only one active flash sale can apply to a variant at any moment
- `sold_count` is incremented atomically when an order is confirmed
- When `sold_count >= stock_limit`, sale price no longer applies for that variant
- `ActivateScheduledFlashSalesJob` runs every minute to start sales at `starts_at`
- `EndExpiredFlashSalesJob` runs every minute to end sales at `ends_at`
- Flash sale cache is busted when status changes

## ACL Permission Keys

### `config/acl.php` (Admin guard)

```
flash_sales.show
flash_sales.update
```

### `config/tenant_acl.php` (Tenant guard)

```
flash_sales.show
flash_sales.create
flash_sales.update
flash_sales.destroy
flash_sales.activate
flash_sales.end
flash_sales.cancel
```

## API Endpoints

```
// Admin surface
GET              /api/admin/flash-sales
GET|PUT          /api/admin/flash-sales/{flashSale}

// Tenant admin surface
GET|POST         /api/tenant/flash-sales
GET|PUT|DELETE   /api/tenant/flash-sales/{flashSale}
POST             /api/tenant/flash-sales/{flashSale}/activate
POST             /api/tenant/flash-sales/{flashSale}/end
POST             /api/tenant/flash-sales/{flashSale}/cancel
GET|POST         /api/tenant/flash-sales/{flashSale}/products
DELETE           /api/tenant/flash-sales/{flashSale}/products/{variant}

// Public surface
GET              /api/user/flash-sales/active    (active sale + discounted products)
```

## Flash Sale Status Lifecycle

```
draft → active   (manual or scheduled job at starts_at)
active → ended   (manual or scheduled job at ends_at)
active → cancelled
draft  → cancelled
```

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ActivateScheduledFlashSalesJob` | Every minute | Start flash sales at `starts_at` |
| `EndExpiredFlashSalesJob` | Every minute | End flash sales at `ends_at` |

## Events

| Event | Fired When | Listener Action |
|---|---|---|
| `FlashSaleStarted` | Sale activated | Bust cache, notify subscribed Users (push) |
| `FlashSaleEnded` | Sale ended/expired | Bust cache, update sold_count reporting |

## Database Tables

### `flash_sales`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `description` | text | nullable |
| `status` | enum(draft, active, ended, cancelled) | default `draft` |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `image` | varchar | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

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

Unique: `(flash_sale_id, locale, slug)`

---

### `flash_sale_products`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `flash_sale_id` | bigint unsigned | FK → flash_sales, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `variant_id` | bigint unsigned | soft ref (no FK) |
| `sale_price` | decimal(10,2) | — |
| `stock_limit` | integer | nullable |
| `sold_count` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |

Unique: `(flash_sale_id, variant_id)`. Indexes: `INDEX(tenant_id, flash_sale_id)`

---

## Clarifications

### Session 2026-07-04

- Q: Should Vendor Admin endpoints be implemented in this phase? → A: Deferred — implement Admin + Tenant + User surfaces only; Vendor directory stubs left in place pending `auth:vendor-api` guard module.
- Q: Should `FlashSalePriceResolverInterface` / `FlashSalePriceResolver` be created in the FlashSale module, or is the existing `FlashSaleStage` in Pricing sufficient? → A: Create `FlashSalePriceResolverInterface` + `FlashSalePriceResolver` in FlashSale module; refactor `FlashSaleStage` to inject and delegate to it.
- Q: Where should `ActivateScheduledFlashSalesJob` and `EndExpiredFlashSalesJob` be registered? → A: Register both in `FlashSaleServiceProvider::boot()` via the `Schedule` contract (module-local, not in `Kernel.php`).
- Q: Should `FlashSaleStarted` / `FlashSaleEnded` event listeners include full push notification wiring? → A: Listeners bust cache only; push notification call is a stub/comment for future Notification module wiring.
- Q: How should Admin vs Tenant ACL permission keys be structured? → A: Two separate config files — `config/acl.php` for admin RBAC (`flash_sales.show`, `flash_sales.update`) and `config/tenant_acl.php` for tenant RBAC (full set: `show`, `create`, `update`, `destroy`, `activate`, `end`, `cancel`).

## Implementation Decisions

- `status` field on `flash_sales` is stored as `tinyInteger` (not DB enum); backed enum `FlashSaleStatus: int` with cases 1=DRAFT, 2=ACTIVE, 3=ENDED, 4=CANCELLED.
- `is_active` on `flash_sale_products` remains `tinyInteger unsigned` (boolean 0/1); no separate enum class needed.
- A `flash_sale_translations` migration must be created alongside the existing `flash_sales` and `flash_sale_products` migrations.
- Vendor Admin surface (`auth:vendor-api`) is out of scope for this phase.

## Dependencies

`Core`, `Tenant`, `Product`, `Notification`

---

## FlashSale — Business Feature Brief

### Problem & outcome

Time-boxed price overrides with limited quantities drive urgency — and race conditions. Outcome: tenant-scoped campaigns with per-variant sale prices and stock caps, winning the PriceResolver priority (flash → tier → regular), with atomic sale-stock decrement.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Campaign CRUD, variant enrollment, caps | Own tenant |
| Vendor Admin | `auth:vendor-api` | Enroll own products into open tenant campaigns (per policy) | Own vendor + current tenant |
| User | public | Sees sale price + countdown + remaining qty | One tenant |

**MVP stories:** tenant runs "24h, 100 units at −40%" — acceptance: unit 101 pays regular price (atomic `UPDATE ... WHERE sold < cap`); price at checkout re-verifies the campaign is still live; expiry mid-cart surfaces explicitly (Cart issues[]).

**Marketplace scenarios:** vendor enrollment needs tenant approval when campaign is tenant-funded; commission uses the sale price as gross (confirm with Commission).

**KPIs / risks / open decisions:** sell-through rate, cache stampede at start (pre-warm, staggered TTLs), clock skew on countdowns (server time authoritative). Open: who funds the discount when vendors enroll — vendor, tenant, or split?
