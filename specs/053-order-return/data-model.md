# Data Model: OrderReturn Module Implementation

> Rebuilt 2026-08-04. The 2026-07-10 version claimed "no new migrations" —
> that was true only for the happy path it described. Auditing the real tables
> surfaced four missing pieces: transition audit, vendor recommendation,
> product returnability, and the tinyint enum convention.

## Migration 1 — `return_requests` (edit in place)

| Column | Change |
|---|---|
| `status` | `enum(...)` → `unsignedTinyInteger` default `1`, cast `ReturnStatus` |
| `refund_method` | `enum(...)` → `unsignedTinyInteger` nullable, cast `ReturnRefundMethod` |
| `approved_by_id` | kept; joined by new `approved_by_type` (morph) |
| `approved_by_type` | **new** string nullable |
| `approved_at` | **new** timestamp nullable |
| `rejected_at` | **new** timestamp nullable |
| `rejection_reason` | **new** string nullable (distinct from the customer's own `reason`) |
| `refunded_at` | **new** timestamp nullable |

Unchanged: `tenant_id` FK, `order_id`, `user_id`, `return_number`, `reason`,
`notes`, `exchange_order_id`, `received_at`, `restocked_at`, timestamps,
`UNIQUE(tenant_id, return_number)`, the three composite indexes.

## Migration 2 — `return_items` (edit in place)

| Column | Change |
|---|---|
| `condition` | `enum(...)` → `unsignedTinyInteger` default `1`, cast `ReturnItemCondition` |
| `restock` | kept `unsignedTinyInteger` default `1`, cast `boolean` |
| `vendor_recommendation` | **new** `unsignedTinyInteger` nullable, cast `VendorReturnRecommendation` |
| `inspection_notes` | **new** text nullable |
| `inspected_at` | **new** timestamp nullable |
| `restocked_at` | **new** timestamp nullable — per-line, makes restock idempotent |

`UNIQUE(return_request_id, order_item_id)` is **added**: one line of a return
may not name the same order line twice (the same class of bug `052` fixed
with `mergeDuplicateLines()`, prevented at the schema level here).

## Migration 3 — `return_status_history` (new)

Mirrors `refund_status_history` field for field.

| Column | Type |
|---|---|
| `id` | bigint PK |
| `return_request_id` | FK → `return_requests`, cascade |
| `tenant_id` | unsigned bigint |
| `from_status` | unsignedTinyInteger nullable |
| `to_status` | unsignedTinyInteger |
| `comment` | string nullable |
| `changed_by_type` / `changed_by_id` | morph, nullable (system transitions) |
| `created_at` | timestamp (append-only, no `updated_at`) |

Index: `(return_request_id, created_at)`, `(tenant_id)`.

## Migration 4 — `products.is_returnable` (new, cross-module)

`boolean is_returnable` default `true`, after `is_featured`. Added to
`Product::$fillable` and cast `boolean`. `down()` drops the column.

## Backed Enums (all int-backed, standard helper set + `label()`)

| Enum | Cases |
|---|---|
| `ReturnStatus` | `PENDING=1, APPROVED=2, REJECTED=3, RECEIVED=4, RESTOCKED=5, REFUNDED=6, EXCHANGED=7` |
| `ReturnItemCondition` | `NEW=1, GOOD=2, DAMAGED=3, UNUSABLE=4` — `isRestockable()` true for 1,2 |
| `ReturnRefundMethod` | `ORIGINAL_PAYMENT=1, STORE_CREDIT=2, EXCHANGE=3` |
| `VendorReturnRecommendation` | `APPROVE=1, REJECT=2` |

`ReturnStatus` also owns the transition table:
`allowedTransitions(): array<int, list<self>>` and `canTransitionTo(self): bool`.

## Contracts

**`ReturnPolicyServiceInterface`**
- `getReturnWindowDays(int $tenantId): int`
- `resolveDeliveredAt(Order $order): ?CarbonInterface`
- `isWithinWindow(Order $order, int $tenantId): bool`

**`ReturnServiceInterface`**
- `checkEligibility(Order $order, array $lines, int $tenantId): array`
- `preview(Order $order, array $lines, int $tenantId): array`
- `create(Order $order, array $lines, User $user, ?string $reason, ?string $notes): ReturnRequest`
- `approve(ReturnRequest, object $actor, ?string $comment): ReturnRequest`
- `reject(ReturnRequest, object $actor, string $reason): ReturnRequest`
- `markReceived(ReturnRequest, array $inspectedLines, object $actor): ReturnRequest`
- `recordVendorInspection(ReturnRequest, int $vendorId, int $tenantId, array $lines): ReturnRequest`
- `restock(ReturnRequest, object $actor): ReturnRequest`
- `issueRefund(ReturnRequest, ReturnRefundMethod $method, object $actor): ReturnRequest`
- `exchange(ReturnRequest $return, TenantAdmin $actor, string $reason): ReturnRequest`
- `attachShipment(ReturnRequest, array $data): ReturnShipment`
- list/find per surface: `listForTenant`, `findForTenant`, `listForUser`, `findForUser`, `listForVendor`, `findForVendor`, `listGlobal`, `findGlobal`

## State / Lifecycle

```
pending   → approved, rejected, cancelled, expired
approved  → received, cancelled, expired
received  → restocked, refunded, exchanged
restocked → refunded, exchanged
```

An eligible exchange links `return_requests.exchange_order_id` and
`orders.replacement_for_return_id` in the same transaction as stock confirmation.
The replacement records `orders.fulfillment_location_id` and `tenant_branch_id`
from the active checkout location allowed for the original seller.

Tenant staff place exchanges. A Vendor Admin writes
`ReturnItem.condition` / `restock` / `vendor_recommendation` /
`inspection_notes` / `inspected_at` and nothing else. Every status write goes
through one locked, history-writing method.
