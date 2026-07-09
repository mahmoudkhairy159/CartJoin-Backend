# Implementation Plan: FlashSale Module — Compliance Audit

**Branch**: `040-flash-sale-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/040-flash-sale-audit/spec.md`

## Summary

FlashSale is fully implemented and is this rollout's cleanest example of correct contract-based cross-module design (`FlashSalePriceResolverInterface`). This plan closes two functional gaps — unenforceable stock caps (`sold_count` never incremented) and missing checkout-time re-verification — adds transaction/locking safety to status transitions, tenant-scopes variant enrollment, brings the enum to standard contract, corrects stale documentation, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency. Assumes an `OrderConfirmed`-style domain event exists or will exist per `documentation/planning/10-events-jobs-queues.md`'s documented convention.

**Storage**: MySQL/MariaDB. No schema change — `sold_count`/`stock_limit` columns already exist on `flash_sale_products`.

**Testing**: PHPUnit feature tests under `Modules/FlashSale/tests/Feature`, registered in `phpunit.xml`; includes a concurrency-oriented test for the atomic increment and the status-transition locking fix.

**Target Platform**: Existing Laravel API; the stock-cap/re-verification fix touches the Order-confirmation integration point (event listener owned by FlashSale).

**Performance Goals**: REQ-040-001's atomic conditional `UPDATE` is chosen over `lockForUpdate()` specifically to minimize lock contention on a hot promotional path.

**Constraints**: Zero behavior regression to already-correct `FlashSalePriceResolverInterface` consumption by Pricing, scheduling display, and CRUD.

**Scale/Scope**: Single module (plus one cross-module event-listener touchpoint), 7 requirements (2 High functional, 1 Medium race-safety, 1 Medium tenant-scoping, 2 Low/Medium hygiene, 1 test-coverage).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-040-005 closes the variant-enrollment tenant-scoping gap.
- **Principle II (Module-First Architecture)** — PASS; REQ-040-001/002's event-based integration (per Clarifications) keeps FlashSale decoupled from Order internals, consistent with this principle.
- **Principle III (Convention Over Invention)** — REQ-040-004 (enum helpers) and REQ-040-001's `DB::transaction()`/conditional-update convention bring the module into line with established patterns.
- **Principle IV (Layered Guards and RBAC)** — PASS; no gap found (vendor surface correctly inert).
- **Principle V (Migration Discipline)** — No new migration required; `sold_count`/`stock_limit` already exist.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-040-007 brings this into compliance.

No violations requiring Complexity Tracking justification — no NON-NEGOTIABLE (Principle I/II/IV) gate concern is open; REQ-040-001/002 are High-severity functional gaps, not tenant-isolation breaks.

## Project Structure

### Documentation (this feature)

```text
specs/040-flash-sale-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/FlashSale/
├── App/
│   ├── Services/FlashSaleService.php  # MODIFIED — DB::transaction()/lockForUpdate() on activate/end/cancel (REQ-040-003)
│   ├── Services/FlashSaleProductService.php  # MODIFIED — atomic sold_count increment method (REQ-040-001)
│   ├── Jobs/{ActivateScheduledFlashSales,EndExpiredFlashSales}.php  # MODIFIED — same transaction safety (REQ-040-003)
│   ├── Listeners/IncrementFlashSaleSoldCount.php  # NEW — listens for OrderConfirmed, calls the atomic increment (REQ-040-001/002)
│   ├── Http/Requests/Tenant/FlashSaleProduct/{Store,Update}FlashSaleProductRequest.php  # MODIFIED — tenant-scoped variant validation (REQ-040-005)
│   ├── Enums/FlashSaleStatus.php  # MODIFIED — standard helper set (REQ-040-004)
│   └── Providers/FlashSaleEventServiceProvider.php  # MODIFIED — register the new listener
└── tests/Feature/  # NEW — FlashSaleControllerTest, FlashSaleTransitionRaceTest, FlashSaleStockCapTest

documentation/modules/flash-sale.md  # MODIFIED — status corrected (REQ-040-006)
```

**Structure Decision**: One new event listener, no new migration. All other changes are within existing Service/Job/Request/Enum files.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
