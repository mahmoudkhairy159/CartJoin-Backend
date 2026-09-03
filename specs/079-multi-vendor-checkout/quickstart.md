# Quickstart: Multi-Vendor Checkout

## Prerequisites

```bash
# Edit the three migration files in place (Order, Invoice, Payment) per
# data-model.md, then reset the database — no backfill migration exists
# because this project has no production data yet.
php artisan module:migrate-fresh-ordered
php artisan migrate --seed
```

No new package required (reuses everything from 078-invoice-module).

## Manual verification flow

1. **Single-vendor cart (regression check)**: as a **user**, add products
   from one vendor only, then `POST /orders/checkout`. Confirm the response
   is an `InvoiceResource` containing exactly one nested order, and that
   this is indistinguishable in shape from the N>1 case below (same
   response structure, just one entry).
2. **Multi-vendor cart (the feature)**: add products from 2 distinct
   vendors + 1 tenant-owned (no-vendor) product, then checkout. Confirm:
   - The response invoice has exactly 3 nested orders.
   - `SUM(orders.grand_total) == invoice.grand_total` to the cent.
   - Each order's `order_items` belong to exactly one vendor (or none, for
     the tenant-owned group).
   - All 3 orders and the invoice share the same `tenant_id`.
3. **Payment**: pay the invoice (existing gateway/COD flow, now targeting
   the invoice instead of an order). Confirm all 3 child orders'
   `payment_status` and the invoice's `status` become `paid` in the same
   webhook/confirmation cycle — never a state where some are paid and
   others aren't.
4. **Buyer visibility**: as the **user**, confirm `GET /api/user/v1/orders`
   no longer resolves (route removed) and `GET /api/user/v1/invoices/{id}`
   shows the 3-order breakdown nested in its response.
5. **Vendor visibility**: as each of the two **vendor admins**, `GET
   /api/vendor/v1/orders` (existing Order vendor route) and confirm each
   sees only their own single order from step 2 — no visibility into the
   sibling vendor's order or the third (tenant-owned) order.
6. **Partial cancellation**: as the **user**, `POST
   /invoices/{invoice}/orders/{order}/cancel` for one of the two vendor
   orders. Confirm the other vendor's order and the tenant-owned order are
   untouched, and (once Refund settles) exactly one `CreditNote` is
   produced against the shared invoice for that order's portion.
7. **Regression**: run the existing Order, Payment, Refund, Commission,
   SettlementPayout, and Invoice (078) test suites unmodified — all must
   still pass per REQ-079-011.
8. **Invariant test** (automated, not manual):
   `InvoiceOrderTotalsInvariantTest` asserts
   `invoice.grand_total == SUM(child orders.grand_total)` for every invoice
   created via checkout, across single- and multi-vendor cases.
