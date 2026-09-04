# Phase 1 Contracts: Multi-Vendor Checkout Endpoint Changes

Envelope for every response: `{data, success, statusCode, message}` via
`ApiResponseTrait` (unchanged). Only **changed or removed** endpoints are
listed — every other endpoint on Order/Invoice/Payment across all four
guards is unaffected by this feature.

## User — `/api/user/v1/` (guard: `user-api`)

| Method | Path | Change |
|---|---|---|
| POST | `/checkout` | **Modified** (route name `user-api.checkout`; the request is `CheckoutRequest` + mandatory `Idempotency-Key` header). Request gains optional `payment_method` (nullable string ≤ 50, gateway provider key: `cod` \| `bank_transfer` \| `paymob`; omitted → the tenant's lowest-`sort_order` default). Response `data` is `{invoice: <InvoiceResource>, payment: {status, redirect_url, gateway_reference} \| null}` — the invoice carries the nested per-vendor `orders[]` breakdown, `payment` is the initiation result (`null` only on an idempotent replay or when initiation did not run). Status codes — see the table below. Payment is initiated strictly **after** the placement transaction commits; the cart is emptied inside the transaction (a rollback restores it). Amended 2026-09-04. |
| GET | `/orders` | **REMOVED.** Route, controller method, and resource deleted. |
| GET | `/orders/{id}` | **REMOVED.** |
| POST | `/orders/{id}/cancel` | **REMOVED** from `Modules/Order`; replaced by the new nested route below. |
| POST | `/invoices/{invoice}/orders/{order}/cancel` | **NEW**, added to `Modules/Invoice`'s user routes. Body: `{reason: string}`. 404 if the order does not belong to the invoice or the invoice does not belong to the authenticated buyer. Delegates to `Modules\Order\App\Contracts\OrderServiceInterface::updateStatus()` cross-module — Invoice's controller, not a duplicated cancellation implementation. |

`GET /invoices`, `GET /invoices/{invoice}`, `GET /invoices/{invoice}/pdf`,
`GET /credit-notes` (all from 078) are unchanged and become the buyer's
complete purchase-history surface.

### `POST /checkout` status codes (amended 2026-09-04)

| Status | When | Body |
|---|---|---|
| 201 | First placement for this `(tenant, user, Idempotency-Key)` | `data.invoice` + `data.payment` (`status` ∈ `requires_action` with `redirect_url` for online gateways, `awaiting_confirmation` with `gateway_reference = proof_required` for bank transfer, `pending` for COD, `paid` when the invoice was fully covered by tenders and settled via `system_credit`) |
| 200 | Idempotent replay of the same key by the same buyer | The **original** invoice; the gateway is never re-called |
| 422 | Missing `Idempotency-Key`, cart missing/expired/not ready, address validation, insufficient stock, coupon refused | `errors.*` per field; **nothing persisted** |
| 422 | Payment initiation threw **after** the invoice was committed (no gateway configured, unknown provider, ...) | `errors.payment` + `errors.invoice_id`; invoice + orders persist as `issued`/`pending` — retry via `POST /orders/{order}/pay` |
| 503 | `PaymentInitiatorInterface` is unbound (Payment module disabled) | `errors.invoice_id`; invoice + orders persist as `issued`/`pending` |

### `POST /orders/{order}/pay` (Payment module, user guard)

Unchanged path; ownership of `{order}` now resolves through **`order.user_id` OR
`invoice.user_id`** (an invoice-level payment has `order_id NULL`). Retrying one
order's payment retries the whole umbrella invoice.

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

**Amended 2026-09-04:** the buyer read endpoints (`GET /api/user/v1/payments`,
`GET /payments/{payment}`, `POST /payments/{payment}/proof`) resolve ownership via
`order.user_id` OR `invoice.user_id`; `PaymentFilter::userId` matches either.
Invoice-level `PaymentSucceeded` / `PaymentFailed` now confirm or fail **every**
child order through `OrderService::confirmOrder()` / `failOrder()` (REQ-079-007).
Outbound tenant webhooks `payment.succeeded` / `payment.failed` carry
`order_id` (nullable), `invoice_id` (nullable) and `order_ids[]`.

## Refund and Reports — changed behaviour, unchanged routes (2026-09-04)

| Surface | Change |
|---|---|
| `POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel` and tenant `POST /orders/{id}/cancel` | Cancelling a `paid` / `partial_refund` order now **auto-initiates a refund** of the unrefunded remainder (`RefundServiceInterface::initiate`, idempotency key `order-cancel:{id}`, dispatched `DB::afterCommit`). The buyer sees it under `GET /refunds` as `pending` / `manual_pending`. Cancelling the last live child order auto-cancels the invoice. |
| Tenant `POST /orders/{order}/refunds/preview` / `POST /orders/{order}/refunds` | The refundable payment set for a child order includes the umbrella invoice payment (`payments.invoice_id = order.invoice_id`). Amount is capped by the tighter of the payment headroom and the **per-order headroom** (`grand_total − reservedForOrder`), so one sibling can never refund another sibling's money. |
| `GET /api/{admin\|tenant\|vendor}/v1/reports/{type}` (+ export) | `{type}` gains `refunds` and `profit`; `revenue` returns `{paid_total, refunded_total, net_revenue, payment_count\|order_count}`; `products` rows gain `refunded`. Payload shapes: `documentation/modules/reports.md`. |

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
