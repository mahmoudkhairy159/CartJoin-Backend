# Refund Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** **Implemented** (spec `052-refund`, branch `052-refund`) — full
> domain layer shipped: `RefundStatus` int-backed (`1=pending`,
> `2=manual_pending`, `3=succeeded`, `4=failed`), four Eloquent models + filter, concrete `RefundRepository` (no
> repository interface), `RefundServiceInterface` → `RefundService` with
> preview / initiate / process / settle / markSucceeded / markFailed /
> allocation under `lockForUpdate()`, Admin/Tenant/Vendor/User surfaces + ACL,
> and four additive migrations (manual settlement columns, payment+status
> index, `refund_items.tax_amount`, order/order_item refund caches).
>
> **Lazy ports (degrade via `FeatureUnavailableException` or silent skip):**
> `Wallet`, `Commission`, `AuditLog`, and `OrderReturn` — they are not hard
> dependencies of this MVP. Refund webhooks reuse Payment's signature-verified
> pipeline (no second webhook route). Vendor ownership joins
> `order_items.product_id → products.vendor_id` (not `variant_id`).
> Postman regeneration (`T059`) is still pending a human run.
>
> See [Module Status Matrix](../README.md#module-status-matrix) and
> `specs/052-refund/`.

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\Refund` |
| Status | Implemented (`052-refund`) |
| Priority | P1 — required after payment capture |
| Guards | `admin-api`, `tenant-api`, `vendor-api`, `user-api` |
| Route files | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` (CRUD/read surfaces wired) |
| Route prefixes | `/api/{admin,tenant,vendor,user}/v1/refunds` (+ tenant preview/settle nested routes) |
| Spec | `specs/052-refund/` |

## 2. Responsibility

*Planned* scope: control refund requests, approvals, gateway refund attempts,
manual (offline) refund settlement, store-credit refunds, refund status
history, and vendor commission reversal. Refunds would integrate with Payment,
OrderReturn/RMA, Wallet, Settlement/Payout, and AuditLog.

**Today the module owns none of this.** What exists is the storage layer (4
tables) and the `nwidart/modules`-generated scaffold. The rest of this document
describes the design that will be built on top of that scaffold.

> **Planned:** A refund is confirmed by the authority appropriate to the gateway
> that took the money. For an online gateway (Paymob) that authority is a
> signature-verified webhook. For a manual gateway (COD, bank transfer) there is
> no webhook and no API to call — the refund is created `manual_pending`, the
> money moves out-of-band, and a Tenant Admin settles it. *(The
> `manual_pending` status this requires is **not yet present** in the `refunds`
> schema — see § 7 / § Implementation Notes.)*

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities (Planned vs. Actual) |
|---|---|---|---|
| User (buyer) | `auth:user-api` | `/api/user/v1/refunds` | **Actual:** scaffold `apiResource` only — `index`/`show` return Blade views, `store`/`update`/`destroy` are no-ops. *Planned:* request refund (with Return where required), track own refund status. |
| Tenant Admin | `auth:tenant-api` | — | **Actual:** no routes (`tenant-api.php` empty). *Planned:* preview/create/settle/withdraw refunds. |
| Vendor Admin | `auth:vendor-api` | — | **Actual:** no routes (`vendor-api.php` empty). *Planned:* respond to refund requests on own sub-orders. |
| Platform Admin | `auth:admin-api` | — | **Actual:** no routes (`admin-api.php` empty). *Planned:* dispute-driven overrides. |

## 4. Tenant & Vendor Scoping Rules

> **Planned** (none enforced in code today — there is no service/repository
> layer to enforce it):
>
> - `tenant_id` from resolved context only, never the body.
> - Cross-tenant access returns **404, not 403**.
> - Vendor-surface queries dual-scoped: `vendor_id = auth.vendor_id AND
>   tenant_id = current workspace`, with the tenant–vendor link `approved` in
>   `tenant_vendors`.
> - Customer ownership runs through the order (`refunds` has no `user_id`;
>   scope via `order.user_id`).
> - The migrations already carry `tenant_id` FK → `tenants` cascade on every
>   tenant-owned table, so the storage layer is ready for scoping.

## 5. Architecture

> **Planned:** `Controller → ServiceInterface → Service → Repository → Model`,
> following [base-module.md](base-module.md) — `ApiResponseTrait`, Form
> Requests overriding `failedValidation()`, API Resources, EloquentFilter,
> Prettus repositories, interfaces bound in a `RefundServiceProvider::register()`.
>
> **Actual:** the scaffold `User\RefundController extends
> App\Http\Controllers\Controller` returns Blade views and has empty mutation
> methods. `RefundServiceProvider` registers no bindings and has no
> `registerServices()`. This is the stock `nwidart/modules` skeleton, not the
> project's `Controller → Service → Repository → Model` layering.

## 6. Models & Tables

> **No Eloquent models exist.** (`App/Models/` directory is absent.) The four
> tables below are created by the migrations in
> `Modules/Refund/Database/migrations/` and are the only real artefacts of the
> module. Column lists here are verified against those migration files.

| (Planned) Model | Table | tenant_id | vendor_id | Notes |
|---|---|---|---|---|
| `Refund` *(not yet created)* | `refunds` | ✅ FK → `tenants`, cascade | — | `payment_id` nullable (no FK); `order_id` (no FK); `currency_id` FK restrict; `initiated_by` nullableMorphs |
| `RefundItem` *(not yet created)* | `refund_items` | — (via refund) | — | `refund_id` FK cascade; no `tax_amount`, no unique constraint today |
| `RefundEvent` *(not yet created)* | `refund_events` | ✅ FK → `tenants`, cascade | — | `refund_id` FK cascade; append-only |
| `RefundStatusHistory` *(not yet created)* | `refund_status_history` | ✅ FK → `tenants`, cascade | — | `refund_id` FK cascade; `changed_by` nullableMorphs; append-only |

## 7. Enums & State Machines

> **No enum files exist.** (`App/Enums/` directory is absent.) Status today is a
> MySQL `ENUM` column on `refunds` only.

| Column | Backing | Actual values (from migration) |
|---|---|---|
| `refunds.status` | `unsignedTinyInteger` (`RefundStatus`) | `1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed` |

> **Planned:** a PHP `RefundStatus` string-backed enum with the standard helper
> set, and an **additional `manual_pending`** value (for COD/bank-transfer
> refunds that have no gateway to call — see § Implementation Notes). The
> current schema does **not** include `manual_pending`; adopting the planned
> lifecycle requires an `ALTER TABLE` migration first.

### Planned status machine (design intent — not built)

```
                        ┌─(online gateway: webhook confirms)──▶ succeeded
pending ────────────────┤
                        └─(online gateway: webhook reports failure)──▶ failed

pending ──(manual gateway: nothing to call)──▶ manual_pending
manual_pending ──(Tenant Admin settles, money moved out-of-band)──▶ succeeded
manual_pending ──(Tenant Admin withdraws)──▶ failed
```

## 8. Services & Contracts

> **None exist.** There is no `App/Services/`, `App/Contracts/`, or
> `App/Repositories/` directory. `RefundServiceProvider` binds nothing.

> **Planned** bindings and service surface (to be added in a future IMPLEMENT
> spec):
>
> | Interface | Implementation | Purpose |
> |---|---|---|
> | `RefundServiceInterface` | `RefundService` | preview, create, process (gateway dispatch), settle, withdraw |
> | `RefundRepositoryInterface` | `RefundRepository` | per-tenant / per-user / per-vendor scoped queries, headroom aggregates |
>
> The service would call `Modules\Payment\App\Contracts\PaymentGatewayInterface::refund()`
> for online refunds, `Modules\Wallet\...::credit()` for store-credit refunds,
> and write `manual_pending` rows for manual gateways. None of these calls are
> wired today.

## 9. ACL Permissions

> **No ACL config files exist** (`config/acl.php`, `tenant_acl.php`,
> `vendor_acl.php` are all absent; `config/config.php` is the stock
> `['name' => 'Refund']`).

> **Planned** keys (to be defined when the tenant/vendor surfaces are built):
> `refunds.show`, `refunds.create`, `refunds.settle` (tenant);
> `refunds.show` (vendor). The currently registered `user-api` `apiResource`
> route has **no permission middleware** attached.

## 10. API Endpoints

Verified by reading every route file. Only **one** real route is registered;
the rest of the surfaces are empty files.

### User — `/api/user/v1/` (`user-api.php`)

| Method | Path | Name | Middleware | Controller@action |
|---|---|---|---|---|
| GET | `/refunds` | `refund.index` | `auth:user-api` | `User\RefundController@index` → returns `view('refund::index')` |
| GET | `/refunds/{refund}` | `refund.show` | `auth:user-api` | `User\RefundController@show` → returns `view('refund::show')` |
| POST | `/refunds` | `refund.store` | `auth:user-api` | `User\RefundController@store` → **empty body** (no-op) |
| PUT\|PATCH | `/refunds/{refund}` | `refund.update` | `auth:user-api` | `User\RefundController@update` → **empty body** |
| DELETE | `/refunds/{refund}` | `refund.destroy` | `auth:user-api` | `User\RefundController@destroy` → **empty body** |
| GET | `/refunds/create` | `refund.create` | `auth:user-api` | returns `view('refund::create')` |
| GET | `/refunds/{refund}/edit` | `refund.edit` | `auth:user-api` | returns `view('refund::edit')` |

This is the unmodified `nwidart/modules` scaffold (`apiResource` over a
web-style resource controller). It is not API-shaped (returns Blade, empty
mutations) and is **not usable as a refund API**.

### Admin / Tenant / Vendor — `/api/{admin,tenant,vendor}/v1/`

**None.** `admin-api.php`, `tenant-api.php`, `vendor-api.php` are empty.

### Webhook — `/api/webhooks/payments/{gateway}/refund`

> **Planned only.** No such route exists in `Modules/Refund/` or
> `Modules/Payment/routes/webhook.php` (Payment's webhook file registers only
> `POST /webhooks/payments/{provider}`). Listed in
> [api-reference.md](../api-reference.md) as a refund confirmation hook — that
> entry is aspirational and does not correspond to registered code.

> **Planned** endpoint set (none registered today):
> ```
> POST  /api/tenant/v1/orders/{order}/refunds/preview    { items[] } → canonical refundable math, no mutation
> POST  /api/tenant/v1/orders/{order}/refunds            { items[], reason, method: gateway|wallet }
> GET   /api/tenant/v1/refunds
> GET   /api/tenant/v1/refunds/{refund}
> POST  /api/tenant/v1/refunds/{refund}/settle           manual_pending → succeeded
> GET   /api/vendor/v1/refunds                            own order items, current tenant only
> GET   /api/user/v1/orders/{order}/refunds               own refunds, read-only
> POST  /api/webhooks/payments/{gateway}/refund           signed gateway webhook → confirms/fails an online refund
> ```

## 11. Business Rules

> **None enforced in code** (no service/repository/validators exist). The rules
> below are the **Planned** invariants the implementation must establish.

> **Planned:**
>
> - Refund amount cannot exceed captured amount minus all non-failed prior
>   refunds; `pending` and `manual_pending` rows reserve their amount.
> - Payment selection, locking, pro-rata line split, and tax split follow the
>   allocation algorithm below — no surface reimplements it.
> - Vendor admins act only on their own order items under the current tenant.
> - Online gateway refunds are idempotent and webhook-confirmed; manual gateway
>   refunds are `manual_pending` until a Tenant Admin settles them (`settled_by`
>   recorded).
> - Store-credit refunds write a Wallet ledger credit atomically.
> - Refund dispatch and the downstream cascade are deliberately **not** one
>   transaction — once a gateway refund is accepted the money has moved
>   externally and cannot be rolled back locally.
> - All money math uses `bcmath` on `DECIMAL(12,2)`.

## 12. Events, Jobs, Notifications

> **None exist.** No `App/Events/`, `App/Jobs/`, `App/Listeners/`, or
> `App/Notifications/` directories. `EventServiceProvider::$listen = []` with
> auto-discovery on, but there are no event classes to discover.

> **Planned:**
>
> | Type | Name | Trigger |
> |---|---|---|
> | Event | `RefundInitiated` | refund row created |
> | Event | `RefundProcessed` | online webhook confirms success |
> | Event | `RefundSettled` | manual `manual_pending → succeeded` settle |
> | Listener | `CommissionService::reverse()` | on `RefundProcessed`/`RefundSettled` |
> | Listener | `InventoryService::restock()` | when paired with a Return |
> | Job | reconciliation sweeper | retry `pending` refunds that never received webhook confirmation |

## 13. Dependencies

- **Actual (referenced only by the storage layer):** `Tenants` (FK), `Currencies`
  (FK). No PHP-level imports of other modules exist (no service layer to import
  anything).
- **Planned** (to be wired when built): `Payment` (gateway driver
  `PaymentGatewayInterface::refund()`, `payments.refunded_amount` cache update),
  `Order` (order-item balance, `orders.refunded_total`), `Wallet`,
  `Commission`, `Inventory`, `OrderReturn`, `AuditLog`.

## 14. Implementation Status

- [x] Migrations (4 create, all with `down()`) — the only real artefact
- [ ] Models + factories — **no model files exist**
- [ ] Services + contracts + bindings — **none**
- [ ] Form Requests + Resources + Filters — **none**
- [ ] Routes — only scaffold `apiResource` under `user-api`; admin/tenant/vendor empty
- [ ] ACL configs — **none** (no `acl.php` / `tenant_acl.php` / `vendor_acl.php`)
- [ ] Events / jobs / notifications — **none**
- [ ] Tests — **no `Modules/Refund/tests` directory**; **not registered in
      `phpunit.xml`** (must be added when the module is implemented)
- [ ] Postman — refund endpoints in `documentation/postman/` are aspirational;
      regenerate after implementation

## 15. Acceptance Criteria

> **Planned** (none testable today — there is no behaviour to test):
>
> - A tenant admin of tenant A requesting tenant B's refund receives **404**.
> - Refunding more than a payment's remaining headroom fails 422.
> - Concurrent refund requests against the same payment cannot together
>   over-refund it (locked payment set).
> - A COD/bank-transfer refund is created `manual_pending`, reserves headroom
>   immediately, and only reaches `succeeded` via an explicit settle action that
>   records `settled_by`.
> - `SUM(refund_items.amount)` equals the parent `refunds.amount` exactly.
> - A replayed gateway webhook does not double-process a refund.

## 16. Related Docs

- Planning: [planning/07-payment-shipping.md](../planning/07-payment-shipping.md)
  (§ refunds), [planning/14-reviews-returns.md](../planning/14-reviews-returns.md)
- Workflow: [workflows/payment-flow.md](../workflows/payment-flow.md)
- Sibling modules: [payment.md](payment.md) (gateway drivers it will call,
  manual-pending rationale), [return.md](return.md) (RMA pairing),
  [wallet.md](wallet.md), [commission.md](commission.md)

---

## Database Tables (verified against migrations)

### `refunds` — `2026_06_20_220000_create_refunds_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `payment_id` | bigint unsigned | nullable; **no FK** |
| `order_id` | bigint unsigned | **no FK** |
| `provider_refund_id` | varchar | nullable |
| `amount` | **decimal(12,2)** | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `reason` | varchar | nullable |
| `status` | `unsignedTinyInteger` | default `1` (`RefundStatus::PENDING`). Values: `1=pending`, `2=manual_pending`, `3=succeeded`, `4=failed`. |
| `initiated_by_id` | bigint unsigned | nullable (`nullableMorphs`) |
| `initiated_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, order_id)`, `INDEX(payment_id)`.

> **Schema gaps vs. the planned design:** the table has **no** `failure_reason`,
> `settled_at`, or `settled_by_*` columns, and the `status` enum has **no**
> `manual_pending` value. The planned manual-settlement lifecycle (below)
> requires an additive migration adding these before it can be implemented.

---

### `refund_items` — `2026_06_20_220100_create_refund_items_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `order_item_id` | bigint unsigned | **no FK** |
| `quantity` | integer | — |
| `amount` | **decimal(12,2)** | net (no `tax_amount` column today) |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(refund_id)`. **No** unique `(refund_id, order_item_id)`
constraint and **no** `tax_amount` column — both are called for by the planned
allocation/credit-note design and must be added by migration before that design
can ship.

---

### `refund_events` — `2026_06_20_220200_create_refund_events_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `event_type` | varchar | — |
| `payload` | json | nullable |
| `created_at` | timestamp | `useCurrent()`; append-only (**no `updated_at`**) |

Indexes: `INDEX(refund_id)`.

---

### `refund_status_history` — `2026_06_20_220300_create_refund_status_history_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `refund_id` | bigint unsigned | FK → refunds, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_status` | `unsignedTinyInteger` | nullable (`RefundStatus` int) |
| `to_status` | `unsignedTinyInteger` | `RefundStatus` int |
| `comment` | text | nullable |
| `changed_by_id` | bigint unsigned | nullable (`nullableMorphs`) |
| `changed_by_type` | varchar | nullable (`nullableMorphs`) |
| `created_at` | timestamp | `useCurrent()`; append-only |

Indexes: `INDEX(refund_id)`.

---

## Implementation Notes / Deviations

- **This module is scaffold, not implementation.** The earlier narrative in this
  doc (a full `RefundService`, allocation algorithm, manual-pending lifecycle,
  commission reversal) described the *design*, not running code. It has been
  moved into clearly-marked `> Planned:` sections above. Anything not prefixed
  `> Planned:` in this doc is a verified fact about the scaffold/migrations.
- **Namespace drift fixed.** The previous doc opened with
  `Namespace: Modules\Payment\App\Refund` — wrong. The module lives at
  `Modules\Refund` (verified in `module.json` and the `RefundServiceProvider`).
- **`refunds.status` has no `manual_pending`.** The planned COD/bank-transfer
  refund lifecycle depends on a `manual_pending` status that the migration does
  not define. The schema as built only supports the online-gateway path
  (`pending → succeeded | failed`). Adding manual-refund support requires an
  additive `ALTER TABLE` migration extending the enum **and** adding the
  `settled_at` / `settled_by_*` / `failure_reason` columns.
- **`refund_items` is missing the tax split.** No `tax_amount` column exists, so
  the planned "last-line absorbs the rounding remainder so tax is reportable"
  behaviour cannot be retro-fitted onto already-written refund rows — the
  forward-compatible `tax_amount` column must be added by migration before the
  allocation algorithm ships (this is the same point the credit-note / Invoice
  dependency makes).
- **Money is `DECIMAL(12,2)`** on `refunds.amount` and `refund_items.amount`,
  matching Payment's convention (and deviating from the project-wide
  `DECIMAL(10,2)` — see [payment.md](payment.md) § Implementation Notes).
- **No `Modules/Refund/tests` directory and no `phpunit.xml` registration.** A
  future IMPLEMENT spec must add the test directory *and* register the suite in
  `phpunit.xml` (suites are explicit, not auto-discovered).
- **`apiResource` over a web-style controller.** The registered
  `apiResource('refunds', RefundController::class)` exposes `create` and `edit`
  route names that make no sense for an API and whose handlers return Blade —
  this scaffold route will be replaced, not extended, when the real API is built.

---

> ## Planned: Refund Allocation Algorithm (design intent — not built)
>
> A refund request names order lines and an amount; the planned service decides
> which `Payment` rows the money actually comes off. The algorithm runs inside
> one transaction:
>
> 1. **Compute per-line refundable balance** — for each requested `order_item`,
>    `line_total − order_items.refunded_amount`. Lines with no balance are
>    dropped. If the requested total exceeds the sum of balances, reject before
>    any write.
> 2. **Lock the payment set** — select the order's `paid` / `partial_refund`
>    payments `ORDER BY id` with `lockForUpdate()`.
> 3. **Headroom per payment** — `payments.amount − SUM(refunds.amount WHERE
>    status IN (pending, manual_pending, succeeded))`. In-flight refunds are
>    reserved, not ignored.
> 4. **Allocate oldest-payment-first** — walk the locked payments in id order,
>    taking `min(headroom, remaining)` from each, creating one `refunds` header
>    per `(payment)` allocation.
> 5. **Split each allocation across lines** — pro-rata by each line's
>    refundable balance, storing `amount` (net) and `tax_amount` separately per
>    `refund_items` row. The last line absorbs the rounding remainder.
> 6. **Update caches** — `payments.refunded_amount`/`refunded_at`,
>    `order_items.refunded_amount`/`refunded_qty`, `orders.refunded_total`, and
>    the derived `payments.status` / `orders.payment_status`.
>
> All money math uses `bcmath` on `DECIMAL(12,2)`.

---

## Refund — Business Feature Brief (Planned)

### Problem & outcome

Refunds touch money, inventory, commission, and trust simultaneously — ad-hoc
handling guarantees accounting drift. Outcome: refund requests with an approval
workflow, gateway execution via Payment, optional refund-to-wallet, commission
clawback hooks, and immutable allocation records per order line.

### Primary actors & permissions (planned)

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User | `auth:user-api` | Request refund (with return where required), track status | Own orders |
| Tenant Admin | `auth:tenant-api` | Approve/deny, execute, goodwill refunds | Own tenant |
| Vendor Admin | `auth:vendor-api` | Respond to refund requests on own sub-orders | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Dispute-driven overrides | All tenants |

### User stories (MVP, planned)

- As a **buyer**, I want line-level partial refunds, so that one bad item
  doesn't require refunding the order.
- As a **tenant admin**, I want refund method choice (original payment vs.
  store credit).
- As a **tenant admin refunding a COD order**, I want the system to track that
  I owe the customer money even though there's no gateway to call.
- As a **support agent**, I want to see exactly what a refund will pay out
  before I submit it (preview endpoint).
- As a **vendor admin**, I want visibility and a response window on refund
  requests against my sub-orders.

### Risks & edge cases (planned)

Gateway refund succeeds but webhook lost; refunding before capture settles;
wallet refund then wallet account frozen; double-submission of requests (one
open request per line).

### Open decisions

1. Vendor response window length and default action on timeout.
2. Who funds goodwill refunds on vendor lines — tenant, vendor, or split.
3. Whether the `refunds.status` enum is extended with `manual_pending` (the
   planned design requires it) or manual refunds are modelled differently.
