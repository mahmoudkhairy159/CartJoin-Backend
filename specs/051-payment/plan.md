# Implementation Plan: Payment Module — Implementation

**Branch**: `051-payment` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/051-payment/spec.md`

## Summary

Payment is scaffold-only with correctly-designed migrations, but its doc
wrongly describes owning Refund (a fully separate `Modules/Refund/` already
exists — this spec corrects scope accordingly). This plan builds gateway
configuration, a `PaymentGatewayInterface` contract with a `CodGateway`
driver (per Clarifications — the MVP's only real driver), signature-verified
idempotent webhook processing mirroring `ShippingProvider`'s (048)
already-correct pattern, and binds `PaymentService` to `Order`'s (050)
`PaymentInitiatorInterface` so checkout's payment step actually works.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository` — no new dependency. Binds to `Modules\Order\App\Contracts\PaymentInitiatorInterface` (defined in 050). Reuses `Modules\Inventory\App\Contracts\InventoryServiceInterface::releaseReservation()` for the payment-failure path.

**Storage**: MySQL/MariaDB. No new migration — `payment_gateways`/`payment_intents`/`payments`/`payment_events` already exist and match the doc exactly (the `refunds` table is explicitly out of scope per this spec's Compliance Gaps correction).

**Testing**: PHPUnit feature tests under `Modules/Payment/tests/Feature`, to be registered in `phpunit.xml`. Webhook idempotency and signature-rejection get dedicated tests.

**Target Platform**: Existing Laravel API, Admin/Tenant/User guards plus a public signature-verified webhook surface.

**Performance Goals**: Webhook endpoint must return 200 quickly (event stored + job dispatched, not processed synchronously), matching the doc's own documented flow.

**Constraints**: Order state must never change except via a verified webhook — no redirect/return-URL handler may mutate payment or order status, per REQ-051-003.

**Scale/Scope**: One new backed-enum set (`PaymentIntentStatus`, `PaymentStatus`, `PaymentGatewayProvider`), full Controller→Service→Repository→Contract stack, one gateway driver (`CodGateway`), 0 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — All payment tables already carry `tenant_id`; webhook tenant resolution derives from the matched `PaymentIntent`/`Order`, never the payload directly (per spec's Tenant Isolation Rules).
- **Principle II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout; `PaymentGatewayInterface` isolates provider-specific logic from `PaymentService`; binds to Order's own consumer-owned port rather than Order depending on Payment's models.
- **Principle III (Convention Over Invention)** — New backed enums with the standard helper set; webhook ingestion reuses `048-shipping-provider-audit`'s already-correct dedupe/signature pattern verbatim.
- **Principle IV (Layered Guards and RBAC)** — `config/acl.php`/`tenant_acl.php` needed (currently absent); the webhook surface intentionally has no guard (signature is the trust boundary, matching 048's precedent).
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/payment*`, plus `webhooks/{provider}` outside the versioned API surfaces (matching ShippingProvider's own webhook route convention).
- **Principle VII (Observability and Testability)** — Full feature-test coverage from day one, with particular focus on webhook idempotency/signature-rejection and the `PaymentInitiatorInterface` binding.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/051-payment/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Payment/App/
├── Enums/
│   ├── PaymentIntentStatus.php     # NEW
│   ├── PaymentStatus.php           # NEW
│   └── PaymentGatewayProvider.php  # NEW — stripe/paypal/tap/paymob/cod/bank_transfer
├── Contracts/
│   ├── PaymentServiceInterface.php    # NEW
│   └── PaymentGatewayInterface.php    # NEW
├── Gateways/
│   └── CodGateway.php              # NEW — the only real driver in this MVP
├── Jobs/
│   └── ProcessPaymentWebhookJob.php # NEW — queue: critical
├── Services/
│   └── PaymentService.php          # NEW — implements both PaymentServiceInterface and Order's PaymentInitiatorInterface
├── Repositories/
│   ├── PaymentGatewayRepository.php  # NEW
│   ├── PaymentIntentRepository.php   # NEW
│   └── PaymentRepository.php         # NEW
├── Http/
│   ├── Controllers/{Admin,Tenant,User,Webhook}/PaymentController.php   # NEW (User's replaces the stub)
│   ├── Requests/Tenant/PaymentGateway/*Request.php                     # NEW
│   └── Resources/{Admin,Tenant,User}/Payment/{PaymentResource,PaymentCollection}.php   # NEW — never expose gateway credentials
└── Providers/
    └── PaymentServiceProvider.php   # MODIFIED — bind PaymentServiceInterface + Order's PaymentInitiatorInterface to PaymentService, bind PaymentGatewayInterface to CodGateway

Modules/Payment/config/
├── acl.php          # NEW
└── tenant_acl.php    # NEW

Modules/Payment/routes/
└── webhook.php       # NEW — public, signature-verified

Modules/Payment/tests/Feature/   # NEW — PaymentServiceTest, WebhookProcessingTest, GatewayCredentialSecurityTest
```

**Structure Decision**: No new migrations. Full new Controller/Service/
Repository/Contract stack, one gateway driver (`CodGateway`), and a binding
of `Order`'s existing `PaymentInitiatorInterface` to this module's concrete
`PaymentService` — the cross-module wiring this whole tier has been building
toward.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
