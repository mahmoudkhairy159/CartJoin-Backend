# Research — Cart Module (Feature 019)

> Phase 0 output. Resolves every "needs clarification" surfaced during
> planning. Each decision is binding for `/speckit-tasks`.

## R1 — Tenant resolution source

**Decision**: Tenant is resolved from the `X-Tenant-Id` header, with a
documented fallback to a `tenant_id` query string (mirrors the Wishlist
controller pattern). `tenant_id` is **never** read from the request body.

**Rationale**: Constitution Principle I; identical to Wishlist's resolved
context approach. The fallback exists only for non-browser clients that
cannot set headers; it is still server-resolved, not buyer-supplied.

**Alternatives considered**:
- Subdomain-based resolution (deferred until Feature 001's stancl/tenancy
  migration ships tenant-resolution middleware).
- Trusted JWT claim (would couple Cart to a tenant claim that isn't yet
  standardized across guards).

## R2 — Active-cart resolution

**Decision**: `Cart::firstOrCreate(['tenant_id' => $tenantId, 'user_id' => $userId], [...defaults])`
gated by `whereNull('expires_at')->orWhere('expires_at', '>', now())`. A
buyer has at most one active cart per `(tenant, user)`.

**Rationale**: Matches REQ-019-001. The unique path is the
`(tenant_id, user_id)` index plus the expiry predicate; an expired cart is
not "active" and is reset on next read (see R7).

**Alternatives considered**:
- A separate `is_active` boolean — redundant with `expires_at`.
- Multiple carts per buyer — explicitly out of scope.

**Race condition**: two concurrent first-or-create calls could race. The
existing `(tenant_id, user_id)` index is non-unique, so we wrap
firstOrCreate in a `DB::transaction` with `lockForUpdate` on the lookup
select. Worst case (race lost) the duplicate is collapsed by re-reading;
the unique `(cart_id, variant_id)` constraint on items prevents line
duplication regardless.

## R3 — Price resolution integration

**Decision**: Every cart mutation and every GET calls
`PriceResolverInterface::forCart(PriceContext $ctx, int $variantId)` per
distinct variant in the cart, then:

```
cart_item.unit_price = quote.base.amount        // snapshot
cart_item.unit_discount = quote.discount.amount
cart_item.tax_amount = quote.tax.amount
cart_item.line_total = quote.subtotal.amount    // post-stage, per-unit × qty handled by resolver? NO
```

Because `PriceQuote` is **per-unit** for base/discount/tax and `subtotal` is
also per-unit (resolver multiplies internally by `ctx.quantity`), Cart
passes `quantity` into `PriceContext` so the resolver's `subtotal` already
reflects `qty`. `line_total` = `quote.subtotal.amount`. Cart totals are then:

```
cart.subtotal       = Σ cart_item.line_total  (which equals Σ base × qty)
cart.discount_total = Σ (quote.discount × qty)  + cart.coupon_discount
cart.tax_total      = Σ (quote.tax × qty)
cart.shipping_total = stored separately (selected method rate, 0 if none)
cart.grand_total    = subtotal - discount_total + tax_total + shipping_total
```

**Rationale**: Pricing is the single source of truth (REQ-019-009). Cart
never does money math outside the `Money` DTO + bcmath; aggregation uses
`bcadd` at scale 2. The Promotion/Coupon/Tax stages all run inside the
resolver, so Cart does not re-implement them.

**Alternatives considered**:
- Cart calling each Pricing stage directly — violates the resolver's
  encapsulation and risks double-applying coupons.
- Storing only snapshots and recomputing only at checkout — rejected by
  REQ-019-009 (every mutation recalculates).

**Open detail**: confirm `PriceQuote.subtotal` is per-unit or
per-(unit×qty). Reading the DTO: `snapshot()` returns the same fields the
resolver populated; the `TaxStage` and `CouponStage` are stage-implemented.
Per the resolver's design comment ("Cart/checkout quote: full 6-stage
pipeline"), `quantity` flows via `PriceContext` and stages that care about
qty multiply accordingly. **Implementation will pass `quantity` into the
context and treat `quote.subtotal` as the line subtotal (already qty-aware);
`unit_*` fields are derived by dividing by qty for the snapshot only.**

## R4 — CartServiceInterface shape (extend existing port)

**Decision**: The existing `Modules\Cart\App\Contracts\CartServiceInterface`
(used by Wishlist) is extended with the full surface. The Wishlist port
methods (`getOrCreateForUser`, `addItem`) keep their signatures; new methods
are added.

```php
interface CartServiceInterface
{
    // Existing (Wishlist port) — signatures unchanged
    public function getOrCreateForUser(int $userId, int $tenantId): Cart;
    public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed;

    // New — typed to CartItem now that the module ships the model
    public function list(Cart $cart): Cart;
    public function updateItem(CartItem $item, int $qty): CartItem;
    public function removeItem(CartItem $item): bool;
    public function applyCoupon(Cart $cart, string $code): Cart;
    public function removeCoupon(Cart $cart): Cart;
    public function estimateShipping(Cart $cart, array $address): array;
    public function recalculate(Cart $cart): Cart;
    public function validate(Cart $cart): CartValidationResult;
}
```

**Back-compat note**: `addItem` keeps `mixed` return for Wishlist source-
compat; the Cart-internal controller path uses the known `CartItem` type
and casts accordingly. (Wishlist only needs the call to succeed; it does
not inspect the return.)

**Rationale**: Single concrete service; Wishlist already depends on this
exact interface name so extending it is non-breaking.

## R5 — Coupon / Shipping lazy ports

**Decision**: Two new port interfaces in `Modules/Cart/App/Contracts/`:

```php
interface CouponEligibilityInterface
{
    public function findValidByCode(int $tenantId, string $code): ?Coupon;
    public function computeDiscount(Cart $cart): Money;  // already tenant+cart scoped
}

interface ShippingEstimatorInterface
{
    /**
     * @return array<array{method: string, rate: string, eta: ?string}>
     */
    public function estimate(Cart $cart, array $address): array;
}
```

CartService resolves them **lazily** via `$this->container->make(...)` inside
a try/catch that throws `FeatureUnavailableException` (→ controller maps to
422 `coupon-unavailable` / `shipping-unavailable`). No binding registered
until those modules ship — identical to the Wishlist→Cart pattern.

**Rationale**: Cart works today (item flows); coupon/shipping endpoints
exist with a clear contract for future binding; no hard dependency that
would break Wishlist's existing lazy resolution of `CartServiceInterface`.

**Alternatives considered**:
- Hard dependency via constructor injection — would make CartService
  unresolvable until Coupon/Shipping ship (the exact failure Wishlist hit).
- Skipping the endpoints — loses the API surface and forces a breaking
  change later.

## R6 — Stock clamping

**Decision**: On add and update, call
`InventoryServiceInterface::getBalance($variantId, $tenantId)`. If the
requested qty exceeds `balance->available_quantity`, **clamp to available**
and return a `quantity_adjusted` notice in the response payload
(`{ requested, applied, available }`). If the Inventory port cannot resolve
(module disabled), proceed unchecked with an `inventory_unchecked: true`
flag in the response. Never throw 422.

**Rationale**: REQ-019-011. Hard rejection is reserved for checkout (Order
module). The Inventory module is implemented and bound; the lazy-failure
path is defensive only.

**Alternatives considered**:
- Hard 422 on oversell — frustrates buyers under racy stock; rejected.
- Reserve-on-add — explicitly deferred to checkout per the doc's open
  decision #2 ("Reserve stock at checkout initiation — recommended").

## R7 — Cart expiry

**Decision**:
- `expires_at = now()->addDays(config('cart.expiry_days', 7))` stamped on
  `getOrCreateForUser` and refreshed on every mutation (add/update/remove/
  coupon/shipping).
- On GET, if `expires_at <= now()`, the cart's items are deleted and
  `expires_at` is reset; the response returns an empty cart (REQ-019-016
  "expired cart is treated as empty/reset on read").
- `ExpireCartsJob` runs every 15 minutes (registered in CartServiceProvider
  via `$schedule->job(...)->everyFifteenMinutes()`), deletes carts where
  `expires_at <= now()`.

**Rationale**: Matches the doc + REQ-019-016. Belt-and-braces: lazy on read
+ scheduled job. Constitution Principle VII (scheduled jobs registered +
  documented).

**Alternatives considered**:
- Soft-delete expired carts — adds complexity; the buyer just sees an empty
  cart, which is the same UX.
- A separate `cart_status` enum — over-engineered for MVP.

## R8 — No enum needed

**Decision**: Cart has no status field in MVP. `is_active` is derived from
`expires_at`. The cart.md doc lists no enum for Cart, and the scaffolded
migrations have no status column. Per the standing enum rule, **no enum
class is introduced**.

**Rationale**: Avoids inventing a state machine that the schema does not
require. (If a `cart_status` is added later — e.g. `active|abandoned|expired`
— it will be a backed TINYINT enum per the standard int-backed enum pattern.)

## R9 — CartItem.isAvailable() predicate

**Decision**: Identical shape to Wishlist's:

```php
public function isAvailable(): bool
{
    return $this->variant !== null
        && (bool) $this->variant->is_active
        && $this->variant->product !== null
        && (bool) $this->variant->product->is_active;
}
```

Plus an `issues(): array` method that returns `['variant-inactive' | 'variant-deleted']`
strings for the resource to surface. A soft-deleted variant resolves to
`null` via a `variant(): BelongsTo` (no constraint) so `isAvailable()` is
false and `issues()` includes `variant-deleted`.

**Rationale**: REQ-019-012. Reuses the proven Wishlist predicate; the
`issues[]` array matches the doc's "per-line issues[]" requirement and
foreshadows the Order module's checkout block.

## R10 — Eager-load shape

**Decision**: `CartService::list()` eager-loads
`items.variant.product`, `items.variant.image`, `items.variant.tenant`, and
applies `withCount('items')`. Order items newest-first by `created_at desc`.

**Rationale**: One round-trip for the cart screen (REQ-019-004 "renders
without per-item follow-up loads"). Matches the Wishlist list shape.

## R11 — Currency handling

**Decision**: `carts.currency_id` is required (NOT NULL in the schema). On
`getOrCreateForUser`, the currency is resolved from the tenant's default
currency (`config('cart.default_currency', 'USD')` for MVP, since a
Tenant→currency relation is not yet modeled). The `PriceContext` passed to
the resolver carries this currency code.

**Rationale**: Avoids a hard Tenant→Currency dependency that does not yet
exist; a Tenant Settings feature can later override this. The carts
migration already requires the FK, so we must populate it.

## R12 — Decimal safety

**Decision**: All money aggregation in `CartService::recalculate()` uses
bcmath (`bcadd`, `bcsub`, `bcmul`) at scale 2, mirroring Pricing's `Money`
DTO. Casts on the model are `decimal:2` (already present). No float math.

**Rationale**: The Pricing module exists precisely to prevent float
contamination; Cart must not reintroduce it at the aggregation layer.
