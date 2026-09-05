# Implementation Plan: Multi-Vendor Checkout: Invoice-Umbrella Order Splitting

**Branch**: `079-multi-vendor-checkout` (spec-only; this repo does not cut a git branch per feature — work lands on `master`) | **Date**: 2026-09-04 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/079-multi-vendor-checkout/spec.md`

## Summary

Invert the checkout→order→invoice relationship across five already-implemented
modules. Today: 1 checkout → 1 `Order` → (post-payment) 1 `Invoice`. After
this feature: 1 checkout → **N `Order`s** (one per vendor, grouped from cart
line items) → **1 `Invoice`** created atomically alongside them, *before*
payment. Payment charges the invoice once; all child orders move to paid
together. Buyers interact only with Invoice (`user-api` Order routes are
removed); vendors interact only with their own single-vendor Order;
Refund/Commission/SettlementPayout are untouched because an Order can no
longer span vendors. No backward-compatibility shim is built — the project
has no production data, so the existing `Modules/Order` and
`Modules/Invoice` migrations are edited in place and the database is reset.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12, `nwidart/laravel-modules`

**Primary Dependencies**: Reuses everything already in place —
`prettus/laravel-repository`, `tucker-eric/eloquentfilter`,
`astrotomic/laravel-translatable`, `php-open-source-saver/jwt-auth`,
`barryvdh/laravel-dompdf` (installed for 078). No new package required.

**Storage**: MySQL/MariaDB (`cartjoin_db`), `DECIMAL(12,2)` + bcmath for all
money columns, matching Order/Payment/Refund/Invoice's existing convention.

**Testing**: PHPUnit via `php artisan test`; existing module test suites for
Order/Payment/Refund/Invoice must continue passing unmodified per REQ-079-011.

**Target Platform**: Existing Laravel API backend, four JWT guards.

**Project Type**: Backend-only, cross-module restructuring (no new module).

**Performance Goals**: Checkout with N vendor groups completes in one DB
transaction with no more per-vendor overhead than N sequential single-order
creations already cost today — no new N+1 query pattern introduced by the
grouping step itself (products for grouping are loaded once, in bulk, not
per group).

**Constraints**: The checkout transaction must remain atomic across
inventory reservation (N groups), order creation (N rows), and invoice
creation (1 row) — a partial success (e.g. inventory reserved for vendor A
but order creation fails for vendor B) is not acceptable; the whole
checkout rolls back (REQ-079-002).

> **Amendment 2026-09-05: `orders.vendor_id` added.** After implementation the
> per-vendor-group order gained an explicit `orders.vendor_id` column (nullable
> FK → `vendors`, `nullOnDelete`, index `(tenant_id, vendor_id)`), stamped by
> checkout and used as the vendor-surface scoping key and the Admin/Tenant
> `vendor_id` list filter. See `data-model.md` § Relationships for the details.

**Scale/Scope**: Restructures `Modules/Order` (CheckoutService, Order model,
User-guard controller/routes), `Modules/Invoice` (issuance trigger and
`Order↔Invoice` link), `Modules/Payment` (initiation target), and touches
zero lines in `Modules/Refund`, `Modules/Commission`, `Modules/SettlementPayout`,
`Modules/Inventory`, `Modules/Shipping` (they already operate per-`Order`,
which becomes strictly more correct — single-vendor — under this feature).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Check | Status |
|---|---|---|
| I. Tenant Isolation | `orders.invoice_id` and `invoices` both remain `tenant_id`-scoped, cascade delete; no change to the manual-scoping interim rule; cross-tenant access to an invoice or any child order still 404s | PASS |
| II. Module-First Architecture | No new module. `Controller → ServiceInterface → Service → Repository → Model` preserved in `Order`/`Invoice`/`Payment`; the one new cross-module dependency (`Order` → `Invoice`, to create the umbrella invoice inside `CheckoutService`) is a deliberate, spec-documented inversion (see Complexity Tracking) | PASS w/ documented deviation |
| III. Convention Over Invention | Vendor grouping reuses the existing `order_items.vendor_id` denormalization; no new filtering/translation pattern introduced | PASS |
| IV. Layered Guards and RBAC | User-guard Order routes removed (REQ-079-008) rather than left orphaned; Tenant/Admin/Vendor Order routes unchanged; no new ACL keys needed since no new endpoints are added, only removed | PASS |
| V. Migration Discipline | **Deviation**: existing `create_orders_table` and `create_invoices_table` migrations are edited in place rather than adding new additive migrations, because the project has no production data yet (spec Clarifications, 2026-09-04). Every migration still has a matching `down()`; `orders.invoice_id` is nullable + FK cascade-safe | PASS w/ documented deviation |
| VI. API Surface Consistency | `GET /api/user/v1/orders`/`{id}` removed cleanly (route + controller + resource), not left as dead code; no other route surface changes | PASS |
| VII. Observability and Testability | Feature tests required for the new grouping/invoice-creation path; existing Order/Payment/Refund/Invoice tests must continue to pass unmodified (REQ-079-011) — this is the primary regression gate for a change of this size | PASS |

Two deviations are called out above and justified in Complexity Tracking:
(1) `Order` gains a direct dependency on `Invoice` (previously one-way,
`Invoice → Order`); (2) existing migrations are edited in place instead of
adding new ones. Both are explicit, user-approved decisions from the spec's
Clarifications section, not oversights.

## Project Structure

### Documentation (this feature)

```text
specs/079-multi-vendor-checkout/
├── plan.md              # This file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output
├── contracts/           # Phase 1 output
├── quickstart.md        # Phase 1 output
└── tasks.md             # Phase 2 output (/speckit.tasks — not created here)
```

### Source Code (repository root)

```text
Modules/Order/
  App/
    Services/
      CheckoutService.php              # MODIFIED — vendor-grouping step (new
                                        #   OrderGroupingService collaborator),
                                        #   creates N orders + 1 invoice instead
                                        #   of 1 order, initiates payment
                                        #   against the invoice
      OrderGroupingService.php         # NEW — groups validated cart items by
                                        #   vendor_id (adapted from Edge's
                                        #   pattern, no date dimension)
      OrderService.php                 # MODIFIED — findOneForUser/listForUser
                                        #   retained for internal use (Tenant/
                                        #   Admin still call them) but the
                                        #   User-guard controller methods that
                                        #   exposed them are removed
    Contracts/
      PaymentInitiatorInterface.php    # MODIFIED — initiate(Invoice $invoice)
                                        #   instead of initiate(Order $order)
    Models/
      Order.php                        # MODIFIED — invoice_id fillable +
                                        #   invoice() BelongsTo relation
    Http/
      Controllers/User/
        OrderController.php            # MODIFIED — checkout() stays (now
                                        #   returns InvoiceResource, not
                                        #   OrderResource); index()/show()/
                                        #   cancel() REMOVED per REQ-079-008
                                        #   (cancel moves to being reachable
                                        #   only via the invoice's nested
                                        #   order detail — see research.md)
  routes/
    api.php                           # MODIFIED — GET /orders, GET /orders/{id}
                                        #   removed; POST /orders/checkout stays
  Database/migrations/
    2026_06_20_190000_create_orders_table.php   # EDITED IN PLACE — adds
                                        #   invoice_id nullable FK

Modules/Invoice/
  App/
    Services/
      InvoiceService.php                # MODIFIED — issueForOrders(array
                                        #   $orders): Invoice replaces
                                        #   issueForOrder(Order $order): Invoice;
                                        #   no longer triggered by
                                        #   PaymentSucceeded
    Listeners/
      IssueInvoiceOnOrderPaid.php       # REMOVED — issuance moves to checkout
                                        #   time; a new listener marks the
                                        #   invoice+orders `paid` on
                                        #   PaymentSucceeded instead (see below)
      MarkInvoicePaidOnPaymentSucceeded.php  # NEW — replaces the old listener's
                                        #   role: transitions invoice + all
                                        #   child orders to paid together
                                        #   (REQ-079-007)
    Models/
      Invoice.php                       # MODIFIED — orders() HasMany replaces
                                        #   the Order-specific half of
                                        #   invoiceable() MorphTo (invoiceable
                                        #   stays for future non-Order types)
  Database/migrations/
    2026_09_03_100000_create_invoices_table.php  # EDITED IN PLACE — status
                                        #   default/enum gains a pre-payment
                                        #   pending state usable at checkout
                                        #   time (InvoiceStatus already has
                                        #   `draft`/`issued`, unused today —
                                        #   this feature is what finally uses
                                        #   them)

Modules/Payment/
  App/
    Services/
      PaymentService.php                 # MODIFIED — implements the changed
                                        #   PaymentInitiatorInterface signature;
                                        #   charges Invoice.grand_total instead
                                        #   of Order.grand_total
  Database/migrations/
    2026_06_20_210200_create_payments_table.php  # EDITED IN PLACE — order_id
                                        #   becomes nullable, invoice_id added
```

**Structure Decision**: No new module. Changes are concentrated in
`CheckoutService` (the single orchestration point that already owns the
"create order(s), initiate payment" sequence) plus the minimum necessary
model/migration/interface changes in `Order`, `Invoice`, and `Payment` to
support an invoice-first, multi-order checkout. `Refund`, `Commission`,
`SettlementPayout`, `Inventory`, and `Shipping` are explicitly untouched
(REQ-079-011) — they already key off `Order`, which remains their contract.

## Complexity Tracking

| Violation | Why Needed | Simpler Alternative Rejected Because |
|---|---|---|
| `Modules/Order` gains a direct dependency on `Modules/Invoice` (imports `InvoiceServiceInterface`/`Invoice` model), inverting the previously one-way `Invoice → Order` dependency documented in `dependency-map.md` | `CheckoutService` must create the umbrella `Invoice` synchronously, inside the same atomic transaction as the N orders (REQ-079-002/004) — there is no event to react to later, because there is no "later": the invoice must exist in the same response the checkout API call returns | A queued/event-driven invoice creation (keeping Order ignorant of Invoice, mirroring today's post-payment pattern) was rejected because REQ-079-004 requires the invoice to exist and list all N orders **immediately** after checkout, before any payment webhook fires — an async listener cannot guarantee that within the same HTTP response |
| Existing migrations (`create_orders_table`, `create_invoices_table`, `create_payments_table`) are edited in place instead of new additive migrations | Project has no production data yet (spec Clarifications, explicit user decision 2026-09-04); editing in place avoids permanently carrying now-irrelevant nullable/deprecated columns (`payments.order_id` as non-authoritative, a second `invoiceable_id` path that's never used) into a codebase that will run in production later | An additive migration was rejected per the user's explicit instruction — not a technical necessity, a direct decision given the "we will reset the database" context |

## Not Yet Resolved (for Phase 0 research.md)

- Exact mechanics of `PaymentInitiatorInterface`'s new signature and how
  gateway-specific metadata (Paymob intent, COD confirmation) key off an
  `Invoice` instead of an `Order` — Payment's existing webhook handler reads
  `payments.order_id` in several places that need enumerating.
- Whether `InvoiceStatus::DRAFT`/`ISSUED` (defined but unused since 078
  shipped) are reused as-is for the new pre-payment window, or need new
  values — `data-model.md` proposes reusing them; research.md confirms no
  other code path assumes an invoice is never `draft`/`issued`.
- Cancellation UX for a single vendor's order within a paid multi-order
  invoice, now that the buyer has no direct Order endpoint (REQ-079-008)
  — research.md proposes routing cancellation through a new
  `POST /invoices/{invoice}/orders/{order}/cancel` on the Invoice module's
  user surface rather than reviving a Order-owned buyer route.
