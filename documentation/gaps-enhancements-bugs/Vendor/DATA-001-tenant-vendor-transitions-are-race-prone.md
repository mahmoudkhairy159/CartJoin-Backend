# [DATA] Tenant-vendor transitions are race-prone

**Module:** Vendor
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Vendor/App/Services/TenantVendorService.php:77-115`

**Related code:**
- `Modules/Vendor/App/Enums/TenantVendorStatus.php`
- `Modules/Vendor/App/Events/TenantVendorStatusChanged.php`
- `Modules/Vendor/Tests/Feature/TenantVendorStateMachineTest.php:83-159`
- `Modules/Vendor/Tests/Feature/TenantVendorStatusChangedEventTest.php:25-54`

**Related documentation:**
- `documentation/business-rules.md:30`
- `documentation/modules/vendor.md:466-483`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

The transition method reads the current state, validates the requested edge in PHP, then performs an unconditional model update. There is no transaction with row lock and no compare-and-swap predicate requiring the database status to remain the value that was validated.

## Evidence

- `getOneById()` loads a snapshot before validation.
- `canTransitionTo()` evaluates only that snapshot.
- `$association->update()` writes by primary key without the expected prior status.
- An event is emitted from each request using its own stale `$current` value.
- Existing tests exercise serial legal/illegal edges and event presence, not concurrent transitions.

## Expected behavior

Exactly one transition from a given persisted state commits. A competing request observes the new state or fails with a deterministic conflict/invalid-transition response, and downstream events represent only committed state order.

## Actual behavior

Two requests can validate the same old state, both update successfully, and emit contradictory events; the final database status is last-writer-wins.

## Why it matters

Vendor marketplace eligibility controls storefront/catalog visibility. Racing approval/rejection or reactivation/suspension can produce an incorrect final relationship and inconsistent downstream cache or indexing reactions.

## Root cause

The state machine is enforced outside an atomic database transition boundary.

## Reproduction / Failure scenario

1. Start with a pending association.
2. Concurrently submit approve and reject.
3. Both requests read pending and pass their legal-edge checks.
4. Both write and emit a pending-to-X event; the last write silently wins.

## Suggested direction

Perform transition validation and mutation inside one database transaction using `lockForUpdate()`, or use a conditional update keyed by ID and expected status and require exactly one affected row. Dispatch the event after commit.

## Tests required

- Concurrent approve/reject from pending allows exactly one committed transition.
- Concurrent suspend/reactivation cannot overwrite a newly committed state.
- Only the committed transition emits an event, after commit.
- Conflict responses are deterministic and leave audit metadata consistent.

## Affected modules

- Storefront, Product, Search, and RecommendationEngine — consume vendor eligibility changes.

## Dependencies / Related findings

- [DATA-003](DATA-003-transition-audit-provenance-is-overwritten-and-ambiguous.md)

## Recommendation

Make the state transition atomic before relying on the events for cache or search consistency.

## Acceptance criteria

- Transition validity is checked against locked/current database state.
- A stale competing write cannot report success.
- Events are emitted only for committed transitions and preserve their actual prior/new states.
- Concurrency regression coverage proves last-writer-wins is eliminated.

