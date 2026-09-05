# Invoices & Credit Notes — Frontend Integration Guide

> Backend module: `Modules/Invoice`. Full endpoint contracts:
> [`specs/078-invoice-module/contracts/endpoints.md`](../../specs/078-invoice-module/contracts/endpoints.md)
> and [`specs/079-multi-vendor-checkout/contracts/endpoints.md`](../../specs/079-multi-vendor-checkout/contracts/endpoints.md).
> Business design: [`documentation/modules/invoice.md`](../../documentation/modules/invoice.md).

> **Update (2026-09-04, spec `079-multi-vendor-checkout`).** Two things changed:
> an invoice can now have **1..N child orders** (one per vendor in the cart at
> checkout — a single-vendor cart is still the N=1 case, unchanged in shape),
> and the **Platform Admin guard surface is no longer hypothetical** —
> `Modules/Invoice/routes/admin-api.php` now exists with three read-only
> endpoints, verified in the [Admin surface](#admin-surface-verified-2026-09-04)
> section below. Issuance moved from post-payment to **checkout time**. If you
> built any frontend screens against 078's original "always exactly one order
> per invoice" assumption, revisit them — see "Order breakdown is now 1..N"
> below.

> **Update (2026-09-05, checkout orchestration moved to `Modules/Invoice`).**
> Checkout no longer lives in `Modules/Order`; its unit of work is the umbrella
> **invoice** — one checkout issues one invoice and creates that invoice's N
> vendor-split child orders, then initiates payment against the invoice.
> **No frontend API call changes.** `POST /api/user/v1/checkout` keeps the same
> URI, route name (`user-api.checkout`), request body, mandatory
> `Idempotency-Key` header, response shape (`data = {invoice, payment|null}`)
> and status codes (201/200/422/503). Three things a frontend may care about:
> the response `message` strings now come from **renamed translation keys**
> (same English text — see "Checkout response" below), the buyer's invoice
> **list** endpoint now also carries `orders[]` (see "Buyer-facing" below), and
> vendor order reads now return only the calling vendor's own line items (see
> "Vendor-facing note" below).

## What this feature is

Invoices are **read-only, system-generated documents** from the frontend's
perspective. There is no "create invoice" form anywhere — an invoice is
auto-issued **at checkout** (not after payment — see the update above), and
a credit note is auto-issued the moment a refund settles. A dashboard's job
on either guard is to **list, view, and (tenant only) cancel while still
unpaid, download PDFs, export, and configure invoice branding settings** —
never to author financial content.

## Surfaces relevant to the Angular Admin Dashboard

This project's Angular admin dashboard is the **Platform Admin** console; it
talks to the **Admin** guard (`/api/admin/v1/...`) only (plan §3.5). Its
invoice surface is the read-only cross-tenant oversight set documented below.
The **Tenant** guard surfaces (`/api/tenant/v1/...`, bearer `{{tenantToken}}`)
listed further down belong to the separate tenant-admin application and are
kept here as the cross-reference the backend team and that app's builders use.

### Admin surface (verified 2026-09-04)

`Modules/Invoice/routes/admin-api.php` — three GET routes; auth in the route
group, permissions in the controller constructors:

| Verb | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/api/admin/v1/invoices` | `invoices.show` | Cross-tenant invoice list |
| GET | `/api/admin/v1/invoices/{invoice}` | `invoices.show` | Detail with `items[]` + `orders[]` |
| GET | `/api/admin/v1/invoice-sequences/integrity` | `invoices.export` | Per-tenant numbering-gap report (optional `?tenant_id=`) |

- **Read-only, by design** — the controller docblock states no admin surface
  issues or cancels an invoice. No cancel, PDF, export, credit-note, or
  settings endpoint exists on this guard; those are tenant-only (table below).
  Do not build any of those buttons here.
- **List filters** (`InvoiceFilter`, forwards the raw query bag + explicit
  `per_page`, default 15): `status` (int), `invoiceableType`,
  `issuedAtRange` (2-element array, silently dropped otherwise). Sorted
  `latest()`; nothing sortable.
- **⚠ `?tenantId=` is NOT implemented** on `InvoiceFilter` (**INV-OPEN-1**) —
  the only cross-tenant oversight list without the standard tenant narrowing
  filter (plan §5.2). List rows still carry `tenant_id`, so the owning-tenant
  column can render from the cached tenant dropdown, but there is no way to
  ask the server for one tenant's invoices. Flagged to the backend; build the
  screen without the tenant filter control until it lands.
- **List row** (`BaseInvoiceResource`): `id`, `tenant_id`, `invoice_number`,
  `series`, `invoiceable_type`/`invoiceable_id`, `user_id`, `currency_id`,
  money as **strings** (`subtotal`, `discount_total`, `tax_total`,
  `shipping_total`, `grand_total`, `tax_rate`), `status` (int) +
  `status_label` (localized), `issued_at`, `due_at`, `paid_at`, `pdf_ready`
  (bool — true once a PDF file exists on disk), `created_at`.
- **Detail adds** (`InvoiceResource` extends the base):
  `billing_snapshot` / `issuer_snapshot` (frozen JSON at issuance),
  `items[]` (`order_item_id`, `product_id`, **`vendor_id`**, `sku`, `name`,
  `quantity`, money strings), and the per-vendor **`orders[]`** breakdown
  (see "Order breakdown is now 1..N" below).
- **The buyer is a bare `user_id`** — no name/email is serialized on either
  list or detail. Resolve client-side from the Users surface's cached data the
  same way `orders.md` resolves tenants, or flag for a backend embed.
- **`pdf_ready` without a download** — the flag tells you a PDF exists, but
  the admin guard cannot fetch it (no `/pdf` route). Render it as an
  informational badge, not a button.
- **Sequence integrity screen** — `GET /invoice-sequences/integrity` returns
  the gapless-numbering audit (gaps/duplicates per tenant) as a raw array, no
  resource. Optional `?tenant_id=` narrows to one tenant; permission is
  `invoices.export`. A diagnostics page, not a CRUD screen.

### Tenant screens

| Screen | Endpoint | Notes |
|---|---|---|
| Invoice list | `GET /invoices` | Filters: `status`, `issuedAtRange` (2-element date array), `invoiceableType`. Paginated envelope `{data, pagination}`. |
| Invoice detail | `GET /invoices/{invoice}` | Includes `items[]`, `billing_snapshot`, `issuer_snapshot`, and (since 079) `orders[]` — see "Order breakdown is now 1..N" below. |
| Cancel invoice | `POST /invoices/{invoice}/cancel` | Body `{reason}`. Only enabled in the UI while `status` is `draft` (1) or `issued` (2) — disable the button for any other status rather than relying solely on the 422 the API returns. |
| Download PDF | `GET /invoices/{invoice}/pdf` | See **PDF download UX** below. |
| Export | `GET /invoices/export` | Fire-and-forget: dispatches a background CSV job and returns `{tracking_id}`. There is currently no polling/status endpoint for the export job itself — treat this as "queued for email/log delivery," not an inline download. |
| Credit note list | `GET /credit-notes` | Filters: `invoiceId`, date range. |
| Credit note detail | `GET /credit-notes/{creditNote}` | |
| Credit note PDF | `GET /credit-notes/{creditNote}/pdf` | Same pending/ready convention as invoice PDFs. |
| Invoice settings | `GET` / `PUT /invoice-settings` | One row per tenant, auto-created with defaults on first `GET` — there is no "not configured yet" empty state to design for. |

## Status model (render as a badge, not free text)

`invoices.status` and the derived `status_label` are both returned — use
`status` (int) for logic/styling and `status_label` for display text (already
localized server-side per `Accept-Language`).

| Value | Key | Suggested badge tone |
|---|---|---|
| 1 | `draft` | neutral/grey |
| 2 | `issued` | info/blue |
| 3 | `paid` | success/green |
| 4 | `partially_paid` | warning/amber |
| 5 | `cancelled` | neutral/strikethrough |
| 6 | `credited` | neutral/purple |
| 7 | `partially_credited` | warning/purple |

**Changed by `079-multi-vendor-checkout`**: an auto-issued invoice now lands
on **`issued` (2)**, not `paid` (3) — issuance happens at checkout, before
payment. It moves to `paid` (3) once payment captures. `draft` (1) is still
unreachable through any endpoint — don't build UI that assumes a tenant
ever manually "issues" a draft. If you built a UI assuming every invoice
you can see is already paid, that assumption is now false: expect to
render `issued` (unpaid, awaiting payment) as a real, common state.

## Order breakdown is now 1..N (spec `079-multi-vendor-checkout`)

An invoice's detail response (`GET /invoices/{invoice}`) now includes an
`orders[]` array — one entry per vendor in the buyer's cart at checkout
(a single-vendor purchase is still exactly one entry, unchanged in shape
from before). Each entry:

```json
{
  "id": 42,
  "order_number": "TEN-202609-000123",
  "status": "pending",
  "status_label": "Pending",
  "shipping_status": "pending",
  "subtotal": "60.00",
  "tax_total": "0.00",
  "shipping_total": "5.00",
  "grand_total": "65.00"
}
```

Render this as a nested "orders in this purchase" section on the invoice
detail screen, not as a separate top-level list — there is no standalone
Order endpoint for the tenant/admin invoice detail flow to link out to
beyond the existing `GET /api/tenant/v1/orders/{id}` (which still works
and now also returns `invoice_number` for cross-navigation back).

## Buyer-facing (customer storefront/app) changes — REQ-079-008

If any frontend in this repo talks to the `user-api` guard on behalf of a
buyer: **`GET /api/user/v1/orders` and `GET /api/user/v1/orders/{id}` are
removed.** The buyer's entire purchase history and order-level detail now
live under `GET /api/user/v1/invoices` and
`GET /api/user/v1/invoices/{invoice}` (which gained the same nested
`orders[]` array described above). Since 2026-09-05 the **list** endpoint
(`GET /api/user/v1/invoices`) carries `orders[]` on every row too — previously
it was detail-only. Each entry has `id`, `order_number`, `status`,
`status_label`, `shipping_status`, `subtotal`, `tax_total`, `shipping_total`,
`grand_total`. Purely additive; nothing was removed. It matters because the
buyer has no direct Order API surface, so those ids are what every
order-scoped buyer action keys off (order cancel, returns, shipment tracking)
— a buyer order list can now be rendered from the invoice list alone, without
a per-invoice detail fetch. Order cancellation moved to
`POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel` (body
`{reason?}`) — there is no other buyer-facing cancel endpoint.

## Checkout response (changed 2026-09-04)

`POST /api/user/v1/checkout` (user guard — the storefront/app, not this admin
dashboard, but the shape explains what admins then see on the Invoices and
Payments screens) no longer returns a bare invoice. `data` is now:

```json
{
  "invoice": {
    "id": 501,
    "invoice_number": "INV-202609-000042",
    "status": 2,
    "status_label": "Issued",
    "grand_total": "125.00",
    "orders": [
      { "id": 42, "order_number": "TEN-202609-000123", "status": "pending", "grand_total": "65.00" },
      { "id": 43, "order_number": "TEN-202609-000124", "status": "pending", "grand_total": "60.00" }
    ]
  },
  "payment": {
    "status": "requires_action",
    "redirect_url": "https://accept.paymob.com/...",
    "gateway_reference": "pi_..."
  }
}
```

- `data.invoice` is the full `InvoiceResource` (same shape as
  `GET /invoices/{invoice}`, including the nested `orders[]` breakdown).
- `data.payment` is the payment-initiation result, or `null` on an idempotent
  replay / when initiation did not run.
- Request body gains an optional **`payment_method`** (`cod` | `bank_transfer`
  | `paymob`; omitted → the tenant's lowest-`sort_order` enabled gateway).
  `Idempotency-Key` header stays mandatory.
- **Endpoint contract unchanged by the 2026-09-05 module move** — same URI,
  same route name (`user-api.checkout`), same body, same header, same shapes
  and status codes. Only the backend owner changed (`Modules/Order` →
  `Modules/Invoice`); no client migration is required.
- **Response `message` strings now come from renamed translation keys**
  (English text identical): `order::app.orders.checkout-success` →
  `invoice::app.checkout.success`; `order::app.orders.payment-unavailable` →
  `invoice::app.checkout.payment-unavailable`; and "Idempotency-Key header is
  required." is now `invoice::app.checkout.idempotency-key-required`. Branch on
  `statusCode`, never on the message string; if a frontend mirrors backend i18n
  keys, rename them to the `invoice::app.checkout.*` namespace.

| Status | Meaning |
|---|---|
| **201** | First placement — invoice + per-vendor orders created, cart emptied, payment initiated. |
| **200** | Idempotent replay of the same `Idempotency-Key` by the same buyer — the original invoice, gateway never re-called. |
| **422** | Validation (missing key, expired/empty cart, address, stock, coupon) — nothing persisted; **or** `errors.payment` + `errors.invoice_id` when payment initiation failed *after* the invoice was committed — the invoice and orders persist as `issued`/`pending` and the buyer retries with `POST /orders/{order}/pay`. |
| **503** | `errors.invoice_id` — the Payment module is unavailable; invoice + orders persist as `issued`/`pending`, retry payment later. |

Redirect handling on the buyer side, keyed on `payment.status`:

- `requires_action` → navigate the buyer to `payment.redirect_url` (online
  gateway hosted page).
- `awaiting_confirmation` with `gateway_reference = "proof_required"` → bank
  transfer; show the proof-upload step (`POST /payments/{payment}/proof`).
- `pending` → COD; nothing further to do until fulfilment.
- `paid` → zero-external-due invoice already settled via `system_credit`
  (gift card / wallet / loyalty covered the total) — show the success screen
  directly.

For this dashboard the practical consequence is that an `issued` invoice
whose `orders[]` are all `pending` is the **normal post-checkout state**, and
that a paid invoice has exactly one umbrella payment (`invoice_id` set,
`order_id` NULL) covering every child order.

**Cancelling a paid child order now auto-creates a refund** (2026-09-04):
`POST /invoices/{invoice}/orders/{order}/cancel` on a `paid` / `partial_refund`
order initiates a refund of the unrefunded remainder (idempotency key
`order-cancel:{id}`), which the buyer sees under `GET /refunds` as `pending`
or `manual_pending` and which surfaces on this dashboard's Refunds screen.
Cancelling the last live child order also auto-cancels the invoice
(`status` 5).

## PDF download UX

Both `/invoices/{id}/pdf` and `/credit-notes/{id}/pdf` follow **one
convention**: rendering is queued asynchronously right after issuance.

- **200** + file stream → PDF is ready. Trigger a browser download.
- **202** `{data: {status: "pending"}}` → not rendered yet. Show a "Preparing
  document…" state and either let the user retry manually or poll every few
  seconds — there is no webhook/push notification for "PDF ready" on this
  surface yet (a backend notification exists for the buyer, not the tenant
  dashboard).

Do not treat 202 as an error state.

## Immutability — what NOT to build

An **issued invoice's financial fields never change** through any endpoint —
there is no edit-invoice-line, edit-total, or re-issue action anywhere in the
API. If a customer needs a correction, the backend produces a **credit note**
automatically once the underlying refund settles; the frontend never
initiates a credit note directly. Do not add an "Edit Invoice" button.

## Invoice Settings form

`PUT /invoice-settings` fields:

| Field | Type | Notes |
|---|---|---|
| `is_enabled` | boolean | Turning this off pauses **future** auto-issuance for the tenant; it does not retroactively touch existing invoices. |
| `numbering_reset` | int enum (1=never, 2=yearly, 3=monthly) | Changes only affect the *next* period's numbering — explain this in the UI rather than implying an instant renumber. |
| `due_days` | int, nullable | Currently unused by any invoice lifecycle logic (reserved for future dunning) — safe to render as a plain number field. |
| `legal_name`, `tax_registration_number`, `billing_address`, `footer_terms`, `logo_path` | strings/object | Feed the **next** invoice's frozen `issuer_snapshot` — changing these never rewrites a PDF already issued. Make this explicit near the save button ("Applies to invoices issued from now on"). |

## Vendor-facing note (if a Vendor dashboard consumes this API)

`GET /api/vendor/v1/invoices` returns only the calling vendor's own line
items on a multi-vendor invoice, with `buyer.email`/`buyer.phone` **never**
present in the payload (only `buyer.name` + shipping-region address fields).
Do not add a "contact buyer" action from this screen — there is no PII to act
on by design.

Since 2026-09-05 the vendor **order** reads redact the same way:
`GET /api/vendor/v1/orders` and `GET /api/vendor/v1/orders/{id}` now return
**only the requesting vendor's own `items[]`** on a multi-vendor order (they
could previously leak sibling vendors' lines). A vendor UI must not treat
`items[]` as the whole order — it is the caller's slice, while the order-level
money totals (`subtotal`, `grand_total`, …) still describe the entire child
order, so a summed-items total will not match them.

## Things this feature explicitly does not support yet

- No excel export (CSV only, via the queued export endpoint).
- No proforma invoices, dunning/aging views, or installment invoices.
- No admin-facing "resend invoice email" action (only a system notification
  fires automatically once the PDF renders).
