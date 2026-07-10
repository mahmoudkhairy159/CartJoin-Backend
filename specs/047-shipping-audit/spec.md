# Shipping Module Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Fulfillment core (Tier 6, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 047
> **Module**: `Modules/Shipping/`

## Overview

Shipping manages zone/method/rate configuration, shipment lifecycle, and
per-vendor sub-order fulfillment — feeding rate estimates into Cart's
checkout flow via a lazy-port contract. This audit verifies the module's
real, already-built implementation (delivered as Feature 021, per its own
status banner) against `documentation/modules/shipping.md`, the
constitution, and the rollout's own cross-cutting findings.

## Problem / Current State

`Modules/Shipping/` is **fully implemented**, not scaffolded — the doc's own
status banner confirms this ("Implemented (Feature 021)"), and reading the
code confirms it: zones/methods/rates CRUD, translatable names via
`astrotomic/laravel-translatable`, enum-backed `type`/`status` columns
(`ShippingMethodType`, `ShipmentStatus`), a polymorphic
`shipping_zone_regions` linkage to Area's `Country`/`State`/`City`, and a
clean `Controller → ServiceInterface → Service → Repository → Model`
layering across all four guards (Admin/Tenant/Vendor/User).

What's already correct:
- **`ShippingCalculatorService`** implements both its own
  `ShippingCalculatorServiceInterface` and `Cart`'s
  `ShippingEstimatorInterface` in one class — the same cross-module
  DI-bound-contract pattern already validated in `045-cart-audit`, not a
  direct model import from Cart's side. Zone resolution (city → state →
  country fallback) and rate matching (subtotal/weight bands, free/pickup
  gating) match the doc's documented algorithm exactly.
- **`ShipmentService`**'s Vendor-scoped methods correctly verify vendor
  ownership of order items (`ensureVendorOwnsOrderItems()`, a lightweight
  `order_items`/`products` join, not a full cross-module model import) before
  allowing shipment creation, and correctly throw `ModelNotFoundException`
  (mapped to 404, never 403) on any wrong-scope access — Principle I's
  enumeration-prevention rule, applied consistently across Tenant/Vendor/User
  surfaces.
- **Carrier API integration (Phase 2)** is correctly absent — `CarrierInterface`
  and carrier webhook routes are documented as a future phase, and no code
  claims to implement them; this is not a gap.

Confirmed defects:

1. **Vendor surface inherits the rollout's recurring `resolvedTenantId()` bug.**
   `Vendor/ShipmentController` uses the shared `App\Traits\ResolvesTenantContext`
   trait's `resolvedTenantId()`, which for the `vendor-api` guard reads
   `Auth::guard('vendor-api')->user()->tenant_id` — but `VendorAdmin` (verified
   via its migration and `$fillable`) has **no `tenant_id` column at all**.
   Vendor Admins select their active tenant workspace dynamically via the
   `X-Tenant-ID` header (per the constitution), not a fixed column on their
   own record. This means every Vendor-guard Shipping endpoint
   (`index`/`show`/`store`/`addTracking`/`addEvent`) resolves `tenantId` to
   `0` (an undefined Eloquent attribute cast through `(int)`), not the actual
   workspace — the entire Vendor shipment surface is non-functional today.
   This is the same trait-level bug already flagged (but never fixed, since
   audits don't touch application code) in `034-brand-audit`,
   `035-product-audit`, `036-pricing-audit`, and `038-banner-audit` — Shipping
   is now a confirmed fifth occurrence, not a new discovery, but it must be
   listed here since it concretely breaks this module's own documented Vendor
   user stories ("shipment rows dual-scoped... other vendors' sub-orders →
   404").
2. **Vendor shipment actions never verify the tenant–vendor link is
   `approved`.** Constitution Principle IV requires every vendor-facing
   request to be dual-scoped **and** the `tenant_vendors` link `approved`.
   `ShipmentService::ensureVendorOwnsOrderItems()` checks `vendor_id` +
   `tenant_id` ownership of order items, but nothing anywhere in
   `Modules/Shipping` queries `tenant_vendors.status`. A vendor whose
   approval for a tenant has been revoked (but who still has historical order
   items there) can still create shipments, add tracking, and post events for
   that tenant — the same class of gap already flagged for Vendor (030) and
   VendorAdmin (031) in Tier 2.
3. **Three Provider files are missing `declare(strict_types=1);`**:
   `ShippingServiceProvider.php`, `RouteServiceProvider.php`,
   `EventServiceProvider.php` — the same recurring pattern already flagged
   across nearly every module audited in this rollout (Wishlist 044, Cart 045).

## Outcome

Every Vendor-guard Shipping endpoint resolves the actual active tenant
workspace (not `0`) and rejects any request where the vendor's approval for
that tenant has been revoked; every PHP file in the module declares strict
types.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Read-only cross-tenant shipment oversight | All tenants |
| Tenant Admin | `tenant-api` | Zones/methods/rates CRUD; oversee all shipments | Own tenant |
| Vendor Admin | `vendor-api` | Create/update shipments for own sub-orders, add tracking/events | Own vendor + active (approved) tenant workspace |
| Customer | `user-api` | Rate preview at checkout; track own shipments | Own orders |

## User Stories

- As a **Vendor Admin**, I want my shipment actions to actually apply to the tenant workspace I've selected via `X-Tenant-Id`, not silently fail or operate against the wrong tenant, so that I can reliably fulfill orders across every tenant I sell on.
- As a **Vendor Admin whose approval for a tenant has been revoked**, I want to be blocked from creating or updating shipments for that tenant, so that a suspended relationship can't be used to keep touching that tenant's orders.

## Functional Requirements

### Vendor Tenant-Context Resolution

**REQ-047-001**: Every Vendor-guard Shipping endpoint must resolve the actual
active tenant workspace from the request's tenant context, not a
nonexistent `VendorAdmin.tenant_id` column.
- Acceptance: A Vendor Admin request with a valid `X-Tenant-Id` header
  correctly scopes `index`/`show`/`store`/`addTracking`/`addEvent` to that
  tenant. The fix is made **in the shared `App\Traits\ResolvesTenantContext`
  trait itself** (`resolvedTenantId()` reads the `X-Tenant-Id` header for the
  `vendor-api` guard, matching Cart's and Wishlist's already-correct
  per-controller pattern), not duplicated as a Shipping-local workaround —
  this closes the gap for every module using the trait (Brand, Product,
  Pricing, Banner, Shipping) in one change, since none of the four prior
  specs that flagged this bug (030, 034, 035, 036) have fixed it yet.

### Vendor Approval Enforcement

**REQ-047-002**: A Vendor Admin whose `tenant_vendors` link for the resolved
tenant is not `approved` must be rejected from all Vendor shipment actions.
- Acceptance: `createForVendor`/`addTrackingForVendor`/`addEventForVendor`/
  `findOneForVendor`/`listForVendor` all return a not-found-class response
  (404, per Principle I) when the vendor–tenant link isn't `approved`, even
  if the vendor genuinely owns order items there.

### Engineering hygiene

**REQ-047-003**: Every PHP file in the Shipping module declares
`declare(strict_types=1);` per the constitution's mandatory rule.
- Acceptance: `ShippingServiceProvider.php`, `RouteServiceProvider.php`, and
  `EventServiceProvider.php` each carry the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor-guard endpoints resolve tenant context via a nonexistent `VendorAdmin.tenant_id` column (shared trait bug) — entire Vendor shipment surface non-functional | Constitution Principle I; already flagged in `034`/`035`/`036`/`038`, confirmed present here too | High |
| No verification that the vendor–tenant link is `approved` before allowing vendor shipment actions | Constitution Principle IV; same class of gap as `030-vendor-audit`/`031-vendor-admin-audit` | High |
| `ShippingServiceProvider.php`, `RouteServiceProvider.php`, `EventServiceProvider.php` missing `declare(strict_types=1);` | Constitution (strict types mandatory) | Medium |

## Success Criteria

- A Vendor Admin's shipment actions always apply to the tenant workspace actually resolved from their request context, never a hardcoded/incorrect value.
- A vendor whose tenant approval is revoked cannot create, view, or update shipments for that tenant, even with valid order-item ownership history.
- 100% of Shipping module PHP files declare strict types.

## Tenant Isolation Rules

- `shipping_zones`, `shipping_methods`, `shipping_rates`, `shipments`, and
  `shipment_events` are all scoped to a single tenant via their own
  `tenant_id` column — already correctly enforced on the Tenant/Admin/User
  surfaces.
- Vendor-guard requests are dual-scoped (`vendor_id` + `tenant_id`) — correct
  in shape, but currently broken in practice because `tenant_id` never
  resolves correctly for the vendor-api guard (REQ-047-001), and the
  `approved` half of dual-scoping (REQ-047-002) is entirely unchecked.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ShippingZone` / `ShippingMethod` / `ShippingRate` | Zone/method/rate configuration | Yes |
| `Shipment` | A shipment record, optionally scoped to a vendor sub-order | Dual (vendor + tenant) when `vendor_id` is set |
| `ShipmentEvent` | Append-only status history per shipment | Yes (via parent) |

## Reference Modules

- `Vendor` (`030-vendor-audit`) / `VendorAdmin` (`031-vendor-admin-audit`) — the original occurrences of both the `resolvedTenantId()` trait bug and the missing-`approved`-check pattern; the actual fix (once made, cross-cuttingly, likely in a dedicated follow-up to `App\Traits\ResolvesTenantContext`) should be applied identically here.
- `Cart` (`045-cart-audit`) — the DI-bound lazy-port pattern `ShippingCalculatorService`/`ShippingEstimatorInterface` already correctly follows.

## Documentation Sources

- `documentation/modules/shipping.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md` (Principle I, Principle IV)
- `specs/030-vendor-audit/spec.md`, `specs/031-vendor-admin-audit/spec.md` (original occurrences of both cross-cutting bugs)

## Edge Cases

- A vendor's approval is revoked mid-fulfillment (an in-progress shipment already exists) — REQ-047-002 should block *new* actions (create/update tracking/events) on that shipment going forward, not retroactively hide the existing record from Tenant Admin's own oversight view (which is unaffected by this spec).
- `X-Tenant-Id` present but the vendor has never been approved for that tenant at all (no historical order items either) — already correctly 404s via `ensureVendorOwnsOrderItems()`; REQ-047-002 adds the *additional* approved-check for vendors who do have historical items but were later suspended.

## Assumptions

- REQ-047-002's `approved` check reads `tenant_vendors.status`, matching the column/value already established by `Vendor`'s (030) and `VendorAdmin`'s (031) own specs — no new schema.
- No new migration is needed — both fixes are service/controller-layer logic changes.
- Fixing the shared trait in this spec (per the Clarifications answer) is a repo-wide change reviewed and tested here for Shipping's own consuming code; it is not expected to require follow-up changes in Brand/Product/Pricing/Banner's own controllers, since they all consume the same trait method signature unchanged — but their own existing tests (if any) should be re-run as a regression check.

## Dependencies

- **Requires**: `Vendor` (030, already audited — defines `tenant_vendors.approved` semantics), `Cart` (045, already audited — the lazy-port contract Shipping already correctly implements).
- **Enables**: `ShippingProvider` (048, next in this tier) and `Order`/checkout (050, Tier 7) can rely on a Vendor shipment surface that's actually functional and correctly approval-gated.

## Out of Scope

- Carrier API integration (`CarrierInterface`, Aramex/DHL/FedEx/Bosta/J&T drivers, carrier webhooks) — explicitly Phase 2 per the doc.
- Dimensional weight support, free-shipping-threshold allocation across vendor groups, and the doc's own open decisions (per-vendor vs. blended shipping charges; per-vendor vs. aggregated buyer-visible shipping lines) — all explicitly deferred in the doc's own Risks & Open Decisions sections.
- Retroactively updating Brand's/Product's/Pricing's/Banner's own specs (034/035/036/038) to mark their already-flagged instance of this bug as resolved — that bookkeeping belongs to those specs' own task lists or a follow-up backlog note, not this one.

## Clarifications

### Session 2026-07-10

- Q: Since `App\Traits\ResolvesTenantContext` is shared across every module that uses it, should this spec fix the trait itself (global fix) or only bypass/patch Shipping's own Vendor controller locally? → A: Fix the shared trait itself (`resolvedTenantId()` reads `X-Tenant-Id` header for the vendor-api guard instead of a nonexistent column) — benefits every module using it, not just Shipping
