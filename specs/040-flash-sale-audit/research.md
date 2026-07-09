# Phase 0 Research: FlashSale Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: Atomic conditional `UPDATE` for `sold_count`, not `lockForUpdate()`

- **Rationale**: A single `UPDATE flash_sale_products SET sold_count = sold_count + :qty WHERE id = :id AND sold_count + :qty <= stock_limit`, checked via affected-row-count, avoids holding a row lock across the surrounding order-confirmation transaction on what is expected to be a high-contention hot path during a live flash sale.
- **Alternatives considered**: `lockForUpdate()` + read-check-write (rejected — correct but holds a lock longer than necessary for a simple bounded-increment; the conditional-`UPDATE` approach is a standard, lower-contention pattern for exactly this "don't exceed a cap" problem).

## Decision: Event-based integration with Order (`OrderConfirmed` listener owned by FlashSale)

- **Rationale**: Per Clarifications, this keeps `Modules/Order` from needing to know FlashSale exists — FlashSale reacts to a generic confirmation event, matching `documentation/planning/10-events-jobs-queues.md`'s documented platform-wide convention and the constitution's Module-First Architecture principle.
- **Alternatives considered**: Direct service call from Order into FlashSale (rejected — creates an unnecessary compile-time dependency from a core module (Order) onto a promotional module (FlashSale), backwards from the natural ownership direction).

## Decision: Failed re-verification falls back to regular price, not order failure

- **Rationale**: Per Clarifications, this keeps the two "flash sale no longer honorable" scenarios (time-expired, stock-capped) consistent — the order still completes, just without the discount on that line item, rather than forcing a customer-visible checkout failure for something outside their control.
- **Alternatives considered**: Reject the order/require re-confirmation from the customer (rejected — poor UX for what is fundamentally a pricing-availability edge case, not a validation error).

## Decision: `DB::transaction()` + `lockForUpdate()` for status transitions

- **Rationale**: Unlike the high-frequency `sold_count` increment, status transitions (activate/end/cancel) are low-frequency and benefit from the simpler, fully-safe read-check-write-under-lock pattern already used elsewhere in the codebase for state-machine transitions (e.g. Vendor's `TenantVendor` approval flow).
- **Alternatives considered**: Optimistic locking via a version column (rejected — no precedent elsewhere in the codebase; pessimistic locking is the established convention for low-frequency state transitions).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`FlashSalePriceResolverInterface` / `FlashSaleStage` contract** — confirmed correctly implemented and bound; no Eloquent leakage into Pricing. This is the rollout's reference example for how a Pricing stage *should* consume a sibling module.
- **No vendor-guard `VendorAdmin.tenant_id` bug** — confirmed `routes/vendor-api.php` is empty with no fallback resolution code at all, unlike Banner (038, this tier) which had dead-but-present broken code.
- **Layering, envelope, FormRequests, migration `down()`s** — confirmed correct.
