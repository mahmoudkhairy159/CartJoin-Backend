# Order Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** `Implemented` — full `Controller → Service → Repository → Model` stack across
> Admin / Tenant / Vendor / User surfaces, with checkout orchestration (idempotent,
> atomic, server-side totals), a guarded status state machine, polymorphic audit history,
> PII-redacted vendor resources, RBAC, and feature tests. See the
> [Module Status Matrix](../README.md#module-status-matrix).
>
> **Caveat (2026-08-03):** Payment initiation is a **degrade path** today —
> `PaymentInitiatorInterface` is a consumer-owned port that 051-payment will bind. While it
> is unbound, checkout still creates the order (`status = pending`, `payment_status = pending`)
> and returns **503 `FeatureUnavailableException`** rather than rolling back. See §8 & §14.
>
> **Update (2026-09-04, spec `079-multi-vendor-checkout`):** checkout no
> longer produces exactly one `Order` per checkout — it groups the cart's
> line items by `vendor_id` and creates **one `Order` per vendor group**
> (a single-vendor cart still produces exactly one order — the N=1 case of
> the same model), all under one umbrella `Invoice` issued in the same
> transaction. `CheckoutService::checkout()` now returns an `Invoice`, not
> an `Order` — see [invoice.md](invoice.md). The buyer's direct Order
> surface (`GET/POST /api/user/v1/orders*`, except `checkout`) was
> **removed**; the buyer's only purchase surface is now `Modules/Invoice`'s
> user endpoints. `orders.invoice_id` (nullable FK → `invoices`) is the new
> parent link; `orders.idempotency_key`'s uniqueness moved to
> `invoices.idempotency_key`.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Order` |
| Status | Implemented |
| Priority | P1 (depends on Cart, Inventory, Coupon, Shipping, Product, Currency) |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` |
| Route files | `routes/admin-api.php`, `routes/tenant-api.php`, `routes/vendor-api.php`, `routes/user-api.php` |
| Route prefixes | `/api/admin/v1/…`, `/api/tenant/v1/…`, `/api/vendor/v1/…`, `/api/user/v1/…` |
| Morph map | `order` → `Modules\Order\App\Models\Order` (registered in `OrderServiceProvider`) |

## 2. Responsibility

Owns the full order lifecycle from checkout placement through delivery and refund. An
**Order is an immutable money snapshot**: once placed, all totals, item prices, addresses,
and applied discounts are frozen in the order record — later adjustments live in the
Refund module, never on the order row. State changes happen **only** through the guarded
state machine in `OrderService::updateStatus()`, and every transition is recorded as an
append-only row in `order_status_history`.

The `CheckoutService` orchestrates the multi-step placement flow that converts a validated
cart into an order + item/address snapshots + inventory reservations, atomically, inside a
single DB transaction.

**Does NOT own:** payments (`Payment`/051), refunds (`Refund`), shipments
(`Shipping`), inventory balances (`Inventory`), coupon redemption state (`Coupon`). Order
**calls** these via interfaces (see §13) and degrades gracefully when a dependency is not
yet bound.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/…` | Read-only cross-tenant oversight (`index`, `show`). No status mutation. |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/…` | List/show own-tenant orders, update status, cancel (incl. past `processing`), add notes, export. |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/…` | List/show only orders containing their own items (dual-scoped), advance fulfillment status forward. May cancel only at `pending`/`confirmed`. |
| User (buyer) | `auth:user-api` | `/api/user/v1/…` | Place order via checkout, list/show own orders, cancel own order (pre-`processing` only). |

There is **no guest/public** surface — every Order route sits behind `auth:*`.

## 4. Tenant & Vendor Scoping Rules

- `tenant_id` is taken from the validated **`X-Tenant-ID` header** at every controller
  (resolved context), never from the request body. The `user-api` and `tenant-api`
  controllers read `(int) $request->header('X-Tenant-ID')`; the vendor surface additionally
  resolves the active tenant workspace through `ResolveVendorTenantMiddleware`.
- Cross-tenant access returns **404, not 403**: `findOneForTenant` / `findOneForUser`
  query with `where('tenant_id', …)` and throw `ModelNotFoundException` on a miss, so a
  wrong-tenant order id is indistinguishable from a nonexistent one.
- **Vendor dual-scope** — vendor ownership is derived (no `vendor_id` column on orders):
  `order_items.product_id → products.vendor_id`. The vendor controller's
  `ensureVendorOwnsOrderItems()` runs a join
  (`order_items ⋈ products on product_id`) filtered by `tenant_id` + `vendor_id`; if the
  vendor owns **no** item in the order it throws `ModelNotFoundException` → **404**. Listing
  applies the same derivation through `OrderFilter::vendorId()`.
- **`vendor_id` comes from `auth('vendor-api')->user()->vendor_id`** — the guard resolves a
  `VendorAdmin`, so `->id()` is the admin's own PK and using it would scope to an unrelated
  vendor. Centralized in the Vendor controller's `resolveVendorId()`.
- **`tenant_vendors` link must be `approved`** for the vendor surface — enforced by
  `ResolveVendorTenantMiddleware` (Vendor module), not re-checked here. It is mounted on the
  `api/vendor` prefix group in `Modules/Order/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`
  (not in `routes/vendor-api.php`), and merges the validated `tenant_id` into the request —
  which is why the controller reads `request()->input('tenant_id')` in preference to the raw
  header.
- Per-tenant uniqueness: `orders.unique(tenant_id, order_number)` and
  `orders.unique(tenant_id, idempotency_key)`.

## 5. Architecture

```
Controller → ServiceInterface → Service → Repository → Model
```

Layering (follows [base-module.md](base-module.md)):

- **Controllers** (`App/Http/Controllers/{Admin,Tenant,Vendor,User}/OrderController.php`)
  use `ApiResponseTrait`, inject `OrderServiceInterface` (and `CheckoutServiceInterface`
  on the user surface), and never touch Models directly. *One intentional deviation:* the
  Vendor controller also injects `OrderItemRepository` to perform the vendor-ownership join
  check (mirrors the Shipping module's pattern).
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
- **Resources** per surface (`App/Http/Resources/{Admin,Tenant,Vendor,User}/Order/`) with
  structural PII redaction on the Vendor surface (see §11).
- **Filters** (`App/Filters/*Filter.php`) via `tucker-eric/eloquentfilter`; each model
  `use Filterable` + `modelFilter()`.

## 6. Models & Tables

| Model | Table | tenant_id | vendor_id | Notes |
|---|---|---|---|---|
| `Order` | `orders` | ✅ FK → `tenants`, cascade | — (derived via items) | enum casts for status/payment/shipping; `idempotency_key`; per-tenant unique `order_number` |
| `OrderItem` | `order_items` | ✅ FK → `tenants`, cascade | — (derived via `product_id`) | immutable snapshot; `variant_id`/`product_id` are **soft refs (no FK)** so snapshot survives product deletion |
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
| `order_number` | varchar | per-tenant unique (see §11 for format) |
| `status` | enum(pending, confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded) | default `pending`; cast to `OrderStatus` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal` | decimal(12,2) | default `0` |
| `discount_total` | decimal(12,2) | default `0` |
| `coupon_id` | bigint unsigned | nullable |
| `coupon_code` | varchar | nullable |
| `coupon_discount` | decimal(12,2) | default `0` |
| `tax_total` | decimal(12,2) | default `0` |
| `shipping_total` | decimal(12,2) | default `0` |
| `grand_total` | decimal(12,2) | default `0` |
| `payment_status` | enum(pending, paid, failed, refunded, partial_refund) | default `pending`; cast to `PaymentStatus` |
| `shipping_status` | enum(pending, processing, shipped, delivered, returned) | default `pending`; cast to `ShippingStatus` |
| `notes` | text | nullable |
| `idempotency_key` | varchar(255) | nullable; added by `2026_08_03_000001_add_idempotency_key_to_orders_table` |
| `placed_at` | timestamp | nullable |
| `created_at` / `updated_at` | timestamp | — |

Uniques: `(tenant_id, order_number)`, `(tenant_id, idempotency_key)` named
`orders_tenant_idempotency_unique`. Indexes: `(tenant_id, status)`, `(tenant_id, user_id)`,
`(tenant_id, payment_status)`, `(tenant_id, shipping_status)`.

> **Columns added downstream (not owned by this module).** `Payment` (spec
> `051`) adds `paid_at`, and `Refund` (spec `052`) adds `refunded_total`; both
> also extend the `payment_status` enum (see §7). Those migrations live in
> `Modules/Payment` and `Modules/Refund` respectively — the modules that
> actually write the columns own them, so Order's own schema and its merged
> implementation stay untouched.

### `order_items`

`id`, `order_id` (FK cascade), `tenant_id` (FK cascade), `variant_id` (nullable, soft ref),
`product_id` (nullable, soft ref), `product_name`, `variant_name` (nullable), `sku`
(nullable), `unit_price`/`unit_discount`/`tax_amount`/`line_total` decimal(12,2),
`quantity` int, `image_url` (nullable), timestamps. Indexes: `order_id`,
`(tenant_id, variant_id)`.

> **Columns added downstream:** `Refund` (spec `052`) adds `refunded_amount`
> decimal(12,2) default `0` and `refunded_qty` int default `0`. These are the
> per-line refund ledger caches that make "how much of this line is still
> refundable" a single read; the authoritative record stays in
> `refund_items`. See [refund.md](refund.md) § Refund Allocation.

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
| `PaymentStatus` | string | `pending`, `paid`, `failed`, `refunded`, `partial_refund` |
| `ShippingStatus` | string | `pending`, `processing`, `shipped`, `delivered`, `returned` |

> **`PaymentStatus` is extended by spec `051`** with `awaiting_confirmation`
> (manual gateway recorded, waiting on COD collection or bank-transfer proof)
> and `pending_approval` (proof uploaded, waiting on a Tenant Admin). Both the
> enum case and the column's enum values are added by `Modules/Payment`'s own
> migration, since Payment is what drives those states. `Order` only reads
> them. Value sets must stay identical to
> [payment.md](payment.md) § Payment Status Reference.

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
| `pending`, `confirmed` | User (own order), Tenant Admin, Platform Admin, **Vendor Admin** |
| `processing` | **Tenant Admin / Platform Admin only** — Vendor Admin gets 422 |
| `shipped`+ | No cancellation (must go through return/refund) |

**Side effects fired inside the transition transaction** (`DB::transaction`):

1. `forceFill(['status' => $to])->save()`.
2. Append an `order_status_history` row (`from`, `to`, `comment`, morph `changed_by`).
3. Dispatch `OrderStatusChanged`.
4. On `confirmed` → dispatch `OrderConfirmed`. On `delivered` → dispatch `OrderDelivered`.
   On `cancelled` → `handleCancellation()` (release inventory reservations, attempt coupon
   release, dispatch `OrderCancelled`).

## 8. Services & Contracts

Bindings (`OrderServiceProvider::registerServices()`):

| Interface | Implementation |
|---|---|
| `Modules\Order\App\Contracts\CheckoutServiceInterface` | `CheckoutService` |
| `Modules\Order\App\Contracts\OrderServiceInterface` | `OrderService` |
| `Modules\Order\App\Contracts\PaymentInitiatorInterface` | **NOT bound here** — consumer-owned port for **051-payment** to bind. While unbound, resolving it throws `BindingResolutionException`, which `CheckoutService::initiatePayment()` wraps as `FeatureUnavailableException`. |
| `Modules\Order\App\DTOs\PaymentInitiationResult` | readonly DTO: `status`, `?redirectUrl`, `?gatewayReference` |

### `CheckoutService::checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Invoice`

> **Return type changed by `079-multi-vendor-checkout`** (was `Order`).
> Checkout now produces N orders under one invoice; the invoice is the
> single object the caller gets back.

Runs the **9-step placement** atomically inside `DB::transaction`:

1. **Idempotency replay** — `lockForUpdate()` lookup on
   `(tenant_id, user_id, idempotency_key)` against **`invoices`** (moved from `orders` —
   see §6/database.md); if found, return the existing invoice (controller then answers
   **200**, vs **201** for a fresh placement).
2. **Cart validation** — `CartServiceInterface::validate($cart)`; throws
   `CheckoutValidationException` with the cart's `issues` if not `ready`.
3. **Address validation** — `shipping_address` required (with required sub-fields);
   `billing_address` optional, falls back to shipping.
4. **Shipping cost** — `ShippingCalculatorServiceInterface::getAvailableMethods()`; matches
   the chosen `shipping_method_id` to its rate. **Degrades to `0.00`** if Shipping is
   unbound/no match. Computed once, cart-wide (not per vendor group).
5. **Server-side cart-wide totals (bcmath)** — recomputes subtotal/discount/tax/shipping/grand
   from cart items + cart coupon; **discards any client-submitted totals**; clamps negatives.
6. **Group by vendor** — `OrderGroupingService::groupByVendor()` partitions cart items by
   `vendor_id` (null-vendor/first-party items form their own group); the cart-wide
   `discount_total`/`shipping_total` are allocated proportionally across groups by each
   group's own subtotal share, with the remainder absorbed by the last group so the
   allocation always sums exactly to the cart-wide totals — `subtotal`/`tax_total` per group
   are exact per-item sums, never a proportional split.
7. **Create one immutable snapshot per group** — `Order` + per-line `OrderItem` (copies
   name/sku/price from the variant/product at placement time) + `OrderAddress` (billing +
   shipping, same payload for every group) + inventory reservation
   (`InventoryServiceInterface::reserve(variantId, qty, $order, tenantId)` per line,
   **inside the same transaction**). Failure on any group aborts everything — no partial
   orders, no dangling reservations. Wallet/GiftCard/Loyalty tender attachment is a
   **deliberate, documented limitation**: it only attaches to the **first** group's order,
   not proportionally across all N (spec 079 decision, 2026-09-04 — redesigning those three
   modules' checkout contracts to be invoice-aware is out of scope for this feature).
8. **Issue the umbrella invoice** — `InvoiceServiceInterface::issueForOrders($orders,
   $userId, $idempotencyKey)` (see [invoice.md](invoice.md)) — one gapless invoice number,
   totals summed verbatim from the N orders, `orders.invoice_id` set on each.
9. **Initiate payment** — `PaymentInitiatorInterface::initiate($invoice)` (signature changed
   from `Order` to `Invoice`). While unbound → `FeatureUnavailableException` (HTTP 503 from
   the controller); **the invoice + orders are kept** (`pending` / `payment_status = pending`)
   — not rolled back.

   > **How the "keep the invoice but signal failure" pair is achieved:**
   > `initiatePayment()` must not throw *inside* `DB::transaction()`, because any
   > exception escaping the closure rolls back everything it is supposed to preserve.
   > It therefore returns `false` on an unbound port, and `checkout()` raises
   > `FeatureUnavailableException` **after** the transaction commits. An
   > **idempotency replay never raises** — the closure returns the existing invoice
   > before step 6 runs — so a client that got a 503 can still retrieve its invoice by
   > replaying the same `Idempotency-Key`.

Throws: `CheckoutValidationException` (422), `FeatureUnavailableException` (503),
`InsufficientStockException` (from Inventory — aborts transaction).

### `OrderService` — key public methods

| Method | Purpose |
|---|---|
| `updateStatus(Order, OrderStatus $to, $actor, ?string $comment): Order` | Guarded transition + history row + events (see §7). Throws `InvalidOrderStatusTransitionException` (422). |
| `listForTenant(int $tenantId, filters, perPage): LengthAwarePaginator` | Tenant-scoped list (merges `tenantId` into filters). |
| `findOneForTenant(int $tenantId, int $id): Order` | Tenant-scoped fetch; `ModelNotFoundException` (404) on miss/wrong tenant. |
| `listForUser(int $userId, int $tenantId, filters, perPage)` / `findOneForUser(...)` | User-owned scope (`tenant_id` + `user_id`); 404 on miss. |
| `addNote(Order, body, bool $isInternal, $actor): OrderNote` | Creates note with morph `created_by`. |
| `confirmOrder(Order): Order` | **Webhook stub for 051-payment** — confirms inventory reservations, sets `status=confirmed` + `payment_status=paid`, writes history, dispatches `OrderConfirmed`. Degrades if Inventory unbound. |
| `failOrder(Order, reason): Order` | **Webhook stub for 051-payment** — releases inventory (via `handleCancellation`), sets `payment_status=failed`. |

| `export(array $filters): string` | Returns a job id for the tenant export. **Stub** — generates a UUID and logs the requested filters; no queued job is dispatched and no file is produced yet. Declared on `OrderServiceInterface`. |

> **`export()` status (corrected 2026-08-03):** an earlier revision of this doc
> claimed `export()` was undefined and that `GET /api/tenant/v1/orders/export`
> would fatal at runtime. That is **not** the case — the method exists on both
> `OrderService` and `OrderServiceInterface`, and the endpoint returns
> `200 {job_id}` today. What is still missing is the *work*: it dispatches no
> queued job and produces no file, pending Core's export-jobs infrastructure
> (`export_jobs` table + `ExportOrdersJob`). Treat the endpoint as reachable
> but inert, not broken. See §14.

## 9. ACL Permissions

Keys from the module's ACL config files (merged into `config('acl')`, `config('tenant-acl')`,
`config('vendor-acl')` by `OrderServiceProvider::registerConfig()`):

| File | Keys |
|---|---|
| `config/acl.php` (admin) | `orders.show` |
| `config/tenant_acl.php` | `orders.show`, `orders.update_status`, `orders.cancel`, `orders.add_note`, `orders.export` |
| `config/vendor_acl.php` | `orders.show`, `orders.update_status` |

Middleware: `permission:<key>` (admin, applied group-wide on the admin route group),
`tenantPermission:<key>` (tenant, per-route), `vendorPermission:<key>` (vendor, per-route).
Vendor routes additionally run `ResolveVendorTenantMiddleware` at the group level. There is
**no** `orders.create`/`orders.destroy` key — orders are created only via checkout, and
removed only via cascade.

## 10. API Endpoints

Verified against the route files (`apiResource` calls expanded). All surface prefixes
include `/v1`.

### Admin — `/api/admin/v1/`  (group middleware: `auth:admin-api` + `permission:orders.show`)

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
| POST | `/checkout` | `user-api.checkout` | **Requires `Idempotency-Key` header** (422 if missing). 201 fresh / 200 replay. Response is now an `InvoiceResource`, not `OrderResource` (spec `079-multi-vendor-checkout`). |

> **`079-multi-vendor-checkout` (2026-09-04): `GET /orders`, `GET /orders/{id}`,
> and `POST /orders/{id}/cancel` are removed.** The buyer has no direct
> Order surface at all — the purchase history and per-vendor order
> breakdown live entirely on `Modules/Invoice`'s user endpoints
> (`GET /invoices`, `GET /invoices/{id}`, `GET /invoices/{id}/pdf`);
> cancellation moved to `POST /invoices/{invoice}/orders/{order}/cancel`
> on the Invoice module. See [invoice.md](invoice.md) §10.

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
- **Immutability.** Totals, item snapshots, and address snapshots never mutate after
  placement. Status transitions explicitly avoid touching money columns
  (`test_update_status_does_not_change_totals` guards this).
- **Idempotency.** `Idempotency-Key` header is **mandatory** on `POST /checkout` (422 if
  absent). Replay of the same key + user + tenant returns the original order (HTTP 200);
  the unique constraint `(tenant_id, idempotency_key)` prevents duplicate placement under
  concurrent retries.
- **Atomic placement.** Order + items + addresses + inventory reservations are created in
  one `DB::transaction`; any step failing (e.g. `InsufficientStockException`) aborts
  everything — no partial order, no dangling reservation.
- **Order number format** (as actually generated by `generateOrderNumber()`):
  `{tenant_id padded to 3}-{YYYYMM}-{(this-month count + 1) padded to 5}`, e.g.
  `001-202608-00042`. (Uses the numeric tenant **id**, not a tenant code; a tenant-code
  lookup is a planned refinement.)
- **Billing optional.** If `billing_address` is omitted, the shipping address is snapshotted
  as the billing address too.
- **Coupon snapshot.** `coupon_id`/`coupon_code`/`coupon_discount` are copied from the cart
  at placement; coupon **release** on cancellation is a degrade path today (see §13).
- **Status history is append-only.** `order_status_history` has no `updated_at`
  (`UPDATED_AT = null`); every transition writes exactly one row.
- **Soft refs.** `order_items.variant_id`/`product_id` carry no FK constraint, so deleting a
  product/variant after purchase cannot corrupt the historical snapshot.
- **Zero-total orders still go through payment.** `createOrder()` sets
  `payment_status = pending` unconditionally, including when `grand_total` is
  `0.00` (fully covered by a 100% coupon, gift card, loyalty redemption, or
  store credit). Such an order is settled by `Payment`'s synthetic
  `system_credit` capture — see [payment.md](payment.md) § Zero-Total
  Settlement — **not** by special-casing the order state machine here. Until
  `051` ships, a zero-total order remains `pending` indefinitely; this is a
  known open gap, not intended behaviour.
- **Corrections go through Refund, never through the order.** A placed order's
  money columns are immutable (see Immutability above); `refunded_total` and
  the per-line `order_items.refunded_amount`/`refunded_qty` are written by
  `Modules/Refund`, and the order's own frozen totals stay as contractual
  history. Reading "what the customer actually kept" means
  `grand_total − refunded_total`, never a mutated `grand_total`.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `OrderPlaced` | *(declared; not currently dispatched in `CheckoutService` — reserved for future wiring)* | — |
| Event | `OrderConfirmed` | Transition into `confirmed` (manual or `confirmOrder` webhook stub) | — |
| Event | `OrderStatusChanged` | Every transition (carries `from`, `to`, `actor`, `comment`) | — |
| Event | `OrderCancelled` | Transition into `cancelled` (carries `reason`) | — |
| Event | `OrderDelivered` | Transition into `delivered` | — |

`EventServiceProvider` has `$listen = []` and `protected static $shouldDiscoverEvents = true`,
but **no listener/notification classes exist yet** in this module — events are dispatched
but currently have no wired listeners. Email/push notifications described in older drafts
are **deferred** until the Notification wiring is added (planned). No queued jobs are
registered by this module (the export job is an unwired stub — see §8/§14). No scheduled
tasks (`registerCommandSchedules()` is empty).

## 13. Dependencies

Upstream (called via interfaces, verified FQCNs):

| Dependency | Contract called | Method | Degrade on unbound? |
|---|---|---|---|
| Cart | `Modules\Cart\App\Contracts\CartServiceInterface` | `validate(Cart): CartValidationResult` | No — Cart is a hard dependency (constructor-injected) |
| Cart (errors) | `Modules\Cart\App\Exceptions\FeatureUnavailableException` | reused as the 503 wrapper for unbound Payment | — |
| Inventory | `Modules\Inventory\App\Contracts\InventoryServiceInterface` | `reserve()`, `releaseReservation()`, `confirmReservation()` | `confirmOrder`/cancel paths wrap in `try/catch (\Throwable)` and degrade |
| Inventory (errors) | `Modules\Inventory\App\Exceptions\{InsufficientStockException, ReservationNotActiveException}` | thrown / swallowed per case | — |
| Shipping | `Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface` | `getAvailableMethods()` | Yes — `0.00` shipping on `BindingResolutionException` |
| Coupon | `Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface` | *(release — intended, not yet fully wired)* | Yes — `try/catch BindingResolutionException` |
| Payment | `Modules\Order\App\Contracts\PaymentInitiatorInterface` *(consumer-owned port; bound by 051-payment)* | `initiate(Order): PaymentInitiationResult` | Yes — `FeatureUnavailableException` (503), order kept pending |
| Vendor | `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` | vendor workspace + `tenant_vendors` approval | — |

Also reads: `Tenant`, `User`, `Product` (`ProductVariant` for snapshots + vendor derivation),
`Currency` (FK). Downstream consumers (per [dependency-map.md](../dependency-map.md)):
`Payment`, `Refund`, `Shipping`, `Tax`, `Commission`, and `Reports`.

## 14. Implementation Status

- [x] Migrations (5 create + 1 alter adding `idempotency_key`), all with working `down()`
- [x] Models + relations + enum casts + `Filterable` (no model factories — tests build orders inline)
- [x] Services + contracts + bindings (`CheckoutService`, `OrderService`)
- [x] Form Requests (`CheckoutRequest`, `UpdateOrderStatusRequest`, `AddNoteRequest`) extending `BaseFormRequest`
- [x] Resources per surface (Admin/Tenant/Vendor/User × Order/OrderItem/OrderAddress + Collection)
- [x] Filters (`OrderFilter` + 4 entity filters)
- [x] Routes (admin / tenant / vendor / user) — verified
- [x] ACL configs (`acl.php`, `tenant_acl.php`, `vendor_acl.php`)
- [~] Events declared and dispatched; **listeners/notifications not yet wired** (auto-discovery on, no listener classes)
- [~] Tests: 4 feature files (see §15) — `Modules/Order/tests` **is registered in `phpunit.xml`**
- [~] `OrderService::export()` — implemented as a **stub** (returns a UUID job id, logs filters); the real queued job awaits Core's export-jobs infrastructure
- [ ] Model factories / `OrderDatabaseSeeder` is an empty stub
- [ ] Postman regeneration pending (do **not** regenerate unless requested)

**Implementation notes / deviations**

- **No `vendor_id` denormalization.** Vendor ownership is derived via
  `order_items.product_id → products.vendor_id` — through the `OrderItem::product()`
  relation, **not** `variant.product`. `variant_id` is a nullable soft ref, so a
  variant-based hop silently drops items whose variant row was deleted even though the
  vendor still owns them. All three derivation sites (the Vendor controller's
  `ensureVendorOwnsOrderItems()`, `OrderItemRepository::whereOwnedByVendor()`, and
  `OrderFilter::vendorId()`) use the `product_id` hop. Parent-order status derivation for
  multi-vendor carts (e.g. `partially_shipped`) is **deferred** — the single-seller case
  treats parent == child status today.
- **Vendor identity is `auth('vendor-api')->user()->vendor_id`, never `->id()`.** The
  guard resolves a `VendorAdmin`, so `->id()` is the *admin's* PK, not the vendor it
  belongs to. Using it scopes queries to an unrelated vendor whose id coincides. The
  Vendor controller centralizes this in `resolveVendorId()`.
- **Payment is a degrade path**, not a hard dependency (see §8). This is intentional so
  Order can ship before 051-payment.
- **Order-number sequencing locks the tenant row**, not the newest order row: a lock on a
  query matching zero rows is a no-op, which is exactly the first-order-of-the-month case
  where two concurrent checkouts would otherwise both compute `-00001` and one would hit
  the `unique(tenant_id, order_number)` constraint.

## 15. Acceptance Criteria

Tested behavior (covered by `Modules/Order/tests/Feature/`):

- `OrderStatusTransitionTest` — all 10 allowed transitions succeed; 4 illegal transitions
  throw `InvalidOrderStatusTransitionException` (422); vendor admin cannot cancel at
  `processing` but can at `pending`/`confirmed`; history row written on every transition
  with correct `from`/`to`/`comment`/morph actor; totals unchanged by transitions.
- `VendorOrderScopingTest` — cross-vendor access to an order with no owned items throws
  `ModelNotFoundException` (→ **404**); own-vendor access succeeds;
  `OrderItemRepository::whereOwnedByVendor()` filters correctly per vendor; vendor
  `OrderResource`/`OrderItemResource`/`OrderAddressResource` structurally contain no
  email/phone keys.
- `CheckoutServiceTest` — happy path creates an order with immutable snapshot; idempotency
  replay returns the same order; insufficient stock aborts with no partial state; totals are
  immutable after creation; payment-unbound raises `FeatureUnavailableException` **and the
  order survives** (`pending`); a payment-unbound replay returns the original order without
  raising; empty cart rejects checkout.
- `OrderControllerTest` — all four surfaces require authentication; a user cannot see another
  user's orders; `POST /checkout` requires the `Idempotency-Key` header.
- `VendorOrderScopingTest` (regression additions) — `resolveVendorId()` returns the owning
  `vendor_id`, not the `VendorAdmin` PK, under a fixture that deliberately makes the two
  differ; the vendor `index` excludes orders containing none of the vendor's items; a
  caller-supplied `vendorId`/`tenantId` query string cannot widen the vendor's scope.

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
- Spec-kit: `specs/050-order/` (if present) — Clarifications are authoritative over stale
  Outcome text; this doc supersedes any conflicting endpoint/enum list there.
- Sibling references: [cart.md](cart.md), [inventory.md](inventory.md),
  [shipping.md](shipping.md) — Order mirrors Cart's degrade/`FeatureUnavailableException`
  pattern and Shipping's `ensureVendorOwnsOrderItems` vendor-scoping pattern.

## Tenancy Ownership (Feature 077)

Orders, items, addresses, status history, and notes are immutable `T-FIN` records.
