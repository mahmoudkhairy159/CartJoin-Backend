# FlashSale Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 040
> **Module**: `Modules/FlashSale/`

## Overview

`FlashSale` manages time-boxed, stock-limited promotional campaigns on product variants, exposed via Admin/Tenant management surfaces and a User-facing read surface, and consumed by `Pricing`'s `FlashSaleStage` through a clean contract interface. Confirmed via full code read: the module is fully implemented (contrary to its stale "scaffolded" doc status) and is the cleanest example in this rollout of the constitution's mandated contract-based cross-module pattern — `FlashSalePriceResolverInterface` is correctly implemented with no Eloquent leakage into Pricing. The audit's real findings are functional: the documented `sold_count` stock-cap enforcement has no write path anywhere in the codebase, so stock-limited flash sales cannot actually cap sales, and status transitions (activate/end/cancel) have no transaction/locking protection against concurrent scheduled-job or manual races.

## Problem / Current State

- **Entities**: `FlashSale` (`flash_sales`, `tenant_id`, scheduling window, status), `FlashSaleProduct` (`flash_sale_products`, links to `product_variants`, `sale_price`, `stock_limit`, `sold_count`).
- **`sold_count` never incremented — stock cap unenforceable**: `documentation/modules/flash-sale.md` mandates `sold_count` is incremented atomically when an order is confirmed, and that a variant hitting `stock_limit` reverts to regular price. No write path to `sold_count` exists anywhere in `Modules/FlashSale`, `Modules/Order`, or `Modules/Cart` — it is only ever initialized to `0` and read in comparisons. The documented "unit 101 pays regular price" MVP acceptance criterion cannot currently be satisfied.
- **No checkout-time re-verification**: `FlashSalePriceResolver` is wired only into `Pricing\FlashSaleStage` at browse/cart/checkout quote time; there's no evidence of a final re-check (campaign still live, still under cap) at order confirmation, contradicting the documented "price at checkout re-verifies the campaign is still live" invariant.
- **Race condition on status transitions**: `FlashSaleService::activate()/end()/cancel()` and the scheduled `activateScheduled()/endExpired()` jobs all read-then-write `status` with no `lockForUpdate()`/`DB::transaction()` wrapping, despite the project's convention of wrapping service business logic in transactions. Two scheduled jobs and a manual tenant action can race on the same row.
- **Timezone/clock-source risk**: scheduling comparisons use `now()` (app timezone) in the Service's cron methods and `PriceContext::evaluatedAt()`'s default in the Resolver — consistent today, but no explicit UTC normalization or timezone validation exists on `starts_at`/`ends_at` input, a latent risk if `app.timezone` config ever diverges from stored values.
- **Enum convention deviation**: `FlashSaleStatus` implements only `values()`/`labels()`, not the project's standard `getValues`/`getNames`/`toArray`/`isValidValue`/`isValidName`/`label()` helper set.
- **No tenant-scoping on variant enrollment**: `StoreFlashSaleProductRequest`'s `product_variant_id` validation is `exists:product_variants,id` globally, with no check that the variant belongs to a product available in the tenant.
- **Zero test coverage**; `Modules/FlashSale/tests` contains only `.gitkeep`, and the module is absent from root `phpunit.xml`.
- **Doc-vs-code drift**: `documentation/modules/flash-sale.md` claims "Scaffolded — stubs," but the module is fully implemented across all documented surfaces.
- **Confirmed compliant**: `FlashSalePriceResolverInterface` correctly implemented and bound, no Eloquent leakage into `Pricing`; no vendor-guard `VendorAdmin.tenant_id` bug (vendor surface correctly left as an empty, unused stub); layering, envelope, FormRequests, migrations all correct.

## Outcome

`sold_count` is atomically incremented when an order is confirmed (via an Order-module hook or event listener, scoped per this module's responsibility for exposing the increment mechanism), stock-limited flash sales correctly stop offering the sale price once the cap is hit; checkout-time re-verification confirms the campaign is still live and under cap before finalizing an order; status transitions are wrapped in `DB::transaction()`/`lockForUpdate()` to eliminate the race; the enum gains the standard helper set; `documentation/modules/flash-sale.md` is corrected; baseline test coverage exists — zero behavior regression to already-correct pricing resolution, scheduling display, and CRUD.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full FlashSale CRUD across tenants, activate/end/cancel | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full FlashSale CRUD, activate/end/cancel, product enrollment for own tenant | Own tenant only |
| Customer | `user-api` | Read-only active flash sales and sale pricing | Own tenant (auto-scoped) |
| Vendor Admin | `vendor-api` | None (routes stubbed, correctly inert) | N/A |

## User Stories

- As a **Tenant Admin**, I want **a stock-limited flash sale to actually stop offering the sale price once the stock limit is reached**, so that I don't oversell inventory at a promotional discount.
- As a **Customer**, I want **the price I'm charged at checkout to reflect whether the flash sale is still live and under its cap**, so that I'm not shown a sale price in my cart that's no longer honored.
- As a **maintainer**, I want **flash sale status transitions to be race-safe**, so that concurrent scheduled activation/expiry jobs and manual admin actions can't corrupt a campaign's state.
- As a **maintainer**, I want **`documentation/modules/flash-sale.md` corrected**, so that future audits don't waste time re-verifying an already-implemented module against a stale "scaffold" status.

## Functional Requirements

### Stock Cap Enforcement

**REQ-040-001**: `sold_count` must be atomically incremented on the relevant `FlashSaleProduct` row when an order containing that variant at its flash-sale price is confirmed, using a conditional update that also enforces the `stock_limit` ceiling.
- Acceptance: An order confirmation for a variant at exactly its remaining flash-sale stock succeeds at the sale price; a subsequent order for that same variant either fails to apply the sale price or is rejected, per REQ-040-002's re-verification.
- Acceptance: The atomic increment never allows `sold_count` to exceed `stock_limit`, even under concurrent order confirmations for the same variant.

### Checkout-Time Re-Verification

**REQ-040-002**: Order confirmation must re-verify that a flash sale is still active (within its window) and under its stock cap before finalizing the flash-sale price for that line item; if not, the line item falls back to the variant's regular price.
- Acceptance: A flash sale that expires or hits its cap between cart-add and checkout does not apply its sale price at order confirmation.

### Race-Safe Status Transitions

**REQ-040-003**: `FlashSaleService::activate()`, `end()`, `cancel()`, and the scheduled `activateScheduled()`/`endExpired()` jobs must wrap their read-check-update-event sequence in `DB::transaction()` with `lockForUpdate()` on the target row(s).
- Acceptance: Concurrent execution of a scheduled job and a manual admin action on the same flash sale cannot produce an inconsistent status or double-fire lifecycle events.

### Enum Convention Compliance

**REQ-040-004**: `FlashSaleStatus` must implement the project's standard enum helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).
- Acceptance: `FlashSaleStatus` exposes the same helper method set as other audited modules' enums.

### Tenant-Scoped Variant Enrollment

**REQ-040-005**: `StoreFlashSaleProductRequest`'s `product_variant_id` validation must confirm the variant belongs to a product available in the requesting tenant, not just that the variant ID exists globally.
- Acceptance: A Tenant Admin cannot enroll a product variant that doesn't belong to their tenant's catalog into a flash sale.

### Documentation Accuracy

**REQ-040-006**: `documentation/modules/flash-sale.md` must be corrected to reflect the module's actual implementation status.
- Acceptance: The doc's status line and feature descriptions match the actual code.

### Test Coverage

**REQ-040-007**: The FlashSale module must have a `Modules/FlashSale/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD across Admin/Tenant, activation/expiry transitions (including the race-safety fix), price resolution windowing, and stock-cap enforcement (REQ-040-001/002).
- Acceptance: `php artisan test Modules/FlashSale` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `sold_count` never incremented anywhere — stock cap unenforceable | `documentation/modules/flash-sale.md` documented business rule | High |
| No checkout-time re-verification of flash-sale eligibility | `documentation/modules/flash-sale.md` documented invariant | High |
| Status transitions have no transaction/locking — race condition | Constitution convention (`DB::transaction()` for service business logic) | Medium |
| Timezone normalization not explicit/validated on scheduling input | Data integrity convention | Low |
| `FlashSaleStatus` enum missing standard helper set | Constitution Principle III | Low |
| `product_variant_id` enrollment validation has no tenant-scoping | Constitution Principle I | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | Medium |
| `documentation/modules/flash-sale.md` claims scaffold-only status; module is fully implemented | Documentation accuracy | Medium |

## Success Criteria

- No flash sale can sell more units than its `stock_limit`, even under concurrent order confirmation.
- No expired or over-cap flash sale price is honored at order confirmation.
- Concurrent status-transition attempts cannot corrupt a flash sale's state.
- A Tenant Admin cannot enroll a variant outside their tenant's catalog.
- `documentation/modules/flash-sale.md` accurately reflects implementation status.
- `php artisan test Modules/FlashSale` exists and passes.
- No behavior change to already-correct price resolution, scheduling display, or CRUD.

## Tenant Isolation Rules

- Every `FlashSale`/`FlashSaleProduct` record belongs to exactly one tenant, invisible to other tenants except via Admin's cross-tenant view.
- `tenant_id` is never read from the request body for Tenant/User guards.
- Product variant enrollment must additionally confirm same-tenant catalog membership (REQ-040-005).

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| FlashSale (`flash_sales`) | Time-boxed campaign | Yes |
| FlashSaleProduct (`flash_sale_products`) | Enrolled variant, sale price, stock cap, sold count | Yes (via `flash_sale_id`), must also match tenant on `product_variant_id` |

## Reference Modules

- `Modules/Pricing` (specs/036-pricing-audit) — `FlashSaleStage`'s consumption of `FlashSalePriceResolverInterface` is the confirmed-correct precedent this audit found; no changes needed to that side of the contract.
- `Modules/Order` — REQ-040-001/002's order-confirmation hook must follow whatever event/observer pattern Order's own (not-yet-audited) module uses for post-payment side effects; if Order isn't audited yet when this plan is implemented, mirror the queued-job/event convention documented in `documentation/planning/10-events-jobs-queues.md`.

## Documentation Sources

- `documentation/modules/flash-sale.md` (to be corrected per REQ-040-006)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `documentation/planning/10-events-jobs-queues.md` (event/job convention for the order-confirmation hook)
- `.specify/memory/constitution.md` Principles I, III, VII
- `specs/036-pricing-audit/spec.md`, `research.md` (FlashSaleStage/FlashSalePriceResolverInterface context)

## Edge Cases

- What should happen if `sold_count` reaches `stock_limit` exactly mid-checkout for two simultaneous orders on the last unit? → Resolved in Clarifications.
- Should the order-confirmation hook live in `Modules/FlashSale` (listening for an Order-confirmed event) or in `Modules/Order` (calling into FlashSale's service)? → Resolved in Clarifications.

## Assumptions

- REQ-040-001's atomic increment is implemented as a single conditional `UPDATE ... SET sold_count = sold_count + :qty WHERE id = :id AND sold_count + :qty <= stock_limit`, checked via affected-row-count, rather than a `lockForUpdate()` read-then-write (lower lock contention for a hot promotional path).
- Order module's event/observer system is assumed to exist in a form FlashSale can listen to (an `OrderConfirmed` domain event) since `documentation/planning/10-events-jobs-queues.md` documents this pattern platform-wide; if Order's actual implementation differs when this plan lands, the integration point must be adapted, not the increment logic itself.

## Dependencies

- **Requires**: None for the FlashSale-internal fixes (REQ-040-003/004/005/006/007). REQ-040-001/002 requires an integration point in `Modules/Order` (an order-confirmed event/hook) — if Order (Tier 7, not yet audited) doesn't yet emit this, the increment logic should be written against the documented event contract and wired in once Order's own spec lands.
- **Enables**: None directly.

## Out of Scope

- No change to `Pricing\FlashSaleStage` — confirmed already correct.
- No redesign of the flash-sale scheduling model (single start/end window per campaign).
- No vendor-facing flash-sale feature — vendor surface correctly remains an inert stub.

## Clarifications

### Session 2026-07-08

- Q: Under concurrent last-unit checkout, should the second order fail outright or silently fall back to regular price for that line item? → A: Fall back to regular price silently for that line item (not fail the whole order) — mirrors REQ-040-002's re-verification behavior for an already-expired/capped sale, keeping the two scenarios (time-expired, stock-capped) consistent from the customer's perspective; the order still completes, just without the flash-sale discount on that line.
- Q: Should the order-confirmation hook be an event FlashSale listens for (emitted by Order), or a direct call from Order into a FlashSale service method? → A: Event-based — FlashSale registers a listener for an `OrderConfirmed`-style domain event, consistent with `documentation/planning/10-events-jobs-queues.md`'s documented platform-wide event/job convention and avoiding a direct Order→FlashSale service dependency (Order shouldn't need to know FlashSale exists; FlashSale reacts to the generic confirmation event).

## Notes

- Both clarifications keep FlashSale decoupled from Order's internals, consistent with the constitution's Module-First Architecture principle and the already-correct `FlashSalePriceResolverInterface` contract pattern this audit confirmed elsewhere in the module.
