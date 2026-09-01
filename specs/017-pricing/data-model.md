# Data Model — Pricing Module (Feature 017)

> Phase 1 output. Aligns with `plan.md` Constitution Check and the 4 locked
> decisions in `spec.md`.

## Entities Overview

| Entity | Kind | Tenant-Scoped | Vendor-Scoped | Notes |
|---|---|---|---|---|
| `ProductPrice` | Eloquent Model | ✅ | optional (nullable `vendor_id`) | persisted tier price rows |
| `ProductPriceType` | Enum (int) | — | — | REGULAR=1, WHOLESALE=2, MEMBER=3 |
| `Money` | Value Object (DTO) | — | — | bcmath string amount + ISO currency |
| `PriceContext` | Value Object (DTO) | (carries tenant_id) | (carries vendor_id?) | pipeline input |
| `PriceQuote` | readonly Value Object (DTO) | — | — | pipeline output + snapshot source |

## `product_prices` table (rewrite of `2026_06_20_070000`)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | `$table->id()` |
| `variant_id` | bigint unsigned FK → `product_variants` | cascadeOnDelete |
| `tenant_id` | bigint unsigned FK → `tenants` | cascadeOnDelete |
| `vendor_id` | bigint unsigned FK → `vendors`, NULLABLE | nullOnDelete; null = tenant price, set = vendor price |
| `type` | **unsigned TINYINT**, default `1` | `ProductPriceType` enum class (not string) |
| `price` | decimal(10,2) | bcmath string |
| `min_quantity` | integer, default `1` | tier threshold |
| `start_at` | timestamp NULL | UTC (R8) |
| `end_at` | timestamp NULL | UTC (R8) |
| `created_at` / `updated_at` | timestamps | — |

**Indexes**:
- INDEX `product_prices_variant_id_index` (`variant_id`)
- INDEX `product_prices_tenant_id_index` (`tenant_id`)
- INDEX `product_prices_vendor_id_index` (`vendor_id`)
- UNIQUE `product_prices_tenant_variant_vendor_type_qty_unique`
  (`variant_id`, `tenant_id`, `vendor_id`, `type`, `min_quantity`) — R9

**Down**: `Schema::dropIfExists('product_prices')`.

## `ProductPriceType` enum

```php
enum ProductPriceType: int
{
    case REGULAR = 1;
    case WHOLESALE = 2;
    case MEMBER = 3;
}
```

With `label()`, `values()`, `labels()` methods mirroring
standard int-backed enum pattern. Labels localized via `pricing::app.product-price.type.*`.

## `ProductPrice` model (extended)

```php
class ProductPrice extends Model
{
    use Filterable, HasFactory;

    protected $fillable = [
        'variant_id', 'tenant_id', 'vendor_id', 'type',
        'price', 'min_quantity', 'start_at', 'end_at',
    ];

    protected $casts = [
        'type' => ProductPriceType::class,   // native enum cast
        'price' => 'decimal:2',
        'min_quantity' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function variant(): BelongsTo   // ProductVariant
    public function tenant(): BelongsTo
    public function vendor(): BelongsTo    // Vendor, nullable
}
```

## `Money` value object

```php
final readonly class Money
{
    public function __construct(public string $amount, public string $currency) {}

    public static function zero(string $currency): self;
    public function add(self $other): self;       // bcadd scale 2
    public function sub(self $other): self;       // bcsub scale 2
    public function mul(string $factor, int $scale = 2): self; // bcmul
    public function cmp(self $other): int;        // bccomp
    public function isNegative(): bool;
    public function clampToZero(): self;
}
```

Invariants: `amount` is a numeric string; both sides must share `currency` for
binary ops (throws `InvalidArgumentException` otherwise).

## `PriceContext` value object

```php
final readonly class PriceContext
{
    public function __construct(
        public int $tenantId,
        public ?int $userId = null,
        public ?int $vendorId = null,        // null = catalog/tenant context
        public ?int $userGroupId = null,     // for price-list segment resolution
        public string $currency = 'USD',     // tenant base currency (R2)
        public ?string $couponCode = null,
        public int $quantity = 1,
        public ?\DateTimeInterface $evaluatedAt = null, // default now UTC
        public string $channel = 'web',
    ) {}
}
```

Factory: `PriceContext::fromRequest(Request, int $tenantId, ?int $vendorId)`
extracts `quantity`, `coupon_code` (only trusted client inputs).

## `PriceQuote` value object (immutable)

```php
final readonly class PriceQuote
{
    public function __construct(
        public int $variantId,
        public Money $base,                  // stage 2 output
        public Money $gross,                 // post flash/promo/coupon, pre-tax
        public Money $discount,              // cumulative
        public Money $tax,
        public Money $subtotal,              // gross - discount + tax (exclusive) | gross (inclusive)
        public string $currency,
        public array $source = [],           // ['base'=>..., 'flash_sale'=>..., 'promotion'=>..., 'coupon'=>..., 'tax'=>...]
        public ?string $taxMode = null,      // 'inclusive' | 'exclusive'
    ) {}

    public function withAmounts(...): self;  // returns new instance
    public function withSource(string $stage, array $meta): self;
    public function snapshot(): array;       // immutable order-item shape
}
```

`snapshot()` shape:
```php
[
    'variant_id' => $this->variantId,
    'unit_price' => $this->base->amount,
    'gross_amount' => $this->gross->amount,
    'discount_amount' => $this->discount->amount,
    'tax_amount' => $this->tax->amount,
    'subtotal' => $this->subtotal->amount,
    'currency' => $this->currency,
    'tax_mode' => $this->taxMode,
    'source' => $this->source,
]
```

## `PriceResolverInterface` (service contract)

```php
interface PriceResolverInterface
{
    public function forDisplay(PriceContext $ctx, int $variantId): PriceQuote;
    public function forCart(PriceContext $ctx, int $variantId): PriceQuote;
}
```

Stage composition (PriceResolver):

```
validate tenant/vendor visibility (1)
  → BasePriceStage (2)
  → [forDisplay stops here for cacheable output, also runs FlashSaleStage per spec]
  → FlashSaleStage (3)
  → PromotionStage (4)        [forCart only]
  → CouponStage (5)           [forCart only]
  → TaxStage (6)              [forCart only]
```

> Note: spec REQ-017-001 defines `forDisplay` as base + price-list + active
> flash sale (steps 2–3); `forCart` runs the full 6-stage pipeline.

## Validation rules (Form Requests)

`StoreProductPriceRequest` (Tenant & Vendor):
- `variant_id` — required, exists:product_variants,id; on vendor surface must
  belong to a product whose `vendor_id` matches `auth()->id()`.
- `type` — required, in:`ProductPriceType::values()`.
- `price` — required, decimal, `>= 0` (negative rejected per spec).
- `min_quantity` — required, integer, `>= 1`.
- `start_at`, `end_at` — nullable, date, `end_at` after `start_at`.
- `vendor_id` — never accepted from the body (stripped by service).

`UpdateProductPriceRequest`: same rules, all optional.

`IndexProductPriceRequest`: `variantId`, `type`, `minQty`, `active` filters
only; `tenantId`/`vendorId` stripped from query (resolved by service).

## State transitions

`ProductPrice` has no status field — validity is governed by the
`(start_at, end_at)` window. "Active" = `now() BETWEEN start_at AND end_at`
(NULLs open-ended). No lifecycle enum required.
