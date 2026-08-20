# Orders — Commerce oversight

## Scope

Platform-admin **read-only cross-tenant oversight** of customer orders: a list of every order in
the platform and a single order detail view. Two endpoints, both `GET`. There is **no create, no
update, no delete, no status transition, no note-add, no cancel, and no export** on the admin
surface — verified by reading the entire route file, which is nine lines long and declares exactly
two `Route::get` calls (`Modules/Order/routes/admin-api.php:6-9`). Do not build an "Update status",
"Cancel order", "Add note", "Refund" or "Export" button on this screen: those actions exist only on
the tenant (`tenant-api.php`) and vendor (`vendor-api.php`) surfaces, which are separate
applications and out of scope (`frontend-implementation-plan.md:283-301`).

This is one of the **cross-tenant oversight** screens described in
`frontend-implementation-plan.md:427-457`: `?tenantId=` is a legitimate list filter
(`frontend-implementation-plan.md:440`), every row must carry an owning-tenant column
(`frontend-implementation-plan.md:454`), `X-Tenant-ID` is **never** sent
(`frontend-implementation-plan.md:443`), and 404 still means "not found"
(`frontend-implementation-plan.md:444`) — although see Constraint 8, where the backend does not
currently honour that last part on `show`.

Built in **Phase 13** (Layer 10: `Order`, `Wallet`, `OrderReturn` —
`frontend-implementation-plan.md:1193-1196`), listed in the feature breakdown as "Orders — 2 —
index, show" (`frontend-implementation-plan.md:936`) and in §6.3's irregularity note as one of the
resources that is **index + show only** (`frontend-implementation-plan.md:547`).

Users: platform operators holding the single permission `orders.show`.

Source: `Modules/Order/routes/admin-api.php`,
`Modules/Order/App/Http/Controllers/Admin/OrderController.php`,
`Modules/Order/App/Http/Resources/Admin/Order/{OrderResource,OrderCollection,OrderItemResource,OrderAddressResource}.php`,
`Modules/Order/App/Models/{Order,OrderItem,OrderAddress,OrderStatusHistory,OrderNote}.php`,
`Modules/Order/App/Enums/{OrderStatus,PaymentStatus,ShippingStatus}.php`,
`Modules/Order/App/Filters/OrderFilter.php`, `Modules/Order/config/acl.php`,
`Modules/Order/Database/migrations/`, `Modules/Order/lang/{en,ar}/app.php`,
`Modules/BaseModule/App/Services/BaseService.php`,
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.
Cross-checked against `documentation/postman/Admin APIs.postman_collection.json`
(folder "Orders (cross-tenant oversight)", 2 requests) and `documentation/modules/order.md:345-350`
— both agree with the code.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Order/routes/admin-api.php:6-9`

| Operation  | Method | Path           | Permission middleware | Frontend method |
| ---------- | ------ | -------------- | --------------------- | --------------- |
| List orders| `GET`  | `/orders`      | `orders.show`         | `list(query)`   |
| Show order | `GET`  | `/orders/{id}` | `orders.show`         | `show(id)`      |

- The permission middleware is applied **group-wide**, not per action:
  `->middleware(['auth:admin-api', 'permission:orders.show'])` on the whole `v1` group
  (`admin-api.php:6`). There is exactly one permission key for this module —
  `orders.show` (`Modules/Order/config/acl.php:11`). There is no `orders.create`,
  `orders.update`, `orders.destroy` or `orders.export` key anywhere in the module's ACL, which is
  independent confirmation that no write surface is planned here.
- `{id}` is a bare integer path segment typed `int $id` on the controller
  (`OrderController.php:39`) — there is **no route-model binding**, so a non-numeric id does not
  produce Laravel's usual binding 404; see Constraint 8.
- No `/list-dropdown`, no `/export`, no `/import`, no `/{id}/notes`, no `/{id}/status` on this
  surface.

## Screens

Sidebar group **Commerce oversight → Orders** (`frontend-implementation-plan.md:270-271`);
group/entry hidden when `orders.show` is not permitted. Routes lazy-loaded; guard failure
redirects to `/forbidden` and never ends the session (`frontend-implementation-plan.md:415-425`).

| Route         | Screen | Route permission | Other guards |
| ------------- | ------ | ---------------- | ------------ |
| `/orders`     | List   | `orders.show`    | —            |
| `/orders/:id` | Detail | `orders.show`    | —            |

**No `/orders/new` and no `/orders/:id/edit` route exists or may be added.** The standard
four-route feature shape from `frontend-implementation-plan.md:661-667` collapses to two here.
Consequently there is no `unsavedChangesGuard` on this feature and no reactive form anywhere in it.

Both screens carry the visible **"All tenants"** badge in the page header required of aggregating
oversight screens (`frontend-implementation-plan.md:450-451`), and the list persists its
`tenantId` selection in the URL query rather than a store (`frontend-implementation-plan.md:452`).

## Models

Read-only models only — there is no `OrderCreatePayload` / `OrderUpdatePayload` because there is no
write endpoint.

- `OrderListRow` / `Order` — **the same TypeScript interface**, because index and show share one
  Resource class (Constraint 3). Model the difference as optional relation fields rather than two
  types.
- `OrderItem`, `OrderAddress` — nested, own Resource classes.
- `OrderStatusHistoryEntry`, `OrderNote` — nested, **no Resource class**; raw Eloquent
  serialization (Constraint 4).
- `OrderListQuery` — filters, see Payload and Response Shapes.

### Enums — all three are STRING-backed

This module is where the string-backed enums live
(`frontend-implementation-plan.md:554` — 110 int-backed vs 20 string-backed, C3). **Do not treat
these as ints and do not compare them numerically.**

| Field             | Generated symbol      | Backing         | Values |
| ----------------- | --------------------- | --------------- | ------ |
| `status`          | `OrderStatus`         | **`string`**    | `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`, `refund_requested`, `refunded` (`Modules/Order/App/Enums/OrderStatus.php:7-16`) |
| `payment_status`  | **`OrderPaymentStatus`** | **`string`** | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund` (`Modules/Order/App/Enums/PaymentStatus.php:7-15`) |
| `shipping_status` | `ShippingStatus`      | **`string`**    | `pending`, `processing`, `shipped`, `delivered`, `returned` (`Modules/Order/App/Enums/ShippingStatus.php:7-13`) |

**`payment_status` is generated as `OrderPaymentStatus`, not `PaymentStatus`.** The bare name
collides with `Modules/Payment`'s own `PaymentStatus`, and the type generator emits every contested
enum name module-prefixed (`OrderPaymentStatus`, `PaymentPaymentStatus`) —
`frontend-implementation-plan.md:858-862`. Importing `PaymentStatus` on this screen will either
fail to resolve or silently bind the wrong enum. `OrderStatus` and `ShippingStatus` are
uncontested and stay bare.

Note the enum value strings use **snake_case** (`refund_requested`, `partial_refund`,
`awaiting_confirmation`, `pending_approval`) while the backend translation keys for the same cases
use **kebab-case** (`order-status.refund-requested`, `payment-status.partial-refund` —
`OrderStatus.php:27`, `PaymentStatus.php:26`). If the frontend i18n dictionary is keyed off the
enum value, the mapping is not a straight passthrough.

## Payload and Response Shapes

### Write payloads

**None.** No request body is ever sent to this feature. Both endpoints are `GET`; there is no
multipart, no JSON body, no `_method` spoof, no presigned upload.

### List query

The controller passes the **entire raw query bag** straight into the filter — there is no
`indexFilters()` whitelist at all:

```php
$filters = $request->query();
$paginator = $this->orderService->getAll(filters: $filters, with: ['user', 'items', 'statusHistory']);
```
(`OrderController.php:27-28`)

That means the set of working filters is exactly the set of public methods on `OrderFilter`, and
nothing is dropped before reaching `filter()`. Verified one-by-one against
`Modules/Order/App/Filters/OrderFilter.php`:

| Query param       | Implemented? | Behavior |
| ----------------- | ------------ | -------- |
| `search`          | ✅ `OrderFilter.php:11-26` | `LIKE` across `order_number`, `coupon_code`, and (via `whereHas`) the customer's `name`/`email`/`phone` and the tenant's translated `name`/`code`. This is a real free-text search — unlike `vendor-documents` (Constraint 4 there), it is **not** dead code. |
| `status`          | ✅ `:28-31`  | exact match on the string enum value |
| `paymentStatus`   | ✅ `:33-36`  | exact match on `payment_status` |
| `shippingStatus`  | ✅ `:38-41`  | exact match on `shipping_status` |
| `tenantId`        | ✅ `:43-46`  | exact `tenant_id` — **the cross-tenant filter required by `frontend-implementation-plan.md:440`** |
| `userId`          | ✅ `:48-51`  | exact `user_id` |
| `currencyId`      | ✅ `:53-56`  | exact `currency_id` |
| `couponId`        | ✅ `:58-61`  | exact `coupon_id` (note: `coupon_id` is **not serialised** in the response — Constraint 5) |
| `vendorId`        | ✅ `:72-79`  | `whereHas('items.product', vendor_id)` — see Constraint 9, it uses the mutable product hop, not the snapshot column |
| `amountRange`     | ✅ `:81-88`  | `whereBetween('grand_total', [a, b])`; **silently no-ops unless the value is an array of exactly 2** |
| `dateRange`       | ✅ `:90-97`  | `whereBetween('created_at', [a, b])`; same 2-element requirement |
| `page`            | ✅ (Laravel) | standard paginator page |
| `per_page`        | ❌ **ignored** | see Constraint 2 — page size is hardcoded to 15 |
| `sortBy` / `sortDirection` | ❌ **ignored** | see Constraint 2 — always `created_at desc, id desc` |

`amountRange`/`dateRange` accept either a positional array (`?dateRange[]=2026-01-01&dateRange[]=2026-02-01`)
or a two-key associative array (`?dateRange[from]=…&dateRange[to]=…` as
`frontend-implementation-plan.md:559` serializes it) — the guard is `count($range) === 2`, and
`whereBetween` consumes the values positionally. Order matters; keys do not. A one-element or
three-element array is silently discarded with no 422.

### List response — `GET /orders`

Envelope per `frontend-implementation-plan.md:463-475` (C1); the collection uses the standard
`data` + `pagination` shape, **not** the `items` outlier (`OrderCollection.php:13-23`).

```jsonc
{
  "success": true,
  "statusCode": 200,
  "message": "Orders retrieved.",              // order::app.orders.list-retrieved, localized
  "data": {
    "data": [ /* OrderResource[] — shape below */ ],
    "pagination": { "total": 412, "per_page": 15, "current_page": 1,
                    "last_page": 28, "from": 1, "to": 15 }
  }
}
```

### Order row / detail — `OrderResource`

One class serves both index and show (Constraint 3). Every field below is present in **both**;
the only difference is which relations are hydrated.

```jsonc
{
  "id": 9001,
  "tenant_id": 4,                      // ← the ONLY owning-tenant signal; no `tenant` object (Constraint 6)
  "user_id": 118,
  "order_number": "ORD-2026-000412",
  "status": "confirmed",               // OrderStatus — STRING
  "status_label": "Confirmed",         // localized via Accept-Language (Constraint 7)
  "payment_status": "paid",            // OrderPaymentStatus — STRING
  "payment_status_label": "Paid",
  "shipping_status": "processing",     // ShippingStatus — STRING
  "shipping_status_label": "Processing",

  // ---- MONEY: every one of these is DECIMAL(*,2) → a STRING in JSON. Never parseFloat. ----
  "subtotal": "420.00",
  "discount_total": "20.00",
  "coupon_discount": "20.00",
  "tax_total": "25.20",
  "shipping_total": "15.00",
  "grand_total": "440.20",
  "payable_total": "440.20",
  "gift_card_total": "50.00",
  "wallet_total": "30.00",
  "external_payment_due": "360.20",
  // ---------------------------------------------------------------------------------------

  "coupon_code": "SUMMER20",           // string|null
  "currency_id": 1,                    // id only — no currency object, no code, no symbol
  "placed_at": "2026-08-01T10:04:11.000000Z",   // nullable
  "created_at": "2026-08-01T10:03:58.000000Z",
  "updated_at": "2026-08-02T08:12:40.000000Z",

  // ---- relations: present only when eager-loaded (whenLoaded) ----
  "user": { "id": 118, "name": "Sara N.", "email": "s@example.com", "phone": "+9715…" },
  "items": [ /* OrderItemResource[] */ ],
  "addresses": [ /* OrderAddressResource[] — SHOW ONLY */ ],
  "status_history": [ /* raw OrderStatusHistory models */ ],
  "notes": [ /* raw OrderNote models — SHOW ONLY, and see Constraint 10 */ ]
}
```

Field source: `OrderResource.php:13-49`. Money casts: `Order.php:59-68` (`decimal:2` on all ten).

**Money fields, named explicitly, all string-typed:** `subtotal`, `discount_total`,
`coupon_discount`, `tax_total`, `shipping_total`, `grand_total`, `payable_total`,
`gift_card_total`, `wallet_total`, `external_payment_due` — plus, on each item,
`unit_price`, `unit_discount`, `tax_amount`, `line_total`. Fourteen money fields total. Per
`frontend-implementation-plan.md:557` these are **string end-to-end**; format for display only,
and if a client-side subtotal check is ever needed use a decimal library, never `parseFloat`.

The tender identity documented in the migration is
`gift_card_total + wallet_total + external_payment_due === payable_total`
(`Modules/Order/Database/migrations/2026_06_20_190000_create_orders_table.php:48-54`) — useful for
a "tender breakdown" panel on the detail screen. `grand_total` keeps its paid-by-customer meaning
and is **not** part of that identity.

### What `show` returns that `index` does not

This is the load-bearing difference between the two screens. The eager-load sets are hardcoded in
the controller, not driven by a `?with=` param:

| Relation         | `index` (`OrderController.php:28`) | `show` (`OrderController.php:41`) | Serialized by |
| ---------------- | ---------------------------------- | --------------------------------- | ------------- |
| `user`           | ✅ eager-loaded                     | ✅ eager-loaded                    | inline 4-field literal, `OrderResource.php:37-42` |
| `items`          | ✅ eager-loaded                     | ✅ eager-loaded                    | `OrderItemResource` |
| `statusHistory`  | ✅ eager-loaded                     | ✅ eager-loaded                    | **none** — raw model (Constraint 4) |
| `addresses`      | ❌ **absent** → key omitted         | ✅ eager-loaded                    | `OrderAddressResource` |
| `notes`          | ❌ **absent** → key omitted         | ✅ eager-loaded                    | **none** — raw model (Constraint 4) |
| `tenant`         | ❌ never                            | ❌ never                           | — (Constraint 6) |

So `show` adds exactly two things: **`addresses`** and **`notes`**. Everything else — including
the full `items` array and the full `status_history` timeline — is **already on every list row**.

Two consequences for the frontend:

1. The list endpoint is **heavy**. Each of the 15 rows carries its complete line-item array and
   its complete status-history array. Do not render them in the table; do fetch the list with the
   loading interceptor engaged, and expect noticeably larger payloads than other list screens.
2. The detail screen still needs its own `show` call (for `addresses` + `notes`) — do not attempt
   to hydrate the detail view from a cached list row.

### `items[]` — `OrderItemResource`

```jsonc
{
  "id": 5501,
  "order_id": 9001,
  "variant_id": 77,           // nullable
  "product_id": 310,          // nullable — soft reference, survives product deletion
  "product_name": "Linen Shirt",   // immutable snapshot captured at placement
  "variant_name": "M / Sand",      // nullable snapshot
  "sku": "LS-M-SAND",              // nullable snapshot
  "unit_price": "140.00",     // money → string
  "unit_discount": "0.00",    // money → string
  "tax_amount": "8.40",       // money → string
  "quantity": 3,              // integer (cast, Modules/Order/App/Models/OrderItem.php:48)
  "line_total": "420.00",     // money → string
  "image_url": "https://…"    // nullable
}
```
(`OrderItemResource.php:13-27`.) The name/sku/price fields are deliberate **snapshots** taken at
order placement (`…_create_order_items_table.php:29-33`) — render them as-is; never re-resolve
them against the current product, and never link `product_id` as if it is guaranteed to still
exist.

**Fields that exist on `order_items` but are NOT serialised:** `tenant_id`, `vendor_id`,
`refunded_amount`, `refunded_qty` (`…_create_order_items_table.php:18-40`). `vendor_id` in
particular is absent, so **the admin order detail cannot show which vendor fulfilled a line item**
even though the column exists — see Known Limitations.

### `addresses[]` — `OrderAddressResource` (show only)

```jsonc
{
  "id": 88, "type": "shipping",       // "billing" | "shipping" — a raw DB string, NOT a PHP enum
  "first_name": "Sara", "last_name": "N.", "phone": "+9715…",
  "address_line_1": "…", "address_line_2": null,
  "city": "Dubai", "state": null, "country": "AE", "postal_code": null
}
```
(`OrderAddressResource.php:13-25`.) `type` is a native DB `enum('billing','shipping')` column with
**no PHP enum class and no cast** (`…_create_order_addresses_table.php:95`;
`Modules/Order/App/Models/OrderAddress.php` declares no cast for it) — so nothing will be emitted
for it by the enum generator. Type it as a hand-written `'billing' | 'shipping'` union in the
feature's own model file and label it from the frontend dictionary. An order typically has two
rows here; group them by `type` on the detail screen. `country` is a free-text string, not an
`Area` FK — do not try to join it to the geo module.

### `status_history[]` and `notes[]` — raw models, no Resource

Both are emitted as `$this->whenLoaded('statusHistory')` / `$this->whenLoaded('notes')` with **no
Resource class wrapping them** (`OrderResource.php:45-46`), so Laravel serialises the whole Eloquent
model. From the migrations and models the shapes are:

```jsonc
// status_history[] — append-only audit trail (created_at only, no updated_at)
{ "id": 41, "order_id": 9001, "tenant_id": 4,
  "from_status": "pending",          // nullable string (raw column, NOT cast to OrderStatus)
  "to_status": "confirmed",          // string (raw column, NOT cast)
  "comment": "Payment captured",     // nullable
  "changed_by_id": 12, "changed_by_type": "Modules\\Admin\\App\\Models\\Admin",   // ⚠ leaks FQCN
  "created_at": "2026-08-01T10:05:00.000000Z" }

// notes[] — show only
{ "id": 9, "order_id": 9001, "tenant_id": 4,
  "body": "Customer asked for evening delivery.",
  "is_internal": 1,                  // tinyint 0|1, NOT cast to bool
  "created_by_id": 3, "created_by_type": "Modules\\TenantAdmin\\App\\Models\\TenantAdmin",
  "created_at": "…", "updated_at": "…" }
```

Sources: `…_create_order_status_history_table.php:11-32`,
`…_create_order_notes_table.php:50-68`, `Modules/Order/App/Models/OrderStatusHistory.php:24-41`,
`Modules/Order/App/Models/OrderNote.php:86-98`.

Practical notes for the timeline component:
- `from_status` / `to_status` are **plain strings**, not enum-cast, and carry **no `*_label`
  companion**. Map them through the same `OrderStatus` label dictionary you use for the header
  chip; treat an unrecognised value defensively rather than crashing.
- `changed_by_type` / `created_by_type` are **PHP fully-qualified class names**. Never render
  them; map to a friendly actor kind (`Admin`, `TenantAdmin`, `User`, `VendorAdmin`) client-side,
  and note the actor's **name is not included** — only the id. There is no way to show "changed by
  Sara" from this payload.
- `is_internal` is `0|1`, per the tinyint boolean convention
  (`frontend-implementation-plan.md:555`); convert at the DTO boundary.
- `status_history` has **no explicit ordering** in the query — it arrives in whatever order the DB
  returns (effectively insertion order via the PK, but not guaranteed). **Sort client-side by
  `created_at` then `id`** before rendering the timeline.

## Validation Rules

**N/A — this feature is read-only.** There are no `FormRequest` classes for the admin surface
(`Modules/Order/App/Http/Requests/Admin/` contains nothing consumed by
`OrderController`, and the controller type-hints a bare `Illuminate\Http\Request` at
`OrderController.php:25`), so no field-level validation, no `failedValidation()` override, and no
422 field-error envelope can be produced by these two endpoints. Query params are **not**
validated either: an unknown filter key, a malformed `dateRange`, or a `status` value outside the
enum all return `200` with a possibly-empty result set rather than a 422 (Constraint 1).

## Verified Contract Constraints

1. **Unknown and malformed filter values fail open, never 422.** `$request->query()` is handed to
   `filter()` unvalidated (`OrderController.php:27`). `tucker-eric/eloquentfilter` silently ignores
   a key with no matching method, so `?foo=bar` is accepted and does nothing.
   `?status=not_a_real_status` reaches `where('status', 'not_a_real_status')` and returns an
   **empty list with `200`**, not a validation error. `?amountRange=5` (scalar, not a 2-array) is
   discarded by the `count() === 2` guard (`OrderFilter.php:83`) and the list comes back
   **unfiltered** — the dangerous case, because the UI will look like the filter applied. Validate
   filter shapes client-side before sending, and never treat an empty result as proof the filter
   was understood.
2. **`per_page`, `sortBy`, and `sortDirection` are ignored — page size is hardcoded to 15 and
   sorting is fixed.** The controller calls `getAll(filters:, with:)` and passes **neither**
   `$perPage` nor `$sortBy` (`OrderController.php:28`), so `BaseService::getAll()`'s defaults win:
   `$perPage = 15`, `$sortBy = null` (`Modules/BaseModule/App/Services/BaseService.php:26-38`).
   With `$sortBy` null, `applySorting()` falls through to `applyDefaultSorting()` →
   `ORDER BY created_at DESC, id DESC`
   (`Modules/BaseModule/App/Repositories/CustomBaseRepository.php:212-221, 244-248`). **Do not
   render a page-size selector and do not render sortable column headers on this table** — both
   would send params the server discards while the UI pretends they took effect. `?page=` works
   normally. Raise this with the backend if operator-controlled sorting is wanted.
3. **List and detail share one Resource class.** `OrderResource` is used by both `index` (via
   `OrderCollection::toArray()`, `OrderCollection.php:14`) and `show`
   (`OrderController.php:44`). There is no `BaseOrderResource`/`OrderResource` split. One
   TypeScript interface covers both; the difference is purely which `whenLoaded` relations are
   populated.
4. **`status_history` and `notes` bypass the Resource layer entirely.** `whenLoaded('statusHistory')`
   and `whenLoaded('notes')` are returned with no Resource wrapper
   (`OrderResource.php:45-46`), unlike `items`/`addresses` which are wrapped
   (`:43-44`). Consequences: (a) these two arrays expose raw DB columns including `tenant_id` and
   the polymorphic `*_type` **PHP class names**; (b) their enum-ish columns are **not cast** and
   carry no `_label`; (c) their shape is coupled to the migration, so a future column addition
   silently changes the payload with no Resource change to review. Type them defensively
   (tolerate unknown extra keys) and never render `*_type` verbatim.
5. **Several columns exist in the database but are not serialised.** On `orders`:
   `coupon_id` (filterable via `?couponId=` but **not returned** — you can filter by it and never
   display it), `refunded_total`, `paid_at`, `idempotency_key`, and the scalar `notes` **text
   column** (`…_create_orders_table.php:39, 46, 65, 75-76`). `refunded_total` and `paid_at` are the
   painful omissions: the admin oversight screen cannot show how much of an order has been refunded
   or when it was paid, even though a `payment_status` of `refunded`/`partial_refund` is displayed.
   Do not invent these fields; flag to backend (Known Limitations).
6. **`tenant` is NOT eager-loaded and NOT serialised — only `tenant_id`.** Neither
   `indexWith` nor `showWith` includes `'tenant'` (`OrderController.php:28, 41`), and
   `OrderResource` emits `'tenant_id' => $this->tenant_id` and nothing else
   (`OrderResource.php:15`). The `tenant()` relation exists on the model (`Order.php:77-80`) and the
   `search` filter even joins through it (`OrderFilter.php:21-24`), so this is an oversight rather
   than a design decision. **This directly blocks the mandatory owning-tenant column**
   (`frontend-implementation-plan.md:454`). Workaround until the backend adds it: resolve
   `tenant_id → name` client-side from the cached `GET /tenants/list-dropdown` collection that
   already backs `<app-tenant-select>` (`frontend-implementation-plan.md:448-449`,
   `:626-628` caching guidance) and render that as the tenant column. Show the raw id as a fallback
   when the lookup misses; never leave the column blank. **Flagged as a backend gap.**
7. **The `*_label` fields ARE localized — unlike most modules.** `status_label`,
   `payment_status_label` and `shipping_status_label` come from the enums' `label()` methods
   (`OrderResource.php:19, 21, 23`), which return `__('order::app.order-status.…')` etc.
   (`OrderStatus.php:20-29`), and both `Modules/Order/lang/en/app.php:26-53` and
   `Modules/Order/lang/ar/app.php:26-53` define the full `en`/`ar` pairs. So these strings honour
   the `Accept-Language` header set by the locale interceptor
   (`frontend-implementation-plan.md:408`). This is the **opposite** of the `vendor-documents` /
   `roles` caveat where `label()` returns English-only text. You may render them directly.
   Recommendation anyway: drive the `status-chip` **colour** off the raw enum value (a stable
   contract) and use `*_label` only as the visible text, so a translation change never breaks
   styling.
8. **`show` on an unknown id currently produces a 500, not the 404 the plan's contract promises.**
   `OrderController::show()` has **no try/catch and does not extend `BaseController`**
   (`OrderController.php:14-16, 39-47`). It calls `OrderServiceInterface::findOneById()`, which is
   `BaseService::findOneById()` — that method throws a **plain `\Exception`** with the message
   `basemodule::app.not-found` when the repository returns null
   (`BaseModule/App/Services/BaseService.php:51-60`), and the repository's `getOneById()` uses
   `->first()`, not `findOrFail()`, so **no `ModelNotFoundException` is ever raised**
   (`CustomBaseRepository.php:60-66`). `bootstrap/app.php:88-157` registers renderers only for
   `TenantNotResolvable|TenantContextMissing`, `AuthenticationException`, `RouteNotFoundException`
   and `WalletException` — **there is no generic `\Exception` → 404 mapping**. A bare `\Exception`
   therefore falls through to Laravel's default handler and is rendered as **HTTP 500** with
   Laravel's own body shape, not the project envelope. This holds for a genuinely nonexistent id.
   **Frontend handling:** treat a `500` from `GET /orders/{id}` as "not found" for UX purposes —
   render the `not-found-state`, not a generic crash screen — while still logging it, and never
   log the operator out. Also note the response body on that path will **not** have
   `{success, statusCode, message}`, so the error interceptor must tolerate a non-envelope body.
   **Flagged as a backend bug** (Known Limitations); once fixed the response becomes a normal 404
   and the same UI branch handles it.
9. **The `vendorId` filter derives ownership through the mutable product row, contradicting the
   snapshot column.** `OrderFilter::vendorId()` does
   `whereHas('items', fn => whereHas('product', fn => where('vendor_id', …)))`
   (`OrderFilter.php:72-79`), but `order_items` carries an immutable `vendor_id` snapshot column
   explicitly annotated *"AUTH-001 — immutable vendor-ownership snapshot captured at order
   placement; do not derive ownership from the current, mutable product row"*
   (`…_create_order_items_table.php:15-19`). So filtering by vendor returns orders based on **who
   owns the product today**, which can differ from who owned it when the order was placed, and
   drops items whose `product_id` no longer resolves. Present `?vendorId=` as an approximate
   operational filter, not an audit-grade one, and do not build vendor-settlement or
   vendor-reconciliation views on top of this endpoint.
10. **`notes` is both a column and a relation on `Order`.** `notes` appears in `$fillable`
    (`Order.php:50`, backing the `text` column at `…_create_orders_table.php:75`) **and** as a
    `hasMany(OrderNote::class)` relation (`Order.php:102-105`). `whenLoaded('notes')` resolves the
    **relation**, so `show` returns the array of `OrderNote` rows and the scalar text column is
    never exposed. `index` omits the key entirely. Type `notes` as `OrderNote[] | undefined` and
    never as a string.
11. **No `X-Tenant-ID` is sent, and the repository deliberately widens to all tenants for this
    guard.** `Order` uses `BelongsToCurrentTenant` (`Order.php:23`), but
    `CustomBaseRepository::applyTenantPredicate()` detects an authenticated `admin-api` guard with
    no resolved tenant context and runs the query through
    `CentralTenantService::withoutTenancy()` with `withoutGlobalScope(ActiveScope::class)`
    (`CustomBaseRepository.php:293-321`). That is what makes cross-tenant oversight work.
    Sending `X-Tenant-ID` is both unnecessary and contrary to
    `frontend-implementation-plan.md:443` — use `?tenantId=` instead.
12. **Gating is UX only, and there is exactly one key.** `orders.show`
    (`Modules/Order/config/acl.php:11`) guards the nav entry, both routes, and nothing else — there
    are no per-action keys to gate individual controls because there are no actions. The server
    re-checks via the group-level `permission:orders.show` middleware
    (`admin-api.php:6`); a hidden nav item is not access control
    (`frontend-implementation-plan.md:377-379`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `401`  | missing/expired JWT on either endpoint; rendered by `bootstrap/app.php:103-123` as `{success:false, message, statusCode:401}` | One refresh + replay, else clear session → `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`) |
| `403`  | admin lacks `orders.show` — raised by `permission:` middleware | Toast "You don't have permission"; **do not log out** (`frontend-implementation-plan.md:419`) |
| `404`  | **Expected by contract but not currently produced on `show`** — see Constraint 8 | Not-found state; never imply the record exists elsewhere |
| `500`  | `show` with an unknown id (Constraint 8); also genuine server errors | Render the not-found state for `GET /orders/{id}`; generic error + retry elsewhere. Body may not be the standard envelope. |
| `5xx` / network | any | Error state with retry (`frontend-implementation-plan.md:423`) |

**Never happens on this feature:** `422` (no FormRequest, no body, no query validation —
Constraint 1); `429` (no throttle middleware on `Modules/Order/routes/admin-api.php`); `413`
(no upload); any write-conflict or state-machine error (no writes). If a `422` ever appears here,
the backend contract changed — treat it as a regression, not a form error.

## Screen States

| Screen       | States |
| ------------ | ------ |
| Order list   | loading · error + retry · ready: table (order number, owning tenant — see Constraint 6, customer name from `user`, `status`/`payment_status`/`shipping_status` chips, `grand_total` formatted from the string, `placed_at`) · filtered (`search`, `tenantId`, `status`, `paymentStatus`, `shippingStatus`, `userId`, `currencyId`, `vendorId`, `amountRange`, `dateRange`) · plain empty ("No orders match these filters" — **never** a "Create order" CTA) · out-of-range page recovery · **no** page-size control and **no** sortable headers (Constraint 2) |
| Order detail | loading · error + retry · not-found (covers both a real 404 and the current 500, Constraint 8) · ready: header (order number + three status chips), tender-breakdown panel (the ten money strings), customer panel from `user`, billing/shipping address panels grouped by `addresses[].type`, line-items table from `items[]`, status timeline from `status_history[]` **sorted client-side**, internal-notes list from `notes[]` · **no action buttons of any kind** |
| Empty nested collections | `addresses` absent on an index row is normal, not an error; `notes: []` on show is common — render "No notes" rather than hiding the panel; `status_history: []` should be rare but must not crash the timeline |

## i18n and RTL

- All UI chrome from `public/i18n/{en,ar}.json`. Server-provided copy for this feature already
  exists in `Modules/Order/lang/{en,ar}/app.php` — `orders.list-retrieved`, `orders.retrieved`
  (`en:5-6` / `ar:5-6`) and `errors.not-found` (`ar:56`); reuse those English/Arabic pairs for
  toast/empty-state copy rather than inventing new strings.
- **Status labels are already localized server-side** (Constraint 7) — `status_label`,
  `payment_status_label`, `shipping_status_label` respect `Accept-Language`. This is the one
  feature group where you may render backend enum labels directly. `from_status`/`to_status` in
  the timeline are **not** labelled and must be mapped through the frontend dictionary.
- Money strings need locale-aware formatting for display (grouping separators, and RTL digit
  handling for `ar`), but the **underlying value must stay the raw string**
  (`frontend-implementation-plan.md:557`). Only `currency_id` is returned — no code or symbol —
  so the currency symbol must be resolved from the cached currencies reference data
  (`frontend-implementation-plan.md:626-628`); do not hardcode one.
- Order numbers, SKUs, emails and phone numbers are LTR tokens: wrap them with the appropriate
  bidi isolation so they do not reorder inside an Arabic sentence.
- The line-items table and the status timeline both need RTL mirroring (timeline rail flips to the
  right); use logical CSS properties. Verify light/dark, LTR/RTL, and narrow-width stacked-card
  presentation per `frontend-implementation-plan.md:1382`.

## Shared Building Blocks

Consumes `data-table` (**without** its sort and page-size affordances — Constraint 2),
`filter-bar`, `status-chip`/`enumLabel` driven by the **generated string-backed** `OrderStatus` /
`OrderPaymentStatus` / `ShippingStatus` (`frontend-implementation-plan.md:843-874`),
`<app-tenant-select>` as the `?tenantId=` filter (`frontend-implementation-plan.md:448-449`),
the "All tenants" page-header badge, `not-found-state`, and the money-formatting pipe/util that
operates on strings.

Does **not** consume: any form control, `unsavedChangesGuard`, `ConfirmDialog`,
`<app-export-button>` (no export endpoint exists — do not add one in either mode),
`image-upload`, or the presigned-upload flow.

New concerns introduced by this feature that later oversight screens (`returns.md`,
`shipments.md`) should reuse:
- a **read-only detail layout** (panels + nested tables, zero actions);
- a **status-timeline** component fed by an unordered, unlabelled, unresourced history array;
- a **tenant-id → tenant-name resolver** built on the cached tenant dropdown, standing in for the
  missing `tenant` object (Constraint 6).

## Verification

- `orders-api.service.spec.ts` should assert: exactly two methods exist (`list`, `show`) and the
  service exposes **no** `store`/`update`/`destroy`/`action`; paths and verbs match
  `Modules/Order/routes/admin-api.php:6-9`; `X-Tenant-ID` is never attached; `per_page`/`sortBy`
  are not sent (Constraint 2); `tenantId` is serialized from the URL query;
  `dateRange`/`amountRange` are only sent as 2-element values; the paginated envelope normalizes
  via `data.data` (not `items`).
- Model/DTO specs should assert: `status`, `payment_status`, `shipping_status` are typed as string
  unions, not numbers; the generated symbol imported for payment status is `OrderPaymentStatus`;
  all fourteen money fields are typed `string`; `notes` is typed `OrderNote[] | undefined`, never
  `string` (Constraint 10).
- List component spec: no sortable headers and no page-size selector are rendered; the
  owning-tenant column resolves from `tenant_id` via the tenant dropdown and falls back to the raw
  id (Constraint 6); an empty result renders an empty state with **no create CTA**.
- Detail component spec: a `500` from `show` renders the not-found state and does not clear the
  session (Constraint 8); `status_history` is sorted by `created_at`/`id` before render;
  `changed_by_type` FQCNs are never rendered; `addresses` are grouped by `type`; a detail fetch is
  issued even when arriving from a list row (list rows lack `addresses`/`notes`).

## Known Limitations and Open Questions

- **No owning-tenant object in the payload (Constraint 6)** — the single most important gap for
  this screen, since a cross-tenant list is meaningless without it
  (`frontend-implementation-plan.md:454`). Ask the backend to add `'tenant'` to both eager-load
  sets and serialise at least `{id, name}` on `OrderResource`. The client-side dropdown lookup is a
  workaround, not a fix: it silently degrades for tenants missing from the dropdown (e.g. inactive
  ones).
- **`show` returns 500 instead of 404 for an unknown id (Constraint 8)** — a real backend bug that
  breaks the platform-wide 404-not-403 anti-enumeration contract
  (`frontend-implementation-plan.md:444`) in the opposite direction (over-disclosure of a server
  fault rather than under-disclosure). Applies to every module whose admin controller calls
  `BaseService::findOneById()` without a `BaseController` try/catch — check `returns.md` and
  `shipments.md` for the same shape.
- **No `per_page`, no sorting (Constraint 2)** — operators reviewing a large order book get 15
  rows per page in fixed reverse-chronological order, with no way to sort by `grand_total` or
  `placed_at`. Worth raising; the repository already supports both
  (`CustomBaseRepository.php:212-242`), only the controller fails to forward them.
- **`refunded_total` and `paid_at` are not serialised (Constraint 5)** — the screen shows a
  `partial_refund` payment status with no way to say how much was refunded, and cannot show the
  payment timestamp. Both columns already exist.
- **No vendor attribution on line items** — `order_items.vendor_id` exists but is omitted from
  `OrderItemResource`, so a marketplace order's per-vendor split is invisible on the admin detail
  screen. Combined with Constraint 9 (the `vendorId` filter using the mutable product hop), vendor
  oversight through this endpoint is weak; direct operators to the vendor-side or commission
  screens for that.
- **`notes` and `status_history` are unresourced (Constraint 4)** — a latent contract-stability
  risk: any future migration on `order_notes`/`order_status_history` changes the API payload with
  no Resource file to review in the diff. Recommend the backend add
  `OrderStatusHistoryResource`/`OrderNoteResource`; until then keep the frontend types tolerant.
- **The `orders` migration uses database-native `enum` columns** for `status`, `payment_status`,
  `shipping_status` (`…_create_orders_table.php:22-31, 56-64, 67-73`) and `order_addresses.type`
  (`…:95`), which contradicts the project's own rule that closed sets are persisted as
  `tinyInteger` (`CLAUDE.md`, Conventions). Not a frontend problem today — the wire format is the
  string either way — but if the backend ever normalises these to ints, **every status field on
  this feature changes backing type**. That is the single highest-impact contract change to watch
  for on this screen; the generated enums would flip from string to int and every comparison would
  break. No compensating control exists client-side.
- **No export** — bulk order review/reporting is not available on this surface at all. If it is
  needed, it belongs behind a new endpoint and a new ACL key; do not attempt to page through
  `/orders` 15 rows at a time to synthesize one.
