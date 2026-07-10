# Implementation Plan: Refund Module — Implementation

**Branch**: `052-refund` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/052-refund/spec.md`

## Summary

Refund is the barest scaffold in this rollout — migrations exist but no
models, no Contracts/Services/Repositories at all. This plan builds Eloquent
models for the four existing tables, a `RefundServiceInterface` with
`bcmath`-precise remaining-refundable-amount validation, gateway refund
execution through `Payment` (051)'s `PaymentGatewayInterface::refund()`
(webhook-confirmed, never trusting the synchronous response), Vendor
read-only visibility reusing the established dual-scoping pattern, and lazy,
gracefully-degrading ports for the three not-yet-built dependencies
(Wallet, Commission, OrderReturn's inventory-restock coordination).

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository` — no new dependency. Consumes `Modules\Payment\App\Contracts\PaymentGatewayInterface` (051). Lazily resolves `WalletServiceInterface`/`CommissionServiceInterface` (neither exists yet — both must raise `BindingResolutionException`, caught and wrapped in `FeatureUnavailableException`).

**Storage**: MySQL/MariaDB. No new migration — the four existing tables (`refunds`, `refund_items`, `refund_events`, `refund_status_history`) already match the doc's schema exactly.

**Testing**: PHPUnit feature tests under `Modules/Refund/tests/Feature`, to be registered in `phpunit.xml`. Refund-amount concurrency and webhook-confirmation get dedicated tests.

**Target Platform**: Existing Laravel API, Admin/Tenant/Vendor/User guards.

**Performance Goals**: The remaining-refundable-amount check must be transaction-safe against concurrent refund requests on the same order (mirroring Inventory's atomic-UPDATE precedent), not a race-prone read-then-write.

**Constraints**: A refund's `status` changes only via a signature-verified webhook (reusing Payment's own webhook infrastructure, not a new one) — never a synchronous API response.

**Scale/Scope**: One new `RefundStatus` backed enum, a full from-scratch Model/Controller/Service/Repository/Contract stack across 4 guards, 0 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — All refund tables already carry `tenant_id`; Vendor dual-scoping (REQ-052-003) reuses `047`/`049`/`050`'s established pattern.
- **Principle II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout; lazy-port resolution for Wallet/Commission mirrors Cart's (045) already-validated pattern rather than a direct model import into a module that doesn't exist yet.
- **Principle III (Convention Over Invention)** — New `RefundStatus` backed enum with the standard helper set; webhook-confirmation-only state changes reuse Payment's (051) already-established rule verbatim.
- **Principle IV (Layered Guards and RBAC)** — `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` all needed (currently absent).
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor,user}/v1/refunds...` per the doc's own documented endpoint list.
- **Principle VII (Observability and Testability)** — Full feature-test coverage from day one; refund-amount concurrency safety and webhook-confirmation-only state changes are the two guarantees weighted most heavily.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/052-refund/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Refund/App/
├── Enums/
│   └── RefundStatus.php            # NEW — pending/succeeded/failed
├── Models/
│   ├── Refund.php                  # NEW
│   ├── RefundItem.php              # NEW
│   ├── RefundEvent.php             # NEW
│   └── RefundStatusHistory.php     # NEW
├── Filters/
│   └── RefundFilter.php            # NEW
├── Contracts/
│   └── RefundServiceInterface.php  # NEW
├── Exceptions/
│   └── RefundAmountExceededException.php  # NEW
├── Repositories/
│   └── RefundRepository.php        # NEW
├── Services/
│   └── RefundService.php           # NEW
├── Http/
│   ├── Controllers/{Admin,Tenant,Vendor,User}/RefundController.php   # NEW (User's replaces the stub)
│   ├── Requests/{Tenant,User}/Refund/StoreRefundRequest.php          # NEW — accepts method: gateway|wallet (REQ-052-005)
│   └── Resources/{Admin,Tenant,Vendor,User}/Refund/{RefundResource,RefundCollection}.php   # NEW
└── Providers/
    └── RefundServiceProvider.php    # MODIFIED — bind RefundServiceInterface

Modules/Refund/config/
├── acl.php          # NEW
├── tenant_acl.php    # NEW
└── vendor_acl.php    # NEW

Modules/Refund/tests/Feature/   # NEW — RefundServiceTest, RefundConcurrencyTest, VendorRefundScopingTest, RefundWebhookTest
```

**Structure Decision**: No new migrations. Full from-scratch Model/
Controller/Service/Repository/Contract stack across all four guards, one new
backed enum, and lazy-port stubs for the three dependencies that don't exist
yet.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
