# Data Model: Refund Module Implementation

> **Amended 2026-08-03.** The original version said "No new migrations." That
> is no longer true — the manual settlement path (REQ-052-002), the tax split
> (REQ-052-007) and the allocation caches (REQ-052-006) each need columns the
> scaffold doesn't have. Four migrations are listed below.

## New Migrations

| # | Table | Change | Driven by |
|---|---|---|---|
| 1 | `refunds` | Extend `status` enum with `manual_pending`; add `settled_at` timestamp nullable, `nullableMorphs('settled_by')`, `failure_reason` text nullable | REQ-052-002 |
| 2 | `refunds` | Add index `(payment_id, status)` | REQ-052-006 step 3 — this is what makes the headroom aggregate cheap |
| 3 | `refund_items` | Add `tax_amount` decimal(12,2) default `0`; add index `(order_item_id)`; add unique `(refund_id, order_item_id)` | REQ-052-007 |
| 4 | `orders` / `order_items` | Add `orders.refunded_total` decimal(12,2) default `0`; `order_items.refunded_amount` decimal(12,2) default `0`; `order_items.refunded_qty` integer default `0` | REQ-052-006 step 5 |

Migration 4 targets tables owned by `Modules/Order`, but lives in
`Modules/Refund/Database/migrations/` — Refund is what writes those columns,
and `050-order` is already implemented and merged, so its own migrations are
not reopened. `051` owns `orders.paid_at` on the same principle. See
`specs/050-order/spec.md` § Amendments.

All migrations need a working `down()`.

## Entities

### Refund (`refunds` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | — |
| `payment_id` | nullable bigint | Soft ref to `Modules\Payment`'s `Payment`. One refund row per **payment leg** — a refund spanning two payments is two rows (REQ-052-006 step 4) |
| `order_id` | bigint unsigned | Soft ref to `Modules\Order`'s `Order` |
| `amount` | decimal(12,2) | Validated against remaining headroom (REQ-052-001/006) |
| `status` | `unsignedTinyInteger` → **`RefundStatus` int-backed enum cast** | `1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed` |
| `settled_at` | nullable timestamp | Set on `manual_pending → succeeded` |
| `settled_by` | `nullableMorphs` | **Mandatory** on manual settlement — the audit substitute for a gateway refund reference |
| `failure_reason` | nullable text | Gateway error text, or an admin withdrawal note |
| `initiated_by_id`/`initiated_by_type` | nullable morph | Tenant Admin, User, or system actor |

### RefundItem (`refund_items` table)

| Field | Type | Notes |
|---|---|---|
| `refund_id` | bigint unsigned, FK | — |
| `order_item_id` | bigint unsigned | Used to derive vendor ownership via join for REQ-052-003 |
| `quantity` | integer | Per-line allocation |
| `amount` | decimal(12,2) | **Net of tax** |
| `tax_amount` | decimal(12,2), default 0 | The tax portion; `SUM(amount + tax_amount)` across a refund's items equals the parent `refunds.amount` exactly (REQ-052-007) |

Unique `(refund_id, order_item_id)` — one allocation row per line per refund.

### RefundEvent (`refund_events` table)

Append-only; populated when Payment's existing webhook pipeline recognizes
a `refund.*` event referencing this refund (per research.md's webhook-reuse
decision) — Refund does not own its own webhook ingress. Manual refunds
produce no rows here; their audit trail is `refund_status_history` plus
`settled_by`/`settled_at`.

### RefundStatusHistory (`refund_status_history` table)

Append-only; one row per transition, written by `RefundService`.

## Order-side caches (written here, read everywhere)

| Column | Purpose |
|---|---|
| `orders.refunded_total` | Order-level rollup; `grand_total − refunded_total` is "what the customer kept". The order's own frozen totals are never mutated |
| `order_items.refunded_amount` / `refunded_qty` | Per-line balance for REQ-052-006 step 1 and REQ-052-008's preview |
| `payments.refunded_amount` / `refunded_at` | Owned by `051`'s schema, maintained here (REQ-052-006 step 5) |

These are caches. The authoritative ledger is `refunds` + `refund_items`; every
cache value must be reproducible by re-aggregating it.

## New Backed Enum

- **`RefundStatus`**: int-backed (`PENDING=1`, `MANUAL_PENDING=2`, `SUCCEEDED=3`, `FAILED=4`) — standard helper set. Value set must stay identical to `documentation/modules/refund.md` and `documentation/database.md`.

## New Contract

- **`RefundServiceInterface`**: `preview()`, `initiate()`, `process()`, `settle()`, `markSucceeded()`, `markFailed()` (the last two called by Payment's webhook job, per research.md), `validateAmount()`.

## State / Lifecycle

```
                     ┌─(online: refund.succeeded webhook)──▶ succeeded
pending ─────────────┤
                     └─(online: refund.failed webhook)─────▶ failed

pending ──(manual: nothing to call)──▶ manual_pending
manual_pending ──(settle(), records settled_by/at)──▶ succeeded
manual_pending ──(admin withdrawal, failure_reason set)──▶ failed
```

There is still no approval workflow in this MVP — `manual_pending` is a
*settlement* waypoint, not an authorisation step. `pending` is never terminal;
`manual_pending` counts against refundable headroom from the moment it is
written, so an unsettled offline refund cannot be double-spent.
