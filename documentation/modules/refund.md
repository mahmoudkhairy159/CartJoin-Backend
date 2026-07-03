# Refund Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Payment\App\Refund`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `tenant-api.php`, `vendor-api.php`, `user-api.php`, `admin-api.php`
**Priority**: P1 - required after payment capture

## Responsibility

Controls refund requests, approvals, gateway refund attempts, store-credit refunds, refund status history, and vendor commission reversal. Refunds integrate with Payment, Returns/RMA, Store Credit/Wallet, Settlement/Payout, and Audit Log.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Refund` | `refunds` | `tenant_id`, `order_id`, `payment_id`, `amount`, `currency_id`, `status`, `reason`, `initiated_by_id`, `initiated_by_type` |
| `RefundItem` | `refund_items` | `refund_id`, `order_item_id`, `quantity`, `amount` |
| `RefundEvent` | `refund_events` | `tenant_id`, `refund_id`, `event_type`, `payload` |
| `RefundStatusHistory` | `refund_status_history` | `tenant_id`, `refund_id`, `from_status`, `to_status`, `changed_by_id`, `changed_by_type` |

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
| `status` | enum(pending, succeeded, failed) | default `pending` |
| `initiated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `initiated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(payment_id)`

---

### `refund_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `order_item_id` | bigint unsigned | — |
| `quantity` | integer | — |
| `amount` | decimal(12,2) | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(refund_id)`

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

1. **Initiate** — tenant admin (or User via a Return request) creates a
   `Refund` in `pending` with one or more `RefundItem` rows; amount is
   validated against `captured_amount - SUM(prior successful refunds)`.
2. **Gateway refund** — `RefundService::process()` calls the originating
   `PaymentGatewayInterface::refund()` implementation with an idempotency
   key; the gateway's async webhook confirms `succeeded`/`failed` (never
   trust the synchronous API response alone for state).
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
POST  /api/tenant/v1/orders/{order}/refunds           tenantPermission:refunds.create  { items[], reason, method: gateway|wallet }
GET   /api/tenant/v1/refunds                           tenantPermission:refunds.show
GET   /api/vendor/v1/refunds                           vendorPermission:refunds.show — own order items, current tenant only
GET   /api/user/v1/orders/{order}/refunds              own refunds, read-only
POST  /api/webhooks/payments/{gateway}/refund           signed gateway webhook → confirms/fails refund
```

## Rules

- Refund amount cannot exceed captured amount minus prior successful refunds.
- Vendor admins can request or respond only for their own order items under the current tenant.
- Gateway refunds are idempotent and webhook-confirmed.
- Store-credit refunds create wallet ledger entries and remain auditable.
- A `pending` refund that never receives gateway confirmation is retried by a scheduled reconciliation job, then flagged for manual review after N attempts.

## Dependencies

`Payment`, `Order`, `Wallet`, `Commission`, `Inventory`, `Return`, `AuditLog`.

## TODOs

- [ ] Add partial refund validation per order item.
- [ ] Add refund reason taxonomy and approval workflow.
- [ ] Add commission and payout reversal handling.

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
  - Acceptance: refundable amount per line = paid − already refunded, computed with `bcmath`; over-refund impossible at DB constraint level.
- As a **tenant admin**, I want refund method choice (original payment vs. store credit), so that policy and cash flow are controllable.
  - Acceptance: original-method refunds execute via Payment webhooks (state only from gateway truth); wallet refunds write a Wallet ledger credit atomically.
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
