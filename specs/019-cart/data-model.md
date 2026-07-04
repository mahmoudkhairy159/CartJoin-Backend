# Data Model — Cart Module (Feature 019)

> Verified against the existing migrations
> `Modules/Cart/Database/migrations/2026_06_20_160000_create_carts_table.php`
> and `..._160100_create_cart_items_table.php`. **No schema change required.**

## `carts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned FK→tenants cascade | resolved context, never body |
| `user_id` | bigint unsigned FK→users cascade | NOT NULL — no guest carts |
| `coupon_id` | bigint unsigned nullable | FK to coupons when Coupon ships |
| `coupon_code` | varchar nullable | snapshot of applied code |
| `coupon_discount` | decimal(10,2) default 0 | coupon-only discount portion |
| `currency_id` | bigint unsigned FK→currencies restrict | resolved from tenant default |
| `subtotal` | decimal(10,2) default 0 | Σ line_total, server-computed |
| `discount_total` | decimal(10,2) default 0 | flash+promo+coupon, server-computed |
| `tax_total` | decimal(10,2) default 0 | server-computed |
| `shipping_total` | decimal(10,2) default 0 | 0 until method selected |
| `grand_total` | decimal(10,2) default 0 | subtotal − discount + tax + shipping |
| `expires_at` | timestamp nullable | now()+expiry_days; refreshed on mutation |
| `created_at` / `updated_at` | timestamp | — |

**Indexes**: `INDEX(tenant_id, user_id)`.

**Model casts** (existing): all money → `decimal:2`; `expires_at` → `datetime`.

### Relations

- `tenant(): BelongsTo` → `Modules\Tenant\App\Models\Tenant`
- `user(): BelongsTo` → `Modules\User\App\Models\User`
- `items(): HasMany` → `CartItem` on `cart_id`, ordered `created_at desc`
- `coupon(): BelongsTo` → `Modules\Coupon\App\Models\Coupon` (nullable; soft ref — Coupon not yet bound)

### Scopes

- `scopeActive($query)`: `where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))`
- `scopeExpired($query)`: `whereNotNull('expires_at')->where('expires_at', '<=', now())`

---

## `cart_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `cart_id` | bigint unsigned FK→carts cascade | — |
| `tenant_id` | bigint unsigned FK→tenants cascade | defense-in-depth scoping |
| `variant_id` | bigint unsigned | soft ref to ProductVariant |
| `quantity` | integer default 1 | positive; 0 ⇒ remove via update flow |
| `unit_price` | decimal(10,2) default 0 | snapshot from PriceResolver.base |
| `unit_discount` | decimal(10,2) default 0 | snapshot from PriceResolver.discount / qty |
| `tax_amount` | decimal(10,2) default 0 | snapshot from PriceResolver.tax / qty |
| `line_total` | decimal(10,2) default 0 | PriceResolver.subtotal (qty-aware) |
| `created_at` / `updated_at` | timestamp | — |

**Constraints**: `UNIQUE(cart_id, variant_id)`; `INDEX(tenant_id, variant_id)`.

**Model casts** (existing): `quantity` → `integer`; all money → `decimal:2`.

### Relations

- `cart(): BelongsTo` → `Cart`
- `tenant(): BelongsTo` → `Tenant`
- `variant(): BelongsTo` → `Modules\Product\App\Models\ProductVariant` (soft ref, no FK constraint; null when deleted)

### Methods

- `isAvailable(): bool` — `variant !== null && variant.is_active && variant.product !== null && variant.product.is_active`
- `issues(): array<string>` — `['variant-inactive']` if variant inactive, `['variant-deleted']` if variant null; both can appear

---

## Index/Constraint adequacy

| Query path | Index used | Adequate? |
|---|---|---|
| `where tenant_id, user_id` (active cart lookup) | `INDEX(tenant_id, user_id)` | ✅ |
| `where cart_id, variant_id` (line upsert) | `UNIQUE(cart_id, variant_id)` | ✅ (also a uniqueness guard) |
| `where tenant_id, variant_id` (cross-tenant defense check) | `INDEX(tenant_id, variant_id)` | ✅ |

No additional indexes required for MVP.

---

## Why no migration in this feature

Both tables already exist, are additive (separate `up()`/`down()`), use the
required FK conventions, and carry the columns the spec needs. Adding a
migration would be a no-op. If a future feature needs a `cart_status` or
`session_id` column, it will ship its own `add_*_to_carts_table` migration.
