# Payment Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — gateway configuration (COD, bank transfer, Paymob), webhook-driven state transitions, idempotent event processing, manual capture (approve/reject/proof upload), zero-total settlement via `system_credit`, and the four-surface API (admin/tenant/user/webhook) are built. Vendor surface is **not** wired (no vendor routes/controllers). See the [Module Status Matrix](../README.md#module-status-matrix).
>
> **Update (2026-09-04, spec `079-multi-vendor-checkout`):**
> `PaymentInitiatorInterface::initiate()` and `PaymentServiceInterface::
> initiate()` now take an **`Invoice`**, not an `Order` — a
> checkout-originated payment charges the umbrella invoice once, covering
> every one of its N vendor-split orders in a single gateway transaction.
> `payments`/`payment_intents` gained a nullable `invoice_id` (the new
> authoritative link for these rows) and `order_id` became nullable.
> `initiateOnline()`/`initiateManual()` now update **all** child orders'
> `payment_status` via `$invoice->orders()->update(...)`, not one order.
> The pre-existing `ensureZeroTotalSettlement(Order $order)` public method
> is **untouched** (still order-based, kept for backward compatibility);
> the new invoice-level zero-total path is a separate
> `initiateZeroTotalForInvoice()`. A gateway "refunded" webhook against an
> invoice-level payment does **not** auto-attribute to a specific child
> order (no order to resolve to) — see `PaymentService::
> transitionToRefunded()`'s docblock; refunds against a multi-order
> invoice go through Invoice's own
> `POST /invoices/{invoice}/orders/{order}/cancel` → `RefundService` path
> instead. See [order.md](order.md) and [invoice.md](invoice.md) for the
> full picture, and `specs/079-multi-vendor-checkout/tasks.md`'s
> Implementation Status note for what shipped vs. what's pending.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Payment` |
| Status | Implemented |
| Priority | P1 — required for order confirmation flow |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, public (webhooks only — HMAC is the trust boundary, not a JWT) |
| Route files | `admin-api.php`, `tenant-api.php`, `user-api.php`, `webhook.php` (`vendor-api.php` and `web.php` exist but are empty boilerplate) |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/user/v1/...`, `/api/webhooks/payments/{provider}` |
| Spec | `specs/051-payment` (IMPLEMENT — plan regenerated 2026-08-03 for the two-gateway-kind amendment) |

## 2. Responsibility

Manages payment gateway configuration per tenant, payment intent creation,
transaction records, webhook event processing, and offline/manual capture
confirmation. For **online** gateways all payment state is driven by
signature-verified provider webhooks — never by redirect callbacks. For
**manual** gateways (COD, bank transfer) there is no webhook at all; capture is
confirmed by an authenticated Tenant Admin action, which is the trust boundary
in place of a signature. Sensitive payment credentials (card numbers, bank
details) are never stored; only provider references, statuses, uploaded proof
paths, and raw webhook payloads are kept.

This module **does not own** refunds or invoicing:

- Refund *records* live in `Modules/Refund` — see [refund.md](refund.md). Payment
  owns the `Payment` those refunds are allocated against, and the gateway driver
  that executes (or cannot execute) them.
- A first-class invoice/credit-note document layer is designed but not built —
  see [invoice.md](invoice.md) (module `Invoice`, spec `076-invoice`, Tier 8 —
  Finance). Nothing here blocks it.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/payments` | Read-only, cross-tenant payment listing/detail (`payments.transactions.show`) |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | CRUD own gateway credentials; read own payments; approve/reject manual capture |
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | Read own payments; list active methods; pay for own order; upload bank-transfer proof |
| Gateway (provider) | none | `/api/webhooks/payments/{provider}` | Inbound webhook only; HMAC signature is the trust boundary |
| Vendor Admin | — | — | **No surface.** `routes/vendor-api.php` is an empty file; the `RouteServiceProvider::mapVendorApiRoutes()` boilerplate loads it but no controller is wired. A vendor read-only view of payment state is **Planned**, not built. |

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` is resolved from authenticated context only:
  - Tenant Admin: `Auth::guard('tenant-api')->user()->tenant_id` (controller helper `resolvedTenantId()`).
  - User: `Auth::guard('user-api')->user()->tenant_id`, with a validated `X-Tenant-ID` header fallback.
  - Webhook: tenant is **never** taken from the payload — it is resolved from the matched `Payment`/`PaymentIntent` row (see § Webhook Processing Flow).
- It is **never** read from the request body.
- Cross-tenant access returns **404, not 403** (enforced via `where('tenant_id', …)->firstOrFail()` in every repository lookup: `findById`, `findByIdForUser`, `PaymentGatewayRepository::findById`).
- Customer ownership runs **through the order**: a `payments` row carries no `user_id`; `findByIdForUser` / `listForUser` scope via `whereHas('order', fn ($q) => $q->where('user_id', $userId))`.
- Gateway credentials are **per tenant** (`payment_gateways.tenant_id`, unique on `(tenant_id, provider)`); one tenant's HMAC secret can never validate another tenant's webhook.
- No vendor scoping exists yet (no vendor surface).

## 5. Architecture

```
Controller → ServiceInterface → Service → Repository → Model
```

`PaymentGatewayController` (tenant CRUD of gateway config) is the documented
exception to "Controller → Service": it goes `Controller → RepositoryInterface
→ Repository` (`PaymentGatewayRepositoryInterface`) directly, because gateway
config has no business logic beyond encrypted-config write + per-tenant CRUD —
there is no `PaymentGatewayService`. Every other controller delegates to
`PaymentServiceInterface`.

Follows [base-module.md](base-module.md): `ApiResponseTrait`, Form Requests
extending `Modules\BaseModule\App\Http\Requests\BaseFormRequest` (which
overrides `failedValidation()` → `{errors, message, statusCode:422}`),
API Resources per surface, EloquentFilter (`Filters/*Filter.php`), repositories
extending `Modules\BaseModule\App\Repositories\CustomBaseRepository`, interfaces
bound in `PaymentServiceProvider::registerServices()`.

## 6. Models & Tables

| Model | Table | tenant_id | vendor_id | Notes |
|---|---|---|---|---|
| `PaymentGateway` | `payment_gateways` | ✅ FK → `tenants`, cascade | — | unique `(tenant_id, provider)`; `config` encrypted, `$hidden`; `$appends=['has_config']` |
| `PaymentIntent` | `payment_intents` | ✅ FK → `tenants`, cascade | — | `order_id` has **no** FK; `currency_id` FK → `currencies` restrict |
| `Payment` | `payments` | ✅ FK → `tenants`, cascade | — | `order_id` no FK; `payment_intent_id` no FK; `currency_id` FK restrict; `proof_path` hidden; `confirmed_by` nullableMorphs; `refunded_amount`/`refunded_at` are caches |
| `PaymentEvent` | `payment_events` | ✅ FK → `tenants`, cascade; **nullable** (NULL = quarantined orphan) | — | `UPDATED_AT = null` (append-only); `idempotency_key` UNIQUE |

Indexes, uniques, money columns, and per-column notes are in § Database Tables
below.

## 7. Enums & State Machines

All enums are **string-backed** PHP 8.1 enums in `App/Enums/`, each with the
standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`,
`isValidName`, `label()`, plus `values()`/`labels()` aliases).

| Enum | Backing | Values |
|---|---|---|
| `PaymentGatewayProvider` | string | `cod`, `bank_transfer`, `paymob`, `stripe`, `tap`, `system_credit`. `selectableValues()` returns all **except** `system_credit` (used by form requests / validation). `stripe` and `tap` have **no driver binding** (deferred). |
| `GatewayKind` | string | `online`, `manual` |
| `PaymentIntentStatus` | string | `pending`, `requires_action`, `processing`, `succeeded`, `failed`, `cancelled` |
| `PaymentStatus` | string | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund` |

> **Note (model cast, not DB):** these enums are cast on the model
> (`$casts['provider'] => PaymentGatewayProvider::class`,
> `$casts['status'] => PaymentStatus::class`). The `payments.status` and
> `payment_intents.status` columns are MySQL `ENUM(...)` strings that mirror
> these value sets. `payment_gateways.provider` is also a MySQL `ENUM` — see
> § Implementation Notes / Deviations for a known mismatch (`paypal`).

### Payment status machine

```mermaid
stateDiagram-v2
    [*] --> pending: online createIntent
    [*] --> awaiting_confirmation: manual createIntent (COD/bank_transfer)
    pending --> paid: webhook status=succeeded
    pending --> failed: webhook status=failed/cancelled
    awaiting_confirmation --> pending_approval: bank_transfer proof upload
    awaiting_confirmation --> paid: COD admin approve / bank_transfer admin approve
    pending_approval --> paid: admin approve
    pending_approval --> awaiting_confirmation: admin reject (proof cleared)
    paid --> refunded: refund covers full amount (derived)
    paid --> partial_refund: refund > 0 but < amount (derived)
```

- `paid` is reachable three ways: online webhook success, manual admin approve,
  or the `system_credit` zero-total settlement. All three dispatch
  `PaymentSucceeded`.
- `refunded` / `partial_refund` are **derived** (see § Payment Status Reference)
  — recomputed from the sum of non-failed refunds whenever a refund row changes
  (handled by `Modules/Refund`). They are never set by hand on this module's
  side, except by an online gateway's `refunded` webhook in
  `transitionToRefunded()`.

## 8. Services & Contracts

### ServiceProvider bindings (`PaymentServiceProvider::registerServices()`)

| Interface (FQCN) | Concrete | Notes |
|---|---|---|
| `Modules\Payment\App\Contracts\PaymentServiceInterface` | `PaymentService` | central payment orchestration |
| `Modules\Payment\App\Contracts\PaymentRepositoryInterface` | `PaymentRepository` | |
| `Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface` | `PaymentGatewayRepository` | |
| `Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface` | `PaymentIntentRepository` | |
| `Modules\Payment\App\Contracts\PaymentEventRepositoryInterface` | `PaymentEventRepository` | |
| `Modules\Order\App\Contracts\PaymentInitiatorInterface` | `PaymentService` | **cross-module** — Order's `CheckoutService` resolves the buyer's payment entry point through this binding |
| `payment-gateway.cod` (named) | `CodGateway` | per-driver container binding, resolved as `payment-gateway.{provider->value}` |
| `payment-gateway.bank_transfer` (named) | `BankTransferGateway` | |
| `payment-gateway.paymob` (named) | `PaymobGateway` | |
| `payment-gateway.system_credit` (named) | `SystemCreditGateway` | system-only; never a `payment_gateways` row |
| `payment-gateway.stripe` / `tap` | — | **not bound** (deferred) |

`PaymentService` also implements `Modules\BaseModule\App\Services\BaseService`
(repository accessor) and `Modules\Order\App\Contracts\PaymentInitiatorInterface`.

### `PaymentServiceInterface` — public methods

| Method | Purpose / Failure mode |
|---|---|
| `initiate(Order $order, ?string $provider = null): PaymentInitiationResult` | Branches on `capabilities()->kind`. Zero-total short-circuits to `system_credit`. `provider` must match an active gateway or `InvalidArgumentException` (never silently swapped). No active gateway → `RuntimeException`. Currency not in `supportedCurrencies()` → `CurrencyMismatchException`. Returns `Modules\Order\App\DTOs\PaymentInitiationResult`. |
| `getActiveMethods(int $tenantId): Collection` | Active gateways, ordered by `sort_order`. |
| `handleWebhook(string $provider, Request $request): bool` | **Takes `(provider, request)` order.** Returns `true` for accepted/idempotent-replay/quarantined; `false` for unknown provider, unparseable payload, or failed signature (caller → 400). |
| `uploadProof(int $paymentId, int $userId, UploadedFile $file): Payment` | Bank-transfer only; payment must be `awaiting_confirmation` else `InvalidArgumentException`. Stores on `config('payment.proof_disk')`, moves payment to `pending_approval`. |
| `approveManualCapture(int $paymentId, string $actorType, int $actorId): Payment` | Manual gateways only (online → `InvalidArgumentException`). Idempotent if already `paid`. Wraps in `DB::transaction`, sets `paid_at`/`confirmed_by`, updates order, dispatches `PaymentSucceeded`. |
| `rejectManualCapture(int $paymentId, string $reason, string $actorType, int $actorId): Payment` | Manual gateways only. Returns payment to `awaiting_confirmation`, clears proof + `confirmed_by`, stashes rejection reason/actor/timestamp into `metadata`, dispatches `ManualCaptureRejected`. |
| `ensureZeroTotalSettlement(Order $order): void` | No-op unless `grand_total == '0.00'`. Idempotent (skips if a `system_credit` payment already exists). Creates a `0.00` `paid` payment + sets order `paid_at`. **Returns `void`**, not `?Payment`. |
| `processWebhookEvent(int $eventId, int $paymentId, array $normalized): void` | Called by `ProcessPaymentWebhookJob`. Performs the state transition then `markProcessed($eventId)`. |
| `listPayments` / `getPayment` / `listPaymentsGlobal` / `getPaymentGlobal` / `listPaymentsForUser` / `getPaymentForUser` | Scoped read helpers — see signatures in the interface; the `…Global` variants are platform-admin only. |

### `PaymentGatewayInterface` (every driver implements)

```php
capabilities(): GatewayCapabilities   // kind, supportsWebhook, supportsPartialRefund, requiresProof
supportedCurrencies(): array          // [] = "accepts any" (manual gateways + system_credit); Paymob returns ['EGP']
createIntent(PaymentGateway $gateway, array $payload): array
    // returns {redirect_url: ?string, provider_intent_id: ?string, client_secret_reference: ?string}
confirmPayment(PaymentGateway $gateway, string $providerIntentId): void
refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
handleWebhook(array $payload): array
    // returns {event_type, provider_event_id, provider_transaction_id, provider_intent_id, refunded_amount, status}
verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
```

Every method that touches a provider takes the `PaymentGateway` row, because
credentials are **per tenant**. `verifyWebhookSignature` is no exception: the
shared secret is read from that tenant's encrypted `config` via
`$gateway->decryptConfig()['hmac_secret']`, never from a platform-wide key.

### Driver capability matrix (verified from each `Gateways/*.php`)

| Driver | `kind` | `supportsWebhook` | `supportsPartialRefund` | `requiresProof` | `refund()` returns `status` |
|---|---|---|---|---|---|
| `CodGateway` | manual | false | false | false | `manual_pending` (settle out-of-band) |
| `BankTransferGateway` | manual | false | false | true | `manual_pending` |
| `PaymobGateway` | online | true | true | false | calls Paymob refund API → `refunded` / `failed` |
| `SystemCreditGateway` | manual | false | false | false | `refunded` (purely internal) |

A **manual** driver's `createIntent()` records an immediately-`awaiting_confirmation`
payment with no redirect URL. Its `refund()` never contacts anything — it
returns `manual_pending`, which is what puts the refund row in
`manual_pending` (see [refund.md](refund.md)).

## 9. ACL Permissions

Verified against `config/acl.php`, `config/tenant_acl.php`. There is **no**
`config/vendor_acl.php` (no vendor surface).

| File | Keys (exact) |
|---|---|
| `config/acl.php` (admin) | `payments.transactions.show`, `payments.gateways.manage`, `payments.export` |
| `config/tenant_acl.php` | **Group `payment-gateways`:** `payment-gateways.show`, `payment-gateways.create`, `payment-gateways.update`, `payment-gateways.destroy`<br>**Group `payments`:** `payments.show`, `payments.capture.confirm` |

Middleware: `permission:<key>` (admin), `tenantPermission:<key>` (tenant).
Note the **resource-key split**: gateway config is `payment-gateways.*`, payment
reads are `payments.show`, capture confirmation is `payments.capture.confirm`
(tenant only). The admin key `payments.gateways.manage` exists in config but is
**not wired to any admin route** (admin surface is read-only today).

### Per-method enforcement (verified from each controller constructor)

| Controller | Method | Permission key |
|---|---|---|
| `Admin\PaymentController` | `index`, `show` | `permission:payments.transactions.show` |
| `Tenant\PaymentController` | `index`, `show` | `tenantPermission:payments.show` |
| `Tenant\PaymentController` | `approve`, `reject` | `tenantPermission:payments.capture.confirm` |
| `Tenant\PaymentGatewayController` | `index`, `show` | `tenantPermission:payment-gateways.show` |
| `Tenant\PaymentGatewayController` | `store` | `tenantPermission:payment-gateways.create` |
| `Tenant\PaymentGatewayController` | `update` | `tenantPermission:payment-gateways.update` |
| `Tenant\PaymentGatewayController` | `destroy` | `tenantPermission:payment-gateways.destroy` |
| `User\PaymentController` | all | none — scoped by `userId()`/`tenantId()` per call; no per-method permission key |
| `Webhook\PaymentWebhookController` | `store` | none — HMAC signature is the trust boundary |

## 10. API Endpoints

Verified by expanding each route file. Route names use the
`<surface>-api.<entity>.<action>` convention.

### Admin — `/api/admin/v1/` (`admin-api.php`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/payments` | `admin-api.payments.index` | `payments.transactions.show` |
| GET | `/payments/{payment}` | `admin-api.payments.show` | `payments.transactions.show` |

Read-only, cross-tenant (no `tenant_id` filter).

### Tenant — `/api/tenant/v1/` (`tenant-api.php`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET\|POST | `/payment-gateways` | `tenant-api.payment-gateways.{index,store}` | `payment-gateways.show` / `payment-gateways.create` (apiResource) |
| GET\|PUT\|DELETE | `/payment-gateways/{gateway}` | `tenant-api.payment-gateways.{show,update,destroy}` | `.show` / `.update` / `.destroy` |
| GET | `/payments` | `tenant-api.payments.index` | `payments.show` |
| GET | `/payments/{payment}` | `tenant-api.payments.show` | `payments.show` |
| POST | `/payments/{payment}/approve` | `tenant-api.payments.approve` | `payments.capture.confirm` |
| POST | `/payments/{payment}/reject` | `tenant-api.payments.reject` | `payments.capture.confirm` — body `{ reason }` (required, max 1000) |

Tenant-admin permission middleware is registered **in the controller
constructor** via `$this->middleware('tenantPermission:…')->only([...])`, not in
the route file — so it holds no matter how a route is reached.

### User — `/api/user/v1/` (`user-api.php`)

Declared explicitly (not `apiResource`) — a payment is a side effect of
checkout, never something a customer creates/edits/deletes.

| Method | Path | Name | Body / Notes |
|---|---|---|---|
| GET | `/payment/methods` | `user-api.payment.methods` | active gateways for resolved tenant |
| POST | `/orders/{order}/pay` | `user-api.payment.pay` | `{ payment_gateway }` (optional; omitted = lowest `sort_order`) |
| GET | `/payments` | `user-api.payment.index` | own payments only (scoped via `order.user_id`) |
| GET | `/payments/{payment}` | `user-api.payment.show` | own payments only |
| POST | `/payments/{payment}/proof` | `user-api.payment.proof` | bank transfer only, multipart; field `proof` (jpg/jpeg/png/webp/pdf, max 5120 KB) |

### Webhook — `/api/webhooks/` (`webhook.php`, public)

| Method | Path | Name | Middleware |
|---|---|---|---|
| POST | `/webhooks/payments/{provider}` | `webhooks.payments.store` | `throttle:500,1` (`{provider}` regex `[a-z0-9_]+`); no auth |

### Vendor — `/api/vendor/v1/`

**None.** `vendor-api.php` is an empty file.

Refund endpoints live in [refund.md](refund.md), not here.

## 11. Business Rules

- **Redirects are never trusted.** For online gateways, state transitions happen
  only inside `handleWebhook` after signature verification; redirect/return URLs
  only render UI.
- **Customer choice is authoritative.** A chosen `payment_gateway` that is
  unknown or inactive for the tenant throws — it is never silently swapped for
  another method.
- **Currency guard at initiation.** If `supportedCurrencies()` is non-empty and
  the order's currency isn't in it, `CurrencyMismatchException` fires before any
  provider call.
- **Money is `DECIMAL(12,2)`** on `payments.amount`, `payment_intents.amount`,
  `payments.refunded_amount` (deviates from the project-wide `DECIMAL(10,2)`
  convention — see § Implementation Notes / Deviations). All arithmetic uses
  bcmath; Paymob cents are converted with `bcmul(*, '100')` / `bcdiv(*, '100', 2)`.
- **`confirmed_by` is mandatory on manual capture.** For a manual gateway it is
  the audit substitute for a gateway signature (`approveManualCapture` always
  sets `confirmed_by_id` + `confirmed_by_type`).
- **COD skips proof.** COD goes `awaiting_confirmation` → `paid` on the single
  "collected" action; bank_transfer goes `awaiting_confirmation` →
  `pending_approval` (proof) → `paid`/back to `awaiting_confirmation`.
- **A rejected bank transfer is never deleted** — it returns to
  `awaiting_confirmation` so the attempt history survives; proof + `confirmed_by`
  are cleared and the rejection is recorded into `metadata`.
- **Idempotency.** `payment_events.idempotency_key` (= `"{provider}:{provider_event_id}"`)
  is `UNIQUE`; a replay returns 200 and skips processing. `approveManualCapture`
  is a no-op if already `paid`. `ensureZeroTotalSettlement` skips if a
  `system_credit` payment already exists for the order.
- **Proof storage.** `proof_path` is stored on the `config('payment.proof_disk')`
  disk (env `PAYMENT_PROOF_DISK`, default `local` — i.e.
  `storage/app/private`), never a public URL; `Payment.$hidden = ['proof_path']`
  guarantees it is not serialized in any resource.

## 12. Events, Jobs, Notifications

Listeners are **auto-discovered** (`EventServiceProvider::$shouldDiscoverEvents = true`,
`$listen = []`). The two listeners below resolve `OrderServiceInterface` through
the container and degrade gracefully (log + swallow) if Order/Inventory is
unbound — they never crash the webhook job.

| Type | Name | Trigger | Listener / Queue |
|---|---|---|---|
| Event | `PaymentSucceeded` (`$payment`) | Online webhook success; manual approve; `system_credit` zero-total | `ConfirmOrderOnPaymentSucceeded` → `OrderServiceInterface::confirmOrder($order)` (idempotent; wires Inventory capture) |
| Event | `PaymentFailed` (`$payment`, `$reason`) | Online webhook failure/cancellation | `FailOrderOnPaymentFailed` → `OrderServiceInterface::failOrder($order, $reason)` (idempotent; releases inventory reservation) |
| Event | `ManualCaptureRejected` (`$payment`, `$reason`) | Tenant Admin rejects a manual capture | **No listener wired** in this module — intended for a User-facing email notification (Planned) |
| Job | `ProcessPaymentWebhookJob` | dispatched from `handleWebhook` after the event row is written | queue `critical`, `$tries = 3`, `$timeout = 60`; calls `processWebhookEvent()` |
| Job | `RetryFailedPaymentWebhooksJob` | **sweeper for orphaned/failed events** | queue `maintenance`, `$tries = 1`, `$timeout = 300`; re-dispatches events where `processed=false AND tenant_id IS NOT NULL AND created_at <= now()-10min`, batch 200. Skips quarantined orphans. |

> **⚠ Schedule not wired.** `RetryFailedPaymentWebhooksJob` is implemented but
> is **not registered on the scheduler** — there is no
> `Schedule::job(...)->everyFiveMinutes()` (or equivalent) in `app/Console/`,
> `Modules/Payment/App/Providers/`, or `routes/console.php`. The "every 5
> minutes" cadence is the **intended** cadence, not a live one. Until it is
> wired, failed webhook events stay at `processed = false` and rely solely on
> `ProcessPaymentWebhookJob`'s own 3-try retry. This is the most important
> open gap in the module.

`ProcessPaymentWebhookJob` retries 3× (no explicit `backoff()` method — Laravel
uses its default retry delay, not a custom exponential curve).

Refund events (`RefundInitiated`, `RefundProcessed`, `RefundSettled`) are fired
by `Modules/Refund` — see [refund.md](refund.md).

## 13. Dependencies

- **Upstream (this imports):** `Core`, `Tenant`, `User`, `Order`
  (`Order` model + `PaymentInitiatorInterface` it implements + the
  `OrderServiceInterface` it consumes in listeners), `BaseModule` (base
  repository / form request / service), `Currency` (FK).
- **Downstream (consumers of this):** `Order\CheckoutService` resolves
  `PaymentInitiatorInterface`; `Refund` reads/writes `payments.refunded_amount`
  / `refunded_at` and uses the gateway drivers to execute online refunds.
- Must agree with [dependency-map.md](../dependency-map.md).

## 14. Implementation Status

- [x] Migrations (4 create + 5 alter, all with `down()`)
- [x] Models + factories (`PaymentFactory`, `PaymentGatewayFactory`)
- [x] Services + contracts + bindings (incl. cross-module
      `PaymentInitiatorInterface` and 4 named driver bindings)
- [x] Form Requests (`BaseFormRequest` overrides `failedValidation`) + Resources
      (admin/api `PaymentResource`+`Collection`, tenant `PaymentGateway*`) +
      Filters (`PaymentFilter`, `PaymentGatewayFilter`, `PaymentIntentFilter`,
      `PaymentEventFilter`)
- [x] Routes (admin / tenant / user / webhook; vendor file empty)
- [x] ACL configs (`acl.php`, `tenant_acl.php`); no `vendor_acl.php`
- [x] Events (`PaymentSucceeded`, `PaymentFailed`, `ManualCaptureRejected`) /
      Listeners (2 auto-discovered) / Jobs (2)
- [x] `Modules/Payment/tests` registered in `phpunit.xml` (suite `Payment`);
      test files: `GatewayCredentialSecurityTest`, `ManualCaptureTest`,
      `PaymentGatewayCrudTest`, `PaymentServiceTest`, `WebhookProcessingTest`
      (existence only — not run in this sync)
- [ ] Postman regenerated — verify against `documentation/postman/_build_*.cjs`
      if endpoint list changed (not done in this sync)

## 15. Acceptance Criteria

- A tenant admin of tenant A requesting tenant B's payment receives **404** (via
  `PaymentRepository::findById` `firstOrFail`).
- A customer requesting another customer's payment receives **404** (scoped
  through `order.user_id`).
- A replayed webhook (same `idempotency_key`) returns 200 and does not
  re-transition state.
- An unverifiable webhook (bad HMAC) returns 400 and writes nothing stateful.
- A zero-total order reaches `payment_status = paid` with a single `system_credit`
  payment of `0.00`, without any gateway call.
- A manual capture approval records `confirmed_by_id` + `confirmed_by_type` and
  dispatches `PaymentSucceeded` through the same path as an online capture.
- A bank-transfer rejection clears `proof_path` and returns the payment to
  `awaiting_confirmation`; the order reverts to `payment_status = awaiting_confirmation`.
- Gateway credentials stored in `payment_gateways.config` are encrypted at rest
  and never appear in any API resource (`$hidden = ['config']`).

## 16. Related Docs

- Planning: [planning/07-payment-shipping.md](../planning/07-payment-shipping.md)
- Workflow: [workflows/payment-flow.md](../workflows/payment-flow.md)
- Spec-kit: `specs/051-payment/spec.md` (and `plan.md`, `data-model.md`,
  `contracts/`, `tasks.md`)
- Sibling modules: [order.md](order.md), [refund.md](refund.md),
  [shipping.md](shipping.md) (mirrors webhook-trust-boundary pattern),
  [currency.md](currency.md)

---

## Gateway Capability Matrix (detail)

| Provider | Kind | Capture confirmed by | Payment proof | Partial refund | Refund path |
|---|---|---|---|---|---|
| `cod` | manual | Tenant Admin marks collected (typically at delivery) | — | n/a (no captured funds until collection) | `manual_pending` → admin settle |
| `bank_transfer` | manual | Customer uploads proof → Tenant Admin approves/rejects | Yes (`proof_path`) | n/a | `manual_pending` → admin settle |
| `paymob` | online | Signature-verified webhook | — | Yes | Gateway API call → webhook confirms |
| `system_credit` | system-only | Created internally, already captured | — | No | Not refundable via gateway (internal `RefundResult`) |

- `system_credit` is **not selectable** by a customer or configurable by a
  Tenant Admin (`selectableValues()` excludes it). It exists solely to settle
  zero-total orders, labelled distinctly so a `0.00` capture is never mistaken
  for a real COD collection in reporting.
- Stripe and Tap remain deferred; adding them requires a new driver class **and
  a named binding** (`payment-gateway.stripe` / `payment-gateway.tap`) — no
  change to `PaymentService`, the contract, or the payment schema.

## Manual (Offline) Capture Lifecycle

Applies to `cod` and `bank_transfer`. There is no webhook, so the state machine
is driven by explicit admin action:

```
createIntent()
  → payment: awaiting_confirmation        (order → awaiting_confirmation)
  ↓
  bank_transfer only: customer uploads proof
  → payment: pending_approval
  ↓
  Tenant Admin approves                   Tenant Admin rejects
  → payment: paid                         → payment: awaiting_confirmation
    order.payment_status = paid             (proof cleared, customer may re-upload)
    order → confirmed                       order → awaiting_confirmation
    PaymentSucceeded dispatched             ManualCaptureRejected dispatched
```

- `confirmed_by_id`/`confirmed_by_type` record **which admin** approved a manual
  capture — for a manual gateway this is the audit substitute for a gateway
  signature, so it is mandatory, not optional.
- COD skips the proof step entirely: it goes `awaiting_confirmation` → `paid`
  on the single "collected" action.
- A rejected bank transfer never deletes the payment row; it returns to
  `awaiting_confirmation` so the attempt history survives.

## Zero-Total Settlement

An order whose `grand_total` is `0.00` — fully covered by a 100% coupon, gift
card, loyalty redemption, or store credit — has nothing for a gateway to charge,
and would otherwise sit at `payment_status = pending` forever.

`PaymentService::ensureZeroTotalSettlement()` (also reached via the
`initiate()` zero-total shortcut) creates a synthetic `0.00` payment with
`provider = system_credit` and `status = paid`, so the order reconciles to
`paid` through the **normal** path rather than a special case in the order
state machine.

- The distinct `system_credit` label matters: reusing `cod` would make revenue
  and collection reports count phantom cash-on-delivery collections.
- If the order total later moves away from `0.00` (not possible today — order
  totals are immutable per spec `050`'s REQ-050-005 — but reachable once credit
  notes exist), the stale synthetic payment must be removed before normal
  reconciliation resumes.

## Webhook Processing Flow

Online gateways only.

```
POST /webhooks/payments/{provider}            (throttle:500,1, no auth)
  → resolveDriver(providerEnum)               (unknown provider → return false → 400)
  → driver->handleWebhook(payload)            (pure normalization; writes nothing)
  → if empty event_type / provider_event_id → return false → 400
  → idempotency_key = "{provider}:{provider_event_id}"
  → if idempotency_key exists → return true (200, replay no-op)
  → resolvePaymentFromWebhook(provider, normalized)
      ├─ by provider_transaction_id  → Payment
      ├─ by provider_intent_id       → intent → Payment
      └─ no match → quarantine event (tenant_id = NULL, processed = false)
                     and return true (200) so the provider stops retrying
  → load THAT tenant's gateway credentials
  → driver->verifyWebhookSignature(gateway, request, rawBody)   (false → 400)
  → write payment_events row (processed = false)
  → dispatch ProcessPaymentWebhookJob (queue: critical)
  → return true (200 immediately)

ProcessPaymentWebhookJob → processWebhookEvent():
  match ($normalized['status']) {
      'succeeded'  → transitionToPaid     → dispatch PaymentSucceeded
      'failed'     → transitionToFailed   → dispatch PaymentFailed
      'refunded'   → transitionToRefunded (partial-aware via supportsPartialRefund + refunded_amount)
      'cancelled'  → transitionToCancelled → dispatch PaymentFailed (reason: cancelled)
      default      → log, no-op
  }
  → markProcessed(eventId)
```

> **Status match, not event_type match.** The transition dispatches on the
> normalized `status` field (`succeeded` / `failed` / `refunded` / `cancelled`),
> not on the `event_type` string (`payment.succeeded`, etc.). The two are
> derived together by the driver's `handleWebhook()`. There is **no**
> `refund.succeeded` branch — refunds arrive as `status = refunded`.

## Webhook Security

- **Signature (Paymob):** HMAC-SHA512 over the **raw request body**
  (`hash_hmac('sha512', $rawBody, $hmacSecret)`), compared with `hash_equals`.
  The signature is read from the `hmac` query parameter, falling back to the
  `X-HMAC-Signature` header. An empty/unconfigured secret fails closed
  (`verifyWebhookSignature` returns `false`).
- **Per-tenant secret.** `$hmacSecret` comes from
  `$gateway->decryptConfig()['hmac_secret']` — there is no platform-wide key,
  so one tenant's secret cannot validate another tenant's webhook.
- **Idempotency.** `payment_events.idempotency_key` is `UNIQUE`.
- **Rate limit.** `throttle:500,1` on the webhook route.
- **Orphan quarantine.** A webhook whose provider reference matches no
  payment is stored with `tenant_id = NULL`, `processed = false` (the
  `payment_events.tenant_id` column was made nullable in migration
  `2026_08_04_090000` precisely for this — earlier code wrote `0` and violated
  the FK). The signature is **not** verified for orphans (no tenant → no secret);
  the row is inert and drives no state transition.
- `ProcessPaymentWebhookJob` retries 3×; `RetryFailedPaymentWebhooksJob` is the
  intended sweeper (see § Events/Jobs — **not yet scheduled**).

## Credential Security

`payment_gateways.config` is encrypted JSON, read/write only through the model:

```php
// Write (PaymentGateway::setConfigAttribute — mutator):
$payload = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
$this->attributes['config'] = Crypt::encryptString($payload);

// Read (PaymentGateway::decryptConfig() — driver-only, never a resource accessor):
$decrypted = Crypt::decryptString($this->attributes['config']);
return json_decode($decrypted, true) ?: ['value' => $decrypted];
```

`$hidden = ['config']` ensures the raw value never appears in any resource
serialization. The model also appends a boolean `has_config` accessor so the UI
can show "configured" without exposing the contents.

## Payment Status Reference

| `payments.status` | Set by | Meaning |
|---|---|---|
| `pending` | online gateways | Intent created, gateway has not confirmed yet |
| `awaiting_confirmation` | manual gateways | Recorded, waiting on collection (COD) or proof (bank transfer) |
| `pending_approval` | manual gateways | Customer uploaded transfer proof, waiting on a Tenant Admin |
| `paid` | webhook (online) / admin action (manual) / system (zero-total) | Funds captured |
| `failed` | online gateways | Payment failed — no charge (also used for `cancelled`) |
| `refunded` | online gateway webhook / `Modules/Refund` | `refunded_amount` covers the full `amount` |
| `partial_refund` | online gateway webhook / `Modules/Refund` | `refunded_amount` is greater than zero but below `amount` |

`refunded` / `partial_refund` are **derived**, never set by hand: they are
recomputed from the sum of that payment's non-failed refunds whenever a refund
row changes. See [refund.md](refund.md) § Refund Allocation. The one exception
is an online gateway's own `refunded` webhook, which sets them directly in
`transitionToRefunded()` (choosing full vs. partial via
`supportsPartialRefund` + the `refunded_amount` payload).

## Database Tables

### `payment_gateways`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | enum(`stripe`,`paypal`,`tap`,`paymob`,`cod`,`bank_transfer`) | default `cod`; **note: `paypal` is in the DB enum but not in the `PaymentGatewayProvider` PHP enum** (see Implementation Notes). `system_credit` is **not** in this enum — it is never stored as a configurable gateway row. |
| `label` | varchar | — |
| `is_active` | tinyint unsigned | default `1` |
| `config` | json | nullable; encrypted credentials (Laravel `Crypt::encryptString`) |
| `sort_order` | integer | default `0` |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, provider)`. Indexes: `INDEX(tenant_id, is_active)`.

---

### `payment_intents`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | **no FK** (order lifecycle is owned by `Modules/Order`) |
| `provider` | varchar | — |
| `provider_intent_id` | varchar | nullable |
| `amount` | **decimal(12,2)** | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(`pending`,`requires_action`,`processing`,`succeeded`,`failed`,`cancelled`) | default `pending` |
| `client_secret_reference` | varchar | nullable |
| `metadata` | json | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(provider, provider_intent_id)`.

---

### `payments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | **no FK** |
| `payment_intent_id` | bigint unsigned | nullable; **no FK** |
| `provider` | varchar | cast to `PaymentGatewayProvider` on the model |
| `provider_transaction_id` | varchar | nullable (made nullable in migration `210600`) — manual gateways and zero-total settlements have no provider reference |
| `amount` | **decimal(12,2)** | cast `decimal:2` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(`pending`,`awaiting_confirmation`,`pending_approval`,`paid`,`failed`,`refunded`,`partial_refund`) | default `pending`; extended in migration `210600` |
| `paid_at` | timestamp | nullable |
| `metadata` | json | nullable |
| `refunded_amount` | **decimal(12,2)** | default `0`; added in `210400`; denormalized cache of non-failed refunds against this payment |
| `refunded_at` | timestamp | nullable; added in `210400`; timestamp of the most recent refund allocation |
| `proof_path` | varchar | nullable; added in `210500`; bank-transfer proof (private disk, `$hidden` on model) |
| `confirmed_by_id` | bigint unsigned | nullable (`nullableMorphs`, added in `210500`); which admin approved a manual capture |
| `confirmed_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(provider, provider_transaction_id)`. Manual and system captures leave
`provider_transaction_id` NULL and must not collide with each other — which the
plain composite unique already guarantees, because every engine this project
targets treats NULLs as distinct in a UNIQUE index. A partial index
(`CREATE UNIQUE INDEX … WHERE …`) is **not** used: that syntax is
PostgreSQL/SQLite-only and fails on MySQL. Indexes: `INDEX(tenant_id, order_id)`,
`INDEX(tenant_id, status)`.

`refunded_amount`/`refunded_at` are caches, not sources of truth — the ledger in
`refunds`/`refund_items` is authoritative, and these columns are recomputed from
it. They exist so "how much of this payment is still refundable" is a single
read rather than an aggregate on every refund attempt.

---

### `payment_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | **nullable** (made nullable in `2026_08_04_090000`); FK → tenants, cascade. NULL marks a quarantined orphan — an event whose provider reference matched no payment, so no tenant could be resolved |
| `provider` | varchar | — |
| `event_type` | varchar | — |
| `provider_event_id` | varchar | nullable |
| `payload` | json | — |
| `processed` | tinyint unsigned | default `0` |
| `processed_at` | timestamp | nullable |
| `idempotency_key` | varchar | unique |
| `created_at` | timestamp | `useCurrent()`; **no `updated_at`** (model sets `UPDATED_AT = null`) |

Indexes: `INDEX(tenant_id, provider, event_type)`, `INDEX(processed)`.

---

## Implementation Notes / Deviations

- **Money precision is `DECIMAL(12,2)`, not the project-standard `DECIMAL(10,2)`.**
  All three money columns (`payments.amount`, `payment_intents.amount`,
  `payments.refunded_amount`) use 12 digits. This was an intentional choice
  (capacity for very large marketplace transactions) and is consistent across
  the payment tables; flag it if you rely on the global convention for ETL/report
  schema assumptions.
- **`payment_gateways.provider` enum vs. `PaymentGatewayProvider` PHP enum drift.**
  The MySQL column allows `paypal`, but `PaymentGatewayProvider` has no `PAYPAL`
  case — instantiating a `PaymentGateway` row with `provider='paypal'` would
  TypeError on the model cast. `paypal` is effectively dead schema; the real
  provider set is the PHP enum (`cod`, `bank_transfer`, `paymob`, `stripe`,
  `tap`, `system_credit`). Do not write `'paypal'` rows.
- **`RetryFailedPaymentWebhooksJob` is not scheduled.** See § Events/Jobs. The
  job exists, is correct, and targets the `maintenance` queue — but nothing in
  `app/Console/`, `Modules/Payment/App/Providers/`, or `routes/console.php`
  registers it. Wiring `Schedule::job(new RetryFailedPaymentWebhooksJob)->everyFiveMinutes()->onQueue('maintenance')`
  is the remaining close-out item (a spec `051` task).
- **`ManualCaptureRejected` has no listener.** The event is dispatched on
  rejection but no listener or notification is wired in this module; the intended
  buyer-email-on-rejection behaviour is Planned.
- **Vendor surface absent.** `routes/vendor-api.php` is an empty 6-byte file;
  `RouteServiceProvider::mapVendorApiRoutes()` loads it (boilerplate) but no
  controller exists. A read-only vendor view of sub-order payment state is
  Planned, not deferred-and-removed.
- **`PaymentGatewayController` → Repository (no service).** This is the only
  controller that bypasses a service layer, because gateway config has no
  business logic beyond encrypted write + per-tenant CRUD. This is by design,
  not a missing layer.
- **`payment_events` is append-only** (`UPDATED_AT = null`, `created_at useCurrent`).
  The `processed`/`processed_at` columns are updated in place by
  `markProcessed()`; there is no separate audit table for state transitions —
  the `payload` JSON is the audit record.
- **`payments.provider_transaction_id` unique + NULLs.** Documented above; the
  MySQL/SQLite/Postgres "NULLs are distinct" behaviour is load-bearing here and
  was the reason a partial unique index was rejected (cross-DB portability).
- **Order-side side effects.** `add_paid_at_and_extend_payment_status_on_orders`
  (migration `210700`) extends the `orders.payment_status` enum with
  `awaiting_confirmation` + `pending_approval` and adds `orders.paid_at`. This
  is the only schema this module owns outside `Modules/Payment/Database/migrations/`.

---

## Payment — Business Feature Brief

### Problem & outcome

Money movement must be truthful, idempotent, and auditable — redirect callbacks
are spoofable, and a marketplace adds split/settlement complexity. Outcome:
gateway-abstracted payment intents whose state changes only via a **verified
authority** for the gateway's kind — a signature-verified webhook for online
gateways, an authenticated and recorded Tenant Admin action for manual ones —
with idempotent processing and refund plumbing.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User | `auth:user-api` | Initiate payment for own order; view own payment status; upload bank-transfer proof | Own orders |
| Tenant Admin | `auth:tenant-api` | Configure gateway credentials (encrypted), view payments, approve/reject manual capture | Own tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant read-only payment ops | All tenants |
| Gateway | none (HMAC) | Inbound webhook only | Resolved tenant |

(Vendor Admin row intentionally omitted — no surface exists; see
Implementation Notes.)

### User stories (MVP)

- As a **buyer**, I want payment status to reflect gateway truth, so that a
  spoofed redirect can't mark my order paid.
  - Acceptance: redirect/return URLs only render UI; for online gateways, state
    transitions happen exclusively in the webhook handler after signature
    verification; unverifiable payloads → 400 + alert, never processed.
- As a **buyer paying by bank transfer**, I want to upload my transfer receipt
  and be told clearly when it's approved or rejected, so that I'm not left
  guessing whether my order is going through.
  - Acceptance: proof upload moves the payment to `pending_approval`; approval
    confirms the order; rejection returns the payment to
    `awaiting_confirmation` with a reason and lets me re-upload.
- As a **tenant admin**, I want COD orders to be markable as collected, so that
  cash sales close out in the same ledger as card sales.
  - Acceptance: the collect action records `confirmed_by`, sets the payment
    `paid`, and confirms the order through the same path an online capture takes.
- As a **buyer using a 100% coupon or gift card**, I want my free order to
  complete, so that a zero total isn't an unpayable order.
  - Acceptance: a `0.00` order is settled by a synthetic `system_credit` payment
    and reaches `payment_status = paid` without any gateway call.
- As the **system**, I want idempotent webhook processing, so that
  replays/duplicates never double-capture.
  - Acceptance: `idempotency_key` unique constraint; replay returns 200 no-op.
- As a **tenant admin**, I want gateway credentials stored encrypted and never
  echoed, so that a leaked DB dump doesn't leak keys.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — one charge covers a split order; captured amount is
  allocated per sub-order for Commission/Settlement; refunds may be per sub-order
  (partial against one capture).
- **Vendor on multiple tenants** — vendors never touch gateway config; payouts
  are SettlementPayout's concern. (No vendor payment surface today.)

### Notifications & audit

Notify buyer on capture/failure/refund; tenant admin on gateway errors and
webhook signature failures. Audit: every state transition with gateway payload
reference (redacted), every credential change. (`ManualCaptureRejected` → buyer
email is Planned.)

### KPIs / reports

Auth→capture success rate, webhook failure/replay counts, time-to-capture,
refund latency.

### Risks & edge cases

Webhook out-of-order delivery (state machine tolerates late `authorized` after
`captured` as no-op); partial capture support per gateway; currency mismatch
between order and gateway account (block at initiation); orphan payments
(webhook for unknown order → quarantine row, alert); a manual capture approved
by an admin for money that never actually arrived (mitigated by recording
`confirmed_by`, not preventable in software); a zero-total order that never
receives its synthetic settlement payment (would sit `pending` forever — covered
by `051`'s REQ-051-008 acceptance criteria); **failed webhook events that
exhaust `ProcessPaymentWebhookJob`'s 3 retries and are never swept because
`RetryFailedPaymentWebhooksJob` is not yet scheduled**.

### Resolved decisions

1. **First gateways** — `cod` + `bank_transfer` (one shared manual driver) plus
   **Paymob** as the real online driver that exercises the signature-verified
   webhook path end-to-end. Stripe and Tap are deferred; each is a new driver
   class **and named binding** with no contract change.
2. **Master merchant vs. per-tenant accounts** — per-tenant, already settled by
   the migrated schema (`payment_gateways.tenant_id` is a per-tenant row).
3. **COD as a pseudo-gateway in MVP** — yes. COD and bank transfer are the same
   *manual* gateway kind: no webhook, admin-confirmed capture, and refunds that
   can only be settled out-of-band. Treating COD as a real driver rather than a
   special case is what makes the manual refund path in
   [refund.md](refund.md) coherent instead of a dead end.

### Open decisions

1. Whether a rejected bank transfer should expire the order's inventory
   reservation immediately or allow a re-upload window first.
2. When to wire `RetryFailedPaymentWebhooksJob` onto the scheduler (intended
   cadence: every 5 minutes, `maintenance` queue).

## Tenancy Ownership (Feature 077)

Gateways, intents, and payments are immutable `T-FIN`; nullable orphan payment events remain quarantined `T?` until mapped from a trusted payment.
