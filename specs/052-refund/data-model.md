# Data Model: Refund Module Implementation

No new migrations. The four existing tables already match the doc's schema
exactly; this spec adds the Eloquent layer on top.

## Entities (existing schema, models newly created)

### Refund (`refunds` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | — |
| `payment_id` | nullable bigint | Soft ref to `Modules\Payment`'s `Payment` |
| `order_id` | bigint unsigned | Soft ref to `Modules\Order`'s `Order` |
| `amount` | decimal(12,2) | Validated against remaining refundable amount (REQ-052-001) |
| `status` | enum → **new `RefundStatus` backed enum cast** | pending/succeeded/failed |
| `initiated_by_id`/`initiated_by_type` | nullable morph | Tenant Admin, User, or system actor |

### RefundItem (`refund_items` table)

| Field | Type | Notes |
|---|---|---|
| `refund_id` | bigint unsigned, FK | — |
| `order_item_id` | bigint unsigned | Used to derive vendor ownership via join for REQ-052-003 |
| `quantity`/`amount` | integer/decimal | Per-line allocation |

### RefundEvent (`refund_events` table)

Append-only; populated when Payment's existing webhook pipeline recognizes
a `refund.*` event referencing this refund (per research.md's webhook-reuse
decision) — Refund does not own its own webhook ingress.

### RefundStatusHistory (`refund_status_history` table)

Append-only; one row per transition, written by `RefundService`.

## New Backed Enum

- **`RefundStatus`**: `Pending`, `Succeeded`, `Failed` — standard helper set.

## New Contract

- **`RefundServiceInterface`**: `initiate()`, `process()`, `markSucceeded()`, `markFailed()` (called by Payment's webhook job, per research.md), `validateAmount()`.

## State / Lifecycle

`Refund.status`: `pending → {succeeded, failed}` only in this MVP (no
approval workflow, per Clarifications/Assumptions). Both terminal
transitions happen exclusively via `markSucceeded()`/`markFailed()`, called
only from Payment's webhook-confirmed pipeline, never from a synchronous
gateway response.
