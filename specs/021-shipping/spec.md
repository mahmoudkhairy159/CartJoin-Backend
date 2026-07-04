# Feature 021 — Shipping Module

> Zone-based shipping rules, shipment lifecycle, and the cart→shipping estimator binding.

## Status

`specify` — ready for `/speckit.plan`.

## Problem

The `Shipping` module is scaffolded only: migrations and Eloquent models exist,
but there are no contracts, services, controllers, resources, requests, routes
(or routes are empty stubs). The cart cannot quote shipping at checkout because
`Modules\Cart\App\Contracts\ShippingEstimatorInterface` has no binding. Tenant
admins cannot define zones/methods/rates. Shipment records cannot be created or
tracked. The `shipping_zone_regions` table uses a polymorphic-ish
`(region_type enum, region_id soft-ref)` shape that is not wired to the `Area`
module's `Country`/`State`/`City` models.

## Outcome

After this feature:

- Tenant admins can CRUD shipping zones, methods, and rates scoped to their
  tenant, where each zone region is a proper polymorphic link to a
  `Country`, `State`, or `City` from the `Area` module.
- The `ShippingCalculatorService` resolves a zone for a destination address
  (city → state → country fallback) and computes a rate per active method.
- The calculator is bound to `Cart`'s `ShippingEstimatorInterface`, so
  `GET /api/user/cart/shipping-estimate` returns live options.
- Tenant admins can list/view/update shipments and post tracking + events.
- Vendor admins can create shipments for their own sub-orders (the order items
  on their products in the active tenant), set carrier + tracking, and post
  events — dual-scoped (`vendor_id` + `tenant_id`).
- Users can list their order's shipments and fetch tracking.
- Platform admins can list shipments cross-tenant.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | List shipments cross-tenant | All tenants |
| Tenant Admin | `tenant-api` | Zones/methods/rates CRUD; oversee shipments; tracking; events | Own tenant |
| Vendor Admin | `vendor-api` | Create shipments for own sub-orders; set tracking; post events | Own vendor + current tenant |
| User | `user-api` | List own order shipments; fetch tracking | Own orders |

## Functional Requirements

### Zones & Regions

- **REQ-021-001** — `POST /api/tenant/shipping/zones` creates a zone for the
  resolved tenant with a name, sort_order, is_active flag, and a list of
  regions. `tenant_id` comes from auth context, never the body.
- **REQ-021-002** — Each region row is a polymorphic link: `regionable_type`
  (`Country`, `State`, or `City` from `Modules\Area\App\Models`) +
  `regionable_id`. The legacy `region_type`/`region_id` columns are migrated
  to this polymorphic shape. Wrong-type or non-existent regionables are
  rejected (422).
- **REQ-021-003** — `GET /api/tenant/shipping/zones` lists the tenant's zones
  with their regions eager-loaded. Wrong-tenant zone access → 404 (Principle I).
- **REQ-021-004** — `PUT /api/tenant/shipping/zones/{zone}` updates a zone
  (including replacing its regions list). `DELETE` cascades to regions,
  methods, and method rates.
- **REQ-021-005** — Zone resolution for an address
  `{country_id, state_id, city_id}` falls back city → state → country and
  returns the first matching active zone for the tenant.

### Methods & Rates

- **REQ-021-006** — `POST /api/tenant/shipping/zones/{zone}/methods` creates a
  method (`flat_rate`, `weight_based`, `free`, `pickup`) under a zone the
  tenant owns. Wrong-tenant zone → 404.
- **REQ-021-007** — `GET|PUT|DELETE /api/tenant/shipping/methods/{method}`
  read/update/delete a method. Deleting a method cascades to its rates.
- **REQ-021-008** — `POST /api/tenant/shipping/methods/{method}/rates` creates
  a rate rule (amount/weight bands + rate + is_free).
- **REQ-021-009** — `PUT|DELETE /api/tenant/shipping/rates/{rate}` update/delete
  a rate rule scoped to the tenant.

### Rate Calculation

- **REQ-021-010** — `ShippingCalculatorService::getAvailableMethods` returns
  all active methods for the resolved zone with a computed rate per method,
  filtered by cart subtotal + weight bands.
- **REQ-021-011** — Rate types:
  - `flat_rate` → the rate's `rate`.
  - `free` → `0` (optionally gated by a min_order_amount).
  - `weight_based` → rate's `rate` when cart weight is in band; else excluded.
  - `pickup` → `0` (no shipping).
- **REQ-021-012** — The calculator is bound to
  `Modules\Cart\App\Contracts\ShippingEstimatorInterface`. When no zone
  matches the destination address, `estimate()` returns `[]` (the controller
  surfaces this as 200, not an error).

### Shipments

- **REQ-021-013** — `GET /api/tenant/shipments` lists the tenant's shipments
  (filterable by order_id, status). `GET /api/tenant/shipments/{shipment}`
  shows one (wrong-tenant → 404).
- **REQ-021-014** — `PUT /api/tenant/shipments/{shipment}` updates status,
  carrier, tracking. `POST /api/tenant/shipments/{shipment}/tracking` sets
  carrier + tracking_number + tracking_url and stamps `shipped_at` when the
  status transitions to `dispatched`.
- **REQ-021-015** — `POST /api/tenant/shipments/{shipment}/events` appends a
  `shipment_events` row (status, description, location, occurred_at). Status
  transitions to `delivered` stamp `delivered_at`.
- **REQ-021-016** — Vendor: `POST /api/vendor/shipments` creates a shipment
  for an order the vendor's products appear in (verified via `order_items`
  joined to `products.vendor_id`). Dual-scoped (`tenant_id` + `vendor_id`).
  A vendor cannot create a shipment for an order with no items of theirs → 404.

### User surface

- **REQ-021-017** — `GET /api/user/orders/{order}/shipments` lists shipments
  for the user's own order. Wrong-user order → 404.
- **REQ-021-018** — `GET /api/user/shipments/{shipment}/tracking` returns the
  shipment with its events, scoped to the user's own order.

### Admin surface

- **REQ-021-019** — `GET /api/admin/shipments` lists shipments cross-tenant
  with tenant eager-loaded.

## Non-Goals (this feature)

- Live carrier API integration (handled by `ShippingProvider` module via the
  `carrier.{code}` named binding). `Shipping` consumes carrier codes as opaque
  strings only.
- Label purchase / webhook ingestion (already in `ShippingProvider`).
- Dimensional-weight pricing (deferred per shipping.md).
- Sub-order model formalization (vendor shipment creation derives vendor
  ownership from `order_items → products.vendor_id` at runtime).

## Constitution Check (preview)

- **Principle I (Tenant isolation absolute):** every tenant query explicitly
  `where('tenant_id', ...)`. Wrong-tenant → 404. ✓
- **Principle II (Layered):** Controller → ServiceInterface → Service →
  Repository → Model. ✓
- **Principle IV (Resolved context):** `tenant_id` / `vendor_id` from auth,
  never the body. ✓
- **Principle V (Contracts):** every service has an interface bound in the
  provider. ✓

## Clarifications (folded in)

1. **Zone regions** → Polymorphic `regionable_type`/`regionable_id` pointing
   at `Country`/`State`/`City`. (User choice.)
2. **ShippingProvider link** → Carrier-named methods, soft link. `carrier`
   stays a free string used to resolve the `carrier.{code}` binding when live
   rates are needed. No hard FK between modules.
3. **Vendor surface** → Implement vendor shipments now: create, list own,
   set tracking, post events. Dual-scoped.
4. **Cart wiring** → Bind `ShippingEstimatorInterface` →
   `ShippingCalculatorService` in the Shipping provider so cart estimates work.

## Dependencies

`Core`, `Tenant`, `Area` (Country/State/City), `Order` (read-only soft ref),
`Cart` (ShippingEstimatorInterface consumer), `Notification` (event hooks,
deferred). Optional soft dependency on `ShippingProvider` (carrier code
resolution) — loaded only if present.
