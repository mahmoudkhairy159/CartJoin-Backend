# Research: OrderReturn Module Implementation

No `NEEDS CLARIFICATION` markers remain — the one ambiguity (vendor
approval authority) was resolved in `/speckit.clarify`. This file documents
the remaining implementation-pattern decisions.

## Decision: State machine authority table

**Decision**: `ReturnService::updateStatus()` uses a single declarative
transition table (mirroring Order's 050 own `OrderService::updateStatus()`
pattern) with an actor-restriction column: `pending→approved`/`rejected`
requires `tenant-api`/`admin-api`; `approved→received` and
`received→{restocked,exchanged}` may be driven by either Tenant Admin
action or a Vendor Admin's advisory recommendation *recorded and surfaced*,
but the actual status write always executes as a Tenant Admin action per
Clarifications — a Vendor Admin's own API call updates only
`ReturnItem.condition`/`restock` and a recommendation field, never
`ReturnRequest.status` directly.

**Rationale**: Directly reuses the declarative-transition-table pattern
already validated for Order's (050) state machine, and encodes this spec's
Clarifications answer (Vendor input advisory, Tenant Admin authoritative)
the same way Order encoded its own Tenant-only-cancellation rule — in the
Service's transition table, not scattered controller-level checks.

**Alternatives considered**: Letting a Vendor Admin's approval on their own
lines directly flip a per-vendor sub-status while the parent stays separate
— rejected: the schema has one `status` column on `ReturnRequest`, no
per-vendor sub-status column exists or is being added (per this spec's own
Assumptions, consistent with Order's 050 no-new-vendor-schema resolution).

## Decision: Inventory restock call — direct, not lazy

**Decision**: `ReturnService::restock()` calls
`Modules\Inventory\App\Contracts\InventoryServiceInterface` directly via
constructor injection (no try/catch lazy-resolve wrapper) — Inventory is
real, audited, already-bound code (049), not a not-yet-built dependency.

**Rationale**: The lazy-port pattern (`FeatureUnavailableException`) exists
specifically for producers that don't exist yet or are genuinely optional.
Inventory is neither — it's a hard, already-satisfied dependency, so a
normal constructor-injected interface is the correct, simpler choice,
avoiding unneeded defensive code around a binding that reliably exists.

**Alternatives considered**: Wrapping the Inventory call in the same
lazy-resolve pattern used for Refund, "just in case" — rejected as
inconsistent over-defensiveness; Inventory's `InventoryServiceInterface` is
bound in its own always-loaded `InventoryServiceProvider`, not an optional
integration.

## Decision: Refund trigger — lazy, matching Refund's own current build state

**Decision**: `ReturnService::triggerRefund()` resolves
`Modules\Refund\App\Contracts\RefundServiceInterface` via the container
inside a try/catch, wrapping `BindingResolutionException` in
`FeatureUnavailableException` — identical to how `Refund` (052) itself
treats `Wallet`/`Commission`, since `Refund`'s own concrete implementation
is specced in this same tier but not yet built by a human running
`/speckit.implement`.

**Rationale**: Consistent with this rollout's convention: a dependency that
is *specced* but not yet *implemented* is treated the same as one that
doesn't exist at all, from the consuming module's perspective, until a
human actually runs `/speckit.implement` for it.

**Alternatives considered**: Treating Refund as a hard dependency since its
spec already exists — rejected: a spec is not code; this rollout's own
constitution keeps `/speckit.implement` human-run and deliberate, so no
module can assume a sibling's specced-but-unbuilt interface is actually
bound at runtime.

## Decision: `orderreturn.return_window_days` config shape

**Decision**: `ReturnPolicyService::getReturnWindowDays(int $tenantId): int`
reads `config('orderreturn.return_window_days', 14)` today, ignoring
`$tenantId` — the parameter is kept in the method signature from day one so
a future per-tenant `Settings` lookup can replace the config read without
changing any caller.

**Rationale**: Per REQ-053-006, this is explicitly an interim source. Naming
the parameter in the signature now (even though unused today) means no
future caller needs to change when the real per-tenant value is wired in.

**Alternatives considered**: A zero-argument config helper with no
`$tenantId` parameter at all — rejected: every caller would need updating
later to pass tenant context once `Settings` exists; keeping the parameter
now is a no-cost forward-compatibility measure.

## Decision: Test coverage scope

**Decision**: `ReturnEligibilityTest.php` (window expired, non-returnable
category, happy path), `ReturnStatusTransitionTest.php` (every allowed/
disallowed transition, Vendor advisory-only enforcement),
`VendorReturnScopingTest.php` (404 on cross-vendor/cross-tenant),
`ReturnRestockTest.php` (only `condition IN (new,good)` + `restock=true`
items increase `on_hand`, verified against Inventory's real balance).

**Rationale**: Matches this tier's established test-scope pattern (Order
050, Payment 051, Refund 052); the restock test is weighted specifically
because it's this spec's one direct integration with real, already-shipped
code (Inventory) and must not regress it.

**Alternatives considered**: None — baseline expected, closing out this
tier's testing rigor.
