# Order Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** `Implemented` — full `Controller → Service → Repository → Model` stack across
> Admin / Tenant / Vendor surfaces plus the buyer checkout endpoint, with multi-vendor
> checkout (idempotent, atomic, server-side totals), a guarded status state machine,
> append-only audit history, PII-redacted vendor resources, RBAC, and feature tests. See the
> [Module Status Matrix](../README.md#module-status-matrix).
>
> **Spec `079-multi-vendor-checkout` (2026-09-04):** checkout no longer produces exactly
> one `Order` per checkout — it groups the cart's line items by `vendor_id` and creates
> **one `Order` per vendor group** (a single-vendor cart is the N=1 case of the same
> model), all under one umbrella `Invoice` issued in the same transaction.
> `CheckoutService::checkout()` returns a `CheckoutResult` DTO carrying the `Invoice` —
> see [invoice.md](invoice.md). The buyer's direct Order surface
> (`GET/POST /api/user/v1/orders*`, except `checkout`) was **removed** (REQ-079-008);
> the buyer's purchase surface is `Modules/Invoice`'s user endpoints and order
> cancellation moved to `POST /invoices/{invoice}/orders/{order}/cancel`.
> `orders.invoice_id` (nullable FK → `invoices`) is the parent link; true idempotency
> dedup lives on `invoices.idempotency_key` (`orders.idempotency_key` is retained
> non-unique for traceability).

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Order` |
| Status | Implemented |
| Priority | P1 (depends on Cart, Inventory, Coupon, Shipping, Product, Currency, Invoice) |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` |
| Route files | `routes/admin-api.php`, `routes/tenant-api.php`, `routes/vendor-api.php`, `routes/user-api.php` |
| Route prefixes | `/api/admin/v1/…`, `/api/tenant/v1/…`, `/api/vendor/v1/…`, `/api/user/v1/…` |
| Morph map | `order` → `Modules\Order\App\Models\Order` (registered in `OrderServiceProvider`) |

## 2. Responsibility

Owns the full order lifecycle from checkout placement through delivery and refund. An
**Order is an immutable money snapshot**: once placed, all totals, item prices, addresses,
and applied discounts are frozen in the order record — later adjustments live in the
Refund module, never on the order row. State changes happen **only** through the guarded
state machine in `OrderService::updateStatus()` (or the webhook entry points
`confirmOrder()` / `failOrder()`), and every transition is recorded as an append-only row
in `order_status_history`.

The `CheckoutService` orchestrates placement: it converts a validated cart into **N
per-vendor orders** (item/address snapshots + inventory reservations) plus **one umbrella
invoice**, atomically, inside a single DB transaction — then initiates payment against
the invoice after the transaction commits.

**Does NOT own:** payments (`Payment`/051), refunds (`Refund`), invoices (`Invoice`),
shipments (`Shipping`), inventory balances (`Inventory`), coupon redemption state
(`Coupon`). Order **calls** these via interfaces (see §13) and degrades gracefully when
an optional dependency is not bound.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/…` | Read-only cross-tenant oversight (`index`, `show`, embedded payment trail). No status mutation. |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/…` | List/show own-tenant orders, update status, cancel (incl. from `processing`), add notes, export. |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/…` | List/show only orders containing their own items (dual-scoped), advance fulfillment status forward. May cancel only at `pending`/`confirmed`. |
| User (buyer) | `auth:user-api` | `/api/user/v1/checkout` | Place a (possibly multi-vendor) checkout. No direct list/show/cancel — purchase history lives on `Modules/Invoice`'s user endpoints; cancellation via `POST /invoices/{invoice}/orders/{order}/cancel`. |

There is **no guest/public** surface — every Order route sits behind `auth:*`.

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` is taken from resolved context (`TenantContextInterface::id()`), never from
  the request body. On the vendor surface the active tenant workspace is validated by
  `ResolveVendorTenantMiddleware` and merged into the request.
- Cross-tenant access returns **404, not 403**: `findOneForTenant` / `findOneForUser`
  query with `where('tenant_id', …)` and throw `ModelNotFoundException` on a miss, so a
  wrong-tenant order id is indistinguishable from a nonexistent one.
- **Vendor dual-scope** — vendor ownership is derived twice over:
  1. **Placement-time snapshot (AUTH-001):** every `order_items` row carries a
     **`vendor_id` column** frozen from `variant.product.vendor_id` (fallback: a direct
     `Product` lookup when the variant is gone) at the moment the order is placed.
  2. **Read-time derivation:** `ensureVendorOwnsOrderItems()` runs a
     `order_items ⋈ products on product_id` join filtered by `tenant_id` + `vendor_id`
     (the `product_id` hop, not the nullable `variant_id`); if the vendor owns **no**
     item in the order it throws `ModelNotFoundException` → **404**. Listing applies the
     same derivation through `OrderFilter::vendorId()`.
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

- **Controllers** (`App/Http/Controllers/{Admin,Tenant,Vendor,User}/OrderController.php`)
  use `ApiResponseTrait`, inject `OrderServiceInterface` (and `CheckoutServiceInterface`
  on the user surface), and never touch Models directly. *One intentional deviation:* the
  Vendor controller also performs the vendor-ownership join check via a DB table query
  (mirrors the Shipping module's pattern).
- **Services** (`App/Services/CheckoutService.php`, `OrderService.php`) extend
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
| `Order` | `orders` | ✅ FK → `tenants`, cascade | — (snapshot on items; derived for scoping) | enum casts for status/payment/shipping; `invoice_id` parent link; tender breakdown; per-tenant unique `order_number` |
| `OrderItem` | `order_items` | ✅ FK → `tenants`, cascade | ✅ **frozen `vendor_id`** (AUTH-001, nullable) | immutable snapshot; `variant_id`/`product_id` are **soft refs (no FK)** so the snapshot survives product deletion |
| `OrderAddress` | `order_addresses` | ✅ FK → `tenants`, cascade | — | `type` billing\|shipping |
| `OrderStatusHistory` | `order_status_history` | ✅ FK → `tenants`, cascade | — | append-only (`UPDATED_AT = null`, only `created_at`); `nullableMorphs('changed_by')` |
| `OrderNote` | `order_notes` | ✅ FK → `tenants`, cascade | — | `nullableMorphs('created_by')`; `is_internal` flag |

All money columns are `DECIMAL(12,2)` and cast to `decimal:2` on the models; arithmetic
uses **bcmath** in `CheckoutService` (never floats). No soft deletes; no translations.

### `orders`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | nullable; FK → users, set null |
| `invoice_id` | bigint unsigned | nullable; FK → `invoices` **restrict** (added by Invoice's migration, which runs later); plain index. Parent umbrella invoice of a vendor-split checkout. |
| `order_number` | varchar | per-tenant unique (see §11 for format) |
| `status` | enum(pending, confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded) | default `pending`; cast to `OrderStatus` |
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
| `payment_status` | enum(pending, awaiting_confirmation, pending_approval, paid, failed, refunded, partial_refund) | default `pending`; cast to `PaymentStatus` |
| `paid_at` | timestamp | nullable; **written by Modules/Payment / Refund sync** (not on `Order::$fillable`) |
| `shipping_status` | enum(pending, processing, shipped, delivered, returned) | default `pending`; cast to `ShippingStatus` |
| `notes` | text | nullable |
| `idempotency_key` | varchar(255) | nullable; **not unique** — shared by all vendor-split orders of one checkout; dedup lives on `invoices.idempotency_key` |
| `placed_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Uniques: `(tenant_id, order_number)`. Indexes: `(tenant_id, status)`,
`(tenant_id, user_id)`, `(tenant_id, payment_status)`, `(tenant_id, shipping_status)`,
`(tenant_id, created_at)` (backs the per-month order-number sequence COUNT),
`invoice_id`.

### `order_items`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `variant_id` (nullable, soft ref),
`product_id` (nullable, soft ref), **`vendor_id` (nullable — AUTH-001 immutable vendor
ownership snapshot, indexed as `order_items_tenant_vendor_idx` on `(tenant_id, vendor_id)`)**,
`product_name`, `variant_name` (nullable), `sku` (nullable),
`unit_price`/`unit_discount`/`tax_amount`/`line_total` decimal(12,2), `quantity` int,
`image_url` (nullable), timestamps. Indexes: `order_id`, `(tenant_id, variant_id)`.

> `unit_price`, `unit_discount`, and `tax_amount` are stored **per unit**; line money is
> `line_total`. Refund adds `refunded_amount` decimal(12,2) default `0` and `refunded_qty`
> int default `0` — per-line refund ledger caches owned by [refund.md](refund.md).

### `order_addresses`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `type` enum(billing, shipping)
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
   On `cancelled` → `handleCancellation()` (release inventory reservations, release coupon
   redemptions, release loyalty/wallet tenders, auto-refund a paid order after commit,
   dispatch `OrderCancelled`).

## 8. Services & Contracts

Bindings (`OrderServiceProvider::registerServices()`):

| Interface | Implementation |
|---|---|
| `Modules\Order\App\Contracts\CheckoutServiceInterface` | `CheckoutService` |
| `Modules\Order\App\Contracts\OrderServiceInterface` | `OrderService` |
| `Modules\Order\App\Contracts\PaymentInitiatorInterface` | **NOT bound here** — consumer-owned port bound by `Modules\Payment` (its `PaymentService`). Resolving it when Payment is disabled throws `BindingResolutionException`. |
| `Modules\Order\App\DTOs\CheckoutResult` | readonly DTO: `Invoice $invoice`, `bool $created` (201 vs 200), `?PaymentInitiationResult $payment`, `bool $paymentUnavailable` (port unbound → controller 503) |
| `Modules\Order\App\DTOs\PaymentInitiationResult` | readonly DTO: `status`, `?redirectUrl`, `?gatewayReference` |

### `CheckoutService::checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): CheckoutResult`

Runs the placement atomically, then payment outside the transaction:

**Pre-flight (before the transaction):** load the buyer's active cart; missing cart →
`CheckoutValidationException('No active cart found.')`; expired cart →
`CheckoutValidationException(['cart' => 'Cart has expired.'])`.

**Inside `DB::transaction`:**

1. **Idempotency replay** — `lockForUpdate()` lookup on `(tenant_id, user_id,
   idempotency_key)` against **`invoices`**; if found, return it immediately (`created`
   stays `false` — the controller answers **200** vs **201** for a fresh placement, and
   never re-initiates payment).
2. **Cart validation** — `CartServiceInterface::validate($cart)`; throws
   `CheckoutValidationException` with the cart's `issues` if not `ready`.
3. **Address validation** — `shipping_address` required (with required sub-fields);
   `billing_address` optional, falls back to shipping.
4. **Shipping cost** — `ShippingCalculatorServiceInterface::getAvailableMethods()`; matches
   the chosen `shipping_method_id` to its rate. **Degrades to `0.00`** if Shipping is
   unbound/no match. Computed once, cart-wide (not per vendor group).
5. **Server-side cart-wide totals (bcmath)** — recomputes subtotal/discount/tax/shipping/grand
   from cart items + cart coupon; **discards any client-submitted totals**; per-unit
   cart figures are multiplied by quantity; negatives clamped. Loyalty's active cart
   adjustment (if the module is bound) is clamped and kept in its own bucket so
   `SUM(order.grand_total)` stays exact.
6. **Group by vendor** — `OrderGroupingService::groupByVendor()` partitions cart items by
   `variant.product.vendor_id` (vendor-less items form a `tenant` group);
   `allocateGroupTotals()` splits `discount_total`/`coupon_discount`/shipping/loyalty
   proportionally by group subtotal with the remainder absorbed deterministically —
   `subtotal`/`tax_total` per group are exact per-item sums (REQ-079-003), and
   `SUM(order.grand_total) === cart grand_total` always (REQ-079-005).
7. **Order numbers** — `generateOrderNumbers($tenantId, $count)` takes one
   `lockForUpdate()` on the **tenants row** (serialization point that exists even for the
   first order of a month) plus one sargable `COUNT` on `(tenant_id, created_at)` for the
   current month, and hands out `sequence+1 … +N`.
8. **Create one immutable snapshot per group** — `Order` + per-line `OrderItem` (copies
   name/sku/price/image and freezes `vendor_id` at placement time) + `OrderAddress`
   (billing + shipping, same payload for every group) + inventory reservation
   (`InventoryServiceInterface::reserve(variantId, qty, $order, tenantId)` per line).
   Wallet/GiftCard/Loyalty tender attachment (`gift_card_total` / `wallet_total` /
   `external_payment_due`) happens **only on the first group's order** — a deliberate,
   documented interim limitation (the three modules' checkout contracts key off a single
   `order_id`; spec 079 decision, 2026-09-04).
9. **Redeem the coupon** — `CouponRedemptionServiceInterface::redeem()` exactly once,
   keyed to the first order, with a scalar `CouponCartContext` (no Cart/Order types cross
   into Coupon). A refusal aborts the whole checkout so a stale coupon never discounts an
   order; a discount mismatch vs the cart-stamped amount only logs a warning.
10. **Issue the umbrella invoice** — `InvoiceServiceInterface::issueForOrders($orders,
    $userId, $idempotencyKey)` (see [invoice.md](invoice.md)) — one gapless invoice
    number, totals summed verbatim from the N orders, `orders.invoice_id` set on each
    and mirrored onto the in-memory models.
11. **Events + cart clear** — `OrderPlaced` is queued per order via `DB::afterCommit`
    (so listeners see committed rows with `invoice_id` set); the cart is emptied inside
    the transaction (`clearAfterCheckout`) so a rollback restores it.

**After commit — Step 10, payment:** `initiatePayment()` calls
`PaymentInitiatorInterface::initiate($invoice, $checkoutData['payment_method'] ?? null)`
strictly **after** the transaction commits, so the gateway HTTP call never runs under row
locks and can never roll the orders/invoice back.

- Port **unbound** → log + `CheckoutResult(paymentUnavailable: true)` → controller **503**
  with `errors.invoice_id`; the invoice + orders persist (`pending`).
- Port **throws** (no gateway configured, unknown provider, …) →
  `CheckoutPaymentException($invoice, message)` → controller **422** with
  `errors.payment` + `errors.invoice_id`; the committed invoice + orders survive and the
  buyer retries via `POST /api/user/v1/orders/{order}/pay` (Payment module).
- **Success** → `CheckoutResult(payment: PaymentInitiationResult)` → **201**.
- A zero-`external_payment_due` invoice settles immediately through Payment's synthetic
  `system_credit` path (payment.md § Zero-Total Settlement).

Throws: `CheckoutValidationException` (422, nothing persisted),
`CheckoutPaymentException` (422, invoice + orders persisted),
`InsufficientStockException` (from Inventory — aborts transaction).

### `OrderService` — key public methods

| Method | Purpose |
|---|---|
| `updateStatus(Order, OrderStatus $to, $actor, ?string $comment): Order` | Guarded transition + history row + events (see §7). Throws `InvalidOrderStatusTransitionException` (422). |
| `listForTenant(int $tenantId, filters, perPage): LengthAwarePaginator` | Tenant-scoped list (merges `tenantId` into filters). |
| `findOneForTenant(int $tenantId, int $id): Order` | Tenant-scoped fetch; `ModelNotFoundException` (404) on miss/wrong tenant. |
| `listForUser(int $userId, int $tenantId, filters, perPage)` / `findOneForUser(...)` | User-owned scope (`tenant_id` + `user_id`); 404 on miss. |
| `addNote(Order, body, bool $isInternal, $actor): OrderNote` | Creates note with morph `created_by`. |
| `confirmOrder(Order): Order` | **Webhook-driven settlement for 051-payment** (idempotent). Captures the wallet tender (per-line allocation, last line absorbs rounding), confirms coupon redemptions, consumes the gift card + loyalty reservation, confirms inventory reservations, then transitions `pending → confirmed` + `payment_status = paid` with a `system`-attributed history row ("Payment confirmed via webhook.") and dispatches `OrderConfirmed`. Past-`pending` orders short-circuit. |
| `failOrder(Order, reason): Order` | **Webhook-driven failure for 051-payment.** Releases gift card + loyalty, then `handleCancellation()` (full cancellation side effects, including `OrderCancelled`), and sets `payment_status = failed`. `status` itself is left untouched; the `OrderFailed` event class exists but is **not dispatched** by this module. |
| `export(array $filters): string` | Returns a job id for the tenant export. **Stub** — generates a UUID and logs the requested filters; no queued job is dispatched and no file is produced yet. Declared on `OrderServiceInterface`. |

**Cancellation side effects** (`handleCancellation`, shared by `updateStatus(cancelled)`
and `failOrder`): release every inventory reservation referencing the order (swallowing
`ReservationNotActiveException` and inventory errors), release coupon redemptions
(idempotent), release the loyalty reservation and wallet tender (idempotent, tolerated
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

### Vendor — `/api/vendor/v1/`  (group: `auth:vendor-api` + `ResolveVendorTenantMiddleware`)

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/orders` | `vendor-api.orders.index` | `vendorPermission:orders.show` |
| GET | `/orders/{id}` | `vendor-api.orders.show` | `vendorPermission:orders.show` |
| PUT | `/orders/{id}/status` | `vendor-api.orders.update-status` | `vendorPermission:orders.update_status` |

No cancel/notes/export on the vendor surface.

### User — `/api/user/v1/`  (group: `auth:user-api`)

| Method | Path | Name | Notes |
|---|---|---|---|
| POST | `/checkout` | `user-api.checkout` | **Requires `Idempotency-Key` header** (422 if missing). 201 fresh / 200 replay. Response: `data = {invoice: InvoiceResource, payment: {status, redirect_url, gateway_reference}|null}`. |

> **`079-multi-vendor-checkout` (2026-09-04): `GET /orders`, `GET /orders/{id}`,
> and `POST /orders/{id}/cancel` are removed.** The buyer has no direct
> Order surface at all — the purchase history and per-vendor order
> breakdown live entirely on `Modules/Invoice`'s user endpoints
> (`GET /invoices`, `GET /invoices/{id}`, `GET /invoices/{id}/pdf`);
> cancellation moved to `POST /invoices/{invoice}/orders/{order}/cancel`
> on the Invoice module, and payment retries to `POST /orders/{order}/pay`
> on the Payment module. See [invoice.md](invoice.md) §10.

### Checkout request fields (`CheckoutRequest`)

`shipping_method_id` (nullable integer), `payment_method` (nullable string ≤ 50 —
gateway provider key, e.g. `cod`), `shipping_address` (required array: `first_name`,
`last_name`, `address_line_1`, `city`, `country` required; `phone`, `address_line_2`,
`state`, `postal_code` optional), `billing_address` (optional, same shape). Totals are
never accepted from the client.

### Query parameters (filters)

`Order` list endpoints accept (via `OrderFilter`): `search`, `status`, `paymentStatus`,
`shippingStatus`, `tenantId`, `userId`, `currencyId`, `couponId`, `amountRange[]`,
`dateRange[]`, `vendorId`. The vendor `index` additionally applies `vendorId` (derived
from the JWT, never the query string) so the listing is restricted to orders containing
at least one item owned by that vendor; `tenantId` and `vendorId` are merged **last** so a
caller-supplied query string can never widen the scope.

> `vendorId` exists because a filter key with no matching method on `OrderFilter` is
> silently ignored by EloquentFilter. An earlier implementation passed an `id` key that
> the filter did not implement, so the vendor `index` returned the tenant's entire order
> book. Any new scoping filter must have a corresponding method here.

## 11. Business Rules

- **Server-side totals only.** `CheckoutService::calculateTotals()` recomputes every total
  with bcmath from cart items + cart coupon; client-submitted totals are ignored. Negatives
  are clamped to `0.00`.
- **Allocation invariant.** For a multi-vendor checkout,
  `SUM(orders.grand_total)` equals the cart's grand total **exactly**: proportional
  splits truncate, the last group absorbs the remainder, and overflow/shortfall is
  redistributed across groups with headroom.
- **Immutability.** Totals, item snapshots, and address snapshots never mutate after
  placement. Status transitions explicitly avoid touching money columns
  (`test_update_status_does_not_change_totals` guards this).
- **Idempotency.** `Idempotency-Key` header is **mandatory** on `POST /checkout` (422 if
  absent). Replay of the same key + user + tenant returns the original invoice (HTTP 200)
  without touching the gateway; the unique constraint
  `invoices (tenant_id, user_id, idempotency_key)` prevents duplicate placement under
  concurrent retries.
- **Atomic placement, durable invoice.** Orders + items + addresses + reservations +
  invoice + cart clear are one `DB::transaction`; payment initiation happens **after**
  commit and can never roll placement back.
- **Order number format** (as actually generated by `generateOrderNumbers()`):
  `{tenant_id padded to 3}-{YYYYMM}-{(this-month count + N) padded to 5}`, e.g.
  `001-202609-00042`. (Uses the numeric tenant **id**, not a tenant code; a tenant-code
  lookup is a planned refinement.) Vendor-split orders of one checkout get consecutive
  numbers.
- **Billing optional.** If `billing_address` is omitted, the shipping address is snapshotted
  as the billing address too.
- **Coupon snapshot.** `coupon_id`/`coupon_code`/`coupon_discount` are copied from the cart
  at placement; the coupon redemption is created against the **first** order and released
  on cancellation.
- **Tender breakdown (T022).** `gift_card_total + wallet_total + external_payment_due =
  payable_total`. During the checkout transaction the wallet/gift-card slices attach to
  the **first** vendor group's order only (documented interim limitation); the loyalty
  *discount*, by contrast, is allocated across all groups.
- **Status history is append-only.** `order_status_history` has no `updated_at`
  (`UPDATED_AT = null`); every transition writes exactly one row.
- **Soft refs.** `order_items.variant_id`/`product_id` carry no FK constraint, so deleting a
  product/variant after purchase cannot corrupt the historical snapshot; the frozen
  `order_items.vendor_id` keeps vendor scoping working even then.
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
| Event | `OrderPlaced` | Once per created order at checkout, via `DB::afterCommit` (listeners see committed rows with `invoice_id`) | — |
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
| Cart | `Modules\Cart\App\Contracts\CartServiceInterface` | `validate(Cart)`, `clearAfterCheckout(Cart)` | No — Cart is a hard dependency (constructor-injected) |
| Inventory | `Modules\Inventory\App\Contracts\InventoryServiceInterface` | `reserve()`, `releaseReservation()`, `confirmReservation()` | `confirmOrder`/cancel paths wrap in `try/catch (\Throwable)` and degrade |
| Inventory (errors) | `Modules\Inventory\App\Exceptions\{InsufficientStockException, ReservationNotActiveException}` | thrown / swallowed per case | — |
| Shipping | `Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface` | `getAvailableMethods()` | Yes — `0.00` shipping on `BindingResolutionException` |
| Coupon | `Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface` | `redeem(code, context, orderId)` + release on cancellation | Yes — `try/catch BindingResolutionException` (skips silently) |
| Payment | `Modules\Order\App\Contracts\PaymentInitiatorInterface` *(consumer-owned port; bound by 051-payment)* | `initiate(Invoice, ?provider): PaymentInitiationResult` | Yes — `paymentUnavailable` (503); port throw → `CheckoutPaymentException` (422), invoice + orders kept |
| Invoice | `Modules\Invoice\App\Contracts\InvoiceServiceInterface` | `issueForOrders(orders, userId, idempotencyKey)` | No — resolved lazily via container, but issuance is part of the placement transaction |
| GiftCard / Loyalty / Wallet | `…GiftCardCheckoutInterface`, `…LoyaltyCheckoutInterface`, `…WalletCheckoutInterface` | reserve/attach/consume/release at placement, confirmation, cancellation | Yes — each resolved lazily and individually try/catch'ed |
| Refund | `Modules\Refund\App\Contracts\RefundServiceInterface` | `initiate(order, lines, amount, actor, 'gateway', 'order-cancelled', 'order-cancel:{id}')` on paid-order cancellation | Yes — unbound skips the auto-refund |
| Vendor | `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` | vendor workspace + `tenant_vendors` approval | — |

Also reads: `Tenant`, `User`, `Product` (`ProductVariant` for snapshots + vendor derivation),
`Currency` (FK). Downstream consumers (per [dependency-map.md](../dependency-map.md)):
`Payment`, `Refund`, `Invoice`, `Shipping`, `Tax`, `Commission`, and `Reports`.

## 14. Implementation Status

- [x] Migrations (5 create tables; `invoice_id`, tender breakdown, and `idempotency_key`
      are inline in `create_orders_table`), all with working `down()`
- [x] Models + relations + enum casts + `Filterable` (factories exist for all 5 models; module seeders are empty stubs)
- [x] Services + contracts + bindings (`CheckoutService`, `OrderService`) + checkout DTOs/exceptions
- [x] Form Requests (`CheckoutRequest`, `UpdateOrderStatusRequest` ×2, `AddNoteRequest`) extending `BaseFormRequest`
- [x] Resources per surface (Admin/Tenant/Vendor × Order/OrderItem/OrderAddress + Collection; the User surface uses Invoice's resources)
- [x] Filters (`OrderFilter` + 4 entity filters)
- [x] Routes (admin / tenant / vendor / user) — verified
- [x] ACL configs (`acl.php`, `tenant_acl.php`, `vendor_acl.php`)
- [x] Events dispatched (`OrderPlaced` afterCommit); listeners live in the consuming modules (Webhook, Commission, FlashSale, Invoice, Loyalty, Review, Wallet)
- [x] Tests: 4 feature files, 52 tests (see §15) — `Modules/Order/tests` **is registered in `phpunit.xml`**
- [~] `OrderService::export()` — implemented as a **stub** (returns a UUID job id, logs filters); the real queued job awaits Core's export-jobs infrastructure
- [ ] `OrderDatabaseSeeder` is an empty stub
- [ ] Postman regeneration pending (do **not** regenerate unless requested)

**Implementation notes / deviations**

- **`vendor_id` is both frozen and derived.** Placement freezes `order_items.vendor_id`
  (AUTH-001), while read-time scoping still hops through `order_items.product_id →
  products.vendor_id` (the `OrderItem::product()` relation — not `variant.product`, since
  `variant_id` is a nullable soft ref). All three derivation sites (the Vendor
  controller's `ensureVendorOwnsOrderItems()`, `OrderItemRepository::whereOwnedByVendor()`,
  and `OrderFilter::vendorId()`) use the `product_id` hop.
- **Vendor identity is `auth('vendor-api')->user()->vendor_id`, never `->id()`.** The
  guard resolves a `VendorAdmin`, so `->id()` is the *admin's* PK, not the vendor it
  belongs to. Using it scopes queries to an unrelated vendor whose id coincides. The
  Vendor controller centralizes this in `resolveVendorId()`.
- **Payment is a degrade path**, not a hard dependency (see §8) — the platform runs
  without the Payment module, but a placed checkout then answers 503 with the invoice
  retained.
- **Tender attachment is single-order** (first vendor group only) while the loyalty
  discount is allocated across all groups — documented interim limitation, spec 079
  decision 2026-09-04.
- **Order-number sequencing locks the tenant row**, not the newest order row: a lock on a
  query matching zero rows is a no-op, which is exactly the first-order-of-the-month case
  where two concurrent checkouts would otherwise both compute `-00001` and one would hit
  the `unique(tenant_id, order_number)` constraint.
- **`OrderService::failOrder()` leaves `status` untouched** and surfaces as
  `OrderCancelled` (via `handleCancellation`), not `OrderFailed`; the `OrderFailed` class
  exists only for Wallet's listener.
- **`refunded_total` / `paid_at` are not on `Order::$fillable`** — Refund and Payment own
  those columns and write them with query-builder updates.

## 15. Acceptance Criteria

Tested behavior (covered by `Modules/Order/tests/Feature/`):

- `CheckoutServiceTest` (17 tests) — happy path creates N per-vendor orders under one
  invoice with immutable snapshots, consecutive order numbers, and exact allocation
  (`SUM(grand_total)` = cart total); per-unit cart tax × quantity reproduced on the order;
  proportional coupon split across orders; idempotency replay returns the same invoice
  (`created=false`, gateway hit exactly once); insufficient stock aborts with zero
  orders/items/invoices and an untouched cart; expired and empty carts reject; totals
  immutable after creation; cart fully cleared after checkout; payment port unbound →
  `paymentUnavailable=true` with invoice/orders persisted (and a replay returns the
  original invoice); `payment_method` passed through to `initiate(Invoice, 'cod')`; a
  gateway throw after commit raises `CheckoutPaymentException` carrying the committed
  invoice; coupon redeemed exactly once against the first order; a refused coupon aborts
  with `reason_code` and full rollback including cart lines.
- `OrderStatusTransitionTest` (20 tests) — all allowed transitions succeed; illegal
  transitions throw `InvalidOrderStatusTransitionException` (422); vendor admin cannot
  cancel at `processing` but can at `pending`/`confirmed`; history row written on every
  transition with correct `from`/`to`/`comment`/morph actor; totals unchanged by
  transitions; cancelling a **paid** order triggers the refund initiation with key
  `order-cancel:{id}` after commit; unpaid cancellation never refunds; a refund gateway
  failure never breaks cancellation.
- `VendorOrderScopingTest` (7 tests) — cross-vendor access to an order with no owned items throws
  `ModelNotFoundException` (→ **404**); own-vendor access succeeds;
  `OrderItemRepository::whereOwnedByVendor()` filters correctly per vendor; vendor
  `OrderResource`/`OrderItemResource`/`OrderAddressResource` structurally contain no
  email/phone keys; `resolveVendorId()` returns the owning `vendor_id`, not the
  `VendorAdmin` PK, under a fixture that deliberately makes the two differ; the vendor
  `index` excludes orders containing none of the vendor's items; a caller-supplied
  `vendorId`/`tenantId` query string cannot widen the vendor's scope.
- `OrderControllerTest` (8 tests) — all guarded surfaces return 401 unauthenticated;
  checkout without `Idempotency-Key` → 422 `errors.idempotency_key`; `payment_method` > 50
  chars → 422; fresh checkout → 201 with `data.invoice` + `data.payment`, replay → 200
  same invoice id without re-calling the gateway; 503 with `errors.invoice_id` when the
  port is unbound (invoice + order persist); 422 with `errors.invoice_id` when initiation
  throws; expired cart → 422 with no invoice persisted.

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
  degrade/`FeatureUnavailableException` pattern and Shipping's
  `ensureVendorOwnsOrderItems` vendor-scoping pattern.

## Tenancy Ownership (Feature 077)

Orders, items, addresses, status history, and notes are immutable `T-FIN` records.
