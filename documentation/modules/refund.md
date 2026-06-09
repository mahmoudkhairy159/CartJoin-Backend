# Refund Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Payment\App\Refund`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`
**Route files**: `tenant-api.php`, `vendor-api.php`, `api.php`, `admin-api.php`
**Priority**: P1 - required after payment capture

## Responsibility

Controls refund requests, approvals, gateway refund attempts, store-credit refunds, refund status history, and vendor commission reversal. Refunds integrate with Payment, Returns/RMA, Store Credit/Wallet, Settlement/Payout, and Audit Log.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Refund` | `refunds` | `tenant_id`, `order_id`, `payment_id`, `amount`, `currency`, `status`, `reason` |
| `RefundItem` | `refund_items` | `tenant_id`, `refund_id`, `order_item_id`, `quantity`, `amount` |
| `RefundEvent` | `refund_events` | `tenant_id`, `refund_id`, `provider`, `event_type`, `payload`, `idempotency_key` |
| `RefundStatusHistory` | `refund_status_history` | `tenant_id`, `refund_id`, `from_status`, `to_status`, `actor_type`, `actor_id` |

## Rules

- Refund amount cannot exceed captured amount minus prior successful refunds.
- Vendor admins can request or respond only for their own order items under the current tenant.
- Gateway refunds are idempotent and webhook-confirmed.
- Store-credit refunds create wallet ledger entries and remain auditable.

## TODOs

- [ ] Add partial refund validation per order item.
- [ ] Add refund reason taxonomy and approval workflow.
- [ ] Add commission and payout reversal handling.
