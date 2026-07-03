# Research — Pricing Module (Feature 017)

> Phase 0 output. Resolves every NEEDS CLARIFICATION and locks technical
> decisions referenced by `plan.md` and `data-model.md`.

## R1. Money arithmetic — bcmath, never float

**Decision**: All money math runs through PHP's `bcmath` extension with a fixed
scale of `2` (matching `DECIMAL(10,2)`). The `Money` value object accepts and
returns strings; internal operations use `bcadd`, `bcsub`, `bcmul`, `bcdiv`,
`bccomp`, `bcmul` with scale 2.

**Rationale**: Float contamination anywhere in the pipeline causes the exact
"cart total ≠ checkout total" failure pricing exists to prevent. bcmath is
already a typical Laravel dependency on Windows/Linux PHP builds and is listed
in tech-stack. Strings round-trip cleanly to/from `DECIMAL` columns via the
existing `decimal:2` cast.

**Alternatives considered**:
- `brick/math` (BigDecimal): more ergonomic API but adds a new dependency not
  in `composer.json`. Rejected to keep the dependency surface unchanged.
- Native float with rounding: rejected — the constitution's float-contamination
  rule forbids it.

**Scale note**: tax percentages may need 4 dp internally before rounding the
final line total to 2 dp. `TaxStage` computes at scale 4 then rounds to 2.

## R2. Currency resolution

**Decision**: `PriceContext->currency` is the resolved currency code (ISO 4217).
For MVP it defaults to the tenant's base currency (`tenants.currency_code`,
falling back to `config('app.currency', 'USD')`). Multi-currency conversion
(spec 015) is Out of Scope; the `CurrencyStage` is not part of the pipeline —
the currency is a label on `PriceQuote`, and amounts are stored in the tenant
base currency.

**Rationale**: Multi-currency (spec 015) is a later phase. Storing/returning
the currency code on every `Money` and `PriceQuote` makes future conversion a
non-breaking addition (a new `CurrencyStage` inserted before Tax).

**Cross-module read**: `Currency` model's `exchange_rate` is NOT consumed yet.

## R3. Tax inclusive vs exclusive

**Decision**: Tenant tax mode is resolved from `tenants.tax_mode`
(`'inclusive'` | `'exclusive'`, default `'exclusive'`). The `TaxStage`:
- **Exclusive** (default): `tax_amount = bcmul(taxable_total, rate, 4)` rounded
  to scale 2; `subtotal = gross - discount + tax`.
- **Inclusive**: solve backwards —
  `net = bcdiv(gross_after_discount, bcadd('1', rate, 4), 4)`;
  `tax_amount = gross_after_discount - net` (scale 2); `subtotal = gross`.

**Rationale**: Solves the open decision in `pricing.md` ("Tax-inclusive vs
tax-exclusive ... resolved in Pricing or Tax presentation layer?") in favor of
Pricing — because `PriceQuote` is what Cart/Order snapshot, the tax number
must be final here, not re-derived by a presentation layer.

**Tax rate source**: the active `Tax` row matching the tenant (`tenant_id`)
and optionally the product's tax class. Cross-module read of
`Modules\Tax\App\Models\Tax`.

## R4. Discount stacking matrix

**Decision**: Discounts compound in fixed pipeline order (flash sale →
promotion → coupon), each applied to the running gross. A non-stackable
discount suppresses later stages:

| Stage | Stackable? | Behavior |
|---|---|---|
| FlashSale | always applies if active and eligible | replaces base; recorded in source |
| Promotion | controlled by `promotions.is_stackable` | if false, suppresses Coupon stage |
| Coupon | controlled by `coupons.is_stackable` | if false and a promotion already applied, skipped |

If a stacked discount would push `gross_after_discount` below zero, it is
clamped to `'0.00'` and `source[]` records `clamp:below_zero`.

**Rationale**: Resolves the "coupon+flash-sale stacking rules ambiguity"
called out in `pricing.md` risks section. The matrix is explicit and testable.

**Open**: tenant-configurable stacking matrix is deferred (spec only encodes
the per-row `is_stackable` flag today).

## R5. Cache strategy for `forDisplay`

**Decision**: `forDisplay` is cached per
`price:display:{tenant}:{variant}:{currency}:{segment}:{qty}` with TTL 300s.
`forCart` is NEVER cached. Invalidation tags:
`price:display:{tenant}:{variant}` (cleared on `product_prices` write),
`price:display:{tenant}:flashsale` (cleared on FlashSale mutation — best-effort,
cross-module event listener), and a global `price:display:{tenant}` sweep on
price-list activation.

**Rationale**: Matches the `pricing.md` rule "Cache public catalog prices with
tenant, currency, segment, and promotion keys; invalidate on price-list,
flash-sale, or promotion changes." Cart totals are never cached because the
spec requires recalculation on every mutation.

**Cache backend**: Laravel's default cache store (`cache.default`, Redis in
prod). Uses `Cache::tags()` where supported, falls back to TTL-only on stores
without tagging (e.g. file).

## R6. Cross-module model reads (Decision #1 seam)

**Decision**: Stage classes import sibling-module Models directly:
- `FlashSaleStage` → `Modules\FlashSale\App\Models\FlashSale`,
  `FlashSaleProduct`
- `PromotionStage` → `Modules\Promotion\App\Models\Promotion`, `PromotionRule`,
  `PromotionReward`
- `CouponStage` → `Modules\Coupon\App\Models\Coupon`, `CouponProduct`,
  `CouponCategory`
- `BasePriceStage` → `Modules\PriceList\App\Models\PriceList`,
  `PriceListItem`, plus `Modules\Product\App\Models\ProductVariant`
- `TaxStage` → `Modules\Tax\App\Models\Tax`

All queries scoped by `tenant_id` from `PriceContext`.

**Rationale**: The dependency modules have Models only — no Services/Contracts
to delegate to (verified). Reading models is the only way to ship the full
pipeline now.

**Rework seam**: every Stage class docblock carries:
`@todo refactor when Modules\<X> ships <X>ResolverInterface — replace direct
model query with a contract call.` Each stage is isolated behind a single
public method (`__invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote`),
so swapping the internals later is mechanical.

## R7. `PriceQuote` immutability

**Decision**: `PriceQuote` is a readonly value object. Each stage returns a new
instance (with-meta + with-amounts helpers), never mutates the prior one. The
`snapshot()` method returns a plain array shape that Cart/Order persist:
`['unit_price','gross_amount','discount_amount','tax_amount','subtotal',
'currency','source' => [...]]`.

**Rationale**: Constitution + spec require order-item snapshots to never change
after placement. Readonly VO enforces this at the type level; the array shape
is what Order copies at checkout freeze.

## R8. Timezone handling for validity windows

**Decision**: `start_at` / `end_at` on `product_prices`, `flash_sales.starts_at`
etc. are stored as UTC timestamps. "Active now" comparisons convert the
evaluation time to the tenant's timezone (`tenants.timezone`, default
`config('app.timezone')`) before comparing to date-only windows where
applicable. Timestamp windows compare in UTC directly.

**Rationale**: Avoids the "flash sale ended at midnight in which timezone?"
ambiguity flagged in `pricing.md` risks.

## R9. Tenant unique key

**Decision**: `product_prices` gets a composite unique index on
`(variant_id, tenant_id, vendor_id, type, min_quantity)` to prevent duplicate
tier rows within a tenant. MySQL treats multiple NULL `vendor_id` values as
distinct, so the index correctly allows both tenant (null) and per-vendor
(non-null) tiers on the same variant.

**Rationale**: Enforces the per-tenant uniqueness rule (constitution Principle
I) at the DB level without a global unique constraint.

## R10. ACL surface per guard

**Decision**:
- `config/acl.php` (admin): empty — admin has no direct Pricing writes.
- `config/tenant_acl.php`: `pricing.product-prices.{index,show,store,update,destroy}`.
- `config/vendor_acl.php`: `pricing.product-prices.{index,show,store,update,destroy}`
  (all dual-scoped to `vendor_id` + `tenant_id`).

**Rationale**: Mirrors the TenantAdmin pattern (config-driven keys, no spatie).
Vendor keys duplicate tenant keys but live in `vendor_acl.php` so the
`vendorPermission:` middleware (when wired) reads from the right catalog.

## Open items deferred

- Price-change audit log row (old/new, actor, guard) — belongs in `AuditLog`
  module, deferred.
- MAP floor/ceiling on vendor prices — `pricing.md` Open Decision #1, deferred.
- Multi-currency conversion — spec 015.
- Property-based test framework (e.g. `orchestra/testbench` + generated
  inputs) — Phase 2 task; pipeline ordering test uses a parametric PHPUnit
  data provider for MVP.
