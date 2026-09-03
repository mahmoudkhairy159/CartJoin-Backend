# Phase 1 Contracts: Multi-Vendor Checkout Endpoint Changes

Envelope for every response: `{data, success, statusCode, message}` via
`ApiResponseTrait` (unchanged). Only **changed or removed** endpoints are
listed — every other endpoint on Order/Invoice/Payment across all four
guards is unaffected by this feature.

## User — `/api/user/v1/` (guard: `user-api`)

| Method | Path | Change |
|---|---|---|
| POST | `/orders/checkout` | **Modified.** Same request shape (`CheckoutRequest`, `Idempotency-Key` header). Response `data` is now an `InvoiceResource` (from `Modules/Invoice`), not an `OrderResource` — includes the nested per-vendor order breakdown. Status codes unchanged (201 new, 200 idempotent replay, 503 if payment initiation unavailable). |
| GET | `/orders` | **REMOVED.** Route, controller method, and resource deleted. |
| GET | `/orders/{id}` | **REMOVED.** |
| POST | `/orders/{id}/cancel` | **REMOVED** from `Modules/Order`; replaced by the new nested route below. |
| POST | `/invoices/{invoice}/orders/{order}/cancel` | **NEW**, added to `Modules/Invoice`'s user routes. Body: `{reason: string}`. 404 if the order does not belong to the invoice or the invoice does not belong to the authenticated buyer. Delegates to `Modules\Order\App\Contracts\OrderServiceInterface::updateStatus()` cross-module — Invoice's controller, not a duplicated cancellation implementation. |

`GET /invoices`, `GET /invoices/{invoice}`, `GET /invoices/{invoice}/pdf`,
`GET /credit-notes` (all from 078) are unchanged and become the buyer's
complete purchase-history surface.

## Tenant — `/api/tenant/v1/` (guard: `tenant-api`)

| Method | Path | Change |
|---|---|---|
| GET | `/orders` | **Modified response shape only.** Each order now includes `invoice_number` (its parent invoice's number) in the resource. No route/permission change. |
| GET | `/orders/{id}` | **Modified response shape only.** Same addition. |
| GET | `/invoices/{invoice}` | **Modified response shape only** (from 078, still in `Modules/Invoice`). Now includes the full list of child `order_number`s with per-vendor totals, not just line-item detail. |

No route, permission, or guard changes on the Tenant surface.

## Admin — `/api/admin/v1/` (guard: `admin-api`)

| Method | Path | Change |
|---|---|---|
| GET | `/orders/{id}` | **Modified response shape only** — same `invoice_number` addition as Tenant. |
| GET | `/invoices/{invoice}` | **Modified response shape only** — same child-orders addition as Tenant. |

## Vendor — `/api/vendor/v1/` (guard: `vendor-api`)

No changes. A vendor's `Order` surface already scopes by `vendor_id`; under
this feature every order it returns is guaranteed single-vendor by
construction, which only makes the existing dual-scoping *more* correct —
no route, permission, or resource shape change required.

## Payment — no public surface change

`Modules/Payment`'s existing admin/tenant read endpoints (`GET /payments`,
`GET /payments/{id}`) gain no new fields required by this feature and lose
none — `order_id` may now be `null` in the response for invoice-originated
payments, which resource consumers must already treat as optional per
`data-model.md`.

## Error contract additions

| Scenario | Status | Body shape |
|---|---|---|
| Cancel an order not belonging to the caller's invoice | 404 | `{success:false, statusCode:404, message:"Order not found", data:null}` |
| Cancel an order whose invoice belongs to another buyer | 404 | Same as above — never 403, consistent with the rest of this codebase's ownership-check convention |
