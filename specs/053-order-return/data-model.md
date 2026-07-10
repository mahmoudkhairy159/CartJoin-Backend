# Data Model: OrderReturn Module Implementation

No new migrations. Existing schema (matching the doc's main section, not
the contradictory Business Feature Brief) is sufficient.

## Entities (existing schema, enum casts added)

### ReturnRequest (`return_requests` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `ReturnStatus` backed enum cast** | pending/approved/rejected/received/restocked/refunded/exchanged |
| `refund_method` | nullable enum → **new `RefundMethod` backed enum cast** | original_payment/store_credit/exchange |
| `approved_by_id` | nullable bigint | Set only by a Tenant/Platform Admin action (Clarifications) |
| `exchange_order_id` | nullable bigint | Schema-ready; unused in this MVP (refund-only, per Assumptions) |

### ReturnItem (`return_items` table)

| Field | Type | Notes |
|---|---|---|
| `condition` | enum → **new `ReturnItemCondition` backed enum cast** | new/good/damaged/unusable |
| `restock` | boolean (tinyint) | Only `condition IN (new,good)` AND `restock=true` items are actually restocked (REQ-053-004) |

### ReturnShipment (`return_shipments` table — unchanged)

No changes.

## New Backed Enums

- **`ReturnStatus`**, **`ReturnItemCondition`**, **`RefundMethod`** — all with the standard helper set.

## New Contracts (no schema)

- **`ReturnServiceInterface`**: `checkEligibility()`, `create()`, `updateStatus()` (Tenant-authoritative), `recordVendorInspection()` (advisory, Vendor-scoped), `restock()` (calls Inventory directly), `triggerRefund()` (lazy Refund port).
- **`ReturnPolicyServiceInterface`**: `getReturnWindowDays(int $tenantId): int` (interim config-backed, per research.md).

## State / Lifecycle

`ReturnRequest.status`: `pending → {approved, rejected}` (Tenant-Admin-only)
`→ received → {restocked, exchanged}` (exchanged is schema-ready, unused in
this MVP) `→ refunded` (restocked only). A Vendor Admin's own actions never
directly write `status` — only `ReturnItem.condition`/`restock` and an
advisory recommendation field, per Clarifications.
