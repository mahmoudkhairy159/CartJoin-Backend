# Refund Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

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

## Rules

- Refund amount cannot exceed captured amount minus prior successful refunds.
- Vendor admins can request or respond only for their own order items under the current tenant.
- Gateway refunds are idempotent and webhook-confirmed.
- Store-credit refunds create wallet ledger entries and remain auditable.

## TODOs

- [ ] Add partial refund validation per order item.
- [ ] Add refund reason taxonomy and approval workflow.
- [ ] Add commission and payout reversal handling.
