# Research: Inventory Module Audit

No `NEEDS CLARIFICATION` markers remain — the one ambiguity (branch-grant
scope) was resolved in `/speckit.clarify`. This file documents the remaining
implementation-pattern decisions.

## Decision: Tenant-scoping fix location

**Decision**: Add `'tenantId' => $tenantId` to the filter array built in
`Vendor/InventoryBalanceController::index()`, resolving `$tenantId` via
`ResolvesTenantContext::resolvedTenantId()` (the same trait `Vendor/InventoryAdjustmentController`
already imports), reusing the already-correct `InventoryBalanceFilter::tenantId()` method.

**Rationale**: The filter method already exists and is already correct
(confirmed by reading `InventoryBalanceFilter.php`) — this is purely a
missing wire-up in one controller, not a new capability to build.

**Alternatives considered**: A global scope on `InventoryBalance` enforcing
tenant match automatically — rejected per the constitution's Tenant
Isolation Mandate, which defers the `BelongsToTenant` global-scope rollout
to a dedicated platform-wide effort; this is exactly the kind of one-off
ad hoc global scope that mandate warns against introducing module-locally.

## Decision: Sequencing REQ-049-002 after 047

**Decision**: `Vendor/InventoryAdjustmentController::store()`'s
`?? Auth::guard('vendor-api')->user()->tenant_id` fallback is left in place
in *this* spec's initial task ordering, removed only in a task explicitly
gated on `047-shipping-audit`'s trait fix having landed.

**Rationale**: Before 047's fix, `resolvedTenantId()` genuinely returns
`null`/`0` for the vendor-api guard — removing the fallback today would
leave this endpoint completely non-functional (worse than today, where the
fallback at least *attempts* something, even though both paths currently
fail the same way). After 047 lands, `resolvedTenantId()` alone works
correctly and the fallback becomes purely confusing dead code.

**Alternatives considered**: Removing the fallback in this spec regardless,
treating 047 as already-merged — rejected: this spec must be
independently reviewable and mergeable without assuming another spec's
implementation has already shipped; the sequencing note in tasks.md makes
the dependency explicit instead.

## Decision: Reservation engine test coverage

**Decision**: `ReservationEngineTest.php` covers: concurrent reservation
attempts against the same balance (only one succeeds when stock is
insufficient for both), `confirmReservation()` correctly decrementing both
`on_hand` and `reserved`, `releaseReservation()`'s `GREATEST(...,0)` floor
preventing negative `reserved`, and `applyAdjustment()`'s idempotency (a
second call on an already-`applied` adjustment is a no-op).
`VendorInventoryBalanceTest.php` covers REQ-049-001's tenant-scoping fix.

**Rationale**: The reservation engine is the platform's central
anti-oversell mechanism and currently has zero test coverage despite being
this thoroughly engineered — Principle VII's "every public service method
SHOULD be coverable" applies with particular force here given the business
risk of a regression.

**Alternatives considered**: Testing only the two controller fixes and
skipping the underlying engine — rejected: given this is the first spec to
add any tests to Inventory at all, and the engine is this business-critical,
covering it now is higher-value than deferring to a hypothetical future pass.
