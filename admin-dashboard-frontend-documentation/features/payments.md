# Payments (platform-admin oversight)

Read-only, cross-tenant view of payment transactions — the second Commerce
oversight feature after Orders.

> **Rev 2 (2026-09-04, backend spec `079-multi-vendor-checkout`).** Payments
> became **invoice-based**: a checkout payment is written against the buyer's
> umbrella invoice (`invoice_id` set, `order_id` NULL) and mirrored onto the
> child orders' `payment_status` afterwards. The admin list gained an
> `invoiceId` filter, but the admin resource still does not serialize
> `invoice_id` — see Constraint 6.

## Backend contract (verified against source, not docs)

`Modules/Payment/routes/admin-api.php` — exactly two routes, both GET, behind
`auth:admin-api` + `permission:payments.transactions.show` (applied in the
controller constructor, not the route file):

| Verb | Path | Controller method |
|---|---|---|
| GET | `/api/admin/v1/payments` | `Admin\PaymentController::index` |
| GET | `/api/admin/v1/payments/{payment}` | `Admin\PaymentController::show` |

There is **no** admin create/update/destroy/approve/reject/proof/export route.
Manual-capture approve/reject/proof live on the **tenant** guard, the webhook
endpoint is unguarded provider-side, and `payments.export` exists as an ACL
key with **no route** — none of it belongs to this dashboard. The admin ACL
carries exactly: `payments.transactions.show`, `payments.gateways.manage`,
`payments.export`.

### Index behaviour

- Cross-tenant by design; narrowing is the `tenantId` **query filter**, never
  `X-Tenant-ID` (which is not sent anywhere in this app).
- Reads `per_page` explicitly (`(int) $request->get('per_page', 15)`), so the
  page-size selector (15/25/50) is honest — unlike Orders.
- Forwards `$request->query()` wholesale to `PaymentFilter` (eloquentfilter);
  keys are: `search` (provider + provider_transaction_id), `status`,
  `tenantId`, `orderId`, `invoiceId` (new in 079), `paymentIntentId`,
  `userId`, `provider`, `currencyId`, `amountRange[0..1]`, `dateRange[0..1]`.
- **`userId` is invoice-aware since 079**: it matches payments whose embedded
  order OR invoice belongs to the user — necessary because a checkout payment
  carries `order_id` NULL and its ownership runs through `invoice.user_id`.
- **Invoice-level payment ownership and fan-out (2026-09-04).** The buyer
  endpoints on the user guard (`GET /payments`, `GET /payments/{id}`,
  `POST /payments/{id}/proof`, `POST /orders/{order}/pay`) resolve ownership
  via `order.user_id` **OR** `invoice.user_id` — the same rule this filter
  applies. When an umbrella payment succeeds or fails, the Payment module
  confirms or fails **every** child order through `OrderService`
  (inventory, tenders, coupon, commission), so one payment row here maps to
  N orders that all share its outcome; `Payment::affectedOrderIds()` is the
  server-side list and outbound `payment.*` webhooks carry it as `order_ids[]`
  next to the nullable `order_id` / `invoice_id`.
- **Nothing is sortable**: the repository path applies `filter()` + `latest()`
  and never reads `sortBy`/`sortDirection`.
- Eager-loads `order:id,order_number,user_id` and `currency:id,code,symbol`;
  `PaymentResource` embeds both conditionally (`whenLoaded`).

### Show behaviour

- `findOrFail` → an unknown id surfaces as **404 or 500** (the
  `ModelNotFoundException` has no renderer for this guard today). Both mean
  "no such payment" and render the not-found state.

### Resource notes

- Money (`amount`, `refunded_amount`) is `DECIMAL` → **string**, rendered
  verbatim, never parsed.
- `proof_path` is hidden on the model; only `has_proof: bool` crosses the wire.
- `metadata` is a free-form JSON blob — not interpreted by the UI.
- Enums arrive as raw string values (`PaymentStatus`, `PaymentGatewayProvider`
  generated maps own the labels; the backend `label()` returns translation
  *keys* and is never rendered).
- **Umbrella payments have `order_id: null` and the embedded `order` key
  resolves to null** — that is the 079 normal case for checkout payments, not
  dirty data. Their ownership link is `invoice_id`, which the resource does
  not emit (Constraint 6). Render the order cell as "—" or "via invoice" for
  such rows; never render an empty-looking broken link.

## Feature shape

```
src/app/features/payments/
  payments.permissions.ts        # payments.transactions.show only
  payments.routes.ts (+spec)     # '' and ':id' — no create/edit routes
  models/payment-filters.model.ts
  services/payments-api.service.ts (+spec)   # CrudApiService<Payment>
  services/payment-query.util.ts             # paymentListParams()
  pages/payment-list-view.ts                 # columns, filters, chip maps
  pages/payment-list/…                       # doubles as RELATED_LIST embed
  pages/payment-detail/…
```

- List doubles as the embedded related-list: tenant detail → `tenantId`,
  currency detail → `currencyId`. `orderId` and `invoiceId` are scope-only
  keys (no pickers).
- Order detail embeds the order's payments as a **tab** rendered from the
  show response's `payments` collection (`OrderController::show` eager-loads
  `payments`; `OrderResource` embeds via `PaymentResource`) — not a second
  API call. **079 caveat:** that embed is `hasMany(order_id)`, so an
  umbrella checkout payment does not appear in it — an order paid through its
  invoice shows an empty tab there. See `orders.md`, "The umbrella caveat".
- Invoice detail (Invoices feature) can link out to this list with
  `?invoiceId=` pinned — the one honest way to see an umbrella payment.
- Payment detail links out via `relatedDetailTabs('order', order_id)` when
  `order_id` is present.

## Constraints

1. Read-only: no mutation UI anywhere; header carries navigation only.
2. Fixed sort (latest first): no sort controls.
3. Page size is a real server parameter (unlike Orders).
4. No `X-Tenant-ID` anywhere (tested).
5. Not-found covers 404 **and** 500 on show.
6. **`invoice_id` is filterable but never displayed (PAY-OPEN-1).**
   `PaymentFilter::invoiceId` exists (`PaymentFilter.php:34-37`), the column
   and model support are in place — but `Admin\PaymentResource` does not
   serialize `invoice_id`, so a row cannot show which invoice it paid, and an
   invoice-level payment cannot link back to its invoice. Ask the backend to
   add the field (plus optionally an `invoice:id,invoice_number` embed);
   until then the invoice↔payment link is one-directional (invoice → list).
