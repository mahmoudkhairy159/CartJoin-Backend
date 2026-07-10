# Implementation Plan: Inventory Module — Compliance Audit

**Branch**: `049-inventory-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/049-inventory-audit/spec.md`

## Summary

Inventory's reservation engine (atomic conditional UPDATE, idempotent
adjustments, chunked expiry sweep) is exceptionally solid and needs no
changes. The Vendor surface has one real gap: `InventoryBalanceController::index()`
never scopes by tenant, only vendor — a cross-tenant stock-level leak for
vendors selling on multiple tenants. `InventoryAdjustmentController::store()`
already anticipates the shared `ResolvesTenantContext` bug (fixed in
`047-shipping-audit`) with a defensive fallback that becomes dead code once
that fix ships. This plan closes the tenant-scoping gap, removes the
soon-to-be-dead fallback (sequenced after 047), and closes the strict-types/
test-coverage hygiene gaps. Per Clarifications, no branch-grant work is in scope.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `tucker-eric/eloquentfilter` — no new dependency. Reuses the already-correct `InventoryBalanceFilter::tenantId()` method.

**Storage**: MySQL/MariaDB. No new migration — REQ-049-001 is a controller-layer filter-array change; REQ-049-002 is a one-line cleanup.

**Testing**: PHPUnit feature tests under `Modules/Inventory/tests/Feature`, to be registered in `phpunit.xml` (confirmed absent). This plan also adds the first tests for the core reservation engine itself (atomic reserve/confirm/release), since Principle VII flags it as untested despite being the platform's central anti-oversell mechanism.

**Target Platform**: Existing Laravel API, Vendor guard surface primarily affected.

**Performance Goals**: None targeted; the reservation engine's existing single-statement-UPDATE performance characteristic is preserved unchanged.

**Constraints**: Zero behavior regression to the already-correct reservation/confirm/release/adjust/transfer logic; REQ-049-002 must not be applied before `047-shipping-audit`'s trait fix actually ships, per the spec's own Assumptions (removing the fallback early would leave the endpoint with no working tenant resolution).

**Scale/Scope**: One controller filter-array fix, one one-line cleanup (sequenced), 3 strict-types additions, new baseline test coverage including the reservation engine itself.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-049-001 directly closes a High-severity gap (Vendor balance listing crosses tenant boundaries); this plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle (I) are rejected.
- **Principle II (Module-First Architecture)** — PASS; no layering change.
- **Principle III (Convention Over Invention)** — REQ-049-001 reuses the already-correct `InventoryBalanceFilter::tenantId()` method rather than writing new scoping logic; REQ-049-002 removes duplicated/dead resolution logic in favor of the single corrected path.
- **Principle IV (Layered Guards and RBAC)** — PASS; existing `vendorPermission:` middleware unchanged.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — This plan adds the first tests for the module, explicitly including the core reservation engine (currently untested despite being the platform's central anti-oversell mechanism).

No violations requiring Complexity Tracking justification — REQ-049-001 (High, Principle I) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/049-inventory-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Inventory/App/
├── Http/Controllers/Vendor/
│   ├── InventoryBalanceController.php      # MODIFIED — add tenantId to filter array (REQ-049-001)
│   └── InventoryAdjustmentController.php   # MODIFIED — remove dead fallback, sequenced after 047 (REQ-049-002)
└── Providers/
    ├── InventoryServiceProvider.php        # MODIFIED — add declare(strict_types=1); (REQ-049-003)
    ├── RouteServiceProvider.php            # MODIFIED — add declare(strict_types=1); (REQ-049-003)
    └── EventServiceProvider.php            # MODIFIED — add declare(strict_types=1); (REQ-049-003)

Modules/Inventory/tests/Feature/   # NEW — VendorInventoryBalanceTest, ReservationEngineTest
```

**Structure Decision**: No new files or migrations. Two targeted controller
fixes (one immediate, one sequenced after a sibling spec's fix ships) and 3
one-line strict-types additions. New PHPUnit feature tests under a new
`tests/Feature/` directory (must be added to `phpunit.xml`'s testsuites —
confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-049-001 resolves the one NON-NEGOTIABLE Principle I gate concern.*
