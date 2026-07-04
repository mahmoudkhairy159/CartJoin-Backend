# Research — Feature 021 Shipping Module

13 decisions captured during planning.

## R1 — Polymorphic zone regions (CHOSEN)

The live `shipping_zone_regions` table has `(region_type enum(country|state|city),
region_id bigint)`. This is a hand-rolled morph. We convert it to Laravel's
idiomatic polymorphic shape: `regionable_type` + `regionable_id`, with the
`regionable_type` stored as a morph map alias (`country` / `state` / `city`)
via `Relation::enforceMorphMap`. The migration back-fills `regionable_type`
from `region_type` (mapping `country`→`Modules\Area\App\Models\Country`, etc.)
and `regionable_id` from `region_id`, then drops the legacy columns.

**Why polymorphic over 3 FK columns:** one relation (`$zone->regions`) returns
all area levels uniformly; zone resolution queries one table; no
inconsistent-rows hazard (a row with `city_id` but no `country_id`).

**Why polymorphic over 3 pivot tables:** triples the table count, triples the
resolution queries, breaks the "first matching zone wins" algorithm.

## R2 — Carrier-named methods, soft link to ShippingProvider (CHOSEN)

`shipping_methods.carrier` stays a free varchar. When live rates are needed,
the calculator/shipment service resolves the `carrier.{code}` named binding
from the `ShippingProvider` module (lazy, fall back to `manual`). No hard FK
between `shipping_methods` and `shipping_providers` — the two modules compose
through the carrier interface, keeping the dependency directional and optional.

**Why not add `shipping_provider_id` FK:** it would make `Shipping` depend on
`ShippingProvider` at the schema level, blurring the boundary. The carrier
abstraction in `ShippingProvider` is *already* designed to be resolved by
code string.

## R3 — Vendor shipments implemented now (CHOSEN)

Vendor admins create shipments for orders containing their products in the
active tenant. Dual-scoped `tenant_id` + `vendor_id`. Ownership derived at
runtime: `order_items → products.vendor_id = $vendor->vendor_id`. No new
`sub_orders` table — the spec.md lists it as a non-goal. Wrong-vendor order →
404 (Principle I). The `shipments` table gains a nullable `vendor_id` +
`INDEX(tenant_id, vendor_id)`.

**Why not defer:** the user explicitly chose "Implement vendor shipments"
(this is the differentiator vs Cart/Wishlist). The runtime-derivation approach
ships the value without a sub-order refactor.

## R4 — Bind Cart's ShippingEstimatorInterface (CHOSEN)

`ShippingCalculatorService` implements both
`Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface` (the
module's own) **and** `Modules\Cart\App\Contracts\ShippingEstimatorInterface`
(the lazy port). The `ShippingServiceProvider` binds the second contract →
the calculator instance. Cart's resolver now succeeds and the cart loop is
closed end-to-end.

**Signature alignment:** Cart's contract declares
`estimate(Cart $cart, array $address): array`. The calculator's own interface
adds `resolveZone` + `getAvailableMethods` + `calculateRate` for internal use;
the `estimate()` method adapts the result into the contract's
`[{method, rate, eta}]` shape.

## R5 — Zone resolution algorithm

Spec algorithm: city → state → country fallback. Implementation:

```
foreach ([City, State, Country] as $model):
    $zone = ShippingZone::active()
        ->where('tenant_id', $tenantId)
        ->whereHas('regions', fn($q) =>
            $q->where('regionable_type', morphAlias($model))
              ->where('regionable_id', $address[$key]))
        ->orderBy('sort_order')
        ->first();
    if ($zone) return $zone;
return null;
```

This is N=3 indexed queries on `shipping_zone_regions`. Acceptable for MVP.
If performance matters later, a single UNION query can replace it.

## R6 — Rate calculation per method type

- **flat_rate** → `rate.rate` (always applicable if amount/weight bands pass).
- **free** → `0`. Optionally gated: if the rate row has `min_order_amount`
  and cart subtotal < that, the method is excluded.
- **weight_based** → `rate.rate` when cart weight ∈ [min_weight, max_weight].
  Null bands mean open-ended. If no rate row matches, exclude the method.
- **pickup** → `0`, no zone required (but still listed under the zone for
  tenant organization; effectively free pickup).

A method may have multiple rate rows (tiered). The calculator picks the
**first matching** rate row ordered by `min_order_amount`.

## R7 — Cart weight today

`cart_items` has no `weight` column. The calculator reads
`$cartItem->variant->weight ?? 0`. Variants today also lack weight, so cart
weight is effectively 0 → `weight_based` methods with `min_weight > 0` are
excluded, those with `min_weight IS NULL OR min_weight = 0` match. This is
forward-compatible: when Product gains a weight field, the calculator picks
it up automatically.

## R8 — Shipment status lifecycle (from spec)

`pending → picked → packed → dispatched → in_transit → delivered|returned`.

- Transition to `dispatched` stamps `shipped_at`.
- Transition to `delivered` stamps `delivered_at`.
- Every transition appends a `shipment_events` row.

We do NOT enforce a strict state machine (no invalid-transition rejection)
in MVP — the spec lists the lifecycle but doesn't require rejection. The
events table is the audit trail.

## R9 — Webhooks deferred to ShippingProvider

`shipping.md` lists `POST /webhooks/shipping/{carrier}`. That surface already
shipped in Feature 020 (`ShippingProvider`) under
`/webhooks/shipping-providers/{provider}`. The Shipping module does NOT
re-implement webhooks. Cross-reference documented; no duplication.

## R10 — Notifications deferred

`ShipmentStatusUpdated` (dispatched) and `ShipmentDelivered` events would
fire listeners that email/SMS the user. Notification module wiring is
deferred — we emit the events (`event(new ShipmentCreated(...))`) but the
listeners live in a follow-up. This keeps the feature focused.

## R11 — Regionable morph map

`Relation::enforceMorphMap([
    'country' => Modules\Area\App\Models\Country::class,
    'state'   => Modules\Area\App\Models\State::class,
    'city'    => Modules\Area\App\Models\City::class,
])` — registered in `ShippingServiceProvider::boot()`. This stores short
aliases in `regionable_type` (not FQCN), keeping the column compact and
rename-safe.

**Caveat:** if Area or another module already enforces a morph map globally
with different aliases, we must merge, not overwrite. Verified: no global
morph map exists in the codebase today (searched `enforceMorphMap`/`morphMap`
across modules — only this feature will introduce one for these models).
We use `Relation::morphMap([...])` (additive) not `enforceMorphMap` (which
would lock the entire app).

## R12 — ACL keys

- **Admin** (`acl.php`): `shipments` group → `shipments.show`.
- **Tenant** (`tenant_acl.php`): `shipping-zones`, `shipping-methods`,
  `shipping-rates`, `shipments` groups, each with show/create/update/destroy
  (+ tracking/events under shipments).
- **Vendor** (`vendor_acl.php`): `shipments` group →
  `vendor.shipments.show`, `vendor.shipments.create`,
  `vendor.shipments.tracking`, `vendor.shipments.events`.

## R13 — Zone/method/rate tenant guard on update

Because `BaseController::handleUpdate` re-resolves by `id` only (no tenant
filter), tenant controllers MUST override the update/destroy flow to verify
tenant ownership first. Pattern (from ShippingProvider Feature 020): override
the service methods to take `tenantId` and query
`->where('tenant_id', $tenantId)->where('id', $id)->firstOrFail()`. Wrong
tenant → ModelNotFoundException → 404.
