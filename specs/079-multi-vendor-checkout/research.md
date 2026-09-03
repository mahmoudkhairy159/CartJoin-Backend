# Phase 0 Research: Multi-Vendor Checkout

## 1. Payment target: Invoice, not Order

**Decision**: `PaymentInitiatorInterface::initiate()` changes from
`initiate(Order $order): PaymentInitiationResult` to
`initiate(Invoice $invoice): PaymentInitiationResult`. `payments.order_id`
becomes nullable; `payments.invoice_id` (FK → `invoices`, cascade) is added
and becomes the authoritative link. `Order` no longer has its own `Payment`
relationship for money-movement purposes — it reads payment status via its
parent `Invoice`.

**Rationale**: `Modules/Payment/App/Services/PaymentService.php` has ~10
touch points keyed on `order_id` today (idempotency lookup at webhook time,
row-locking the order during capture, populating `payments.order_id` on
create, resolving `$payment->order` for downstream listeners). All of these
are really "resolve the thing being paid for" — under this feature that
thing is unambiguously the Invoice (one payment, one invoice, per
REQ-079-006). Keeping `order_id` and picking one "primary" order to charge
against was rejected (see Alternatives) because it silently misattributes
money to one vendor's order over another's with no principled way to choose
which.

**Alternatives considered**:
- *Charge the first/primary order, copy status to siblings*: rejected — no
  correct way to pick "primary" when vendors are unordered; also makes the
  chosen order's `payments` relation lie (it would show the whole invoice's
  amount, not its own).
- *Keep `payments.order_id` NOT NULL, add a separate `payment_invoice_links`
  join table for the 1-payment-many-orders case*: rejected — adds a table to
  express what a direct nullable FK already expresses, and every consumer
  of `payments.order_id` still has to be taught about the join table anyway,
  so it doesn't reduce touch points, just relocates them.
- *Leave Payment untouched, add an Invoice-level "payment aggregation"
  service that watches N order-level payments*: rejected — this project's
  gateways (Paymob, COD, bank transfer) charge once per checkout, not once
  per vendor; N synthetic per-order payments for a single real gateway
  transaction would be a fiction the reconciliation/refund code would have
  to unwind later.

**Migration approach**: `2026_06_20_210200_create_payments_table.php` is
edited in place (per spec Clarifications: no production data yet) —
`order_id` FK constraint changes from required to nullable, `invoice_id`
FK added, indexed `(invoice_id, status)` mirroring the existing
`(order_id, status)` index it replaces as the primary lookup path.

## 2. Invoice status: reuse `draft`/`issued`, finally put them to use

**Decision**: The pre-payment invoice created at checkout starts at
`InvoiceStatus::ISSUED` (not `DRAFT` — the invoice is a real, numbered,
buyer-visible document the moment checkout succeeds; `DRAFT` would imply it
can still be edited, which it cannot per Invoice's existing immutability
rule). On `PaymentSucceeded`, it transitions `ISSUED → PAID`, exactly the
transition already documented in `data-model.md`'s state diagram from 078
(`issued --payment captured--> paid`) — this feature is what finally
exercises that edge, previously unreachable because 078's issuance always
jumped straight to `PAID`.

**Rationale**: No new enum values needed. `InvoiceNumberGenerator` already
allocates the gapless number at issuance time (now: checkout time) — moving
the trigger earlier does not change the numbering algorithm, only when it
runs.

**Alternatives considered**: A new `AWAITING_PAYMENT` status was
considered for clarity but rejected — `ISSUED` already means exactly this
("has a number, is buyer-visible, is not yet paid") per 078's own state
machine; adding a synonym would be pure churn.

## 3. Vendor grouping: `vendor_id` only, no date dimension

**Decision**: `OrderGroupingService::groupByVendor(Collection $cartItems):
array<int|null, Collection>` groups solely by `order_items`-equivalent
`vendor_id` (products with no vendor — tenant-owned catalog — group under a
`null` key, becoming the tenant's own order).

**Rationale**: Edge's `OrderGroupingService::groupProductsByVendorAndDate()`
groups by vendor *and* a per-line `order_date` because Edge sells
time-boxed rentals/bookings where the same vendor can have multiple
distinct fulfillment dates in one purchase. This project's `Product`/
`OrderItem` schema has no equivalent per-line date dimension — grouping by
vendor alone is the complete, correct adaptation, not a simplification that
loses information.

**Alternatives considered**: Grouping by `(vendor_id, shipping_method)` was
considered (in case different vendors ship differently) but rejected —
shipping method/cost is already resolved once per checkout via
`ShippingCalculatorServiceInterface` before totals are calculated; splitting
by vendor alone is sufficient for each resulting order to get its own
correct shipping cost, since shipping is already calculated per-line/per-
destination inside that service, not globally.

## 4. Buyer order cancellation without a direct Order endpoint

**Decision**: Add `POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel`
to `Modules/Invoice`'s user surface (not revived on `Modules/Order`). It
delegates internally to the existing `OrderService::updateStatus()` (Order
module's service, called cross-module the same way `CheckoutService`
already will be creating orders) after verifying the order belongs to the
invoice and the invoice belongs to the authenticated buyer.

**Rationale**: REQ-079-008 removes the buyer's direct `Order` resource
entirely — but the buyer still needs to cancel one vendor's portion of a
multi-order purchase (an explicit user story is not required for this to be
a real need: cancellation is core existing functionality being relocated,
not new scope). Nesting the write under `/invoices/{invoice}/orders/{order}`
keeps "the buyer's only entry point is Invoice" literally true while not
losing the capability.

**Alternatives considered**: *No cancellation at all for buyers under this
feature* — rejected as an unannounced regression of existing
`Modules/Order`'s `User\OrderController::cancel()` capability; out of scope
per the spec's "Out of Scope" section only covers *splitting/merging after
checkout*, not *removing existing cancel capability*.

## 5. `Order` → `Invoice` dependency direction change

**Decision**: Accepted as a documented Constitution deviation (see plan.md
Complexity Tracking) rather than avoided via an event/lazy-contract pattern
(the pattern this same session used for the *Order resource display*
concern, `InvoiceLookupInterface`).

**Rationale**: That lazy pattern works for **display** (Order resource
optionally shows invoice info, degrades to null if Invoice is absent) but
cannot work for **creation** (checkout MUST create the invoice; there is no
"degrade gracefully" option — an order with no invoice under this feature
is a data integrity bug, not a missing optional feature). `documentation/
dependency-map.md` must be updated as part of this feature's implementation
to show `Order → Invoice` for the checkout path, alongside the still-true
`Invoice → Order` for read/reporting paths — the dependency is bidirectional
after this feature, which is unusual but honestly reflects that Invoice is
no longer purely downstream of Order.
