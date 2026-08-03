# Refund Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Payment\App\Refund`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `tenant-api.php`, `vendor-api.php`, `user-api.php`, `admin-api.php`
**Priority**: P1 - required after payment capture

## Responsibility

Controls refund requests, approvals, gateway refund attempts, manual (offline)
refund settlement, store-credit refunds, refund status history, and vendor
commission reversal. Refunds integrate with Payment, Returns/RMA, Store
Credit/Wallet, Settlement/Payout, and Audit Log.

**A refund is confirmed by the authority appropriate to the gateway that took
the money.** For an online gateway (Paymob) that authority is a
signature-verified webhook. For a manual gateway (COD, bank transfer) there is
no webhook and no API to call — the refund is created `manual_pending`, the
money moves out-of-band, and a Tenant Admin settles it. Requiring webhook
confirmation universally would make every COD and bank-transfer refund
impossible to complete, since those are the platform's most common payment
methods.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Refund` | `refunds` | `tenant_id`, `order_id`, `payment_id`, `amount`, `currency_id`, `status`, `reason`, `failure_reason`, `settled_at`, `settled_by_id`/`settled_by_type`, `initiated_by_id`, `initiated_by_type` |
| `RefundItem` | `refund_items` | `refund_id`, `order_item_id`, `quantity`, `amount`, `tax_amount` |
| `RefundEvent` | `refund_events` | `tenant_id`, `refund_id`, `event_type`, `payload` |
| `RefundStatusHistory` | `refund_status_history` | `tenant_id`, `refund_id`, `from_status`, `to_status`, `changed_by_id`, `changed_by_type` |

## Refund Status Lifecycle

```
                        ┌─(online gateway: webhook confirms)──▶ succeeded
pending ────────────────┤
                        └─(online gateway: webhook reports failure)──▶ failed

pending ──(manual gateway: nothing to call)──▶ manual_pending
manual_pending ──(Tenant Admin settles, money moved out-of-band)──▶ succeeded
manual_pending ──(Tenant Admin withdraws)──▶ failed
```

- `pending` is never terminal. A refund against an online gateway that stays
  `pending` because the webhook never arrived is the reconciliation job's
  problem (see Rules).
- `manual_pending` means **the ledger entry is committed and the amount is
  reserved** — it counts against refundable headroom immediately, so a second
  refund request cannot double-spend the same payment while a manual settlement
  is outstanding.
- `settled_at` / `settled_by` are mandatory on the `manual_pending → succeeded`
  transition. They are the audit substitute for a gateway refund reference.

## Refund Allocation

A refund request names order lines and an amount; the service decides which
`Payment` rows the money actually comes off. The algorithm runs inside one
transaction:

1. **Compute per-line refundable balance** — for each requested `order_item`,
   `line_total − order_items.refunded_amount`. Lines with no balance are
   dropped. If the requested total exceeds the sum of balances, reject before
   any write.
2. **Lock the payment set** — select the order's `paid` / `partial_refund`
   payments `ORDER BY id` with `lockForUpdate()`. This is what prevents two
   concurrent refund requests from each seeing full headroom on the same
   payment and together over-refunding it.
3. **Headroom per payment** — `payments.amount − SUM(refunds.amount WHERE
   status IN (pending, manual_pending, succeeded))`. In-flight refunds are
   reserved, not ignored: a `pending` gateway call or an unsettled
   `manual_pending` row already has a claim on that money.
4. **Allocate oldest-payment-first** — walk the locked payments in id order,
   taking `min(headroom, remaining)` from each, creating one `refunds` header
   per `(payment)` allocation. A refund spanning two payments produces two
   refund rows, each dispatched by its own payment's gateway. This matters on a
   split-tender order: one leg may be an online gateway refund and the other a
   `manual_pending` one.
5. **Split each allocation across lines** — pro-rata by each line's refundable
   balance, storing `amount` (net) and `tax_amount` separately per
   `refund_items` row, using the line's own effective tax ratio. **The last line
   absorbs the rounding remainder** so `SUM(amount + tax_amount)` equals the
   header `amount` exactly — never off by a cent.
6. **Update caches** — `payments.refunded_amount`/`refunded_at`,
   `order_items.refunded_amount`/`refunded_qty`, `orders.refunded_total`, and
   the derived `payments.status` / `orders.payment_status`.

All money math uses `bcmath` on `DECIMAL(12,2)`, never floats.

The `tax_amount` split is not optional bookkeeping: with a Tax module in the
stack, a refund that doesn't say how much of the returned money was tax cannot
be reported to a tax authority, and cannot later produce a correct credit note
(see [invoice.md](invoice.md)).

## Database Tables

### `refunds`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `payment_id` | bigint unsigned | nullable |
| `order_id` | bigint unsigned | — |
| `provider_refund_id` | varchar | nullable |
| `amount` | decimal(12,2) | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `reason` | varchar | nullable |
| `failure_reason` | text | nullable; gateway error text or admin withdrawal note |
| `status` | enum(pending, manual_pending, succeeded, failed) | default `pending` |
| `settled_at` | timestamp | nullable; set on `manual_pending → succeeded` |
| `settled_by_id` | bigint unsigned | nullable (nullableMorphs); mandatory on manual settlement |
| `settled_by_type` | varchar | nullable (nullableMorphs) |
| `initiated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `initiated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(payment_id, status)` — the
composite is what makes the headroom aggregate in step 3 above cheap.

---

### `refund_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `order_item_id` | bigint unsigned | — |
| `quantity` | integer | — |
| `amount` | decimal(12,2) | net of tax |
| `tax_amount` | decimal(12,2) | default `0`; the tax portion of this line's refund |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(refund_id)`, `INDEX(order_item_id)`.
Unique: `(refund_id, order_item_id)` — one allocation row per line per refund.

`SUM(amount + tax_amount)` across a refund's items always equals the parent
`refunds.amount` exactly (last-line remainder absorption, step 5 above).

---

### `refund_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `event_type` | varchar | — |
| `payload` | json | nullable |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(refund_id)`

---

### `refund_status_history`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_status` | varchar | nullable |
| `to_status` | varchar | — |
| `comment` | text | nullable |
| `changed_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `changed_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(refund_id)`

---

## Key Workflows

0. **Preview** — `RefundService::preview()` returns the canonical numbers for a
   proposed refund without mutating anything: per-line refundable balance,
   total refundable, which payments would be drawn on, and which of those legs
   would settle manually. Every surface (dashboard, storefront, mobile, and
   `OrderReturn`) reads these numbers instead of re-implementing the money math.
1. **Initiate** — tenant admin (or User via a Return request) creates a
   `Refund` in `pending` with one or more `RefundItem` rows; amount is
   validated against remaining refundable headroom (see § Refund Allocation).
2. **Dispatch, by the paying gateway's kind:**
   - *Online* (Paymob) — `RefundService::process()` calls
     `PaymentGatewayInterface::refund()` with an idempotency key derived from
     the refund's own id; the gateway's async webhook confirms
     `succeeded`/`failed`. The synchronous API response is never trusted for
     state.
   - *Manual* (COD, bank transfer) — there is no gateway to call. The refund is
     written `manual_pending` immediately and the amount is reserved against the
     payment. Ops moves the money out-of-band, then a Tenant Admin calls the
     settle endpoint.
3. **Store-credit refund** — instead of a gateway call,
   `WalletService::credit()` is invoked and the refund is marked `succeeded`
   immediately (no webhook dependency).
4. **Downstream reversal** — on `succeeded`, listeners fire:
   `CommissionService::reverse()`, optionally `InventoryService::restock()`
   (if paired with a Return), and an `AuditLog` entry.
5. **Status history** — every transition writes a `RefundStatusHistory` row
   with `changed_by` — the audit trail a dispute mediator relies on.

## API Endpoints (planned)

```
POST  /api/tenant/v1/orders/{order}/refunds/preview    tenantPermission:refunds.show    { items[] } → canonical refundable math, no mutation
POST  /api/tenant/v1/orders/{order}/refunds            tenantPermission:refunds.create  { items[], reason, method: gateway|wallet }
GET   /api/tenant/v1/refunds                           tenantPermission:refunds.show
GET   /api/tenant/v1/refunds/{refund}                  tenantPermission:refunds.show
POST  /api/tenant/v1/refunds/{refund}/settle           tenantPermission:refunds.settle  — manual_pending → succeeded, records settled_by
GET   /api/vendor/v1/refunds                           vendorPermission:refunds.show — own order items, current tenant only
GET   /api/user/v1/orders/{order}/refunds              own refunds, read-only
POST  /api/webhooks/payments/{gateway}/refund          signed gateway webhook → confirms/fails an online refund
```

## Rules

- Refund amount cannot exceed captured amount minus **all non-failed** prior
  refunds — `pending` and `manual_pending` rows reserve their amount, so an
  in-flight refund cannot be double-spent.
- Payment selection, locking, pro-rata line split, and tax split follow
  § Refund Allocation exactly — no surface reimplements it.
- Vendor admins can request or respond only for their own order items under the current tenant.
- Online gateway refunds are idempotent and webhook-confirmed. Manual gateway
  refunds are `manual_pending` until an authenticated Tenant Admin settles them,
  and `settled_by` is recorded.
- Store-credit refunds create wallet ledger entries and remain auditable.
- **Refund dispatch and the downstream cascade are deliberately not one
  transaction.** Once a gateway refund is accepted, that money has moved
  externally and cannot be rolled back by a local `DB::rollBack()`. If the
  cascade (status flips, cache updates, restock) fails after a successful
  dispatch, raise a `Log::critical` reconciliation incident for ops rather than
  silently reverting local state to disagree with reality. Manual refunds have
  no such hazard — nothing has moved when the row is written.
- A `pending` refund that never receives gateway confirmation is retried by a scheduled reconciliation job, then flagged for manual review after N attempts. A `manual_pending` refund is **not** stuck — it is waiting on a human by design, and is surfaced as an ops work queue, not an error.

## Dependencies

`Payment`, `Order`, `Wallet`, `Commission`, `Inventory`, `Return`, `AuditLog`.

## TODOs

- [x] Add partial refund validation per order item — specified in
      § Refund Allocation (per-line balance from
      `order_items.refunded_amount`/`refunded_qty`).
- [ ] Add refund reason taxonomy and approval workflow.
- [ ] Add commission and payout reversal handling.
- [ ] Credit-note generation per settled refund — waits on the Invoice module
      ([invoice.md](invoice.md), spec `076-invoice`). `refund_items.tax_amount`
      is the forward-compatible hook: a credit note needs the tax split, and
      backfilling it later from an untracked refund is impossible.

---

## Refund — Business Feature Brief

### Problem & outcome

Refunds touch money, inventory, commission, and trust simultaneously — ad-hoc handling guarantees accounting drift. Outcome: refund requests with an approval workflow, gateway execution via Payment, optional refund-to-wallet, commission clawback hooks, and immutable allocation records per order line.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Request refund (with return where required), track status | Own orders |
| Tenant Admin | `auth:tenant-api` | Approve/deny, execute, goodwill refunds | Own tenant |
| Vendor Admin | `auth:vendor-api` | Respond to refund requests on own sub-orders (recommend approve/deny per tenant policy) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Dispute-driven overrides | All tenants |

### User stories (MVP)

- As a **buyer**, I want line-level partial refunds, so that one bad item doesn't require refunding the order.
  - Acceptance: refundable amount per line = paid − already refunded, computed with `bcmath`; over-refund impossible under concurrency (locked payment set, in-flight refunds reserved).
- As a **tenant admin**, I want refund method choice (original payment vs. store credit), so that policy and cash flow are controllable.
  - Acceptance: online-gateway refunds take state only from the gateway webhook; manual-gateway refunds land in `manual_pending` and require an explicit settle action; wallet refunds write a Wallet ledger credit atomically.
- As a **tenant admin refunding a COD order**, I want the system to track that I owe the customer money even though there's no gateway to call, so that offline refunds don't live in a spreadsheet.
  - Acceptance: the refund is committed as `manual_pending`, reserves headroom against the payment immediately, appears in an ops work queue, and records who settled it and when.
- As a **support agent**, I want to see exactly what a refund will pay out before I submit it, so that I don't promise the customer a number the system won't honour.
  - Acceptance: the preview endpoint returns per-line refundable balance, total, the payments that would be drawn on, and which legs settle manually — with no mutation.
- As a **vendor admin**, I want visibility and a response window on refund requests against my sub-orders, so that I can contest abuse.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — refund on a split order allocates against the correct sub-order; commission clawback event emitted per vendor line; coupon discount allocation reversed per the frozen allocation from Coupon.
- **Vendor on multiple tenants** — refund exposure is per workspace; a vendor's refund rate KPI is per tenant.

### Notifications & audit

Notify buyer at each state; vendor on requests touching them; tenant on gateway refund failures. Audit: full state history, amounts, method, actor; allocations immutable once executed.

### KPIs / reports

Refund rate by vendor/product, time-to-resolution, refund method mix, clawback totals.

### Risks & edge cases

Gateway refund succeeds but webhook lost (reconciliation job polls gateway); refunding before capture settles (void vs refund per gateway); wallet refund then wallet account frozen (allowed — credits accepted, debits blocked); double-submission of requests (one open request per line).

### Open decisions

1. Vendor response window length and default action on timeout (auto-approve? escalate?).
2. Who funds goodwill refunds on vendor lines — tenant, vendor, or split?
