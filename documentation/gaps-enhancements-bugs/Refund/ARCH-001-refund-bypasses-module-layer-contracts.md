# [ARCH] Refund bypasses module layer contracts

**Module:** Refund
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; a repository-interface + narrow-ports rework is an architectural change, not a contained refactor)
**Confidence:** high

**Location(s):** `Modules/Refund/App/Services/RefundService.php:12-38`, `Modules/Refund/App/Providers/RefundServiceProvider.php:36-48`
**Related code:** `Modules/Refund/App/Services/RefundService.php:64-78`, `Modules/Refund/App/Services/RefundService.php:369-377`, `Modules/Refund/App/Services/RefundService.php:666-669`, `Modules/Refund/App/Services/RefundService.php:728-803`
**Related documentation:** `AGENTS.md`, `documentation/architecture.md`, `documentation/modules/refund.md:76-87`
**Related specs:** `specs/052-refund/spec.md:59-69`

## Description

`RefundService` injects a concrete repository and directly imports, queries, locks, and mutates models owned by Refund, Order, and Payment. This bypasses the repository-interface boundary and couples Refund orchestration to other modules' persistence details.

## Evidence

- The service constructor depends on concrete `RefundRepository`, not a repository interface.
- The module provider binds the service interface but does not bind a Refund repository interface.
- The service directly uses `OrderItem`, `Payment`, `PaymentGateway`, `Refund`, `RefundItem`, `RefundHistory`, and `RefundEvent` models.
- Allocation and transition logic issue direct cross-module queries and model updates from the service.
- Current repository conventions require `Controller -> ServiceInterface -> Service -> RepositoryInterface -> Model` and interface bindings in the module provider.

## Expected behavior

Refund orchestration should depend on module-owned contracts. Persistence should be centralized behind a Refund repository interface, and cross-module reads or commands should use narrow ports owned by the consuming module.

## Actual behavior

One large service owns orchestration, persistence, cross-module queries, provider dispatch, and downstream mutations.

## Why it matters

The coupling makes transaction boundaries hard to reason about, increases regression risk when Order or Payment schemas change, obstructs isolated testing, and contributes to the mixed-tender and rollback defects documented in this audit.

## Root cause

The Refund feature evolved by adding integrations directly to the original service rather than introducing explicit persistence and cross-module boundaries.

## Reproduction / Failure scenario

1. Payment or Order changes a model relation or persistence invariant.
2. Refund's direct model queries silently diverge from the owning module's rules.
3. Callers cannot substitute a contract implementation or test orchestration without real model behavior.

## Suggested direction

Introduce `RefundRepositoryInterface`; move Refund aggregate persistence and locking behind it; define narrow ports for Order refundable-line snapshots, Payment allocation/provider operations, and tender restoration. Split initiation, settlement, and reconciliation into focused application services while preserving atomic Refund-owned transitions.

## Tests required

- Contract tests for the Refund repository interface.
- Unit tests for orchestration using port fakes.
- Integration tests for Order, Payment, GiftCard, Wallet, and Commission adapters.
- Transaction-boundary tests proving downstream failures cannot undo terminal Refund state.

## Dependencies / Related findings

- `BUG-001-mixed-tender-refunds-can-overcompensate-customers.md`
- `BUG-002-downstream-failures-can-roll-back-confirmed-refunds.md`
- `DATA-001-refunds-do-not-identify-their-source-decision.md`

## Recommendation

Refactor the module toward explicit aggregate persistence and anti-corruption ports before adding further refund providers or tender types.

## Acceptance criteria

- Refund controllers depend only on `RefundServiceInterface`.
- Refund services depend on `RefundRepositoryInterface`, not the concrete repository or Refund Eloquent models.
- Cross-module data and commands flow through documented narrow contracts.
- Every interface is bound in `RefundServiceProvider`.
- Transaction ownership and after-commit integration behavior are explicit and covered by tests.
- No direct cross-module Eloquent imports remain in Refund application services.
