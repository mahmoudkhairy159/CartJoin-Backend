# Refunds (platform-admin oversight)

Read-only, cross-tenant view of refunds — third Commerce oversight feature
(after Orders and Payments).

## Backend contract (verified against source)

`Modules/Refund/routes/admin-api.php` — exactly two routes, both GET, behind
`auth:admin-api` + `permission:refunds.show`:

| Verb | Path | Controller method |
|---|---|---|
| GET | `/api/admin/v1/refunds` | `Admin\RefundController::index` |
| GET | `/api/admin/v1/refunds/{refund}` | `Admin\RefundController::show` |

There is **no** admin create/preview/settle/withdraw route. All refund
mutations are **tenant-guard** operations (`StoreRefundRequest`,
`SettleRefundRequest`, `WithdrawRefundRequest` on `routes/tenant-api.php`).
The admin ACL carries a single key: `refunds.show`.

### Index behaviour

- Cross-tenant by design; narrowing is the `tenantId` **query filter**, never
  `X-Tenant-ID`.
- Reads `per_page` explicitly (default 15) — the page-size selector (15/25/50)
  is honest.
- `RefundFilter` implements exactly: `status` (int-cast), `orderId`,
  `paymentId`, `tenantId`. `Admin\RefundController::index` forwards
  `$request->query()` wholesale.
- **Nothing is sortable**: `listGlobal` applies `filter()` + `latest()` and
  never reads `sortBy`/`sortDirection`.
- `RefundResource` never eager-loads or serializes a `currency` relation —
  only `currency_id` (unlike `RefundCollection`'s sibling resources on other
  admin surfaces). The UI resolves a display name client-side via
  `CurrencyLookup` (the cached `/currencies/list-dropdown` projection).
- `RefundCollection` already emitted the standard pagination shape
  (`last_page`/`from`/`to`) — no envelope normalization issue (unlike
  Payments, which needed one).

### Show behaviour

- `findGlobal` returns `null` for an unknown id → the controller
  `abort(404, …)` — so 404 is the not-found contract here (Payments' 500
  quirk does not apply).
- Eager-loads `items` and `statusHistory` — complete embedded collections.

### Resource notes

- Money (`amount`, `RefundItemLine.amount`, `tax_amount`) is `DECIMAL` →
  **string**, rendered verbatim.
- `status` / `destination` are **int-backed** enums on the wire (tinyint
  columns, 1-4 and 1-2); the backend `*_label` fields return translation
  *keys* — never rendered; labels come from the generated maps + i18n.
- `initiated_by` / `settled_by` / `withdrawn_by` / history `changed_by` are
  polymorphic `{type, id}` refs with no embedded name — the UI renders
  "kind #id" (same policy as OrderDetail actors).
- **No invoice / credit-note linkage on this surface (verified 2026-09-04,
  post-079).** The admin resource carries a single `order_id` + `payment_id`
  and no `invoice_id`; the multi-leg per-order split of a shared invoice
  payment is also not exposed here (the per-item `items[]` array is the only
  split view). Credit notes themselves are tenant-guard documents. When a
  settled refund produces a credit note, this screen shows nothing of it —
  direct operators to the tenant app for the invoice/credit-note trail.

### Where refunds come from (2026-09-04, post-079 fix)

- **Auto-refund on cancellation.** Cancelling a `paid` / `partial_refund`
  order (tenant cancel, or the buyer's
  `POST /invoices/{invoice}/orders/{order}/cancel`) now automatically
  initiates a refund of the unrefunded remainder with idempotency key
  `order-cancel:{id}`. Expect `pending` (online gateway) or `manual_pending`
  (COD / bank transfer) rows on this screen that no tenant operator created
  by hand; `initiated_by` is the cancelling actor.
- **Invoice-payment resolution + per-order headroom.** A child order's
  refund is charged against the umbrella invoice payment
  (`payments.invoice_id = order.invoice_id`, `order_id` NULL), so the row's
  `payment_id` points at a payment whose `order_id` is null — not dirty data.
  The amount is capped by the tighter of the payment's shared headroom and
  the **order's own** `grand_total − reservedForOrder`; a sibling order's
  money is out of reach, and the shared payment only reports `refunded` once
  all sibling orders are fully refunded.
- **Reports.** `GET /api/admin/v1/reports/refunds` and `/reports/profit`
  summarise this population — see `orders.md`, "Reports: profit & refunds".

## Feature shape

```
src/app/features/refunds/
  refund-display.util.ts          # status/destination chip maps (feature root, like Payments)
  refunds.permissions.ts          # refunds.show only
  refunds.routes.ts (+spec)       # '' and ':id'
  models/refund-filters.model.ts  # int-enum status parser
  services/refunds-api.service.ts (+spec)
  services/refund-query.util.ts
  pages/refund-list-view.ts       # columns, filters
  pages/refund-list/…             # doubles as RELATED_LIST embed
  pages/refund-detail/…           # overview + items + timeline tabs
```

- List doubles as the embedded related-list: tenant detail → `tenantId`.
  `orderId` / `paymentId` are scope-only keys.
- Order detail → related tab `refunds` (`orderId`); payment detail → related
  tab `refunds` (`paymentId`).
- Refund detail tabs: Overview (facts + items accordion), Items, Timeline.
- `payment` and `refund` entity destinations registered in
  `entity-destinations.ts` (refund detail links to its payment).

## Seed data (RefundSeeder)

Deterministic, idempotent, wired into root `DatabaseSeeder` after
`PaymentSeeder`:

- One **SUCCEEDED** refund per OrderSeeder order whose payment_status is
  `refunded`/`partial_refund`, amount = the payment's `refunded_amount`,
  split bcmath-exactly across the order's lines (verified: line amounts sum
  to the refund total), provider_refund_id for paymob payments.
- One **in-flight** refund per tenant cycling PENDING (original payment) →
  MANUAL_PENDING → FAILED → PENDING (wallet), 10% of a paid paymob payment.

## Constraints

1. Read-only: no mutation UI anywhere.
2. Fixed sort (latest first): no sort controls.
3. No `X-Tenant-ID` anywhere (tested).
4. Not-found covers 404 (and defensively 500).
