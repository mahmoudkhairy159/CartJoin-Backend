# Refund Module

## Finance reconciliation

On the buyer surface, refund history shows each leg against its source order and buyer-owned invoice. It includes the recorded destination and funding rail, safe source category, and same-order replacement relationships. The refund stays visible before a credit note is issued. A note links only when it belongs to the same refund and source invoice.

The Refund reconciliation queue separates an unstarted local leg from a dispatched leg with an unknown outcome. The first can use the existing dispatch job. The second retains its dispatch claim and refundable headroom until exact evidence identifies the original leg. A timeout or an unsupported lookup keeps the case open.

Tenant reviewers can assign, request a check and submit a stored event ID or provider reference. Existing settlement and withdrawal permissions govern their original workflows. A separate refund retry permission allows one replacement for an eligible leg after authoritative evidence proves final non-execution. The replacement retains the original rail and source. Successful legs keep their receipts and effects. A return, quantity reduction or cancellation is evaluated using its current effective legs.

Read routes are under `/api/{tenant,admin}/v1/refund-reconciliation`. Tenant case commands require the current `revision` and a UUID `request_key`. The optional replacement action uses `/{case}/replace-failed-leg`. Read-only, review and retry grants are independent. Admin sees the safe history without commands.

## Captured funding and cancellation refunds

New refund commands reserve merchandise tax and original tender headroom.
External legs draw against the payment and its original seller-child allocation.
Wallet and gift-card legs post against captured internal ledgers before settling.
Explicit store-credit destination credits Wallet once for the authorized amount.
Historical mixed-tender rows without reliable allocation go to finance review.
Full pre-handoff cancellations reserve the paid shipping component separately
and include it on the credit note. Pending and settled legs reserve both paid
amounts and unit quantities so a second command cannot spend the same value.

Online settlement requires an exact verified provider refund reference, amount
and currency. Ambiguous events are retained for reconciliation. A durable
dispatch claim prevents financial re-submission after an uncertain response.
Settlement queues independent consumer publication for credit notes, commission,
loyalty and return processing. A bounded worker recovers undispatched legs and
pending effect publication.

## Settled original-line read and fee replay (development, 19 November 2026)

`SettledRefundLinesReadInterface` exposes succeeded own-original-line gross to Commission without requiring any fee adjustment to exist. Tenant, frozen vendor, order/item ownership and currency match before rows are returned; current product ownership is never a fallback. Gross is exact `amount + tax_amount`, including monetary-only quantity-zero adjustments. Pending/failed refunds and foreign vendor/currency lines do not become payable debits.

Future online confirmations record `settled_at`. Older actual online successes with a null clock may use their retained first SUCCEEDED history timestamp; request creation time is not substituted. If neither authoritative clock exists, settlement generation fails closed for review. ISO windows normalize to UTC SQL with strict half-open boundaries. Finite original-item/refund references support exact scope validation and delayed first-recognition handling, without copying provider payloads or contacts.

`RefundCommissionClawbackReplayInterface` replays actual succeeded original-line refunds before a newly funded Commission snapshot becomes payable. It calls the existing clawback port, never a payment/refund provider. Selection is bounded and paginated without a lifetime event cap; only validated selected items reach the handler. Replay failure prevents promotion; duplicate replay uses the existing refund/item uniqueness. Cash/tender state and refund status are not changed to create analytics. Cumulative succeeded monetary gross, not mutable caches or physical return counts, determines when the final remaining commission cent must be reversed.

Each fee reversal takes the difference between the rounded cumulative fee
targets for successive succeeded refunds. Success timestamps determine
sequence, with succeeded history ID breaking same-second ties and refund line
ID breaking remaining ties for historical rows. The allocation therefore
survives queue reordering and reaches the original fee exactly on full reversal.
New fee adjustment rows retain `fee_effective_at` from proved refund success.
Previously written amounts remain immutable. Settlement can replay specific
missing refund references before it books their gross debits and fee credits.

> **2026-11-18 paid-basis correction:** newly produced checkout orders carry `pricing_snapshot_version=2` and Refund consumes the Order-owned paid-item-basis port. Monetary item ceilings include the frozen tax and subtract allocated coupon/loyalty discounts; wallet/gift-card funding remains money. Explicit `lines.*.quantity=0` is a monetary-only adjustment and never records physical returned units. Positive quantities cap actual paid units; omitted quantities keep the existing default. Null/1 snapshots preserve the declared legacy `line_total` baseline without guessed historical backfill. Inconsistent canonical totals or incompatible loyalty/shipping allocations fail closed for review. See [versioned paid item basis](../planning/27-paid-item-basis.md).

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** **Implemented, with an open audit** (spec `052-refund`) — full
> domain layer shipped: `RefundStatus` int-backed (`1=pending`,
> `2=manual_pending`, `3=succeeded`, `4=failed`), six Eloquent models
> (`Refund`, `RefundCommand`, `RefundItem`, `RefundEvent`,
> `RefundStatusHistory`, plus the `order_items.vendor_id` snapshot) + filter,
> concrete `RefundRepository` (no repository interface),
> `RefundServiceInterface` → `RefundService` with preview / initiate /
> process / settle / withdraw / markSucceeded / markFailed / allocation under
> `lockForUpdate()`, Admin/Tenant/Vendor/User surfaces + ACL.
>
> `documentation/gaps-enhancements-bugs/Refund/` is a 19-finding audit
> (2026-08-14). Contained correctness/data bugs are **fixed** in this pass:
> `BUG-004` (idempotency key + `RefundCommand` allocation-group identity),
> `BUG-005` (foreign/missing lines fail closed instead of silently
> reallocating), `BUG-007` (manual refund withdrawal), `BUG-008` (rounding no
> longer exceeds a line's balance — largest-remainder allocator), `AUTH-001`
> (immutable `order_items.vendor_id` snapshot), `API-001` (zero-amount
> refunds rejected), `API-002` (destination/audit actors exposed to Tenant
> and Admin resources), `DATA-001` (`RefundCommand.source_type/source_id`),
> `DATA-002` (FKs on `payment_id`/`order_id`/`order_item_id`). See each
> finding file's `Status:` header for detail.
>
> **Still open — require the spec-kit pipeline before implementation** (do
> not treat as fixed): `BUG-001` (mixed-tender refunds can overcompensate —
> no persisted per-tender allocation), `BUG-002` (downstream Commission/
> GiftCard failures can still roll back a provider-confirmed refund),
> `GAP-001` (no approval/
> maker-checker workflow — a `refunds.create` actor still dispatches
> directly),
> `ENH-001` (no lifecycle notifications), `ARCH-001` (`RefundService` still
> depends on the concrete repository and cross-module Eloquent models
> directly, not a `RefundRepositoryInterface`).
>
> **Lazy ports (degrade via `FeatureUnavailableException` or silent skip):**
> `Commission` and `AuditLog` — not hard dependencies of this MVP. `Wallet`
> is now a live, supported destination (`method: wallet`), not a lazy port —
> see `RefundService::settleWalletDestination()`. Refund webhooks reuse
> Payment's signature-verified pipeline (no second webhook route). Vendor
> ownership reads the immutable `order_items.vendor_id` snapshot, falling
> back to `order_items.product_id → products.vendor_id` only for rows
> written before that snapshot existed.
> Postman regeneration is still pending a human run.
>
> **Spec `079-multi-vendor-checkout` (2026-09-04):** refunds are now
> **invoice-payment aware**. A child order's refundable payment set includes
> the umbrella invoice's payment (`payments.invoice_id = order.invoice_id`,
> `order_id NULL`), not just payments keyed to the order. Allocation enforces a
> **per-order ceiling** (`grand_total − reservedForOrder`) on top of the
> shared payment headroom, so one sibling can never refund more than its own
> order — and a shared payment only reports `refunded` once **all** sibling
> orders are fully refunded. `Refund::invoice()` reaches the umbrella invoice as a
> `HasOneThrough` over the refund's order (`refunds.order_id` →
> `orders.invoice_id`); no `refunds.invoice_id` column exists. See § Refund
> Allocation Algorithm.
>
> See [Module Status Matrix](../README.md#module-status-matrix),
> `specs/052-refund/`, and
> [`documentation/gaps-enhancements-bugs/Refund/README.md`](../gaps-enhancements-bugs/Refund/README.md).

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Refund` |
| Status | Implemented (`052-refund`) |
| Priority | P1 — required after payment capture |
| Guards | `admin-api`, `tenant-api`, `vendor-api`, `user-api` |
| Route files | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` (CRUD/read surfaces wired) |
| Route prefixes | `/api/{admin,tenant,vendor,user}/v1/refunds` (+ tenant preview/settle nested routes) |
| Spec | `specs/052-refund/` |

## 2. Responsibility

Customer refunds use the frozen customer-paid amount. Commission settlement
also reverses the associated tenant-funded contract contribution. It
allocates cumulative refunded cents against the original paid amount and
subtracts reversals already attributed to earlier successful refunds. A
full refund reverses the exact original contribution.

Controls refund requests against a paid order: line-level amount validation,
allocation across the order's payments — including a checkout's **shared
invoice-level payment** — execution via `Payment`'s gateway drivers, manual
(offline) refund settlement, and a full status-history audit trail.
Store-credit refunds, commission reversal, inventory restock, and audit
logging are **lazy ports** — the contract shape exists, the producer modules
do not yet.

A refund is confirmed by the authority appropriate to the gateway that took
the money. For an online gateway (Paymob) that authority is a
signature-verified webhook, routed in through Payment's existing pipeline. For
a manual gateway (COD, bank transfer) there is no webhook and no API to call —
the refund is **committed** `manual_pending`, the money moves out-of-band, and
a Tenant Admin settles it.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| User (buyer) | `auth:user-api` | `/api/user/v1/refunds` | Read-only: list/show own refunds, scoped through `order.user_id`. No customer-initiated refund in this MVP (there is no approval workflow to gate it). |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | Preview, create, list, show, and settle refunds within own tenant. |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/refunds` | Read-only visibility of refunds touching own order items, dual-scoped. **Only the vendor's own lines are returned** — a shared header's other-vendor lines are never exposed. |
| Platform Admin | `auth:admin-api` | `/api/admin/v1/refunds` | Read-only cross-tenant oversight (`listGlobal`/`findGlobal`). |

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` from resolved context only, never the body. Tenant and user
  surfaces read the authenticated claim; the vendor surface reads the
  `X-Tenant-ID` workspace validated by `ResolveVendorTenantMiddleware`.
- Cross-tenant access returns **404, not 403**.
- Vendor-surface queries are dual-scoped: `products.vendor_id = auth.vendor_id
  AND tenant_id = current workspace`, with the tenant–vendor link `approved`
  in `tenant_vendors` (enforced by the mounted middleware).
- Vendor ownership reads the immutable `order_items.vendor_id` snapshot
  written at checkout (`AUTH-001`); only rows written before that snapshot
  existed fall back to `refund_items.order_item_id →
  order_items.product_id → products.vendor_id` — the `product_id` hop Order
  unified on 2026-08-03, **not** `variant_id`.
- Customer ownership runs through the order (`refunds` has no `user_id`;
  scoped via `order.user_id`).

## 5. Architecture

`Controller → RefundServiceInterface → RefundService → RefundRepository →
Model`. Controllers use `ApiResponseTrait` and never touch the repository or
models. Form Requests extend `BaseFormRequest` (which centralizes
`failedValidation()`). `RefundServiceInterface` is bound in
`RefundServiceProvider::register()`.

> **Deviation:** there is **no `RefundRepositoryInterface`** — the service
> injects the concrete `RefundRepository` (extending `CustomBaseRepository`)
> per this module's spec. `051-payment` shipped repository interfaces; Refund
> deliberately does not follow that.

## 6. Models & Tables

| Model | Table | tenant_id | Notes |
|---|---|---|---|
| `Refund` | `refunds` | ✅ FK → `tenants`, cascade | `payment_id` FK → `payments` restrict, nullable; `order_id` FK → `orders` restrict; `refund_command_id` FK → `refund_commands` restrict, nullable; `currency_id` FK restrict; `initiated_by` / `settled_by` / `withdrawn_by` nullableMorphs; `status` cast to `RefundStatus`; `invoice()` is a `HasOneThrough` traversing `Order` (`refunds.order_id` → `orders.invoice_id` → `invoices.id`) — there is deliberately **no `refunds.invoice_id` column** |
| `RefundCommand` | `refund_commands` | ✅ FK → `tenants`, cascade | One row per logical refund decision (`DATA-001`/`BUG-004`); `idempotency_key` unique per tenant (nullable); `source_type`/`source_id` typed source (e.g. `return` + `OrderReturn` id); `order_id` FK → `orders` restrict |
| `RefundItem` | `refund_items` | — (via refund) | `refund_id` FK cascade; `order_item_id` FK → `order_items` restrict; `tax_amount`; unique `(refund_id, order_item_id)` |
| `RefundEvent` | `refund_events` | ✅ FK → `tenants`, cascade | `refund_id` FK cascade; append-only (`$timestamps = false`) |
| `RefundStatusHistory` | `refund_status_history` | ✅ FK → `tenants`, cascade | `refund_id` FK cascade; `changed_by` nullableMorphs; append-only |

## 7. Enums & State Machines

`RefundStatus` is an **int-backed** PHP enum (`App/Enums/RefundStatus.php`)
with the standard helper set plus `headroomReservingValues()`.

| Column | Backing | Actual values (from migration) |
|---|---|---|
| `refunds.status` | `unsignedTinyInteger` (`RefundStatus`) | `1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed` |

### Status machine

Initial status is decided **during allocation**, inside the transaction, from
the paying gateway's `capabilities()->kind` — a manual leg is committed
`manual_pending`, never written `pending` and transitioned afterwards. (An
unresolvable driver falls back to `pending`: the system never records money as
owed out-of-band unless a driver actually said so.)

```
                        ┌─(online gateway: webhook confirms)──▶ succeeded
pending ────────────────┤
                        └─(online gateway: webhook reports failure)──▶ failed

pending ──(manual gateway: nothing to call)──▶ manual_pending
manual_pending ──(Tenant Admin settles, money moved out-of-band)──▶ succeeded
manual_pending ──(Tenant Admin withdraws)──▶ failed
```

## 8. Services & Contracts

| Binding | Implementation | Purpose |
|---|---|---|
| `RefundServiceInterface` | `RefundService` | preview, initiate, allocate, process, settle, withdraw, settleWalletDestination, markSucceeded, markFailed, validateAmount, syncCaches, availableHeadroom, refundableBalanceForLines, scoped list/find |
| *(none — concrete)* | `RefundRepository` | per-tenant / per-user / per-vendor scoped queries, per-payment headroom (`reservedHeadroom`) and per-order reservation (`reservedForOrder`) aggregates, vendor-scoped item loading |

`RefundService` calls `PaymentGatewayInterface::refund()` for online legs,
resolves drivers via the `payment-gateway.{provider}` container binding
(degrading to a logged warning rather than a 500 when a provider has no
driver), and commits `manual_pending` rows for manual gateways.

## 9. ACL Permissions

| Surface | Config | Keys |
|---|---|---|
| Admin | `config/acl.php` | `refunds.show` |
| Tenant | `config/tenant_acl.php` | `refunds.show`, `refunds.create`, `refunds.settle`, `refunds.withdraw` |
| Vendor | `config/vendor_acl.php` | `refunds.show` |

Merged into `acl` / `tenant-acl` / `vendor-acl` in
`RefundServiceProvider::registerConfig()`. Tenant checks are applied both on
the route group and per-action in the controller constructor.

## 10. API Endpoints

### Tenant — `/api/tenant/v1/` (`auth:tenant-api`)

| Method | Path | Name | Permission |
|---|---|---|---|
| POST | `/orders/{order}/refunds/preview` | `tenant-api.refunds.preview` | `refunds.show` |
| POST | `/orders/{order}/refunds` | `tenant-api.refunds.store` | `refunds.create` |
| GET | `/refunds` | `tenant-api.refunds.index` | `refunds.show` |
| GET | `/refunds/{refund}` | `tenant-api.refunds.show` | `refunds.show` |
| POST | `/refunds/{refund}/settle` | `tenant-api.refunds.settle` | `refunds.settle` |
| POST | `/refunds/{refund}/withdraw` | `tenant-api.refunds.withdraw` | `refunds.withdraw` |

`StoreRefundRequest` also accepts an optional `idempotency_key` (`BUG-004`):
a retried/duplicated request with the same tenant-scoped key returns the
original refund legs instead of allocating a second time.

### Vendor — `/api/vendor/v1/` (`auth:vendor-api` + `ResolveVendorTenantMiddleware`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/refunds` | `vendor-api.refunds.index` | `vendorPermission:refunds.show` |
| GET | `/refunds/{refund}` | `vendor-api.refunds.show` | `vendorPermission:refunds.show` |

Both list items and detail include `order_number` (from `orders.order_number`)
and `payment_reference` (from `payments.provider_transaction_id`) alongside the
unchanged `order_id` and `payment_id`. `payment_reference` is `null` when there
is no payment or no provider reference. The repository eager-loads both
relations for the whole page, avoiding per-refund queries. Existing vendor
ownership, item redaction, and pagination remain unchanged.

### User — `/api/user/v1/` (`auth:user-api`) and Admin — `/api/admin/v1/` (`auth:admin-api`)

Read-only `index` + `show` on `/refunds` for each. Admin additionally carries
`permission:refunds.show` and is deliberately cross-tenant.

### Webhook

**No refund webhook route exists, by design.** Payment owns the only
signature-verified ingress. `PaymentService::processWebhookStatus()` detects
`refund.*` events and hands off to `RefundServiceInterface::markSucceeded()` /
`markFailed()`, resolving the interface **lazily** so Payment never hard-depends
on Refund. Signature verification, idempotency, and event recording are not
duplicated here.

## 11. Business Rules

- Refund amount cannot exceed the tighter of the ledger balance and payment
  headroom; `pending` and `manual_pending` rows reserve their amount
  (`RefundStatus::headroomReservingValues()`).
- **Per-order ceiling on shared invoice payments (079).** A refund may never
  exceed the *order's own* remaining refundable total
  (`grand_total − reservedForOrder`), even when the umbrella invoice's payment
  is far larger — a sibling order's money is out of reach. The payment-level
  headroom stays the shared ceiling across siblings.
- **A shared payment's derived status is sibling-aware.** A payment covering N
  orders reports `refunded` only when succeeded refunds across **all** sibling
  orders reach its full amount; one fully-refunded order leaves it at
  `partial_refund` (`RefundService::syncPaymentCaches()` is the sole writer of
  `payments.refunded_amount`/`status`).
- A requested `quantity` is a **hard cap**: refunding N units of a line can
  release at most N units' worth of value, and `order_items.refunded_qty` can
  never exceed the line's own quantity. On a split-tender order the per-leg
  quantity is derived from that leg's money share, so a line spanning two legs
  is counted once, not twice.
- An `order_item_id` may appear **at most once** per request. The Form Requests
  reject duplicates (`distinct:strict` → 422) and `RefundService` additionally
  collapses them before computing balances, so a repeated line can never
  double-count its own refundable balance.
- Payment selection, locking, pro-rata split, and tax split live in
  `RefundService` — no surface reimplements them; `preview()` and `initiate()`
  share the same `planAllocation()` path so they cannot disagree.
- Vendor admins are read-only and see **only their own lines** of a shared
  refund header; `vendor_amount` is their own subtotal.
- Online refunds are idempotent (`refund-{id}` key) and webhook-confirmed;
  manual refunds are `manual_pending` until a Tenant Admin settles them
  (`settled_at` + `settled_by` recorded) or withdraws them (`withdrawn_at` +
  `withdrawn_by` recorded, terminal `failed`, headroom released).
- Refund *initiation* is idempotent at the command level (`BUG-004`): an
  optional tenant-scoped `idempotency_key` is persisted on a `RefundCommand`
  row shared by every leg of that decision; a replay (including a concurrent
  race caught via the unique constraint) returns the original legs instead
  of allocating again. `OrderReturn::issueRefund()` always supplies
  `"return-{$return->id}"` so a retried return-refund cannot duplicate.
- Every requested `order_item_id` must resolve to the tenant-scoped order or
  the whole command fails **422** before any write (`BUG-005`) — a
  foreign/missing line is never silently dropped and reallocated onto the
  remaining valid lines.
- Per-line rounding uses a largest-remainder allocator in integer minor
  units (`BUG-008`): every `refund_items` row is capped at its own line's
  remaining balance, and the leg's cent remainder is distributed only to
  lines that still have headroom — never absorbed unconditionally by the
  last line.
- A non-positive refund amount is rejected before allocation, and a
  positive/validated amount must always produce at least one persisted leg
  (`API-001`) — an empty plan can never be reported as a successful refund.
- Refund dispatch and the downstream cascade are deliberately **not** one
  transaction — once a gateway refund is accepted the money has moved
  externally and cannot be rolled back locally; failures raise
  `Log::critical` and never delete or reverse the refund row.
- All money math uses `bcmath` on `DECIMAL(12,2)`.

## 12. Events, Jobs, Notifications

One domain event ships: **`RefundSucceeded`** (`public readonly Refund $refund`),
dispatched after the financial commit from `settle()` (manual settlement),
`markSucceeded()` (webhook-confirmed online refund), and
`settleWalletDestination()` (store-credit path). Consumers, registered in the
*owning* modules' EventServiceProviders:

| Consumer | Listener | Effect |
|---|---|---|
| Invoice | `IssueCreditNoteOnRefundSettled` | one credit note per settled refund (skips tenants without invoices) |
| Wallet | `ApplySuccessfulWalletRefund` | credits store credit idempotently |
| Loyalty | `ApplyRefundLoyaltyCompensation` | restores redemption value, reverses earned points |
| Webhook | `DispatchOutboundWebhook` | serialized as outbound `payment.refunded` |

`ReconcileRefundWork` runs per tenant. `RefundService` writes the following
append-only status and effect history:

| Table | Rows written |
|---|---|
| `refund_status_history` | every transition, **before** any downstream effect |
| `refund_events` | `refund.dispatched`, `refund.dispatch_failed`, `refund.gateway_unavailable`, `refund.driver_unavailable`, `refund.succeeded`, `refund.failed`, `refund.settled`, `refund.withdrawn` |

The sweep discovers claimed online refunds whose callback is missing and opens one case per leg. Exact evidence can resolve the case under the finance lock. A provider without a supported lookup keeps uncertain cases open for review. `manual_pending` remains a human settlement workflow.

## 13. Dependencies

- **Hard:** `Payment` (`PaymentGatewayInterface::refund()`, `capabilities()`,
  `payments.refunded_amount` cache, the `Payment` model incl. invoice-level
  rows), `Order` (line balances, `orders.refunded_total`,
  `order_items.vendor_id` snapshot written at checkout by Invoice's
  `CheckoutService`; `orders.invoice_id`, the hop behind `Refund::invoice()`),
  `Tenant`, `Currency`, `Vendor` (`ResolveVendorTenantMiddleware`), `Wallet`
  (`settleWalletDestination()` is a live, supported destination, not a lazy
  port; `GiftCardServiceInterface::restoreRefund()` on webhook success),
  `GiftCard`, `BaseModule` (`CustomBaseRepository`, `BaseFormRequest`).
- **Legacy fallback only:** `Product` — vendor ownership is read from the
  immutable `order_items.vendor_id` snapshot first; the
  `product_id → products.vendor_id` join is now only a fallback for rows
  written before that snapshot existed (`AUTH-001`).
- **Lazy ports** (degrade, never crash the refund flow): `Commission`
  (`commission.refund-clawback`), `AuditLog`. `OrderReturn` is a hard
  consumer (calls `RefundService::initiate()`/`refundableBalanceForLines()`
  directly), not a lazy port.
- **Downstream consumers of `RefundSucceeded`:** `Invoice` (credit note),
  `Wallet` (store credit), `Loyalty` (compensation), `Webhook`
  (`payment.refunded` outbound) — see §12.

## 14. Implementation Status

- [x] Migrations — 4 create tables + `refund_commands` (historical additive
      amendments have been squashed into the create migrations), all with
      working `down()`
- [x] Models (6, including `RefundCommand`) + `RefundStatus`/`RefundDestination`
      enums + `RefundFilter`
- [x] `RefundServiceInterface` → `RefundService`; concrete `RefundRepository`
- [x] Form Requests + Resources (4 surfaces) + ACL configs (3 surfaces)
- [x] Routes — admin / tenant / vendor / user, including `refunds/{refund}/withdraw`
- [x] Payment webhook routing for `refund.*` (lazy, additive)
- [x] Tests written under `Modules/Refund/Tests`, registered in `phpunit.xml`
      (incl. `InvoicePaymentRefundTest` for the shared-payment scenarios)
- [x] Command-level idempotency (`RefundCommand.idempotency_key`) — `BUG-004`
- [x] Fail-closed line resolution — `BUG-005`
- [x] Manual refund withdrawal — `BUG-007`
- [x] Bounded per-line rounding allocator — `BUG-008`
- [x] `order_items.vendor_id` immutable snapshot — `AUTH-001`
- [x] Zero-amount rejection + non-empty-plan postcondition — `API-001`
- [x] Destination/audit-actor fields on Tenant/Admin resources — `API-002`
- [x] `refund_commands.source_type/source_id` — `DATA-001`
- [x] FKs on `payment_id`/`order_id`/`order_item_id`/`refund_command_id` — `DATA-002`
- [x] Invoice-payment refund support (079) — shared payment resolution,
      per-order ceiling, sibling-aware cache sync (`reservedForOrder`,
      `orderHeadroom`, `syncPaymentCaches` across siblings)
- [ ] Postman regeneration — pending a human run (`DOC-001`)
- [ ] Reconciliation sweeper for stuck online `pending` refunds — deferred,
      requires the spec-kit pipeline (`BUG-006`, `GAP-002`)
- [ ] Persisted per-tender allocation (GiftCard/Wallet/gateway shares that
      provably sum to and never exceed the approved total) — requires the
      spec-kit pipeline (`BUG-001`)
- [ ] After-commit downstream cascade for webhook/manual confirmation (only
      initial dispatch is currently outside the transaction) — requires the
      spec-kit pipeline (`BUG-002`)
- [ ] Required, uniquely-constrained provider correlation for refund webhooks
      (removes the newest-pending fallback) — requires the spec-kit pipeline
      (`BUG-003`)
- [ ] Approval / maker-checker workflow for direct refunds — requires the
      spec-kit pipeline (`GAP-001`)
- [ ] Refund lifecycle notifications — requires the spec-kit pipeline (`ENH-001`)
- [ ] `RefundRepositoryInterface` + narrow cross-module ports (`RefundService`
      still imports `OrderItem`/`Payment`/`PaymentGateway` models directly) —
      requires the spec-kit pipeline (`ARCH-001`)
- [ ] `Base{Surface}RefundResource` — the four `RefundCollection` classes still
      use the full `RefundResource`, deviating from the project's
      Resource/BaseResource convention. Harmless today (`items` is not
      eager-loaded on `index()`) but will bloat every list response the moment
      a relation is added to `RefundResource`.
- [ ] `RefundFilter::tenantId()` — dead surface area. Inert only because every
      repository method scopes by `tenant_id` before the filter is layered on;
      remove it or document why it cannot widen a query.

## 15. Acceptance Criteria

- A tenant admin of tenant A requesting tenant B's refund receives **404**.
- Refunding more than the remaining headroom fails **422**
  (`RefundAmountExceededException::render()`).
- Refunding more than an order's own `grand_total` is rejected even when its
  shared invoice payment is larger (per-order ceiling; `requested`/`available`
  echoed in the 422).
- On a shared invoice payment, fully refunding one sibling leaves the other's
  headroom exactly intact, and the payment only turns `refunded` after the
  **last** sibling settles (`partial_refund` until then).
- Concurrent refund requests against the same payment cannot together
  over-refund it (payment set locked with `lockForUpdate()`).
- A COD/bank-transfer refund is **committed** `manual_pending`, reserves
  headroom immediately, and reaches `succeeded` only via an explicit settle
  that records `settled_by`.
- `SUM(refund_items.amount + tax_amount)` equals the parent `refunds.amount`
  exactly, including when the amount does not divide evenly across lines.
- A replayed gateway webhook does not double-process a refund.
- A vendor never sees another vendor's lines on a shared refund header.
- A request naming the same `order_item_id` twice is rejected **422** and, even
  if it reached the service, cannot release more than that line's single
  balance or collide on `UNIQUE(refund_id, order_item_id)`.
- The customer surface never returns `provider_refund_id` or `failure_reason`.

## 16. Related Docs

- Planning: [planning/07-payment-shipping.md](../planning/07-payment-shipping.md)
  (§ refunds), [planning/14-reviews-returns.md](../planning/14-reviews-returns.md)
- Workflow: [workflows/payment-flow.md](../workflows/payment-flow.md)
- Sibling modules: [payment.md](payment.md) (gateway drivers it will call,
  manual-pending rationale), [return.md](return.md) (RMA pairing),
  [wallet.md](wallet.md), [commission.md](commission.md)

---

## Database Tables (verified against migrations)

### `refunds` — `2026_06_20_220000_create_refunds_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `payment_id` | bigint unsigned | nullable; FK → payments, restrict |
| `order_id` | bigint unsigned | FK → orders, restrict |
| `refund_command_id` | bigint unsigned | nullable; FK → refund_commands, restrict |
| `provider_refund_id` | varchar | nullable |
| `amount` | **decimal(12,2)** | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `reason` | varchar | nullable |
| `failure_reason` | text | nullable |
| `status` | `unsignedTinyInteger` | default `1` (`RefundStatus::PENDING`). Values: `1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed`. |
| `destination` | `unsignedTinyInteger` | default `1` (`RefundDestination::ORIGINAL_PAYMENT`); `2=wallet` |
| `settled_at` | timestamp | nullable |
| `settled_by_id` / `settled_by_type` | — | nullable (`nullableMorphs`) |
| `withdrawn_at` | timestamp | nullable (`BUG-007`) |
| `withdrawn_by_id` / `withdrawn_by_type` | — | nullable (`nullableMorphs`) |
| `initiated_by_id` | bigint unsigned | nullable (`nullableMorphs`) |
| `initiated_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(payment_id)`,
`INDEX(payment_id, status)` — the index that makes the per-payment headroom
aggregate cheap — and `INDEX(tenant_id, destination, status)`.
(Historical per-column alter migrations have been squashed into the create
migration.)

---

### `refund_commands` — `2026_08_14_220900_create_refund_commands_table.php`

One row per logical refund decision (`DATA-001`, `BUG-004`). Every leg
`allocate()` creates for that decision shares the same `refund_command_id`.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | FK → orders, restrict |
| `idempotency_key` | varchar(191) | nullable; unique per `(tenant_id, idempotency_key)` — NULLs never collide |
| `source_type` | varchar(32) | nullable, e.g. `return` |
| `source_id` | bigint unsigned | nullable, e.g. the `OrderReturn` id |
| `initiated_by_id` / `initiated_by_type` | — | nullable (`nullableMorphs`) |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `UNIQUE(tenant_id, idempotency_key)`, `INDEX(tenant_id, source_type, source_id)`.

---

### `refund_items` — `2026_06_20_220100_create_refund_items_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `order_item_id` | bigint unsigned | FK → order_items, restrict |
| `quantity` | integer | units this row accounts for, derived from its own money share |
| `amount` | **decimal(12,2)** | net of tax |
| `tax_amount` | **decimal(12,2)** | the row's share of the line's tax |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(refund_id)`, `INDEX(order_item_id)`,
`UNIQUE(refund_id, order_item_id)`.

### Order-side cache columns

`orders.refunded_total`, `order_items.refunded_amount`,
`order_items.refunded_qty` — logically owned and written only by Refund
(recomputed from the ledger by `RefundService::syncCaches()`, never assigned by
hand); the columns now live inline in Order's create-table migrations.
`orders.refunded_total` and `orders.paid_at` are deliberately absent from
`Order::$fillable` for the same reason.

### Order-side vendor snapshot (`AUTH-001`)

Same precedent: `order_items.vendor_id` (nullable `bigint unsigned`,
`INDEX(tenant_id, vendor_id)`, declared inline in Order's
`create_order_items_table`). Written at checkout by Invoice's `CheckoutService`
from the purchased product's vendor at the time of sale. Refund vendor
scoping (`RefundRepository::whereOwnedByVendor()` /
`loadVendorItems()`) reads this snapshot first and falls back to the
`products` join only when it is `NULL` — a hard-deleted or reassigned
product can no longer hide or transfer a historical refund line.

---

### `refund_events` — `2026_06_20_220200_create_refund_events_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `event_type` | varchar | — |
| `payload` | json | nullable |
| `created_at` | timestamp | `useCurrent()`; append-only (**no `updated_at`**) |

Indexes: `INDEX(refund_id)`.

---

### `refund_status_history` — `2026_06_20_220300_create_refund_status_history_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_status` | `unsignedTinyInteger` | nullable (`RefundStatus` int) |
| `to_status` | `unsignedTinyInteger` | `RefundStatus` int |
| `comment` | text | nullable |
| `changed_by_id` | bigint unsigned | nullable (`nullableMorphs`) |
| `changed_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` | timestamp | `useCurrent()`; append-only |

Indexes: `INDEX(refund_id)`.

---

## Implementation Notes / Deviations

- **`RefundStatus` is int-backed** (`1=pending`, `2=manual_pending`,
  `3=succeeded`, `4=failed`) on an `unsignedTinyInteger` column — **not** a
  MySQL `ENUM` with a string-backed PHP enum. This deviates from the spec pack,
  which assumed the enum-column shape; the tinyint refactor landed in `8ef62df`.
- **Namespace drift fixed.** An older revision of this doc opened with
  `Namespace: Modules\Payment\App\Refund` — wrong. The module lives at
  `Modules\Refund` (verified in `module.json` and the `RefundServiceProvider`).
- **No `RefundRepositoryInterface`.** The service injects the concrete
  `RefundRepository`, per this module's spec — a deliberate divergence from
  `051-payment`, which shipped repository interfaces.
- **`Refund::invoice()` traverses the order; there is no `refunds.invoice_id`.**
  A refund is always raised against exactly **one** child order (refunds are
  per-vendor, so a shared invoice-level payment can be partially refunded per
  vendor), and `orders.invoice_id` already identifies the umbrella invoice — so
  the relation is a `HasOneThrough` over `Order` rather than a denormalised
  column that could drift from it. The hop goes through `order_id` (non-nullable,
  so the relation always resolves) rather than the nullable `payment_id`.
- **Vendor ownership reads the immutable `order_items.vendor_id` snapshot
  first** (`AUTH-001`), falling back to `order_items.product_id →
  products.vendor_id` only when that snapshot is `NULL` (pre-existing rows) —
  never the `variant_id → product_variants → products` path `spec.md` still
  describes. Order unified on the `product_id` hop 2026-08-03 because
  `variant_id` is a nullable soft reference; diverging here would reintroduce
  the exact bug that audit fixed. A hard-deleted or reassigned `Product` row
  no longer changes who can see a historical refund line.
- **`whereOwnedByVendor()` uses `whereIn(subquery)`, not a real JOIN.**
  `refunds`, `order_items`, and `products` all carry `tenant_id`, and
  `refunds`/`order_items` both carry `order_id` — a real join makes those
  columns ambiguous the moment a caller layers `RefundFilter` on the returned
  Builder.
- **Money is `DECIMAL(12,2)`** on `refunds.amount`, `refund_items.amount`, and
  `refund_items.tax_amount`, matching Payment's convention (and deviating from
  the project-wide `DECIMAL(10,2)` — see [payment.md](payment.md)
  § Implementation Notes).
- **Tax formula (human-approved override of `spec.md`).**
  `order_items.line_total` is the customer-paid, tax-inclusive, post-discount
  amount; `order_items.tax_amount` is **per unit**. So a line's total tax is
  `tax_amount × quantity` and its ratio is `line_tax / line_total`, guarded
  against division by zero.
- **A refund item's `quantity` is derived from its own money share**
  (`share ÷ unit gross`, with a fully-consuming share taking the whole
  remaining quantity), not copied from the request. A line split across two
  payment legs would otherwise write its full quantity on each leg and inflate
  `order_items.refunded_qty`. A leg whose share is smaller than one unit
  legitimately records `quantity = 0` with a non-zero amount.
- **Gateway internals are redacted on both low-trust surfaces.** The vendor and
  customer resources structurally omit `provider_refund_id` and
  `failure_reason` — raw gateway/dispute detail. The customer resource keeps
  `reason` (tenant-authored, written for the buyer); the vendor one drops it
  too. Admin and Tenant resources carry the full set. The customer-side
  omission is a **breaking change** to `/api/user/v1/refunds` against the
  module's first release, which returned both fields.
- **Duplicate refund lines are rejected and deduplicated.**
  `lines.*.order_item_id` carries `distinct:strict` in both
  `StoreRefundRequest` and `PreviewRefundRequest`, and
  `RefundService::mergeDuplicateLines()` collapses repeats before balances are
  computed. Without both, a line named twice contributed its balance twice to
  the ceiling `validateAmount()` trusts (a genuine over-refund path) and
  violated `UNIQUE(refund_id, order_item_id)` when both entries landed in the
  same payment leg. Regression cover:
  `Modules/Refund/tests/Feature/RefundDuplicateLineTest.php`.
- **Postman regeneration (`T059`) is still pending a human run.**

---

## Refund Allocation Algorithm (as built)

A refund request names order lines and an amount; `RefundService` decides which
`Payment` rows the money actually comes off. Steps 1–5 run inside one
transaction, which **closes before** any external gateway call:

> 1. **Compute per-line refundable balance** — repeated `order_item_id` entries
>    are first collapsed into one (the widest requested quantity wins; an entry
>    with no `quantity` means "all remaining units" and wins outright). Every
>    remaining requested `order_item_id` must resolve to the tenant-scoped
>    order or the **whole command is rejected** before any write (`BUG-005`) —
>    a foreign/missing line is never silently dropped and reallocated onto the
>    remaining valid lines. For each resolved `order_item`,
>    `min(line_total − refunded_amount, requested_qty × unit_gross)`. Lines with
>    no balance or no remaining quantity (fully refunded already) are dropped.
> 2. **Enforce the per-order ceiling (079)** — the requested amount may not
>    exceed the order's own remaining refundable total
>    (`grand_total − reservedForOrder`), even when line balances or payment
>    headroom would allow more; otherwise reject before any write.
> 3. **Resolve and lock the payment set** — payments with status
>    `paid` / `partial_refund` where `order_id = {order}` **or**
>    `invoice_id = {order}.invoice_id` (the 079 umbrella-invoice shape),
>    `ORDER BY id` with `lockForUpdate()`. Sibling orders' own order-linked
>    payments are never visible here.
> 4. **Headroom per payment** — `payments.amount − SUM(refunds.amount WHERE
>    status IN (pending, manual_pending, succeeded))` across **all** orders
>    sharing that payment. In-flight refunds are reserved, not ignored.
> 5. **Allocate oldest-payment-first** — walk the locked payments in id order,
>    taking `min(headroom, remaining)` from each, creating one `refunds` header
>    per `(payment)` allocation (all sharing the command's `refund_command_id`).
>    An un-allocatable remainder rejects the command.
> 6. **Split each allocation across lines** — pro-rata by each line's
>    refundable balance, storing `amount` (net) and `tax_amount` separately per
>    `refund_items` row; line balances are reduced as each leg takes its share
>    so later legs cannot double-allocate. Rounding uses a largest-remainder
>    allocator in integer minor units, capped per line at its own remaining
>    balance (`BUG-008`) — the leg's residual cents go only to lines that
>    still have headroom, never unconditionally to the last line.
> 7. **Update caches** — `payments.refunded_amount`/`refunded_at` (computed
>    across all sibling orders of each touched payment),
>    `order_items.refunded_amount`/`refunded_qty`, `orders.refunded_total`, and
>    the derived `payments.status` / `orders.payment_status`.
>
> All money math uses `bcmath` on `DECIMAL(12,2)`.

---

## Refund — Business Feature Brief (Planned)

### Problem & outcome

Refunds touch money, inventory, commission, and trust simultaneously — ad-hoc
handling guarantees accounting drift. Outcome: refund requests with an approval
workflow, gateway execution via Payment, optional refund-to-wallet, commission
clawback hooks, and immutable allocation records per order line.

### Primary actors & permissions (planned)

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User | `auth:user-api` | Request refund (with return where required), track status | Own orders |
| Tenant Admin | `auth:tenant-api` | Approve/deny, execute, goodwill refunds | Own tenant |
| Vendor Admin | `auth:vendor-api` | Respond to refund requests on own sub-orders | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Dispute-driven overrides | All tenants |

### User stories (MVP, planned)

- As a **buyer**, I want line-level partial refunds, so that one bad item
  doesn't require refunding the order.
- As a **tenant admin**, I want refund method choice (original payment vs.
  store credit).
- As a **tenant admin refunding a COD order**, I want the system to track that
  I owe the customer money even though there's no gateway to call.
- As a **support agent**, I want to see exactly what a refund will pay out
  before I submit it (preview endpoint).
- As a **vendor admin**, I want visibility and a response window on refund
  requests against my sub-orders.

### Risks & edge cases (planned)

Gateway refund succeeds but webhook lost; refunding before capture settles;
wallet refund then wallet account frozen; double-submission of requests (one
open request per line).

### Open decisions

1. Vendor response window length and default action on timeout.
2. Who funds goodwill refunds on vendor lines — tenant, vendor, or split.
3. Whether the `refunds.status` enum is extended with `manual_pending` (the
   planned design requires it) or manual refunds are modelled differently.

## Tenancy Ownership (Feature 077)

Refunds, events, and status history are immutable `T-FIN`; refund items are `P→T` through the refund.


## Deferred commission clawback replay (development, 19 November 2026)

`RefundCommissionClawbackReplayInterface::replayForOrderItems(tenantId, originalItemIds)` repairs succeeded refunds that preceded commission capture. It accepts at most 200 positive original item IDs per invocation and visits matching refunds in ID pages without a lifetime limit. Matching uses the refund's original order and tenant, its currency, and the original order-item vendor snapshot. Failed refunds, foreign tenants, currency mismatches and items from another order are excluded. The Commission handler receives only the validated selected original items; its existing per-refund/item idempotency prevents duplicate reversals.

Replay never calls a refund provider, sends money or changes refund amount/status. It invokes the typed Commission clawback port inside a transaction and propagates failures so availability promotion can defer and retry rather than overlook debt. A failure after an actual reversal rolls back that replay's journal effects. Public refund handling and these internal repair facts remain separate from customer registration-origin statistics.

The settled-line read port also provides a finite `hasUnprovenOwner` preflight over up to 200 caller-owned original item references. Only actual succeeded, positive-gross, exact original order/tenant/currency matches with a NULL or mismatched frozen vendor against the expected selected vendor are flagged. Optional half-open settlement windows preserve unknown timing as unsafe; this is not an ownership inference or a refund/ledger write.

## Test-adapter confirmation boundary (19 November 2026)

A dispatched test refund stays pending until Payment's guarded test-confirmation endpoint submits its durable event through the normal refund pipeline. `TestRefundConfirmationReadInterface` exposes immutable owned leg facts; its service delegates to RefundRepository with explicit tenant/payment/refund/order-buyer predicates. The read port cannot create headroom or alter status. Confirmation retains refund history, caches and downstream business effects. A failed leg does not release a sibling reservation. Live gateway refunds still require authenticated provider evidence; the development seam rejects real references and is inert outside local/testing. See [Payment development confirmation](payment.md#guarded-test-refund-confirmation-19-november-2026).
