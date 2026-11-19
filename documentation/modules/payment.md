# Payment Module

## Finance reconciliation

Tenant finance opens Payment reconciliation in Marketplace Operations. The case shows the affected purchase, amount, reason, owner and history. The reviewer can assign the case to themselves, request a check, or submit a stored event ID or provider reference for verification. A submitted reference is a search hint. It carries no authority to confirm a charge. Platform Admin can inspect cases with the finance read permission and an optional tenant filter.

The payment producer records interrupted hosted attempts, verified events requiring review, and final-decline cleanup. It keeps the original provider attempt and seller allocations. Re-evaluation applies a trusted retained event through the existing transition with a separate application receipt. The installed Paymob adapter has no authoritative lookup. An inconclusive check leaves the case open and continues to block another charge. A tenantless quarantined callback has no usable evidence.

Final-decline work is recorded for each affected child and for invoice closure. The worker checks current settlement and custody before running the existing cancellation path. A bounded tenant sweep resumes work that did not finish after the provider response. A later verified capture remains subject to the normal capture and cancellation-refund rules.

Read routes are under `/api/{tenant,admin}/v1/payment-reconciliation`. Tenant actions use `/{case}/assign`, `/{case}/request-check` and `/{case}/submit-evidence` with a UUID `request_key` and the current `revision`. An identical command replays its receipt. A stale or changed command returns 409. Platform Admin routes are read-only. Case responses contain no raw event payload, credential, or operator-submitted reference.

## Payments linked to a seller order

The staff payments list accepts `orderId` for payment records linked to that order. Direct legacy payments show their order amount. Invoice payments include the stored invoice total and the amount of the individual payment. A frozen allocation adds the selected order's recorded external amount. An older invoice payment without a frozen allocation shows the shared invoice payment amount, with the order amount unavailable. The invoice payment amount uses the payment ledger amount and may differ from the invoice total when the buyer also used store credit or a gift card.

The Admin and Tenant APIs expose these values through `order_payment.scope`, `order_payment.invoice_total`, `order_payment.invoice_amount` and `order_payment.order_amount`. `amount` keeps its existing ledger meaning. Each payment appears once per filtered list. The projection is available only on staff lists with the order filter and uses the existing payments read permission.

## Seller allocation and invoice recovery

New invoice payment intents freeze the external amount, wallet amount and gift
card amount per seller order before provider I/O. Online attempts use a unique
merchant attempt reference. Capture must agree with the retained provider intent,
amount, currency and seller allocation. Verified callbacks can restore a missing
Payment publication when the provider intent was retained. Unknown transport
outcomes stay open for finance reconciliation until verified, and block another
attempt. Carrier booking or physical handoff freezes invoice payment terms.

Registered buyers can read `GET /api/user/v1/invoices/{invoice}/payment-action`
and submit `POST /api/user/v1/invoices/{invoice}/resume-payment` with optional
`provider`. Both are scoped to the signed-in buyer and storefront and return a
single recovery state, plus the applicable redirect, proof requirement and
payment identifier. Buyers can resume an open attempt or continue from an
invoice whose checkout is still payable. A definitive provider decline closes
the affected unpaid orders and releases their holds. COD approval retains its
authorized tenant operator and exact required collection amount. Carrier-backed
pilot orders also require corroborating collection evidence.

## Operational order payment provenance (implementation in progress)

`OrderOperationsPaymentProvenanceReadInterface::forOrders(tenantId, targets,
knowledgeAsOf)` is a separate internal read port for up to 200 Order-owned frozen
`{order_id, invoice_id, placement_recorded_at}` targets. It returns `no_capture`, `live`, `test` or
`unknown`, plus `is_test` and `provenance_known`. It does not require full funding:
unpaid/COD orders and positive partial captures still belong to operational
populations. The Order source owns forward placement coverage and vendor scope.

The additive `2026_11_19_070300` migration creates collection-start metadata and
retains append-only payment observations with independent microsecond recording
timestamps. Recording time must be strictly before the exclusive knowledge
cutoff. An
observed positive capture is sufficient provenance even when its exact financial
time is missing; no financial latency is inferred. When supplied, its capture
time must precede the cutoff and must not contradict its recording time.
Original invoice/order/intent/currency ownership and capture test provenance are
retained; later group changes make the affected history uncertain only after they
are observed. Pending or failed test attempts alone do not exclude an order.
A previously real capture whose test marker is later changed becomes uncertain;
a retained original test capture remains test evidence after marker removal,
refund or payment deletion. Legacy refund touches cannot manufacture a capture.

This port never calls the full-settlement cohort reader, mutates payments or
publishes source IDs to dashboard users. Payment/intent observers journal within
the producer transaction. Missing schema, unsupported source evidence or bounded
read overflow is explicitly uncertain. Non-test provenance requires a placement
recording strictly after Payment collection started. Missing or same-precision ordering remains unknown; later live evidence
cannot rule out a missing earlier test capture. A retained trusted test capture
can still establish exclusion. There is no historical backfill and no
working-database migration implied by this documentation.

## Retained funding evidence for customer cohorts

`CohortFundingReadInterface::forPurchase(tenantId, invoiceId, orderId, asOf)`
is an internal, read-only port. Supply exactly one invoice or legacy order ID.
It returns `qualified`, `unpaid`, `unknown_time`, `unknown_provenance`, or `test`,
with a retained `paid_at` only for qualified funding. A qualified response also
contains internal `settled_order_ids`; Reports intersects these with its scoped,
frozen seller/identity facts and never publishes those IDs to dashboard clients.

Payment-owned observers retain each payment attempt's original group, intent,
currency, first capture amount/time and observation time. Test evidence is
monotonic for that attempt. A failed test attempt does not contaminate a separate
genuine capture. A changed pre-capture group/intent/currency permanently makes
that attempt's reporting provenance uncertain; it cannot fund the old target or
the new one. Referenced invoice/order/intent ownership is independently checked.

Completed Order settlement observers retain the original tender requirements and
internal commitment time. The port requires the complete funded group, matching
currency, positive purchase value and observed settlement proof. Unfunded
cancelled children contribute no obligation; funded/refunded children retain
their historical fact. Vendor reporting must still select its own settled child,
not borrow another seller's invoice funding. Zero-value free orders do not become
paid purchases; valid wallet/gift-card/loyalty funding can qualify when committed.

The funding time is the latest required capture/internal commitment time, never
invoice listener processing time or an order creation/update timestamp. Both
business time and positive evidence observation must be at or before the supplied
inclusive cutoff. Reports supplies an instant before its exclusive UTC day
boundary. Late backdated evidence cannot qualify an earlier observation window.
Later refunds do not erase the historical paid-purchase fact.

The additive `2026_11_19_060300` Payment migration creates the two evidence tables;
there is no inferred historical backfill. Legacy paid row touches/refunds do not
manufacture provenance. Schema-unavailable or insufficient source evidence stays
unknown. The observers make no financial state changes and the read port writes
neither financial rows nor reporting evidence.

Receipts use the canonical `DECIMAL(10,2)` range. An out-of-range legacy source
amount is marked uncertain instead of overflowing a reporting column and
interrupting the financial write. It is not silently counted as zero funding.

Gateway configuration provider, payment status and payment-intent status use one-based unsigned tiny integers in storage. The provider recorded on a payment or intent remains its historical string identifier. Requests, hosted callbacks, API status fields and reporting groups retain their existing wire names.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — gateway configuration (COD, bank transfer, Paymob), invoice-based payment initiation, webhook-driven state transitions, idempotent event processing, manual capture (approve/reject/proof upload), zero-total settlement via `system_credit`, and the four-surface API (admin/tenant/user/webhook) are built. Vendor surface is **not** wired (no vendor routes/controllers). See the [Module Status Matrix](../README.md#module-status-matrix).
>
> **Spec `079-multi-vendor-checkout` (2026-09-04):**
> `PaymentInitiatorInterface::initiate()` and `PaymentServiceInterface::initiate()` take an
> **`Invoice`**, not an `Order` — a checkout-originated payment charges the umbrella
> invoice once, covering every one of its N vendor-split orders in a single gateway
> transaction. `payments`/`payment_intents` gained a nullable `invoice_id` (the
> authoritative link for checkout payments; their `order_id` is then `NULL`), and
> `Payment::affectedOrders()` / `affectedOrderIds()` are the required way to reach the
> targeted orders — a legacy single-order payment resolves to `[$payment->order]`, an
> invoice payment to all child orders. `initiateOnline()`/`initiateManual()` and every
> capture/rejection/webhook transition mirror `payment_status` onto **all** affected
> orders (never `orders.status` — that stays owned by `OrderService` via listeners).
> Zero-total invoices settle through the new `initiateZeroTotalForInvoice()`; the legacy
> `ensureZeroTotalSettlement(Order)` is kept for order-based callers. A raw gateway
> "refunded" webhook against an invoice-level payment updates the payment row but cannot
> attribute to a specific child order — multi-order refunds go through
> `RefundService` (see [refund.md](refund.md)). The `PaymentInitiatorInterface`
> port and the `PaymentInitiationResult` DTO are **defined by `Modules/Invoice`**
> (checkout's owning module) — Payment implements and binds the port, it does not
> own it. See [order.md](order.md) and [invoice.md](invoice.md) for the full
> picture.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Payment` |
| Status | Implemented |
| Priority | P1 — required for order confirmation flow |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, public (webhooks only — HMAC is the trust boundary, not a JWT) |
| Route files | `admin-api.php`, `tenant-api.php`, `user-api.php`, `webhook.php` (`vendor-api.php` and `web.php` exist but are empty boilerplate) |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/user/v1/...`, `/api/webhooks/payments/{provider}` |
| Spec | `specs/051-payment` (IMPLEMENT), extended by `specs/079-multi-vendor-checkout` |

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

This module **does not own** refunds or invoice documents:

- Refund *records* live in `Modules/Refund` — see [refund.md](refund.md). Payment
  owns the `Payment` those refunds are allocated against, and the gateway driver
  that executes (or cannot execute) them.
- Invoice/credit-note documents live in `Modules/Invoice` — see
  [invoice.md](invoice.md). Payment only carries the `invoice_id` link and fires
  `PaymentSucceeded`, which Invoice's `MarkInvoicePaidOnPaymentSucceeded` consumes.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/payments` | Read-only, cross-tenant payment listing/detail (`payments.transactions.show`) |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | CRUD own gateway credentials; read own payments; view proof; approve/reject manual capture |
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | Read own payments; list active methods; pay for an own order (initiates against its invoice); upload bank-transfer proof |
| Gateway (provider) | none | `/api/webhooks/payments/{provider}` | Inbound webhook only; HMAC signature is the trust boundary |
| Vendor Admin | — | — | **No surface.** `routes/vendor-api.php` is an empty file; the `RouteServiceProvider::mapVendorApiRoutes()` boilerplate loads it but no controller is wired. A vendor read-only view of payment state is **Planned**, not built. |

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` is resolved from authenticated context only:
  - Tenant Admin: `Auth::guard('tenant-api')->user()->tenant_id` (controller helper `resolvedTenantId()`).
  - User: `Auth::guard('user-api')->user()->tenant_id`, with a validated `X-Tenant-ID` header fallback.
  - Webhook: tenant is **never** taken from the payload — it is resolved from the matched `Payment`/`PaymentIntent` row (see § Webhook Processing Flow).
- It is **never** read from the request body.
- Cross-tenant access returns **404, not 403** (enforced via `where('tenant_id', …)->firstOrFail()` in every repository lookup: `findById`, `findByIdForUser`, `PaymentGatewayRepository::findById`).
- Customer ownership runs **through the target, not the payment**: a `payments` row carries no `user_id`. `findByIdForUser` / `listForUser` scope via `whereHas('order', user_id) **OR** `whereHas('invoice', user_id)` — both payment shapes (legacy order-linked and checkout invoice-level) resolve their buyer. The `userId` filter matches both shapes the same way.
- New customer payment attempts and the payment-method list honor the optional platform provider allowlist. A blank list allows any active tenant gateway.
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
| `PaymentIntent` | `payment_intents` | ✅ FK → `tenants`, cascade | — | `order_id`/`invoice_id` FK → restrict (invoice FK added by Invoice's migration); `currency_id` FK → `currencies` restrict |
| `Payment` | `payments` | ✅ FK → `tenants`, cascade | — | `order_id` FK → `orders` restrict, **nullable**; `invoice_id` FK → `invoices` restrict, nullable; `payment_intent_id` FK restrict; `currency_id` FK restrict; `proof_path` hidden; `confirmed_by` nullableMorphs; `refunded_amount`/`refunded_at` are caches |
| `PaymentEvent` | `payment_events` | ✅ FK → `tenants`, cascade; **nullable** (NULL = quarantined orphan) | — | `UPDATED_AT = null` (append-only); `idempotency_key` UNIQUE |

Indexes, uniques, money columns, and per-column notes are in § Database Tables
below.

### `Payment` model essentials

- Relations: `order()` (legacy single-order payments; `NULL` for checkout
  payments), `invoice()` (`Modules\Invoice`, the checkout link), `currency()`,
  `paymentIntent()`, `confirmedBy()` morph.
- `affectedOrders(): Collection` — the authoritative way to reach the orders a
  payment covers: `[$order]` when `order_id` is set, otherwise all child orders
  of `invoice_id` (fresh query, ordered by id — deliberately not the cached
  `invoice.orders` relation so serialized listeners see current rows).
  `affectedOrderIds(): array` is the no-query id-only variant.
- `$hidden = ['proof_path']` — the path is never serialized; resources expose a
  boolean `has_proof` instead.

## 7. Enums & State Machines

The public enums are **string-backed** PHP 8.1 enums in `App/Enums/`, each with the
standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`,
`isValidName`, `label()`, plus `values()`/`labels()` aliases).

| Enum | Backing | Values |
|---|---|---|
| `PaymentGatewayProvider` | string | `cod`, `bank_transfer`, `paymob`, `stripe`, `tap`, `system_credit`. `selectableValues()` returns all **except** `system_credit` (used by form requests / validation). `stripe` and `tap` have **no driver binding and no DB enum case** (deferred). |
| `GatewayKind` | string | `online`, `manual` |
| `PaymentIntentStatus` | string | `pending`, `requires_action`, `processing`, `succeeded`, `failed`, `cancelled` |
| `PaymentStatus` | string | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund` |

> **Note (model cast, not DB):** these enums are cast on the model
> (`$casts['provider'] => PaymentGatewayProvider::class`,
> `$casts['status'] => PaymentStatus::class`). The `payments.status` and
> `payment_intents.status` columns are MySQL `ENUM(...)` strings that mirror
> these value sets; `payment_gateways.provider` is a narrower MySQL `ENUM`
> (`cod`, `bank_transfer`, `paymob`) — see § Implementation Notes / Deviations.

### Payment status machine

```mermaid
stateDiagram-v2
    [*] --> pending: online createIntent
    [*] --> awaiting_confirmation: manual createIntent (COD/bank_transfer)
    [*] --> paid: zero-total system_credit settlement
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
- Terminal states (`paid`, `refunded`, `partial_refund`) are never overwritten by
  a late webhook.
- `refunded` / `partial_refund` are **derived** (see § Payment Status Reference)
  — recomputed from the sum of succeeded refunds whenever a refund row changes
  (handled by `Modules/Refund`). They are also set directly by an online
  gateway's `refunded` webhook in `transitionToRefunded()`.

## 8. Services & Contracts

### ServiceProvider bindings (`PaymentServiceProvider::registerServices()`)

| Interface (FQCN) | Concrete | Notes |
|---|---|---|
| `Modules\Payment\App\Contracts\PaymentServiceInterface` | `PaymentService` | central payment orchestration |
| `Modules\Payment\App\Contracts\PaymentRepositoryInterface` | `PaymentRepository` | |
| `Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface` | `PaymentGatewayRepository` | |
| `Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface` | `PaymentIntentRepository` | |
| `Modules\Payment\App\Contracts\PaymentEventRepositoryInterface` | `PaymentEventRepository` | |
| `Modules\Invoice\App\Contracts\PaymentInitiatorInterface` | `PaymentService` | **cross-module** — the port is *defined* by `Modules/Invoice`; Invoice's `CheckoutService` resolves the buyer's payment entry point through this binding |
| `payment-gateway.cod` (named) | `CodGateway` | per-driver container binding, resolved as `payment-gateway.{provider->value}` |
| `payment-gateway.bank_transfer` (named) | `BankTransferGateway` | |
| `payment-gateway.paymob` (named) | `PaymobGateway` | |
| `payment-gateway.system_credit` (named) | `SystemCreditGateway` | system-only; never a `payment_gateways` row |
| `payment-gateway.stripe` / `tap` | — | **not bound** (deferred) |

`PaymentService` also implements `Modules\BaseModule\App\Services\BaseService`
(repository accessor) and `Modules\Invoice\App\Contracts\PaymentInitiatorInterface`.

### `PaymentServiceInterface` — public methods

| Method | Purpose / Failure mode |
|---|---|
| `initiate(Invoice $invoice, ?string $provider = null): PaymentInitiationResult` | Entry point (checkout + retry). Guards: refuses a `paid`/`credited`/`partially_credited` invoice (re-charge guard), a `cancelled` invoice, or an invoice with no non-cancelled child order — all `InvalidArgumentException`. Charges `invoiceExternalPaymentDue()` = `grand_total − Σ(child gift_card_total + wallet_total)`; a `0.00` due short-circuits to `initiateZeroTotalForInvoice()`. Otherwise runs under `Cache::lock("payment:initiate:invoice:{id}")`: an open payment (pending/awaiting_confirmation/pending_approval) for the invoice blocks re-initiation; no active gateway → `RuntimeException`; unknown/inactive `provider` → `InvalidArgumentException` (never silently swapped); currency not in `supportedCurrencies()` → `CurrencyMismatchException`. Returns `Modules\Invoice\App\DTOs\PaymentInitiationResult`. |
| `initiateForCustomerOrder(int $orderId, int $tenantId, int $userId, ?string $provider): PaymentInitiationResult` | Buyer retry path behind `POST /orders/{order}/pay`: finds the caller's own order (tenant + owner scoped, 404-safe), resolves its invoice, `initiate($invoice, $provider)`. Retrying one order's payment retries the whole umbrella invoice. |
| `getActiveMethods(int $tenantId): Collection` | Active gateways, ordered by `sort_order`. |
| `handleWebhook(string $provider, Request $request): bool` | **Takes `(provider, request)` order.** Returns `true` for accepted/idempotent-replay/quarantined; `false` for unknown provider, unparseable payload, or failed signature (caller → 400). |
| `resolvePaymentFromNormalizedWebhook(string $provider, array $normalized): ?Payment` | Public resolver shared with `RetryFailedPaymentWebhooksJob` (transaction-id first, then intent reference). |
| `uploadProof(int $paymentId, int $userId, UploadedFile $file): Payment` | Bank-transfer only; payment must be `awaiting_confirmation` else `InvalidArgumentException`. Stores on `config('payment.proof_disk')` under `payment-proofs/`, moves payment to `pending_approval`; a DB failure deletes the just-stored object, and replacing a proof deletes the old file. |
| `getProofFileForTenant(int $paymentId, int $tenantId): array{disk,path}` | Resolves the private disk and path for the tenant proof endpoint. A missing proof path produces a 404. |
| `approveManualCapture(int $paymentId, string $actorType, int $actorId): Payment` | Manual gateways only (online → `InvalidArgumentException`). Idempotent if already `paid`. Bank transfer requires `pending_approval` **and** a stored proof; proofless `awaiting_confirmation` is legal only for COD. Sets `paid_at`/`confirmed_by`, mirrors `payment_status = paid` on **every** affected order, dispatches `PaymentSucceeded` afterCommit. |
| `rejectManualCapture(int $paymentId, string $reason, string $actorType, int $actorId): Payment` | Manual gateways only; must be `awaiting_confirmation`/`pending_approval`. Returns payment to `awaiting_confirmation`, clears proof + `confirmed_by`, merges rejection reason/actor/timestamp into `metadata`, mirrors `awaiting_confirmation` onto affected orders, deletes the replaced proof afterCommit, dispatches `ManualCaptureRejected` afterCommit. |
| `ensureZeroTotalSettlement(Order $order): void` | Legacy order-based path, deliberately untouched: no-op unless `grand_total == '0.00'`, idempotent, creates a `0.00` `paid` `system_credit` payment keyed by `order_id`. |
| `initiateZeroTotalForInvoice(Invoice $invoice): PaymentInitiationResult` | Invoice-level zero-`external_payment_due` settlement: row-locked, idempotent, creates a `paid` `0.00` `system_credit` payment (`metadata.settled_by = system_credit`) keyed by `invoice_id`, mirrors all child orders to `paid`, dispatches `PaymentSucceeded`. Result `status: 'paid'`. |
| `processWebhookEvent(int $eventId, int $paymentId, array $normalized): void` | Called by `ProcessPaymentWebhookJob`. Locks the `PaymentEvent` row first, then the `Payment` row (so a racing manual capture can't read stale status), performs the state transition, then `markProcessed($eventId)`. |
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
reads are `payments.show`, capture confirmation (approve/reject/proof) is
`payments.capture.confirm` (tenant only). The admin key `payments.gateways.manage`
exists in config but is **not wired to any admin route** (admin surface is
read-only today).

### Per-method enforcement (verified from each controller constructor)

| Controller | Method | Permission key |
|---|---|---|
| `Admin\PaymentController` | `index`, `show` | `permission:payments.transactions.show` |
| `Tenant\PaymentController` | `index`, `show` | `tenantPermission:payments.show` |
| `Tenant\PaymentController` | `proof`, `approve`, `reject` | `tenantPermission:payments.capture.confirm` |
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
| GET | `/payments/{payment}/proof` | `tenant-api.payments.proof` | `payments.capture.confirm` — streams the stored bank-transfer proof, or returns 404 if the file is unavailable |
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
| POST | `/orders/{order}/pay` | `user-api.payment.pay` | `{ payment_gateway }` (optional; omitted = lowest `sort_order`). Resolves the order's invoice and initiates against it. Returns `{status, redirect_url, gateway_reference}`. |
| GET | `/payments` | `user-api.payment.index` | own payments only (scoped via `order.user_id` **or** `invoice.user_id`) |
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
  the invoice's currency isn't in it, `CurrencyMismatchException` fires before any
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
  are cleared (the replaced file is deleted only after commit) and the rejection
  is recorded into `metadata`.
- **Order mirroring is payment-status only.** Every transition (initiate,
  approve, reject, webhook) updates `payment_status` (+ `paid_at` on capture) on
  **all** affected orders in one query; `orders.status` is only ever moved by
  `OrderService::confirmOrder()` / `failOrder()` through the event listeners.
- **Idempotency.** Matched webhook events key as
  `"{tenant_id}:{provider}:{provider_event_id}"`, quarantined orphans as
  `"orphan:{provider}:{provider_event_id}"` — disjoint namespaces, so a
  predicted orphan id can never suppress the real signed event. A replay returns
  200 and skips processing. `approveManualCapture` is a no-op if already `paid`.
  Zero-total settlement skips if a `system_credit` payment already exists for
  the invoice/order.
- **Proof storage.** `proof_path` is stored on the `config('payment.proof_disk')`
  disk (env `PAYMENT_PROOF_DISK`, default `local` — i.e.
  `storage/app/private`), never a public URL; `Payment.$hidden = ['proof_path']`
  guarantees it is not serialized in any resource.

## 12. Events, Jobs, Notifications

Listeners are **explicitly registered** in `EventServiceProvider::$listen`
(`$shouldDiscoverEvents = false`) — auto-discovery is deliberately off so a
missing registration fails loudly. The order listeners resolve
`OrderServiceInterface` through the container and degrade gracefully (log +
swallow) if Order is unbound — they never crash the webhook job.

| Type | Name | Trigger | Listener / Queue |
|---|---|---|---|
| Event | `PaymentSucceeded` (`$payment`) | Online webhook success; manual approve; `system_credit` zero-total | `ConfirmOrderOnPaymentSucceeded` → `OrderServiceInterface::confirmOrder($order)` for **each** of `Payment::affectedOrders()`, per-order try/catch (one sibling failing never blocks the rest; `confirmOrder` is idempotent). Invoice's `MarkInvoicePaidOnPaymentSucceeded` also listens (see [invoice.md](invoice.md)). Webhook module serializes it as outbound `payment.succeeded`. |
| Event | `PaymentFailed` (`$payment`, `$reason`) | Online webhook failure/cancellation | `FailOrderOnPaymentFailed` → `failOrder($order, $reason)` per affected order, per-order try/catch. Serialized as outbound `payment.failed`. |
| Event | `ManualCaptureRejected` (`$payment`, `$reason`) | Tenant Admin rejects a manual capture | `NotifyBuyerOfManualCaptureRejection` — queued (`tries = 3`), notifies the buyer (from the order, else the invoice) via the database channel with the order/invoice reference and rejection reason. |
| Job | `ProcessPaymentWebhookJob` | dispatched from `handleWebhook` after the event row is written | queue `critical`, `$tries = 3`, `$timeout = 60`, `TenantAwareJob`; calls `processWebhookEvent()` |
| Job | `RetryFailedPaymentWebhooksJob` | **scheduled sweeper for unprocessed events** | queue `maintenance`, `$tries = 1`, `$timeout = 300`; runs every 5 minutes via `bootstrap/app.php` (`FanOutTenantsJob`, tenant-parameterized). Re-derives the normalized payload, resolves the payment (including intent-referenced events), re-dispatches `ProcessPaymentWebhookJob`. Batch 200; skips quarantined orphans. |

Refund events (`RefundSucceeded`) are fired by `Modules/Refund` — see
[refund.md](refund.md).

## 13. Dependencies

- **Upstream (this imports):** `Core`, `Tenant`, `User`, `Order`
  (`Order` model + the `OrderServiceInterface` it consumes in listeners),
  `Invoice` (the `Invoice` model + `invoice_id` FKs, the
  `PaymentInitiatorInterface` port it implements and the
  `PaymentInitiationResult` DTO it returns; `MarkInvoicePaidOnPaymentSucceeded`
  lives in Invoice and consumes this module's `PaymentSucceeded`), `BaseModule`
  (base repository / form request / service), `Currency` (FK).
- **Downstream (consumers of this):** `Invoice\CheckoutService` resolves
  `PaymentInitiatorInterface`; `Refund` reads/writes `payments.refunded_amount`
  / `refunded_at` and uses the gateway drivers to execute online refunds;
  `Webhook` serializes `PaymentSucceeded`/`PaymentFailed` for outbound delivery.
- Must agree with [dependency-map.md](../dependency-map.md).

## 14. Implementation Status

- [x] Migrations (4 create tables — `invoice_id` columns and their indexes are
      inline; the `invoice_id` **FKs** are added by Invoice's
      `create_invoices_table` migration, which runs later), all with `down()`
- [x] Models + factories (`PaymentFactory`, `PaymentGatewayFactory`)
- [x] Services + contracts + bindings (incl. cross-module
      `Modules\Invoice\App\Contracts\PaymentInitiatorInterface` and 4 named
      driver bindings)
- [x] Form Requests (`BaseFormRequest` overrides `failedValidation`) + Resources
      (admin/api `PaymentResource`+`Collection`, tenant `PaymentGateway*`) +
      Filters (`PaymentFilter`, `PaymentGatewayFilter`, `PaymentIntentFilter`,
      `PaymentEventFilter`)
- [x] Routes (admin / tenant / user / webhook; vendor file empty)
- [x] ACL configs (`acl.php`, `tenant_acl.php`); no `vendor_acl.php`
- [x] Events (`PaymentSucceeded`, `PaymentFailed`, `ManualCaptureRejected`) /
      Listeners (3, explicitly registered) / Jobs (2, both scheduled or dispatched)
- [x] `Modules/Payment/tests` registered in `phpunit.xml` (suite `Payment`);
      test files: `GatewayCredentialSecurityTest`, `InvoicePaymentLifecycleTest`,
      `ManualCaptureTest`, `PaymentGatewayCrudTest`, `PaymentServiceTest`,
      `WebhookProcessingTest`
- [ ] Postman regenerated — verify against `documentation/postman/_build_*.cjs`
      if endpoint list changed

## 15. Acceptance Criteria

- A tenant admin of tenant A requesting tenant B's payment receives **404** (via
  `PaymentRepository::findById` `firstOrFail`).
- A customer requesting another customer's payment receives **404** (scoped
  through `order.user_id` / `invoice.user_id`); an invoice-level payment is
  visible to the invoice's buyer and no one else.
- A replayed webhook (same `idempotency_key`) returns 200 and does not
  re-transition state.
- An unverifiable webhook (bad HMAC) returns 400 and writes nothing stateful.
- A webhook is verified against the **owning tenant's** secret; another tenant's
  valid secret fails.
- A zero-total invoice reaches `payment_status = paid` on every child order with
  a single `system_credit` payment of `0.00`, without any gateway call.
- A manual capture approval records `confirmed_by_id` + `confirmed_by_type`,
  marks **every** affected order `paid`, and dispatches `PaymentSucceeded`
  through the same path as an online capture.
- A bank-transfer rejection clears `proof_path` and returns the payment to
  `awaiting_confirmation`; every affected order reverts to
  `payment_status = awaiting_confirmation`, and the buyer is notified with the
  invoice number and reason.
- A `PaymentSucceeded` for an invoice-level payment calls `confirmOrder()` once
  per child order; one child throwing never blocks its siblings.
- Gateway credentials stored in `payment_gateways.config` are encrypted at rest
  and never appear in any API resource (`$hidden = ['config']`).

## 16. Related Docs

- Planning: [planning/07-payment-shipping.md](../planning/07-payment-shipping.md)
- Workflow: [workflows/payment-flow.md](../workflows/payment-flow.md)
- Spec-kit: `specs/051-payment/spec.md` (and `plan.md`, `data-model.md`,
  `contracts/`, `tasks.md`), extended by `specs/079-multi-vendor-checkout/`
- Sibling modules: [order.md](order.md), [invoice.md](invoice.md),
  [refund.md](refund.md), [shipping.md](shipping.md) (mirrors
  webhook-trust-boundary pattern), [currency.md](currency.md)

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
  zero-due invoices/orders, labelled distinctly so a `0.00` capture is never
  mistaken for a real COD collection in reporting.
- Stripe and Tap remain deferred; adding them requires a new driver class, a
  named binding (`payment-gateway.stripe` / `payment-gateway.tap`), **and** a
  new value in the `payment_gateways.provider` DB enum — no change to
  `PaymentService` or the contract.

## Manual (Offline) Capture Lifecycle

Applies to `cod` and `bank_transfer`. There is no webhook, so the state machine
is driven by explicit admin action. For checkout-originated payments the payment
row carries `invoice_id` (order_id `NULL`), and every status mirror below hits
**all** child orders:

```
createIntent()
  → payment: awaiting_confirmation        (all affected orders → awaiting_confirmation)
  ↓
  bank_transfer only: customer uploads proof
  → payment: pending_approval
  ↓
  Tenant Admin approves                   Tenant Admin rejects
  → payment: paid                         → payment: awaiting_confirmation
    all orders: payment_status = paid       (proof cleared, customer may re-upload)
    paid_at set                             orders revert to awaiting_confirmation
    PaymentSucceeded dispatched             ManualCaptureRejected dispatched
                                            (queued listener notifies the buyer)
```

- `confirmed_by_id`/`confirmed_by_type` record **which admin** approved a manual
  capture — for a manual gateway this is the audit substitute for a gateway
  signature, so it is mandatory, not optional.
- COD skips the proof step entirely: it goes `awaiting_confirmation` → `paid`
  on the single "collected" action. Bank transfer **requires** `pending_approval`
  + a stored proof before approval.
- A rejected bank transfer never deletes the payment row; it returns to
  `awaiting_confirmation` so the attempt history survives, and the replaced proof
  file is removed only after the DB commit.

## Zero-Total Settlement

An invoice whose `external_payment_due` is `0.00` — fully covered by tenders
attached at checkout (100% coupon, gift card, wallet, loyalty) — has nothing for
a gateway to charge, and would otherwise sit at `pending` forever.

`PaymentService::initiateZeroTotalForInvoice()` (reached via the `initiate()`
zero-due shortcut) creates a synthetic `0.00` payment with
`provider = system_credit` and `status = paid` keyed by `invoice_id`, so the
invoice and its orders reconcile to `paid` through the **normal** path rather
than a special case in the order state machine. `ensureZeroTotalSettlement()`
is the legacy order-based equivalent, kept for order-keyed callers.

- The distinct `system_credit` label matters: reusing `cod` would make revenue
  and collection reports count phantom cash-on-delivery collections.
- Order totals are immutable (spec `050`'s REQ-050-005), so a settled zero-total
  invoice never re-opens.

## Webhook Processing Flow

Online gateways only.

```
POST /webhooks/payments/{provider}            (throttle:500,1, no auth)
  → resolveDriver(providerEnum)               (unknown provider → return false → 400)
  → driver->handleWebhook(payload)            (pure normalization; writes nothing)
  → if empty event_type / provider_event_id → return false → 400
  → resolvePaymentFromNormalizedWebhook(provider, normalized)
      ├─ by provider_transaction_id  → Payment
      ├─ by provider_intent_id       → intent → Payment
      └─ no match → quarantine event (tenant_id = NULL, key "orphan:{provider}:{event_id}",
                     processed = false) and return true (200) so the provider stops
                     retrying; signature deliberately NOT verified (no tenant → no secret)
  → load THAT tenant's gateway credentials   (deliberately not filtered by is_active —
                                              disabling a gateway must not invalidate
                                              verification for in-flight payments)
  → driver->verifyWebhookSignature(gateway, request, rawBody)   (false → 400)
  → idempotency_key = "{tenant_id}:{provider}:{provider_event_id}"
  → if idempotency_key exists → return true (200, replay no-op)
  → write payment_events row (processed = false)
  → dispatch ProcessPaymentWebhookJob (queue: critical)
  → return true (200 immediately)

ProcessPaymentWebhookJob → processWebhookEvent():   (locks event row, then payment row)
  refund-prefixed events (event_type "refund.*"/"payment.refunded", or a
      refunded/failed-refund status) → routed to RefundService's pending-refund
      markers first; Payment's own refund transition is skipped for those
  match ($normalized['status']) {
      'succeeded'  → transitionToPaid      → mirror all affected orders paid → dispatch PaymentSucceeded
      'failed'     → transitionToFailed    → mirror failed → dispatch PaymentFailed
      'refunded'   → transitionToRefunded (partial-aware via supportsPartialRefund + refunded_amount;
                                              no child-order attribution for invoice-level payments)
      'cancelled'  → transitionToCancelled → status = failed → dispatch PaymentFailed (reason: cancelled)
      default      → log, no-op
  }
  → markProcessed(eventId)
```

> **Status match, not event_type match.** The transition dispatches on the
> normalized `status` field (`succeeded` / `failed` / `refunded` / `cancelled`),
> not on the `event_type` string (`payment.succeeded`, etc.). The two are
> derived together by the driver's `handleWebhook()`. There is **no**
> `refund.succeeded` branch — refund outcomes arrive as `status = refunded` and
> are routed to the Refund module's pending rows.

## Webhook Security

- **Signature (Paymob):** HMAC-SHA512 over the **concatenation of Paymob's
  documented transaction fields** (`HMAC_FIELDS`: amount_cents, created_at,
  currency, error_occured, has_parent_transaction, id, integration_id,
  is_3d_secure, is_auth, is_capture, is_refunded, is_standalone_payment,
  is_voided, order.id, owner, pending, source_data.pan, source_data.sub_type,
  source_data.type, success — booleans as `"true"`/`"false"`, nulls as `""`),
  **not** the raw request body. Compared with `hash_equals`. The signature is
  read from the `hmac` query parameter, falling back to the `X-HMAC-Signature`
  header. An empty/unconfigured secret fails closed.
- **Per-tenant secret.** `$hmacSecret` comes from
  `$gateway->decryptConfig()['hmac_secret']` — there is no platform-wide key,
  so one tenant's secret cannot validate another tenant's webhook.
- **Idempotency.** `payment_events.idempotency_key` is `UNIQUE`, tenant-scoped
  for matched events (`{tenant}:{provider}:{event}`) and quarantined-namespace
  for orphans (`orphan:{provider}:{event}`).
- **Rate limit.** `throttle:500,1` on the webhook route.
- **Orphan quarantine.** A webhook whose provider reference matches no
  payment is stored with `tenant_id = NULL`, `processed = false`, accepted with
  200. The signature is **not** verified for orphans (no tenant → no secret);
  the row is inert and drives no state transition.
- `ProcessPaymentWebhookJob` retries 3×; `RetryFailedPaymentWebhooksJob` sweeps
  events stuck at `processed = false` older than 10 minutes, every 5 minutes.

## Egypt hosted checkout

For an EGP Paymob merchant, the encrypted tenant configuration accepts optional `valu_integration_id`, `sympl_integration_id` and `apple_pay_integration_id`. When any of these is configured, provide the merchant's `public_key` and `secret_key` for the Intention API alongside the existing `api_key`, `integration_id` and `hmac_secret`. Use IDs enabled for that merchant and environment. Staff replace write-only configuration as a whole. The customer receives method display names and a hosted checkout URL. Existing card-only records use their original gateway path.

The Intention request carries the invoice reference, amount in cents, billing details and the configured methods. The provider's intention order ID correlates the signed transaction callback to this invoice. Keep the public callback base in the trusted application URL configuration. The development adapter does not advertise hosted methods. Live merchant acceptance is pending. [Paymob Intention API](https://developers.paymob.com/paymob-docs/intention-apis/create-intention)

Unmatched callbacks retain a minimal quarantine event without the incoming JSON. The daily pruner selects unprocessed orphan keys older than seven days with a null tenant. Signed tenant events remain in their own retention domain.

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

`refunded` / `partial_refund` are **derived**, never set by hand:
`Modules/Refund`'s `syncPaymentCaches()` is the authority — after any refund
change it recomputes `refunded_amount` from **succeeded refunds across all
sibling orders** sharing the payment, and flips the status only when the total
reaches the full amount (so one fully-refunded order of three leaves the payment
at `partial_refund`). The one other writer is an online gateway's own
`refunded` webhook in `transitionToRefunded()` — which, for invoice-level
payments, updates the payment row but cannot attribute child-order payment
statuses (documented scope gap; refunds of a multi-order invoice must flow
through `RefundService`).

## Database Tables

### `payment_gateways`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | unsigned tinyint | default 1 (`cod`). Configurable providers are COD, bank transfer and Paymob. |
| `label` | varchar | — |
| `is_active` | tinyint | default `1` |
| `config` | text | nullable; **encrypted** credentials (Laravel `Crypt::encryptString`) |
| `sort_order` | integer | default `1` |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, provider)`. Indexes: `INDEX(tenant_id, is_active)`.

---

### `payment_intents`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | nullable; FK → `orders`, restrict |
| `invoice_id` | bigint unsigned | nullable; FK → `invoices`, restrict (added by Invoice's migration); set for checkout intents |
| `provider` | varchar | — |
| `provider_intent_id` | varchar | nullable |
| `amount` | **decimal(12,2)** | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | unsigned tinyint | default 1 (`pending`) |
| `client_secret_reference` | varchar | nullable |
| `metadata` | json | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, invoice_id)`,
`INDEX(provider, provider_intent_id)`.

---

### `payments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | nullable; FK → `orders`, **restrict**. Set on legacy single-order payments; `NULL` for checkout (invoice-level) payments. |
| `invoice_id` | bigint unsigned | nullable; FK → `invoices`, **restrict** (added by Invoice's migration). The authoritative link for checkout payments. |
| `payment_intent_id` | bigint unsigned | nullable; FK → `payment_intents`, restrict |
| `provider` | varchar | cast to `PaymentGatewayProvider` on the model |
| `provider_transaction_id` | varchar | nullable — manual gateways and zero-total settlements have no provider reference |
| `amount` | **decimal(12,2)** | cast `decimal:2`; the single externally-collected amount (tender slices already removed) |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | unsigned tinyint | default 1 (`pending`) |
| `paid_at` | timestamp | nullable |
| `metadata` | json | nullable (rejection reason/actor, `settled_by`, redirect metadata) |
| `refunded_amount` | **decimal(12,2)** | default `0`; denormalized cache of succeeded refunds against this payment (across all sibling orders) |
| `refunded_at` | timestamp | nullable; timestamp of the most recent refund allocation |
| `proof_path` | varchar | nullable; bank-transfer proof (private disk, `$hidden` on model) |
| `confirmed_by_id` | bigint unsigned | nullable (`nullableMorphs`); which admin approved a manual capture |
| `confirmed_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(provider, provider_transaction_id)`. Manual and system captures leave
`provider_transaction_id` NULL and must not collide with each other — which the
plain composite unique already guarantees, because every engine this project
targets treats NULLs as distinct in a UNIQUE index. A partial index
(`CREATE UNIQUE INDEX … WHERE …`) is **not** used: that syntax is
PostgreSQL/SQLite-only and fails on MySQL. Indexes: `INDEX(tenant_id, order_id)`,
`INDEX(tenant_id, invoice_id, status)`, `INDEX(tenant_id, status)`,
`INDEX(tenant_id, status, paid_at)`.

`refunded_amount`/`refunded_at` are caches, not sources of truth — the ledger in
`refunds`/`refund_items` is authoritative, and these columns are recomputed from
it. They exist so "how much of this payment is still refundable" is a single
read rather than an aggregate on every refund attempt.

---

### `payment_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | **nullable**; FK → tenants, cascade. NULL marks a quarantined orphan — an event whose provider reference matched no payment, so no tenant could be resolved |
| `provider` | varchar | — |
| `event_type` | varchar | — |
| `provider_event_id` | varchar | nullable |
| `payload` | json | — |
| `processed` | tinyint | default `0` |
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
- **`payment_gateways.provider` DB enum is narrower than the PHP enum.** The
  column allows only `cod`, `bank_transfer`, `paymob`; `PaymentGatewayProvider`
  additionally declares `stripe`/`tap` (no driver, deferred) and
  `system_credit` (never a gateway row). Adding Stripe/Tap requires a new DB
  enum value too.
- **Listeners are explicitly registered**, not auto-discovered — a missing
  `$listen` entry is a real bug, not a silent no-op.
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
- **Invoice FKs are owned by Invoice.** `payments.invoice_id` and
  `payment_intents.invoice_id` columns are declared here; their foreign keys
  (`payments_invoice_fk`, `payment_intents_invoice_fk`, both RESTRICT) are added
  by Invoice's `create_invoices_table` migration because Invoice runs after
  Payment in the module order. RESTRICT, never CASCADE — financial ledger rows
  must not vanish with an invoice.
- **Vendor surface absent.** `routes/vendor-api.php` is an empty file;
  `RouteServiceProvider::mapVendorApiRoutes()` loads it (boilerplate) but no
  controller exists. A read-only vendor view of sub-order payment state is
  Planned, not deferred-and-removed.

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
| User | `auth:user-api` | Initiate payment for own order (against its invoice); view own payment status; upload bank-transfer proof | Own orders/invoices |
| Tenant Admin | `auth:tenant-api` | Configure gateway credentials (encrypted), view payments + proofs, approve/reject manual capture | Own tenant |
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
    `awaiting_confirmation` with a reason and notifies me via the database
    channel.
- As a **tenant admin**, I want COD orders to be markable as collected, so that
  cash sales close out in the same ledger as card sales.
  - Acceptance: the collect action records `confirmed_by`, sets the payment
    `paid`, and confirms every covered order through the same path an online
    capture takes.
- As a **buyer using a 100% coupon or gift card**, I want my free order to
  complete, so that a zero total isn't an unpayable order.
  - Acceptance: a zero-due invoice is settled by a synthetic `system_credit`
    payment and reaches `payment_status = paid` on every child order without
    any gateway call.
- As the **system**, I want idempotent webhook processing, so that
  replays/duplicates never double-capture.
  - Acceptance: tenant-scoped `idempotency_key` unique constraint; replay
    returns 200 no-op.
- As a **tenant admin**, I want gateway credentials stored encrypted and never
  echoed, so that a leaked DB dump doesn't leak keys.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — one charge covers the whole umbrella invoice (all
  vendor-split orders); `Payment::affectedOrders()` fans confirmation/failure
  out per sub-order, and refunds may target a single sub-order while the shared
  payment tracks partial refunds (see [refund.md](refund.md)).
- **Vendor on multiple tenants** — vendors never touch gateway config; payouts
  are SettlementPayout's concern. (No vendor payment surface today.)

### Notifications & audit

Buyer is notified (database channel) when a manual-capture proof is rejected,
with the order/invoice reference and reason. Audit: every state transition with
gateway payload reference (redacted), every credential change.

### KPIs / reports

Auth→capture success rate, webhook failure/replay counts, time-to-capture,
refund latency.

### Risks & edge cases

Webhook out-of-order delivery (terminal states are never overwritten);
partial capture support per gateway; currency mismatch between invoice and
gateway account (blocked at initiation); orphan payments (webhook for unknown
reference → quarantined row, accepted 200); a manual capture approved by an
admin for money that never actually arrived (mitigated by recording
`confirmed_by`, not preventable in software); a zero-due invoice that never
receives its synthetic settlement payment (would sit `pending` — covered by
`051`'s REQ-051-008 acceptance criteria); a raw `refunded` webhook that cannot
attribute to child orders on an invoice-level payment (must flow through
`RefundService`).

### Resolved decisions

1. **First gateways** — `cod` + `bank_transfer` (one shared manual driver) plus
   **Paymob** as the real online driver that exercises the signature-verified
   webhook path end-to-end. Stripe and Tap are deferred; each is a new driver
   class **and named binding** (plus a DB enum value) with no contract change.
2. **Master merchant vs. per-tenant accounts** — per-tenant, already settled by
   the migrated schema (`payment_gateways.tenant_id` is a per-tenant row).
3. **COD as a pseudo-gateway in MVP** — yes. COD and bank transfer are the same
   *manual* gateway kind: no webhook, admin-confirmed capture, and refunds that
   can only be settled out-of-band. Treating COD as a real driver rather than a
   special case is what makes the manual refund path in
   [refund.md](refund.md) coherent instead of a dead end.
4. **Invoice-level payments (079)** — checkout charges the umbrella invoice
   once; `order_id` is nullable and `affectedOrders()` is the fan-out
   primitive; per-order refund accounting moved to the Refund module's
   per-order ceilings.

### Open decisions

1. Whether a rejected bank transfer should expire the order's inventory
   reservation immediately or allow a re-upload window first.

## Tenancy Ownership (Feature 077)

Gateways, intents, and payments are immutable `T-FIN`; nullable orphan payment events remain quarantined `T?` until mapped from a trusted payment.

## Development payment simulation (18 November 2026)

Set `PAYMENT_TEST_ADAPTER_ENABLED=true` only in local/testing to replace Paymob network calls with the test adapter. New online attempts carry `is_test=true`, a `CJTEST-` intent reference, and a `payment_id` in checkout/pay responses. No card data, external redirect, money collection, or public webhook is involved. Existing real attempts cannot be simulated. Production ignores the flag; the real driver refuses `CJTEST-` refunds so test evidence never becomes a real refund call.

`POST /api/user/v1/payments/{payment}/simulate` requires the customer JWT, independently resolved storefront, buyer ownership, a UUID `event_id`, and `outcome=succeeded|failed`. It accepts only pending test attempts. Identical event retries return the recorded result; changing an event outcome returns 409. A completed attempt cannot change its result. A definitive gateway decline cancels the invoice/orders and releases inventory/tender holds; the customer checks out again with current prices and stock. A retry is offered only for a failed attempt whose invoice and order remain open (for example, an explicitly rejected manual proof), never for a cancelled order. Amount/currency come from the stored payment; the existing state machine updates child orders, intent, and queued invoice/domain reactions. Payment detail/proof access now also has an explicit repository tenant predicate in addition to the model scope.

The customer payments response includes a safe `retry_order_id` for invoice-level attempts, human-readable status/provider labels, currency/invoice number, and `test_actions_available`. The isolated storefront uses these fields for retry, proof state, and local simulation. On retry it sends the documented `payment_gateway` field, not `payment_method`. Numeric legacy frontend statuses remain supported, while current Payment string statuses drive the same buttons and tones.

Customer credit-note listings now include the owning invoice number and currency, with explicit owner and tenant predicates and eager loading. The storefront renders the actual `credit_note_number` and `grand_total` rather than unsupported aliases; these documents indicate issuance, not proof of a cash refund.

### Returning customers on hosted checkout

A tenant can enable card-only Unified Checkout with its public and secret keys, or add eligible hosted methods. On a repeat purchase CartJoin looks up the most recent paid hosted order for the same tenant, customer and Paymob merchant key. It queries Paymob for cards the buyer chose to save on that order. Up to three returned tokens are sent only to the next payment intention. If the inquiry is unavailable the buyer can still enter a card. CartJoin stores neither card numbers nor reusable tokens. A token callback has no financial effect. Merchant enrollment and a provider sandbox transaction still need verification. [Paymob saved-card checkout](https://developers.paymob.com/paymob-docs/developers/pay-with-saved-cards/cit) · [Card token inquiry](https://developers.paymob.com/paymob-docs/developers/transaction-inquiry-apis/card-token-inquiry)

An eligible signed-in storefront can send `payment_method=paymob_apple_pay` after selecting a delivery quote. The server checks the tenant’s active Paymob enrollment and sends only its Apple Pay integration ID to Unified Checkout. The buyer confirms the final amount before redirection. The invoice and ledger retain the provider `paymob`.

## Guarded test refund confirmation (19 November 2026)

`POST /api/user/v1/payments/{payment}/refunds/{refund}/refund-simulate` accepts `{event_id: UUID, outcome: succeeded|failed}` under `auth:user-api` and the same 30/minute throttle as capture simulation. It returns404 outside local/testing or when `PAYMENT_TEST_ADAPTER_ENABLED` is false. It confirms an existing test refund; it never creates a refund, entitlement or live money movement.

The payment must belong to the current buyer and resolved storefront, carry test metadata and intent, and retain its recorded `CJTEST-TXN-{paymentId}` capture identity. Refund's owning repository/read port resolves the exact tenant/payment/refund/order-buyer tuple with an already-dispatched `CJTEST-REFUND-` reference. Tenant, buyer, amount, currency and provider reference are never accepted from the body. Real, foreign, manual and undispatched legs return404. New events require a pending leg on a captured or partially-refunded payment. Identical completed event retries are idempotent; a conflicting outcome returns409. Keys include the individual refund leg so partial refunds cannot share event identity.

A durable `payment_events` row enters the existing `processWebhookEvent` → refund routing → Refund ledger pipeline. It does not assign statuses directly or send external HTTP. The response contains `is_test: true`, owned payment/refund/order IDs, integer refund status, localized label and decimal-string amount; provider internals are omitted. Raw test-gateway webhook signature verification remains false. Failure releases only that leg's reservation; pending siblings still reserve money. This endpoint is not signup, cart checkout, shipping or live-provider acceptance.

## COD dispatch credit and payment-term protection (18 November 2026)

The Order-owned dispatch preparation port now requires settled payment or an
eligible scoped COD attempt with the exact positive external amount and currency.
Invoice COD covers all active seller orders. Internal credit is committed with
stock preparation; external COD remains awaiting collection. Later collection
uses the same internal commitments. A mismatch/expired authorization blocks
release rather than silently removing a purchased discount. Initiating another
payment is blocked after retained handoff or internal commitment, including when
an editable status was reset; preserve the original collection for reconciliation.
The blocker is localized in English/Arabic. This does not enable automatic
fulfillment or close later-payment loyalty/net-refund work.


## Partial handoff and provider-result publication

New invoice payment attempts are frozen on retained partial parcel handoff before
the whole order reaches Shipped, including test proof. The Order-owned scoped
handoff port supplements existing whole-order history/receipt/commitment guards.
The initial and cache-lease checks inspect current source evidence. Manual local
publication, zero-total settlement and publication of an online result recheck
under store → sorted seller-order locks retained through local writes. Provider
network calls occur outside those DB publication locks.

If physical proof arrives during online intent creation, the result is not
published as a new Payment or customer redirect. Its private provider reference
is retained on the existing intent in PROCESSING with physical-publication-blocked
and reconciliation metadata. No provider cancellation, successful collection or
financial reversal is fabricated. An operator must reconcile the provider-owned
intent before live activation. Focused tests use a mock adapter and assert the
race preserves the original order payment state with no Payment row.


### Retained merchant commerce source

The internal merchant lifecycle reader uses immutable full-funding and whole-order physical evidence, with explicit rollout/precision coverage. See [merchant lifecycle commerce source](merchant-lifecycle-commerce-source.md) for producer boundaries, tenant/vendor ownership, test exclusions, and the separate funded-activity completeness contract.
