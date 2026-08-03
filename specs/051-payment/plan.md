# Implementation Plan: Payment Module — Implementation

**Branch**: `051-payment` | **Date**: 2026-08-03 (amended) | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/051-payment/spec.md`

## Summary

Payment is scaffold-only with correctly-designed migrations, but its doc
wrongly describes owning Refund (a fully separate `Modules/Refund/` already
exists — this spec corrects scope accordingly). This plan builds gateway
configuration, a `PaymentGatewayInterface` contract carrying a
`capabilities(): GatewayCapabilities` declaration that classifies each driver
by `kind` (`online` | `manual`), three working drivers — `CodGateway` and
`BankTransferGateway` (manual kind) and `PaymobGateway` (online kind) —
signature-verified idempotent webhook processing mirroring `ShippingProvider`'s
(048) already-correct pattern, a manual capture path with proof upload and
admin approval/rejection, zero-total settlement via `system_credit`, and binds
`PaymentService` to `Order`'s (050) `PaymentInitiatorInterface` so checkout's
payment step actually works end-to-end.

Four new migrations extend the scaffold to support the two-gateway-kind scope:
`payments` gains `refunded_amount`, `refunded_at`, `proof_path`,
`confirmed_by` morph columns, extended `status` enum, and a null-tolerant
unique index; `orders` gains `paid_at` and an extended `payment_status` enum.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository` — no new dependency. Binds to `Modules\Order\App\Contracts\PaymentInitiatorInterface` (defined in 050). Reuses `Modules\Inventory\App\Contracts\InventoryServiceInterface::releaseReservation()` for the payment-failure path.

**Storage**: MySQL/MariaDB. **4 new migrations** (see `data-model.md`):
1. `payments.refunded_amount` + `payments.refunded_at` — Refund cache for `052`.
2. `payments.proof_path` + `nullableMorphs('confirmed_by')` — manual capture audit trail.
3. `payments.status` enum extension + nullable `provider_transaction_id` + unique index rebuild.
4. `orders.paid_at` + `orders.payment_status` enum extension (owned here, lives in Payment's migrations dir).

**Testing**: PHPUnit feature tests under `Modules/Payment/tests/Feature`, to be registered in `phpunit.xml`. Webhook idempotency, signature-rejection, manual capture lifecycle, zero-total settlement, and Paymob HMAC verification get dedicated tests.

**Target Platform**: Existing Laravel API, Admin/Tenant/User guards plus a public signature-verified webhook surface (Paymob only — manual gateways have no webhook).

**Performance Goals**: Webhook endpoint must return 200 quickly (event stored + job dispatched, not processed synchronously), matching the doc's own documented flow.

**Constraints**: Order/payment state must never change except via the verified authority for its gateway kind — a signature-verified webhook (online) or an authenticated tenant-admin action (manual). No redirect/return-URL handler may mutate payment or order status (REQ-051-003).

**Scale/Scope**: Four new backed-enum sets (`PaymentIntentStatus`, `PaymentStatus`, `PaymentGatewayProvider`, `GatewayKind`), one readonly DTO (`GatewayCapabilities`), full Controller→Service→Repository→Contract stack across four surfaces (Admin, Tenant, User, Webhook), three gateway drivers (two manual + one online), 4 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** ✅ — All payment tables already carry `tenant_id`; webhook tenant resolution derives from the matched `PaymentIntent`/`Order`, never the payload directly. Manual capture approval checks tenant ownership. Proof upload verifies user+tenant scope.
- **Principle II (Module-First Architecture)** ✅ — `Controller → ServiceInterface → Service → Repository → Model` throughout; `PaymentGatewayInterface` isolates provider-specific logic from `PaymentService`; binds to Order's own consumer-owned port rather than Order depending on Payment's models.
- **Principle III (Convention Over Invention)** ✅ — New backed enums with the standard helper set; `GatewayCapabilities` is a plain readonly DTO (no new dependency); webhook ingestion reuses `048-shipping-provider-audit`'s already-correct dedupe/signature pattern.
- **Principle IV (Layered Guards and RBAC)** ✅ — `config/acl.php`/`tenant_acl.php` needed (currently absent); the webhook surface intentionally has no guard (signature is the trust boundary, matching 048's precedent). Manual capture endpoints gated behind `tenantPermission:payments.capture.confirm`.
- **Principle V (Migration Discipline)** ✅ — 4 additive, reversible migrations with working `down()` methods. `orders` migration lives in `Modules/Payment/Database/migrations/` because Payment writes those columns; `050-order`'s migrations are not reopened.
- **Principle VI (API Surface Consistency)** ✅ — Routes follow `api/{admin,tenant,user}/v1/payment*`, plus `api/webhooks/payments/paymob` under the versioned API surface (not bare `/webhooks/`). `POST /webhooks/cod` is explicitly removed — its "always-true" signature was an unauthenticated path to marking an order paid.
- **Principle VII (Observability and Testability)** ✅ — Full feature-test coverage from day one, with dedicated tests for webhook idempotency/signature-rejection, manual capture lifecycle, zero-total settlement, Paymob HMAC, and the `PaymentInitiatorInterface` binding. `ProcessPaymentWebhookJob` queued on `critical`.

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
│   └── api-contracts.md
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Payment/
├── App/
│   ├── Enums/
│   │   ├── PaymentIntentStatus.php     # NEW
│   │   ├── PaymentStatus.php           # NEW
│   │   ├── PaymentGatewayProvider.php  # NEW — cod/bank_transfer/paymob/stripe/tap/system_credit
│   │   └── GatewayKind.php             # NEW — online/manual
│   ├── Contracts/
│   │   ├── PaymentServiceInterface.php    # NEW
│   │   └── PaymentGatewayInterface.php    # NEW — capabilities(), createIntent(), confirmPayment(), refund(), handleWebhook(), verifyWebhookSignature()
│   ├── DTOs/
│   │   └── GatewayCapabilities.php      # NEW — readonly (kind, supportsWebhook, supportsPartialRefund, requiresProof)
│   ├── Gateways/
│   │   ├── CodGateway.php              # NEW — kind: manual, requiresProof: false
│   │   ├── BankTransferGateway.php     # NEW — kind: manual, requiresProof: true
│   │   └── PaymobGateway.php           # NEW — kind: online, HMAC signature verification
│   ├── Jobs/
│   │   └── ProcessPaymentWebhookJob.php # NEW — queue: critical
│   ├── Services/
│   │   └── PaymentService.php          # NEW — implements PaymentServiceInterface + Order's PaymentInitiatorInterface; branches on capabilities()->kind
│   ├── Repositories/
│   │   ├── PaymentGatewayRepository.php  # NEW
│   │   ├── PaymentIntentRepository.php   # NEW
│   │   └── PaymentRepository.php         # NEW
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/PaymentController.php        # NEW — cross-tenant read-only
│   │   │   ├── Tenant/PaymentGatewayController.php # NEW — gateway CRUD
│   │   │   ├── Tenant/PaymentController.php       # NEW — transactions + approve/reject manual capture
│   │   │   ├── User/PaymentController.php          # NEW — replaces stub; methods + proof upload
│   │   │   └── Webhook/PaymentWebhookController.php # NEW — public, signature-verified (Paymob)
│   │   ├── Requests/
│   │   │   ├── Tenant/PaymentGateway/{Store,Update}PaymentGatewayRequest.php
│   │   │   ├── Tenant/Payment/{ApproveManualCaptureRequest,RejectManualCaptureRequest}.php
│   │   │   └── User/Payment/{UploadPaymentProofRequest,InitiatePaymentRequest}.php
│   │   └── Resources/
│   │       ├── Admin/Payment/{PaymentResource,PaymentCollection}.php
│   │       ├── Tenant/PaymentGateway/{PaymentGatewayResource,PaymentGatewayCollection}.php
│   │       ├── Tenant/Payment/{PaymentResource,PaymentCollection}.php
│   │       └── User/Payment/{PaymentResource,PaymentCollection}.php
│   └── Providers/
│       └── PaymentServiceProvider.php   # MODIFIED — bind interfaces + Order's PaymentInitiatorInterface to PaymentService
├── Database/migrations/
│   ├── ... existing scaffold migrations ...
│   ├── xxxx_xx_xx_xxxxxxxx_add_refund_cache_to_payments_table.php   # NEW — refunded_amount, refunded_at
│   ├── xxxx_xx_xx_xxxxxxxx_add_manual_capture_columns_to_payments_table.php  # NEW — proof_path, confirmed_by
│   ├── xxxx_xx_xx_xxxxxxxx_extend_payment_status_and_nullable_provider_txn.php  # NEW — enum + unique rebuild
│   └── xxxx_xx_xx_xxxxxxxx_add_paid_at_and_extend_order_payment_status.php  # NEW — orders.paid_at, payment_status enum
├── config/
│   ├── acl.php          # NEW
│   └── tenant_acl.php    # NEW — includes payments.capture.confirm
├── routes/
│   ├── admin-api.php      # MODIFIED — GET /payments
│   ├── tenant-api.php     # MODIFIED — payment-gateways CRUD, payments, approve/reject
│   ├── api.php            # MODIFIED — user payment methods, pay, proof upload
│   └── webhook.php        # NEW — POST /api/webhooks/payments/paymob (Paymob HMAC only)
├── lang/{en,ar}/app.php
└── tests/Feature/
    ├── PaymentServiceTest.php                  # NEW — gateway CRUD, PaymentInitiatorInterface binding, currency validation
    ├── WebhookProcessingTest.php              # NEW — Paymob HMAC, idempotent replay, orphan quarantine
    ├── GatewayCredentialSecurityTest.php       # NEW — encrypted storage, never in responses
    ├── ManualCaptureTest.php                   # NEW — COD/bank_transfer lifecycle, proof, approve/reject
    └── ZeroTotalSettlementTest.php             # NEW — system_credit, idempotent
```

**Structure Decision**: 4 new migrations extend the scaffold for the
two-gateway-kind scope (manual capture audit trail, Refund cache columns,
null-tolerant unique index, `orders` paid-at tracking). Full new
Controller/Service/Repository/Contract stack across four surfaces, three
gateway drivers (two manual + one online), a `GatewayCapabilities` DTO that
lets `PaymentService` and `052-refund` branch on `kind` without provider-name
string comparisons, a `GatewayKind` backed enum, and a binding of `Order`'s
existing `PaymentInitiatorInterface` to this module's concrete `PaymentService`
— the cross-module wiring this whole tier has been building toward.

## Complexity Tracking

No Constitution Check violations requiring justification.
