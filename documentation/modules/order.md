# Order Module

Staff with `orders.show` can download a printable order confirmation at `GET /api/{admin,tenant}/v1/orders/{id}/confirmation`. It uses the current order number, order and payment states, saved item references and quantities, refunded quantities and monetary summary. The time on the document is UTC. The download is a private HTML attachment and leaves the invoice, any credit notes and their sequences untouched.

## Private order CSV and selected invoice documents

Tenant `orders.export` authorizes starting, polling, and downloading a private
export. `POST /api/tenant/v1/orders/exports` accepts order list filters, optional
`selected_ids`, and an optional UUID `request_key`. It returns 202 with
`job_id`, `status`, and `expires_at`. The legacy GET export route uses the same
queue. Read the request at `GET .../orders/exports/{export}` and download
completed CSVs at `GET .../orders/exports/{export}/download`.

The export stores validated filters and an order ID cutoff when requested.
Visible fields and status filters are evaluated during generation. CSVs contain
order references, seller IDs, timestamps, currency, statuses, and order/refund
totals. Work runs on the exports queue and rechecks the requesting operator.
Files expire 24 hours after creation. The maintenance schedule retries stalled
work and clears expired files. The tenant order list can also prepare printable
invoice documents for selected orders under `invoices.show`, with one result
per selection and one PDF request per distinct invoice.

## Pre-handoff cancellation and quantity reduction

Tenant status updates that select cancellation require the same cancellation
permission as the dedicated action. Unresolved invoice attempts, active carrier
bookings and retained custody protect the order from cancellation. A paid
pre-handoff cancellation compensates confirmed inventory at its original
location and records durable refund work, including paid shipping. Resolve
linked orders and unresolved payment activity before voiding an invoice.

Authorized tenant staff can use
`GET|POST /api/tenant/v1/orders/{order}/quantity-reductions` with
`orders.amend`. The request carries the expected revision, stable command UUID,
reason and requested reductions by order item. A confirmed settlement and
unsealed, unbooked, pre-handoff order are required. Use cancellation to remove
every remaining unit. The immutable receipt tracks pending, settled or attention
state. Shipment and competing order changes remain blocked until the linked
refund legs all settle and stock is compensated at the original location.
The reasoned, revision-checked `POST .../{reduction}/abandon` action releases
the hold when the refund command has no legs or every leg conclusively failed.
Partially settled or uncertain provider work remains blocked for finance
reconciliation. The original command key always replays its existing receipt.

### Buyer line change requests

A registered buyer can use
`/api/user/v1/invoices/{invoice}/orders/{order}/change-requests` in the owning
storefront. `GET` lists saved requests and the current maximum eligible
reduction for each line. To submit with `POST`, send `version: 1`, a stable UUID `request_key`, the
`order_item_id`, a positive `quantity` to remove, and the `reason`. The same
input and key replay the receipt. A different payload with the same key returns
409. `GET /api/user/v1/order-change-requests` provides paginated store account
history. Foreign purchases and mismatched parent records return 404.

Staff with `orders.amend` read `GET /api/tenant/v1/orders/{order}/buyer-change-requests`
and review with `POST .../{request}/review` using `decision`, the current
`revision`, and an optional buyer-visible reason. The service checks amendment
eligibility, settlement and the remaining line quantity under the order lock.
Approved reductions use the existing quantity-reduction and original-payment
workflow. The request records the buyer's intent and the staff decision. Read
the linked amendment and refund progress for the outcome. Use the existing
cancellation action for an eligible whole order, or returns for fulfilled items.

## Recorded operations source (development)

Order now retains forward-only immutable operational placement and lifecycle
receipts independently of editable status history. Frozen child-order ownership
includes first-party `vendor_id = NULL`; central customer signup attribution is
never a commerce scope. Private buyer/group references support source validation
but are not returned by report ports. Original invoice grouping is acknowledged
inside issuance using a separate append-only binding; late or legacy bindings
remain explicitly unproven rather than inventing placement history.

`OrderOperationsReadInterface` exposes bounded placed and first-cancellation
event cohorts with distinct cursors, a maximum 200 orders per page and vendor
predicates before limits. Occurrence and independent recording boundaries remain
separate; knowledge cutoffs are exclusive. Cancellation has no arbitrary 30-day
expiry. Frozen actor categories require verified ownership; the actual payment
failure producer alone can establish system initiation. A successful guarded
cancellation retains its no-handoff check, without exporting actor IDs or private
comments. Guest-to-customer attribution requires Cart's actual retained claim.

Rollout metadata identifies pre-source windows and legacy scope uncertainty.
Missing placement, lifecycle, projection or provenance never becomes a zero
rate. Placement coverage can be complete for a fully retained post-rollout
window; deadline coverage additionally needs every relevant vendor confirmation
projected. Optional browsing consent and browsing retention do not govern these
essential operational receipts.

`OrderOperationsPhysicalReceiptReadInterface` returns only frozen placement,
known lifecycle, guarded cancellation checks and immutable physical receipts to
Shipping's historical reader. Unknown physical occurrence stays unknown. Exact
timestamps are never replaced by recording, delivery or label creation times.
Payment-owned captured provenance and Order-owned physical test proof are read
at the same cutoff; an unsuccessful test attempt cannot taint genuine capture.
Missing feature schema skips source collection during staged development schema
application; it does not bypass financial issuance. Reports must show unavailable
coverage until schema and forward evidence exist.

The staff report, media and full release gates remain tracked in
[planning34](../planning/34-order-operations-performance.md); source interfaces
alone do not establish a shipped report or live deployment.

## Cart recovery purchase suppression

`CartRecoveryPurchaseReadInterface::hasAfter(tenantId, userId, observedActionAt)`
is an internal, tenant-context-checked read port for recovery evaluation. It
matches both the owning store and central customer, independently of signup
attribution. An order recorded or placed at/after the observed action suppresses
recovery; equal-second and unknown-time records fail conservatively. Cancelled,
unpaid and test attempts may suppress a reminder too. This Boolean is never
campaign conversion attribution, delivered-message evidence or recovered revenue.
Query errors and missing/conflicting tenant context must fail closed at the
consumer. The port alone does not enable campaigns.

The new internal [physical fulfillment receipt port](order-fulfillment.md)
records sequential system decisions with independent test and occurrence-time
metadata. Its producer coordinator and buyer/staff progress integration remain
development work; the internal port alone does not enable automatic fulfillment.

Order status, payment status, shipping status and address type use one-based unsigned tiny integers in storage. Order resources, status-history receipts, filters and API requests retain their existing wire names. Reports and queue queries bind the matching storage codes.

## November 2026 operating rules

Payment settlement is serialized per tenant order. A failed child retains a settlement_review_at timestamp. The maintenance queue retries open orders every five minutes. A captured order already cancelled or subsequently refunded stays on hold for manual reconciliation. The first hold queues an inbox notice for tenant staff with order-read permission. Staff can see the hold in order detail. Vendors cannot decide refunds. Closing a refund requires the Refund module’s cumulative full settlement for that order.


> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** `Implemented` — full `Controller → Service → Repository → Model` stack across
> Admin / Tenant / Vendor surfaces, with a guarded status state machine,
> append-only audit history, PII-redacted vendor resources, RBAC, and feature tests. See the
> [Module Status Matrix](../README.md#module-status-matrix).
>
> **Spec `079-multi-vendor-checkout` (2026-09-04):** checkout no longer produces exactly
> one `Order` per checkout — it groups the cart's line items by `vendor_id` and creates
> **one `Order` per vendor group** (a single-vendor cart is the N=1 case of the same
> model), all under one umbrella `Invoice` issued in the same transaction.
> The buyer's direct Order surface
> (`GET/POST /api/user/v1/orders*`) was **removed** (REQ-079-008);
> the buyer's purchase surface is `Modules/Invoice`'s user endpoints and order
> cancellation moved to `POST /invoices/{invoice}/orders/{order}/cancel`.
> `orders.invoice_id` (nullable FK → `invoices`) is the parent link; true idempotency
> dedup lives on `invoices.idempotency_key` (`orders.idempotency_key` is retained
> non-unique for traceability).
>
> **Checkout moved to `Modules/Invoice`:** checkout's unit of work is the umbrella
> **invoice**, not the order — one checkout issues one `Invoice`, creates that invoice's
> N vendor-split child `Order`s, and initiates payment **against the invoice**. So
> `CheckoutService`, `OrderGroupingService`, `CheckoutServiceInterface`,
> `PaymentInitiatorInterface`, the checkout DTOs/exceptions, `CheckoutRequest` and the
> user-guard controller all now live under `Modules\Invoice\App\…` (the controller is
> `User\CheckoutController`). `Modules/Order` owns only the **post-checkout order
> lifecycle** — status transitions, notes, fulfilment, and the vendor/tenant/admin read
> surfaces — and has **no buyer-facing routes or controllers at all**
> (`Modules/Order/routes/user-api.php` is deleted and `RouteServiceProvider` maps no user
> group). The endpoint itself is unchanged for clients: `POST /api/user/v1/checkout`,
> route name `user-api.checkout`, now registered in `Modules/Invoice/routes/api.php`.
> See [invoice.md](invoice.md) §8.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Order` |
| Status | Implemented |
| Priority | P1 (depends on Inventory, Coupon, Product, Currency; related to Invoice via `orders.invoice_id`) |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api` |
| Route files | `routes/admin-api.php`, `routes/tenant-api.php`, `routes/vendor-api.php` (no user route file) |
| Route prefixes | `/api/admin/v1/…`, `/api/tenant/v1/…`, `/api/vendor/v1/…` |
| Morph map | `order` → `Modules\Order\App\Models\Order` (registered in `OrderServiceProvider`) |

## 2. Responsibility

Owns the **post-checkout order lifecycle** — from placement through delivery and refund. An
**Order is an immutable money snapshot**: once placed, all totals, item prices, addresses,
and applied discounts are frozen in the order record — later adjustments live in the
Refund module, never on the order row. State changes happen **only** through the guarded
state machine in `OrderService::updateStatus()` (or the webhook entry points
`confirmOrder()` / `failOrder()`), and every transition is recorded as an append-only row
in `order_status_history`.

**Does NOT own: checkout.** Placement is orchestrated by
`Modules\Invoice\App\Services\CheckoutService`, because a checkout's unit of work is the
umbrella invoice, not the order: one checkout issues one `Invoice`, creates that invoice's
N vendor-split child orders (item/address snapshots + inventory reservations) atomically
in one DB transaction, then initiates payment against the invoice after commit. Orders are
*outputs* of that process — see [invoice.md](invoice.md) §8.

**Also does NOT own:** payments (`Payment`/051), refunds (`Refund`), invoices (`Invoice`),
shipments (`Shipping`), inventory balances (`Inventory`), coupon redemption state
(`Coupon`). Order **calls** these via interfaces (see §13) and degrades gracefully when
an optional dependency is not bound.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/…` | Read-only cross-tenant oversight (`index`, `show`, embedded payment trail). No status mutation. |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/…` | List/show own-tenant orders, update status, cancel (incl. from `processing`), add notes, export. |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/…` | List/show only their own orders (`orders.vendor_id`, dual-scoped with the tenant workspace), advance fulfillment status forward. May cancel only at `pending`/`confirmed`. |
| User (buyer) | — | *(none)* | **Modules/Order exposes no buyer surface.** Checkout is `POST /api/user/v1/checkout` on `Modules/Invoice`; purchase history is `Modules/Invoice`'s user endpoints; cancellation is `POST /invoices/{invoice}/orders/{order}/cancel`; payment retry is `POST /orders/{order}/pay` on `Modules/Payment`. |

There is **no guest/public** surface — every Order route sits behind `auth:*`.

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` is taken from resolved context (`TenantContextInterface::id()`), never from
  the request body. On the vendor surface the active tenant workspace is validated by
  `ResolveVendorTenantMiddleware` and merged into the request.
- Cross-tenant access returns **404, not 403**: `findOneForTenant` / `findOneForVendor`
  query with `where('tenant_id', …)` and throw `ModelNotFoundException` on a miss, so a
  wrong-tenant order id is indistinguishable from a nonexistent one.
- **Vendor dual-scope** — vendor ownership rests on the **frozen snapshot**, not on live
  product data:
  1. **Placement-time snapshot (AUTH-001):** every `order_items` row carries a
     **`vendor_id` column** frozen from `variant.product.vendor_id` (fallback: the owning
     order's `orders.vendor_id`) at the moment the order is placed — always populated at
     checkout and by seeders.
  2. **Order-level ownership (amendment 2026-09-05):** because checkout creates **one
     order per vendor group** (spec 079), each `orders` row now carries its own
     **`vendor_id` column** (nullable FK → `vendors`, `nullOnDelete`, indexed on
     `(tenant_id, vendor_id)`), stamped from the vendor group at placement. `NULL` means
     the order holds tenant/platform-owned products (`products.vendor_id IS NULL`).
     `Order belongsTo Vendor`; `Vendor hasMany orders`.
  3. **Read-time scoping:** `OrderService::findOneForVendor()` /
     `listForVendor()` match **`orders.vendor_id = <caller>`** — scoping is no longer
     derived through `order_items.vendor_id` / `products.vendor_id` (the old
     `ensureVendorOwnsOrderItems()` controller helper is removed). A product that later
     changes vendor or is deleted therefore cannot retroactively grant or revoke access.
     If the order does not belong to the vendor, `ModelNotFoundException` → **404**.
     `OrderFilter::vendorId()` matches the same `orders.vendor_id` column on the Admin and
     Tenant list endpoints.
  4. **Structural item redaction (REQ-079-009):** both vendor reads still eager-load
     `items` **constrained to `vendor_id = <caller>`**, so no sibling vendor's product
     names, SKUs, quantities or amounts can leak. The redaction lives in the query,
     mirroring `InvoiceRepository::vendorScopedItemsRelation()` — not in the resource.
- **`vendor_id` comes from `auth('vendor-api')->user()->vendor_id`** — the guard resolves
  a `VendorAdmin`, so `->id()` is the admin's own PK and using it would scope to an
  unrelated vendor. Centralized in the Vendor controller's `resolveVendorId()`.
- **`tenant_vendors` link must be `approved`** for the vendor surface — enforced by
  `ResolveVendorTenantMiddleware` (Vendor module), not re-checked here. It is mounted on
  the `api/vendor` prefix group in
  `Modules/Order/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`.
- Per-tenant uniqueness: `orders.unique(tenant_id, order_number)`. Checkout-level
  idempotency uniqueness lives on `invoices (tenant_id, user_id, idempotency_key)` —
  `orders.idempotency_key` is a plain non-unique traceability copy shared by all N
  vendor-split orders of one checkout.

## 5. Architecture

```
Controller → ServiceInterface → Service → Repository → Model
```

Layering (follows [base-module.md](base-module.md)):

- **Controllers** (`App/Http/Controllers/{Admin,Tenant,Vendor}/OrderController.php`)
  use `ApiResponseTrait`, inject `OrderServiceInterface`, and never touch Models directly.
  There is **no `User/` controller** — the buyer surface belongs to `Modules/Invoice`. The
  Vendor controller no longer performs its own ownership join; it simply calls
  `listForVendor()` / `findOneForVendor()`.
- **Services** (`App/Services/OrderService.php`) extend
  `Modules\BaseModule\App\Services\BaseService`, hold all business logic, and wrap
  multi-step mutations in `DB::transaction()`. Bound to their interfaces in
  `OrderServiceProvider::registerServices()`.
- **Repositories** (`App/Repositories/{Order,OrderItem}Repository.php`) extend
  `Modules\BaseModule\App\Repositories\CustomBaseRepository` (Prettus-based). Tenant
  scoping is centralized here / in service query helpers, not scattered ad hoc.
- **Form Requests** extend `Modules\BaseModule\App\Http\Requests\BaseFormRequest`, which
  centrally overrides `failedValidation()` to throw `HttpResponseException` returning
  `{errors, message, statusCode: 422}` (project convention).
- **Resources** per surface (`App/Http/Resources/{Admin,Tenant,Vendor}/Order/`) with
  structural PII redaction on the Vendor surface (see §11).
- **Filters** (`App/Filters/*Filter.php`) via `tucker-eric/eloquentfilter`; each model
  `use Filterable` + `modelFilter()`.

## 6. Models & Tables

| Model | Table | tenant_id | vendor_id | Notes |
|---|---|---|---|---|
| `Order` | `orders` | ✅ FK → `tenants`, cascade | ✅ nullable FK → `vendors`, `nullOnDelete` (2026-09-05; `NULL` = tenant/platform-owned products; drives vendor scoping) | `belongsTo(Vendor)`; enum casts for status/payment/shipping; `invoice_id` parent link; tender breakdown; per-tenant unique `order_number` |
| `OrderItem` | `order_items` | ✅ FK → `tenants`, cascade | ✅ **frozen `vendor_id`** (AUTH-001, nullable) | immutable snapshot; `variant_id`/`product_id` are **soft refs (no FK)** so the snapshot survives product deletion |
| `OrderAddress` | `order_addresses` | ✅ FK → `tenants`, cascade | — | `type` billing\|shipping |
| `OrderStatusHistory` | `order_status_history` | ✅ FK → `tenants`, cascade | — | append-only (`UPDATED_AT = null`, only `created_at`); `nullableMorphs('changed_by')` |
| `OrderNote` | `order_notes` | ✅ FK → `tenants`, cascade | — | `nullableMorphs('created_by')`; `is_internal` flag |

All money columns are `DECIMAL(12,2)` and cast to `decimal:2` on the models; arithmetic
uses **bcmath** in Invoice's `CheckoutService` (never floats). No soft deletes; no
translations.

### `orders`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | nullable; FK → users, set null |
| `vendor_id` | bigint unsigned | nullable; FK → `vendors`, **nullOnDelete** (added 2026-09-05). Stamped from the checkout vendor group (spec 079). `NULL` = order contains tenant/platform-owned products (`products.vendor_id IS NULL`). Decides vendor-surface scoping and backs the Admin/Tenant `vendor_id` list filter. |
| `invoice_id` | bigint unsigned | nullable; FK → `invoices` **restrict** (added by Invoice's migration, which runs later); plain index. Parent umbrella invoice of a vendor-split checkout. |
| `order_number` | varchar | per-tenant unique (see §11 for format) |
| `status` | unsigned tinyint | default 1 (`pending`); cast to `OrderStatus` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` | decimal(12,2) | default `0` |
| `discount_total` | decimal(12,2) | default `0` (includes the allocated loyalty share) |
| `coupon_id` | bigint unsigned | nullable |
| `coupon_code` | varchar | nullable |
| `coupon_discount` | decimal(12,2) | default `0` |
| `tax_total` | decimal(12,2) | default `0` |
| `shipping_total` | decimal(12,2) | default `0` |
| `grand_total` | decimal(12,2) | default `0` |
| `refunded_total` | decimal(12,2) | default `0`; **written by Modules/Refund** (not on `Order::$fillable`) |
| `payable_total` | decimal(10,2) | T022 — pre-tender payable (`= grand_total` at placement) |
| `gift_card_total` | decimal(10,2) | default `0`; T022 tender breakdown |
| `wallet_total` | decimal(10,2) | default `0`; T022 tender breakdown |
| `external_payment_due` | decimal(10,2) | default `0`; T022 — the slice a gateway/manual payment must collect. Invariant: `gift_card_total + wallet_total + external_payment_due = payable_total` |
| `payment_status` | unsigned tinyint | default 1 (`pending`); cast to `PaymentStatus` |
| `paid_at` | timestamp | nullable; **written by Modules/Payment / Refund sync** (not on `Order::$fillable`) |
| `shipping_status` | unsigned tinyint | default 1 (`pending`); cast to `ShippingStatus` |
| `notes` | text | nullable |
| `idempotency_key` | varchar(255) | nullable; **not unique** — shared by all vendor-split orders of one checkout; dedup lives on `invoices.idempotency_key` |
| `placed_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Uniques: `(tenant_id, order_number)`. Indexes: `(tenant_id, status)`,
`(tenant_id, user_id)`, `(tenant_id, vendor_id)` (vendor scoping / `vendor_id` filter),
`(tenant_id, payment_status)`, `(tenant_id, shipping_status)`,
`(tenant_id, created_at)` (backs the per-month order-number sequence COUNT),
`invoice_id`.

### `order_items`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `variant_id` (nullable, soft ref),
`product_id` (nullable, soft ref), **`vendor_id` (nullable — AUTH-001 immutable vendor
ownership snapshot, indexed as `order_items_tenant_vendor_idx` on `(tenant_id, vendor_id)`;
always populated at checkout and by seeders, falling back to the owning `orders.vendor_id`)**,
`product_name`, `variant_name` (nullable), `sku` (nullable),
`unit_price`/`unit_discount`/`tax_amount`/`line_total` decimal(12,2), `quantity` int,
`image_url` (nullable), timestamps. Indexes: `order_id`, `(tenant_id, variant_id)`.

> `unit_price`, `unit_discount`, and `tax_amount` are stored **per unit**; line money is
> `line_total`. Refund adds `refunded_amount` decimal(12,2) default `0` and `refunded_qty`
> int default `0` — per-line refund ledger caches owned by [refund.md](refund.md).

### `order_addresses`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `type` unsigned tinyint (1 for shipping, 2 for billing)
default `shipping`, `first_name`, `last_name`, `phone` (nullable), `address_line_1`,
`address_line_2` (nullable), `city`/`state`/`country`/`postal_code` (nullable except where
checkout validation requires), timestamps. Index: `(order_id, type)`.

### `order_status_history`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `from_status` (nullable),
`to_status`, `comment` (nullable), `nullableMorphs('changed_by')`, `created_at`
(`useCurrent`, append-only — no `updated_at`). Index: `order_id`.

### `order_notes`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `body`, `is_internal`
tinyint default `1`, `nullableMorphs('created_by')`, timestamps. Index: `order_id`.

## 7. Enums & State Machines

All three are **string-backed** PHP 8.1 enums (`App/Enums/`) with the standard helper set
(`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `values`, `labels`,
`label()`). They are cast on the `Order` model, so `$order->status` is an enum instance.

| Enum | Backing | Values |
|---|---|---|
| `OrderStatus` | string | `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`, `refund_requested`, `refunded` |
| `PaymentStatus` | string | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund` |
| `ShippingStatus` | string | `pending`, `processing`, `shipped`, `delivered`, `returned` |

> **`PaymentStatus` values are owned jointly with [payment.md](payment.md)** —
> `awaiting_confirmation` (manual gateway recorded, waiting on COD collection or
> bank-transfer proof) and `pending_approval` (proof uploaded, waiting on a Tenant
> Admin) are driven by `Modules/Payment`, which mirrors them onto orders. Value sets
> must stay identical to payment.md § Payment Status Reference.

### Order status state machine

Enforced declaratively via `OrderService::TRANSITION_MAP`. Any transition not in this graph
throws `InvalidOrderStatusTransitionException` (**HTTP 422**).

```mermaid
stateDiagram-v2
    [*] --> pending
    pending --> confirmed
    pending --> cancelled
    confirmed --> processing
    confirmed --> cancelled
    processing --> shipped
    processing --> cancelled
    shipped --> delivered
    delivered --> refund_requested
    refund_requested --> refunded
    refund_requested --> confirmed
    cancelled --> [*]
    refunded --> [*]
```

**Actor restrictions on cancellation** (`guardCancellation()`):

| From status | Who may cancel |
|---|---|
| `pending`, `confirmed` | Buyer (via Invoice's `…/orders/{order}/cancel`), Tenant Admin, **Vendor Admin** |
| `processing` | **Tenant Admin only** — the code allows the `TenantAdmin`/`Admin` morph classes; the platform-admin surface exposes no cancel endpoint, so effectively Tenant Admin. Vendor Admin gets 422. |
| `shipped`+ | No cancellation (must go through return/refund) |

**Side effects fired inside the transition transaction** (`DB::transaction`):

1. `forceFill(['status' => $to])->save()`.
2. Append an `order_status_history` row (`from`, `to`, `comment`, morph `changed_by`).
3. Dispatch `OrderStatusChanged`.
4. On `confirmed` → dispatch `OrderConfirmed`. On `delivered` → dispatch `OrderDelivered`.
   On `cancelled` → `handleCancellation()` (release inventory reservations, release pending
   standalone-order coupon usage, release loyalty/wallet tenders, auto-refund a paid order after commit,
   dispatch `OrderCancelled`).

## 8. Services & Contracts

Bindings (`OrderServiceProvider::registerServices()`):

| Interface | Implementation |
|---|---|
| `Modules\Order\App\Contracts\OrderServiceInterface` | `OrderService` |

> **Checkout contracts moved out.** `CheckoutServiceInterface`,
> `PaymentInitiatorInterface` and the `CheckoutData` / `CheckoutResult` /
> `PaymentInitiationResult` DTOs now live under `Modules\Invoice\App\…`;
> `CheckoutServiceInterface` is bound in `InvoiceServiceProvider` and
> `PaymentInitiatorInterface` (defined by Invoice) is still bound to `PaymentService` by
> `PaymentServiceProvider`. `OrderServiceProvider` binds neither. The placement algorithm
> — idempotency replay, cart validation, server-side bcmath totals, vendor grouping and
> allocation, order-number generation, invoice issuance, post-commit payment initiation —
> is documented in [invoice.md](invoice.md) §8.

### `OrderService` — key public methods

| Method | Purpose |
|---|---|
| `updateStatus(Order, OrderStatus $to, $actor, ?string $comment): Order` | Guarded transition + history row + events (see §7). Throws `InvalidOrderStatusTransitionException` (422). |
| `listForTenant(int $tenantId, filters, perPage): LengthAwarePaginator` | Tenant-scoped list (merges `tenantId` into filters). |
| `findOneForTenant(int $tenantId, int $id): Order` | Tenant-scoped fetch; `ModelNotFoundException` (404) on miss/wrong tenant. |
| `listForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15)` | Vendor-scoped list. Merges `tenantId` + `vendorId` **last** so a query string cannot widen scope, and eager-loads `items` constrained to `vendor_id = $vendorId` (REQ-079-009). |
| `findOneForVendor(int $tenantId, int $vendorId, int $id): Order` | Vendor-scoped fetch on **`orders.vendor_id`** (2026-09-05 — no longer derived through `order_items.vendor_id` / the live `products` table); same constrained `items` eager-load; `ModelNotFoundException` → **404** when the order is not the vendor's. |
| `listForUser(int $userId, int $tenantId, filters, perPage)` / `findOneForUser(...)` | User-owned scope (`tenant_id` + `user_id`); 404 on miss. Retained for cross-module callers (Invoice's order-cancel endpoint); **no route on this module** exposes them. |
| `addNote(Order, body, bool $isInternal, $actor): OrderNote` | Creates note with morph `created_by`. |
| `confirmOrder(Order): Order` | **Webhook-driven settlement for 051-payment** (idempotent). Captures the wallet tender, confirms standalone-order coupon usage, consumes the gift card and loyalty reservation, confirms inventory reservations, then transitions `pending → confirmed` and dispatches `OrderConfirmed`. Invoice payment confirms coupon usage at invoice scope. A completion marker prevents replay. Once dispatch commits stock, a subsequent payment decline records failed collection and keeps the order available for fulfillment or return. |
| `failOrder(Order, reason): Order` | **Webhook-driven failure for 051-payment.** Releases gift card + loyalty, then `handleCancellation()` (full cancellation side effects, including `OrderCancelled`), and sets `payment_status = failed`. `status` itself is left untouched; the `OrderFailed` event class exists but is **not dispatched** by this module. |
| `export(array $filters): string` | Returns a job id for the tenant export. **Stub** — generates a UUID and logs the requested filters; no queued job is dispatched and no file is produced yet. Declared on `OrderServiceInterface`. |

**Cancellation side effects** (`handleCancellation`, shared by `updateStatus(cancelled)`
and `failOrder`): release every inventory reservation referencing the order (swallowing
`ReservationNotActiveException` and inventory errors), release pending standalone
coupon usage, release the loyalty reservation and wallet tender (idempotent, tolerated
unbound), and — when `payment_status` is `paid`/`partial_refund` with remaining
un-refunded value — initiate a refund via `RefundServiceInterface::initiate(...)` with
idempotency key `order-cancel:{id}`, dispatched `DB::afterCommit` so the gateway call
never runs in the transaction; a refund failure is logged, never blocks cancellation.

> **`export()` status:** the method exists on both `OrderService` and
> `OrderServiceInterface`, and the endpoint returns `200 {job_id}` today. What is still
> missing is the *work*: it dispatches no queued job and produces no file, pending Core's
> export-jobs infrastructure (`export_jobs` table + `ExportOrdersJob`). Treat the
> endpoint as reachable but inert, not broken. See §14.

## 9. ACL Permissions

Keys from the module's ACL config files (merged into `config('acl')`, `config('tenant-acl')`,
`config('vendor-acl')` by `OrderServiceProvider::registerConfig()`):

| File | Keys |
|---|---|
| `config/acl.php` (admin) | `orders.show` |
| `config/tenant_acl.php` | `orders.show`, `orders.update_status`, `orders.cancel`, `orders.add_note`, `orders.export` |
| `config/vendor_acl.php` | `orders.show`, `orders.update_status` |

Middleware: `permission:<key>` (admin, applied on the admin controller constructor),
`tenantPermission:<key>` (tenant, per-route), `vendorPermission:<key>` (vendor, per-route).
Vendor routes additionally run `ResolveVendorTenantMiddleware` at the group level. There is
**no** `orders.create`/`orders.destroy` key — orders are created only via checkout, and
removed only via cascade.

## 10. API Endpoints

Verified against the route files (`apiResource` calls expanded). All surface prefixes
include `/v1`.

### Admin — `/api/admin/v1/`  (controller constructor: `auth:admin-api` + `permission:orders.show`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/orders` | `admin-api.orders.index` | `orders.show` |
| GET | `/orders/{id}` | `admin-api.orders.show` | `orders.show` |

### Tenant — `/api/tenant/v1/`  (group: `auth:tenant-api`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/orders` | `tenant-api.orders.index` | `tenantPermission:orders.show` |
| GET | `/orders/export` | `tenant-api.orders.export` | `tenantPermission:orders.export` |
| GET | `/orders/{id}` | `tenant-api.orders.show` | `tenantPermission:orders.show` |
| PUT | `/orders/{id}/status` | `tenant-api.orders.update-status` | `tenantPermission:orders.update_status` |
| POST | `/orders/{id}/cancel` | `tenant-api.orders.cancel` | `tenantPermission:orders.cancel` |
| POST | `/orders/{id}/notes` | `tenant-api.orders.add-note` | `tenantPermission:orders.add_note` |

The tenant order detail returns `notes` as an array of order-note records.
`legacy_note` contains the original text from `orders.notes` when present.
Legacy text has no separate visibility or timestamp metadata.

### Vendor — `/api/vendor/v1/`  (group: `auth:vendor-api` + `ResolveVendorTenantMiddleware`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/orders` | `vendor-api.orders.index` | `vendorPermission:orders.show` |
| GET | `/orders/{id}` | `vendor-api.orders.show` | `vendorPermission:orders.show` |
| PUT | `/orders/{id}/status` | `vendor-api.orders.update-status` | `vendorPermission:orders.update_status` |

No cancel/notes/export on the vendor surface.

### User — *(none)*

**`Modules/Order` has no user route file and no user route group.**
`Modules/Order/routes/user-api.php` is deleted and `RouteServiceProvider` no longer
registers a user group at all. The buyer's endpoints all live elsewhere:

| Method | Path | Name | Owner |
|---|---|---|---|
| POST | `/api/user/v1/checkout` | `user-api.checkout` | **`Modules/Invoice`** (`routes/api.php` → `User\CheckoutController`) — unchanged contract for clients |
| GET | `/api/user/v1/invoices`, `/invoices/{id}`, `/invoices/{id}/pdf` | — | `Modules/Invoice` — purchase history + per-vendor order breakdown |
| POST | `/api/user/v1/invoices/{invoice}/orders/{order}/cancel` | — | `Modules/Invoice` — the buyer's only order-level write |
| POST | `/api/user/v1/orders/{order}/pay` | — | `Modules/Payment` — payment retry |

See [invoice.md](invoice.md) §10 for the checkout request/response contract.

### Query parameters (filters)

`Order` list endpoints accept (via `OrderFilter`): `search`, `status`, `paymentStatus`,
`shippingStatus`, `tenantId`, `userId`, `currencyId`, `couponId`, `amountRange[]`,
`dateRange[]`, `vendorId` / `vendor_id`. On the **Admin and Tenant** list endpoints
`vendor_id` is a caller-supplied query param (2026-09-05) that narrows the list to orders
owned by that vendor. The vendor `index` additionally applies `vendorId` (derived from the
JWT, never the query string) so the listing is restricted to the vendor's own orders;
`tenantId` and `vendorId` are merged **last** by `listForVendor()` so a caller-supplied
query string can never widen the scope. `OrderFilter::vendorId()` matches the
**`orders.vendor_id`** column (previously it was derived via `order_items.vendor_id` /
`products.vendor_id`).

Admin and Tenant `OrderResource` responses expose `vendor_id` plus an embedded
`vendor` object (`{id, name, slug}`, eager-loaded on list and show; `null` for
tenant/platform-owned orders). The Vendor `OrderResource` exposes `vendor_id` only.

> `vendorId` exists because a filter key with no matching method on `OrderFilter` is
> silently ignored by EloquentFilter. An earlier implementation passed an `id` key that
> the filter did not implement, so the vendor `index` returned the tenant's entire order
> book. Any new scoping filter must have a corresponding method here.

## 11. Business Rules

> Rules marked *(checkout-time)* below are **implemented in
> `Modules\Invoice\App\Services\CheckoutService`**, not here — they are restated because
> they are what makes the resulting order rows what they are. Invoice is authoritative on
> their mechanics; Order is authoritative on what the placed row then guarantees.

- *(checkout-time)* **Server-side totals only.** Checkout uses the shared cart quote
  to price current items, evaluate coupon eligibility, and calculate tax and shipping.
- *(checkout-time)* **Allocation invariant.** For a multi-vendor checkout,
  `SUM(orders.grand_total)` equals the cart's grand total **exactly**: proportional
  splits truncate, the last group absorbs the remainder, and overflow/shortfall is
  redistributed across groups with headroom.
- **Immutability.** Totals, item snapshots, and address snapshots never mutate after
  placement. Status transitions explicitly avoid touching money columns
  (`test_update_status_does_not_change_totals` guards this).
- *(checkout-time)* **Idempotency.** `Idempotency-Key` header is **mandatory** on `POST /checkout` (422 if
  absent). Replay of the same key + user + tenant returns the original invoice (HTTP 200)
  without touching the gateway; the unique constraint
  `invoices (tenant_id, user_id, idempotency_key)` prevents duplicate placement under
  concurrent retries.
- *(checkout-time)* **Atomic placement, durable invoice.** Orders + items + addresses + reservations +
  invoice + cart clear are one `DB::transaction`; payment initiation happens **after**
  commit and can never roll placement back.
- *(checkout-time)* **Order number format** (as actually generated by Invoice's
  `CheckoutService::generateOrderNumbers()`):
  `{tenant_id padded to 3}-{YYYYMM}-{(this-month count + N) padded to 5}`, e.g.
  `001-202609-00042`. (Uses the numeric tenant **id**, not a tenant code; a tenant-code
  lookup is a planned refinement.) Vendor-split orders of one checkout get consecutive
  numbers.
- **Billing optional.** If `billing_address` is omitted, the shipping address is snapshotted
  as the billing address too.
- **Coupon snapshot.** Each benefiting order stores the coupon identity, exact merchandise
  allocation, and separate shipping savings. The quote freezes each eligible line's savings
  and tenant funding for seller merchandise. The umbrella invoice holds one coupon usage
  reservation, which survives cancellation of an individual child while siblings remain.
- **Tender breakdown (T022).** `gift_card_total + wallet_total + external_payment_due =
  payable_total` holds for **every** vendor order of a checkout. Invoice's
  `CheckoutService::attachTenders()` splits the buyer's cart-level gift-card / wallet /
  loyalty authorisations into per-order legs proportional to each order's payable
  remainder (exact-sum), so this order's `external_payment_due` is its true gateway share
  — the figure commission and settlement read — and a refund on this order can restore
  this order's own store-credit legs. See [invoice.md](invoice.md) §8 step 8b.
- **Status history is append-only.** `order_status_history` has no `updated_at`
  (`UPDATED_AT = null`); every transition writes exactly one row.
- **Soft refs.** `order_items.variant_id`/`product_id` carry no FK constraint, so deleting a
  product/variant after purchase cannot corrupt the historical snapshot; the frozen
  `order_items.vendor_id` keeps vendor scoping working even then.
- **One order, one vendor (2026-09-05).** Every order is owned by at most one vendor,
  recorded in `orders.vendor_id` at placement from the checkout vendor group (spec 079).
  `NULL` means the order holds tenant/platform-owned products. `order_items.vendor_id`
  and `invoice_items.vendor_id` are always populated (falling back to the order's
  `vendor_id`), so line-level and order-level ownership never disagree.
- **Vendor visibility is snapshot-based and structurally redacted.** Which orders a vendor
  may see is decided by `orders.vendor_id` (stamped at checkout, never by the live
  `products.vendor_id`), so re-assigning or deleting a product cannot retroactively grant
  or revoke access. Which lines they see is still constrained by the immutable
  `order_items.vendor_id` (AUTH-001): the sibling-line redaction is enforced in the query
  (a constrained `items` eager-load in `listForVendor()`/`findOneForVendor()`), not in the
  API resource, so a new resource or a raw relation load cannot leak a sibling vendor's
  lines (REQ-079-009).
- **Zero-total orders still go through payment.** Placement always starts at
  `payment_status = pending`. An invoice whose `external_payment_due` is `0.00` (fully
  covered by tenders) is settled by `Payment`'s synthetic `system_credit` path — see
  [payment.md](payment.md) § Zero-Total Settlement — **not** by special-casing the order
  state machine here.
- **Corrections go through Refund, never through the order.** A placed order's
  money columns are immutable (see Immutability above); `refunded_total` and
  the per-line `order_items.refunded_amount`/`refunded_qty` are written by
  `Modules/Refund`, and the order's own frozen totals stay as contractual
  history. Reading "what the customer actually kept" means
  `grand_total − refunded_total`, never a mutated `grand_total`.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `OrderPlaced` | Once per created order, **dispatched by Invoice's `CheckoutService`** via `DB::afterCommit` (listeners see committed rows with `invoice_id`). The event class is owned here. | — |
| Event | `OrderConfirmed` | Transition into `confirmed` (manual or `confirmOrder` webhook path) | — |
| Event | `OrderStatusChanged` | Every transition (carries `from`, `to`, `actor`, `comment`) | — |
| Event | `OrderCancelled` | Transition into `cancelled`, and `failOrder` (carries `reason`) | — |
| Event | `OrderDelivered` | Transition into `delivered` | — |
| Event | `OrderFailed` | **Declared but never dispatched by this module** — `failOrder` goes through `handleCancellation`, which fires `OrderCancelled` instead. Wallet's `ReleaseWalletOnOrderFailed` listens for it anyway. | — |

`EventServiceProvider` has `$listen = []` with `$shouldDiscoverEvents = true`; this module
ships no listeners of its own. Cross-module listeners on Order events (registered in the
*owning* modules' EventServiceProviders): Webhook → `DispatchOutboundWebhook` (all five
events above), Commission → `OnOrderConfirmedListener`, FlashSale → sold-count increment,
Invoice → `CancelInvoiceWhenAllOrdersCancelled` (on `OrderCancelled`), Loyalty →
`AwardDeliveredOrderLoyalty`, Review → `QueueReviewRequestListener`, Wallet →
`ReleaseWalletOnOrderCancelled` / `ReleaseWalletOnOrderFailed`. No queued jobs and no
scheduled tasks in this module (the export job is an unwired stub — see §8/§14).

## 13. Dependencies

Upstream (called via interfaces, verified FQCNs):

| Dependency | Contract called | Method | Degrade on unbound? |
|---|---|---|---|
| Inventory | `Modules\Inventory\App\Contracts\InventoryServiceInterface` | `releaseReservation()`, `confirmReservation()` | `confirmOrder`/cancel paths wrap in `try/catch (\Throwable)` and degrade |
| Inventory (errors) | `Modules\Inventory\App\Exceptions\ReservationNotActiveException` | swallowed on release | — |
| Coupon | `Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface` | confirm on `confirmOrder`, release on cancellation | Yes — `try/catch BindingResolutionException` (skips silently) |
| GiftCard / Loyalty / Wallet | `…GiftCardCheckoutInterface`, `…LoyaltyCheckoutInterface`, `…WalletCheckoutInterface` | consume/release at confirmation and cancellation | Yes — each resolved lazily and individually try/catch'ed |
| Refund | `Modules\Refund\App\Contracts\RefundServiceInterface` | `initiate(order, lines, amount, actor, 'gateway', 'order-cancelled', 'order-cancel:{id}')` on paid-order cancellation | Yes — unbound skips the auto-refund |
| Vendor | `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` | vendor workspace + `tenant_vendors` approval | — |

> **Checkout dependencies inverted.** `Cart`, `Shipping` (rate lookup),
> `CouponRedemptionServiceInterface::redeem()`, the GiftCard/Loyalty/Wallet *reserve/attach*
> calls, `InvoiceServiceInterface::issueForOrders()` and the `PaymentInitiatorInterface`
> port are all now called by **`Modules\Invoice`**, not by Order. `Modules/Invoice`
> consequently depends on Cart, Inventory, Coupon, Shipping, GiftCard, Loyalty, Wallet,
> Product **and Order**; Order no longer depends on Invoice for checkout — it only relates
> to it through `orders.invoice_id`.

Also reads: `Tenant`, `User`, `Vendor` (`orders.vendor_id` FK, `belongsTo`), `Product`
(soft-ref snapshots), `Currency` (FK). Downstream consumers (per
[dependency-map.md](../dependency-map.md)): `Payment`, `Refund`, `Invoice`, `Shipping`,
`Tax`, `Commission`, and `Reports`.

## 14. Implementation Status

- [x] Migrations (5 create tables; `invoice_id`, tender breakdown, and `idempotency_key`
      are inline in `create_orders_table`; `orders.vendor_id` + `(tenant_id, vendor_id)`
      index added 2026-09-05), all with working `down()`
- [x] Models + relations + enum casts + `Filterable` (factories exist for all 5 models; module seeders are empty stubs)
- [x] Services + contracts + bindings (`OrderService` only — checkout services, contracts,
      DTOs and exceptions now live in `Modules/Invoice`)
- [x] Form Requests (`UpdateOrderStatusRequest` ×2, `AddNoteRequest`) extending `BaseFormRequest`
- [x] Resources per surface (Admin/Tenant/Vendor × Order/OrderItem/OrderAddress + Collection; there is no User surface)
- [x] Filters (`OrderFilter` + 4 entity filters)
- [x] Routes (admin / tenant / vendor) — verified; **no user route file**
- [x] ACL configs (`acl.php`, `tenant_acl.php`, `vendor_acl.php`)
- [x] Events dispatched (`OrderPlaced` afterCommit); listeners live in the consuming modules (Webhook, Commission, FlashSale, Invoice, Loyalty, Review, Wallet)
- [x] Tests: 4 feature files, 41 tests (see §15) — `Modules/Order/tests` **is registered in `phpunit.xml`**. The checkout suites (`CheckoutServiceTest`, `CheckoutAtomicityTest`, `MultiVendorCheckoutSplitsOrdersTest`, `Concerns/BuildsMultiVendorCheckoutFixtures`) moved to `Modules/Invoice/Tests/Feature/`.
- [~] `OrderService::export()` — implemented as a **stub** (returns a UUID job id, logs filters); the real queued job awaits Core's export-jobs infrastructure
- [ ] `OrderDatabaseSeeder` is an empty stub
- [x] Postman collections regenerated from `_build_user.cjs` / `_build_vendor.cjs` after the
      checkout move. The buyer's checkout request stays in the **User** collection's
      `Checkout` folder — those collections are organised by guard/surface, not by owning
      module, and `POST /api/user/v1/checkout` is unchanged — but its description now
      attributes it to `Modules/Invoice`. The Vendor collection's `Orders` folder documents
      the query-level line-item redaction and the snapshot-based ownership check.

**Implementation notes / deviations**

- **`orders.vendor_id` is the scoping key (2026-09-05).** Placement stamps
  `orders.vendor_id` from the vendor group and freezes `order_items.vendor_id` (AUTH-001,
  fallback to the order's `vendor_id`); `listForVendor()`, `findOneForVendor()` and
  `OrderFilter::vendorId()` all match **`orders.vendor_id`** directly. The old
  item/product-derived scoping (`order_items.vendor_id` → `products.vendor_id`, and the
  Vendor controller's `ensureVendorOwnsOrderItems()` helper) is **removed**, because it
  made authorization depend on mutable, deletable product rows and required a join per
  read. `Order::vendor()` / `Vendor::orders()` expose the relation; Admin/Tenant resources
  embed `vendor {id, name, slug}`.
- **Vendor identity is `auth('vendor-api')->user()->vendor_id`, never `->id()`.** The
  guard resolves a `VendorAdmin`, so `->id()` is the *admin's* PK, not the vendor it
  belongs to. Using it scopes queries to an unrelated vendor whose id coincides. The
  Vendor controller centralizes this in `resolveVendorId()`.
- **Order-number sequencing locks the tenant row**, not the newest order row: a lock on a
  query matching zero rows is a no-op, which is exactly the first-order-of-the-month case
  where two concurrent checkouts would otherwise both compute `-00001` and one would hit
  the `unique(tenant_id, order_number)` constraint. (Implemented in Invoice's
  `CheckoutService`, but it is Order's uniqueness constraint it protects.)
- **Checkout translation keys are gone from `order::`.**
  `order::app.orders.checkout-success`, `order::app.orders.payment-unavailable` and the
  whole `order::app.checkout.*` group were removed from `Modules/Order/lang/{en,ar}`; they
  now live under `invoice::app.checkout.*`.
- **`OrderService::failOrder()` cancels unpaid nonterminal orders** and releases inventory/tender holds. It dispatches `OrderCancelled` via `handleCancellation`; when all child orders are cancelled, the unpaid umbrella invoice is cancelled. The customer must check out again rather than retry against released stock. Already paid or terminal orders are preserved.
- **`refunded_total` / `paid_at` are not on `Order::$fillable`** — Refund and Payment own
  those columns and write them with query-builder updates.

## 15. Acceptance Criteria

Tested behavior (covered by `Modules/Order/tests/Feature/`):

> Checkout behaviour is no longer pinned here — `CheckoutServiceTest`,
> `CheckoutAtomicityTest`, `MultiVendorCheckoutSplitsOrdersTest` and the new
> `CheckoutControllerTest` live in `Modules/Invoice/Tests/Feature/`. See
> [invoice.md](invoice.md) §16.

- `OrderStatusTransitionTest` (22 tests) — all allowed transitions succeed; illegal
  transitions throw `InvalidOrderStatusTransitionException` (422); vendor admin cannot
  cancel at `processing` but can at `pending`/`confirmed`; history row written on every
  transition with correct `from`/`to`/`comment`/morph actor; totals unchanged by
  transitions; cancelling a **paid** order triggers the refund initiation with key
  `order-cancel:{id}` after commit; unpaid cancellation never refunds; a refund gateway
  failure never breaks cancellation.
- `VendorOrderScopingTest` (10 tests) — cross-vendor access to an order with no owned items throws
  `ModelNotFoundException` (→ **404**); own-vendor access succeeds;
  `OrderItemRepository::whereOwnedByVendor()` filters correctly per vendor; vendor
  `OrderResource`/`OrderItemResource`/`OrderAddressResource` structurally contain no
  email/phone keys; a multi-vendor order read through `findOneForVendor()`/`listForVendor()`
  exposes only the caller's own `items` (REQ-079-009); `resolveVendorId()` returns the
  owning `vendor_id`, not the `VendorAdmin` PK, under a fixture that deliberately makes the
  two differ; the vendor `index` excludes orders containing none of the vendor's items; a
  caller-supplied `vendorId`/`tenantId` query string cannot widen the vendor's scope.
- `OrderControllerTest` (3 tests) — the tenant, admin and vendor surfaces all return 401
  unauthenticated. The checkout HTTP contract that used to live here moved to
  `Modules/Invoice/Tests/Feature/CheckoutControllerTest.php`.
- `UserOrderRoutesRemovedTest` (6 tests) — the removed buyer Order routes are genuinely
  unregistered.

Additional invariants enforced in code (not yet given a dedicated test):

- A tenant-A request for a tenant-B order returns **404** (via `findOneForTenant`).
- Duplicate `(tenant_id, order_number)` is prevented by the unique constraint.
- Billing address falls back to shipping when omitted.

## 16. Related Docs

- Planning: [planning/06-cart-checkout-order.md](../planning/06-cart-checkout-order.md)
- Workflow: [workflows/order-checkout.md](../workflows/order-checkout.md)
- Business rules: [business-rules.md §Checkout & Order Rules](../business-rules.md)
- Database: [database.md §Orders](../database.md)
- Dependencies: [dependency-map.md](../dependency-map.md)
- Spec-kit: `specs/079-multi-vendor-checkout/` — Clarifications are authoritative over
  stale Outcome text; this doc supersedes any conflicting endpoint/enum list there.
- Sibling references: [cart.md](cart.md), [inventory.md](inventory.md),
  [shipping.md](shipping.md), [invoice.md](invoice.md) — Order mirrors Cart's
  degrade/`FeatureUnavailableException` pattern, Shipping's
  `listForVendor`/`findOneForVendor` service-level vendor scoping, and Invoice's
  `vendorScopedItemsRelation()` structural line redaction. **Checkout itself is documented
  in [invoice.md](invoice.md).**

## Tenancy Ownership (Feature 077)

Orders, items, addresses, status history, and notes are immutable `T-FIN` records.

## Internal tender commitment at dispatch (18 November 2026)

New checkout orders retain `loyalty_discount_total` separately from combined
`discount_total`; historical values remain null. `internal_tenders_committed_at`
acknowledges atomic internal credit commitment. It does not record external cash
collection or physical delivery. See [Order fulfillment](order-fulfillment.md)
for exact amount, expiry, replay, stock rollback and frozen-seller rules.


## Versioned frozen paid-item basis (18 November 2026)

New checkout orders declare `pricing_snapshot_version=3` and retain exact coupon, tax,
and funding allocations per item. Order's `PaidOrderItemBasisInterface` validates frozen
header and item totals, allocates loyalty cents, and reports the merchandise money paid
and vendor funding separately. Refund, Loyalty, and Commission use the frozen paid-item
basis. Version 2 keeps the previous coupon allocation, while null and version 1 keep
their original paid-item basis. See [paid-item basis and refund rules](../planning/27-paid-item-basis.md).

For new placements with a winning list entry, the optional `price_list_snapshot`
records the list ID, item ID, revision, selection rule, list unit amount,
payable currency, evaluation time, version ID when available, and the matched
minimum quantity from the same calculation used for checkout totals. The unit
amount is the price-list basis before later pricing
stages. Archived lists do not remove the order’s record. Historical orders can
have no pricing provenance. Only authorized staff order-detail resources
include it. It is separate from paid-item accounting and the buyer quote revision.

An order line placed under a vendor agreement also stores the approved
floor, stacking policy, funding owner, and agreement reference in its private
price-list snapshot. The separate `tenant_price_list_funding` amount equals
the frozen contribution per unit multiplied by purchased quantity.

## Retained cohort identity — 19 November 2026

New placements retain buyer identity/guest state and per-item frozen seller observations for aggregate cohorts. Current user IDs or catalog ownership do not rewrite these facts. The Order-owned cohort read port reports unknown legacy identity/ownership explicitly and includes immutable shipped/delivered test provenance. Payment independently qualifies funding; this read path does not change fulfillment or finance. See [cohort contract](../planning/32-retained-customer-cohorts.md).

### Cutoff-aware physical test provenance

`PhysicalTestProvenanceReadInterface::forOrders(tenantId, orderIds, exclusiveAsOf)`
returns canonical test order IDs from retained shipped/delivered evidence, in batches
of at most 200 positive IDs. Explicit tenant predicates remain in the repository;
a mismatching resolved tenant is rejected. Central report workers may supply a
trusted explicit tenant while their context is central.

Receipt `recorded_at` and history `created_at` govern when evidence was known. A
backdated occurrence cannot rewrite an older report. Both canonical legacy named
shipping states and integer status codes are recognized. Second-precision physical
sources use a conservatively floored exclusive boundary, consistently on MySQL and
SQLite. Current editable order status is not physical test proof. Customer cohorts
and the in-progress shopping funnel consume this module-owned authority.


### Retained merchant commerce source

The internal merchant lifecycle reader uses immutable full-funding and whole-order physical evidence, with explicit rollout/precision coverage. See [merchant lifecycle commerce source](merchant-lifecycle-commerce-source.md) for producer boundaries, tenant/vendor ownership, test exclusions, and the separate funded-activity completeness contract.

## Pre-handoff shipping address correction

An authorized tenant operator uses `GET /orders/{order}/address-corrections` to read the effective address, current revision, editability, and receipt history. To correct it, send `POST` with a UUID `command_id`, `expected_revision`, reason, and the complete corrected shipping address. A repeated identical command returns its receipt. A stale revision or reuse of the command ID with different input yields `409`. Access requires `orders.amend` in the resolved store.

The order lock covers the eligibility check and receipt. An active booking, sealed packing, retained handoff, or unresolved amendment or settlement blocks the correction. Shipping verifies both locations against the original country and shipping zone, and checks the selected service and original charge against the frozen quote inputs. Older orders without trustworthy quote context require store review.

The original order address and invoice remain the purchase record. Consumers use `EffectiveShippingAddressInterface` for current delivery details. Buyer invoice details and tenant and vendor order details expose the effective address to authorized readers, with vendor phone redaction. The history retains the before and after values, reason, actor, and revision under the owning tenant.
