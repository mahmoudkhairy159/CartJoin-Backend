# Inventory Module Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Fulfillment core (Tier 6, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 049
> **Module**: `Modules/Inventory/`

## Overview

Inventory owns stock balances, atomic reservation (the anti-oversell
mechanism Cart already depends on via `InventoryServiceInterface::getBalance()`),
the immutable movement ledger, and manual adjustments. This audit verifies
the module's real, already-built implementation against
`documentation/modules/inventory.md` and the constitution.

## Problem / Current State

`Modules/Inventory/` is **fully implemented**, not scaffolded — the doc's
"Scaffolded" banner is stale, the same pattern seen across this entire
rollout. The reservation engine itself is exceptionally solid:

- **Correct atomic reservation**: `InventoryService::reserve()` uses the
  exact documented single-statement conditional `UPDATE ... WHERE (on_hand -
  reserved) >= :qty`, no application-level lock needed — 0 rows affected
  throws `InsufficientStockException`. `confirmReservation()` correctly
  decrements `on_hand` and `reserved` together (keeping `available`
  invariant), `applyAdjustment()` is idempotent (re-checks `status.isApplied()`
  under a pessimistic lock before ever double-applying), `transfer()` is
  atomic across both locations, and `releaseExpiredReservations()` chunks
  with per-row error isolation so one bad row can't kill the whole sweep.
- **`available` is correctly a derived accessor** (`InventoryBalance::getAvailableAttribute()`),
  never a persisted column — the doc's own schema table lists `available` as
  a stored `integer default 0` column, which is simply wrong; the real
  migration has no such column. Documentation drift, not a code gap.
- **Vendor `InventoryBalanceFilter::vendorId()` correctly joins through
  `product_variants`/`products`** to scope by vendor ownership — this part of
  the Vendor surface is sound.

Confirmed defects:

1. **Vendor stock-balance listing is not tenant-scoped.**
   `Vendor/InventoryBalanceController::index()` builds its filter array from
   only `['variantId', 'locationId', 'lowStock', 'vendorId']` — it never adds
   a `tenantId` filter, and never calls `resolvedTenantId()` (or any
   equivalent) at all. A Vendor Admin selling on multiple tenants would see
   their stock balances **across every tenant they have products in**, not
   just the active tenant workspace they're currently viewing — a real
   cross-tenant data leak of business-sensitive stock levels (on-hand,
   reserved, low-stock threshold), distinct from (and in addition to) the
   already-known `resolvedTenantId()` trait bug.
2. **Vendor stock-adjustment writes carry a defensive but currently-dead
   fallback for the same trait bug** — `Vendor/InventoryAdjustmentController::store()`
   computes `$tenantId = $this->resolvedTenantId() ?? Auth::guard('vendor-api')->user()->tenant_id`.
   Since `VendorAdmin` has no `tenant_id` column (the root cause already
   confirmed and fixed at the trait level in `047-shipping-audit`), both
   sides of this `??` currently resolve to nothing useful pre-fix — but once
   `047-shipping-audit`'s shared-trait fix lands, `resolvedTenantId()` alone
   will correctly resolve the tenant, making the `?? ...->tenant_id` fallback
   dead, misleading code that should be removed rather than left as a second,
   diverging (and permanently-null) resolution path.
3. **No branch-level stock-write grant (`can_stock`) exists anywhere — and,
   per Clarifications, this is correctly out of scope for MVP.** The doc's
   own MVP user story states vendor stock writes are "dual-scoped +
   branch-grant checked," but no such grant concept exists in the codebase —
   `InventoryLocation.tenant_branch_id` links a location to a branch, but
   there is no table/column recording which vendors are permitted to write
   stock at which branch. The doc's own **Open Decision #1** ("Is
   branch-level stock MVP or Phase 2 — start tenant-level?") resolves toward
   "start tenant-level" — so `Vendor/InventoryAdjustmentController::store()`
   correctly checking only vendor-owns-variant + tenant match (no branch
   grant) is the intended MVP behavior, not a gap. The doc's MVP user story
   sentence referencing a branch-grant check is aspirational Phase 2
   wording that should be corrected in a documentation follow-up, not treated
   as an unmet requirement.
4. **Three Provider files are missing `declare(strict_types=1);`**:
   `InventoryServiceProvider.php`, `RouteServiceProvider.php`,
   `EventServiceProvider.php` — the same recurring pattern flagged in every
   module audited this rollout.

## Outcome

Vendor stock-balance listing is scoped to the active tenant workspace, not
every tenant the vendor has ever sold in; the dead trait-bug fallback in the
Vendor adjustment controller is removed once `047-shipping-audit`'s fix
lands; every PHP file in the module declares strict types; the branch-grant
open decision is resolved one way or the other so a future audit doesn't
have to re-raise it.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant balance oversight | All tenants |
| Tenant Admin | `tenant-api` | Locations, balances, adjustments, transfers, thresholds | Own tenant |
| Vendor Admin | `vendor-api` | View own-product balances, create adjustments on own variants | Own vendor + active tenant workspace |
| Customer | — | Sees derived availability only (via Cart/Product) | — |

## User Stories

- As a **Vendor Admin selling on multiple tenants**, I want my stock-balance view to only ever show the tenant workspace I'm currently in, so that I don't see (or worry about) stock data from a completely different storefront I also sell on.
- As a **maintainer**, I want the Vendor adjustment controller's tenant-resolution to have exactly one path once the shared trait bug is fixed, so that a future reader isn't confused by a permanently-dead fallback.

## Functional Requirements

### Vendor Tenant Scoping on Balances

**REQ-049-001**: `Vendor/InventoryBalanceController::index()` must scope
results to the vendor's active tenant workspace, in addition to the existing
vendor-ownership scoping.
- Acceptance: A Vendor Admin viewing balances while active in Tenant A never
  sees a balance row belonging to Tenant B, even for a variant/product they
  also sell on Tenant B.

### Dead Fallback Removal

**REQ-049-002**: Once `047-shipping-audit`'s `ResolvesTenantContext` fix
lands, `Vendor/InventoryAdjustmentController::store()`'s
`?? Auth::guard('vendor-api')->user()->tenant_id` fallback must be removed.
- Acceptance: The line reads `$tenantId = $this->resolvedTenantId();` with no
  fallback, and a null result (context genuinely unresolvable) is handled the
  same way Shipping's own controllers handle it — a clean error, not an
  implicit `0`/`null` tenant id ever reaching the query layer.

### Engineering hygiene

**REQ-049-003**: Every PHP file in the Inventory module declares
`declare(strict_types=1);` per the constitution's mandatory rule.
- Acceptance: `InventoryServiceProvider.php`, `RouteServiceProvider.php`, and
  `EventServiceProvider.php` each carry the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor balance listing has no tenant scoping — cross-tenant stock-level data leak for multi-tenant vendors | Constitution Principle I | High |
| Vendor adjustment controller's tenant-resolution fallback becomes dead/misleading code once the shared trait bug (047) is fixed | Constitution Principle III (convention/clarity); dependent on `047-shipping-audit` | Low (cleanup, not a live bug) |
Branch-level stock-write grant (`can_stock`) is undefined — resolved as correctly out of scope for MVP per Clarifications; the doc's MVP user story sentence referencing it is a documentation-fix follow-up, not a code gap | `documentation/modules/inventory.md` (internal inconsistency — now resolved) | Low (documentation only) |
| `InventoryServiceProvider.php`, `RouteServiceProvider.php`, `EventServiceProvider.php` missing `declare(strict_types=1);` | Constitution (strict types mandatory) | Medium |
| `Modules/Inventory/tests` not registered in `phpunit.xml`; zero existing tests, despite the module's reservation logic being the platform's core anti-oversell mechanism | Constitution Principle VII | Medium |

## Success Criteria

- A Vendor Admin's balance view never crosses tenant boundaries.
- Exactly one tenant-resolution code path exists in the Vendor adjustment controller once 047 lands (no dead fallback).
- 100% of Inventory module PHP files declare strict types.
- The reservation/confirm/release atomic-update logic has feature-test coverage proving no double-reservation and no negative-stock outcome under the documented single-statement UPDATE pattern.

## Tenant Isolation Rules

- `inventory_locations`, `inventory_balances`, `inventory_reservations`,
  `inventory_movements`, `inventory_adjustments` are all scoped to a single
  tenant via their own `tenant_id` column — already correctly enforced on the
  Tenant/Admin surfaces and in the underlying `InventoryService` methods
  themselves (every method takes an explicit `$tenantId` parameter).
  REQ-049-001 closes the one place a consuming *controller* forgot to pass it
  through into the query filter.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `InventoryBalance` | Per `(tenant, variant, location)` stock row; `available` derived, never stored | Yes |
| `InventoryReservation` | Active/released/confirmed hold against a balance | Yes |
| `InventoryMovement` | Append-only audit log entry | Yes |
| `InventoryAdjustment` / `InventoryAdjustmentItem` | Manual stock correction batch | Yes (parent) |

## Reference Modules

- `Shipping` (`047-shipping-audit`) — the shared `ResolvesTenantContext` trait fix this module's Vendor adjustment controller already anticipates via its defensive fallback; REQ-049-002 is purely a follow-up cleanup once that fix ships.
- `Wishlist` (`044-wishlist-audit`) / `Cart` (`045-cart-audit`) — the pattern of scoping every Vendor-guard query by both vendor identity and the resolved tenant, which REQ-049-001 brings Inventory's balance listing into line with.

## Documentation Sources

- `documentation/modules/inventory.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md` (Principle I, Principle VII)
- `specs/047-shipping-audit/spec.md` (the shared trait fix this module's Vendor controller depends on)

## Edge Cases

- A Vendor Admin has zero products in the active tenant but genuine products elsewhere — REQ-049-001 must return an empty (not error, not cross-tenant) result set.

## Assumptions

- REQ-049-001's fix adds a `tenantId` entry to the Vendor controller's filter array, reusing the already-correct `InventoryBalanceFilter::tenantId()` method — no new filter logic is needed, only wiring the existing one in.
- REQ-049-002 is sequenced to land only after `047-shipping-audit`'s trait fix is actually deployed — until then, the defensive fallback should remain (removing it early would leave the Vendor adjustment endpoint with no working tenant resolution at all).
- No new migration is needed for REQ-049-001/002 — both are controller-layer logic changes.

## Dependencies

- **Requires**: `Shipping` (047, this same tier — REQ-049-002 is sequenced after its trait fix), `Vendor` (030, already audited).
- **Enables**: `Order`/checkout (050, Tier 7) can rely on Inventory's reservation engine being verified sound and its Vendor surface being correctly tenant-scoped.

## Out of Scope

- Branch-level stock-write grants (`can_stock`) — resolved as Phase 2 per Clarifications; vendor stock writes remain tenant-level for MVP.
- Backorder support and reservation-TTL tuning — both explicitly listed as the doc's own remaining Open Decisions #2/#3.
- A nightly `balance == SUM(movements)` reconciliation job — mentioned as a risk-mitigation idea in the doc's Risks section, not a documented MVP requirement.

## Clarifications

### Session 2026-07-10

- Q: Should this audit scope in building the branch-grant (`can_stock`) check the doc's MVP user story references, or defer it per the doc's own "start tenant-level" phrasing in Open Decision #1? → A: Defer it — Inventory stays tenant-level for vendor stock writes in this MVP; the doc's branch-grant sentence is aspirational Phase 2 wording, not a current requirement
