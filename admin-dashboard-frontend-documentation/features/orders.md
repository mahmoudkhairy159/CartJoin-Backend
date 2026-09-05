# Orders — Commerce oversight

> **Status: implemented.** Rev 1 of this file was written from backend source *before* the screens
> existed. Rev 2 kept that contract analysis intact and added [Implementation](#implementation),
> recording what was actually built and where rev 1 was wrong.
>
> **Rev 3 (2026-09-04, backend spec `079-multi-vendor-checkout`).** The backend order surface
> moved under this feature's feet in four ways, all verified against source on 2026-09-04:
> the response now embeds the **umbrella invoice** (`invoice_id` on every row, `invoice_number`
> when loaded), the detail response embeds the order's **`payments[]` money trail** and a
> **`currency` object**, and the long-missing `order_status_history` migration **now exists**
> (**ORDER-OPEN-1 resolved** — see [Constraint 13](#verified-contract-constraints)). The route
> inventory is unchanged: still exactly two read-only `GET` endpoints.
>
> **Rev 3.1 (2026-09-05).** Checkout orchestration moved out of `Modules/Order`
> into `Modules/Invoice` — a checkout now issues one umbrella invoice and creates
> its N vendor-split child orders. **Nothing on this admin surface changes:**
> `Modules/Order/routes/admin-api.php` still declares the same two `GET`
> endpoints and the response shapes described below are unaffected; only the
> writer of those order rows moved. `POST /api/user/v1/checkout` (buyer guard,
> out of scope here) also keeps its URI, route name, body and responses — see
> `features/invoices.md`. One out-of-scope change worth knowing if you also read
> the vendor guard: `GET /api/vendor/v1/orders[/{id}]` now returns only the
> calling vendor's own `items[]` on a multi-vendor order.
>
> **Rev 3.2 (2026-09-05, backend `orders.vendor_id`).** The `orders` table gained a
> `vendor_id` column (nullable FK → `vendors`, `nullOnDelete`, index `(tenant_id, vendor_id)`),
> stamped by checkout from the vendor group — `NULL` means the order holds tenant/platform-owned
> products. Three admin-surface consequences: (1) `OrderResource` now serialises **`vendor_id`**
> and an embedded **`vendor {id, name, slug}`** object on both list and show (`vendor` is
> eager-loaded on both endpoints); (2) the list accepts a **`vendor_id`** query param
> (`OrderFilter::vendorId()` now matches `orders.vendor_id` directly — `vendorId` still works as
> the camelCase alias), which **resolves ORDER-OPEN-7**: the vendor filter and the Vendor →
> Orders tab are now audit-grade, not approximate; (3) the order list gains a **Vendor** column
> and the detail summary a vendor fact, both linking to `/vendors/:id` via `<app-entity-link
> type="vendor">`. Constraint 9 below is retained as history and marked resolved. The vendor
> guard's `GET /api/vendor/v1/orders*` is likewise scoped on `orders.vendor_id` now.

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

## Implementation

### Files

| Concern | File |
| --- | --- |
| Read-only models (no create/update payloads exist) | `src/app/domain/models/order.model.ts` |
| Permission allowlist (one key) | `src/app/features/orders/orders.permissions.ts` |
| Routes — list + detail only | `src/app/features/orders/orders.routes.ts` |
| Filter spec, page-size and sortable-column constants | `src/app/features/orders/models/order-filters.model.ts` |
| Query-param builder | `src/app/features/orders/services/order-query.util.ts` |
| API service | `src/app/features/orders/services/orders-api.service.ts` |
| Columns, filter definitions, chip label maps + variants | `src/app/features/orders/pages/order-list-view.ts` |
| Polymorphic actor FQCN → entity type / label key | `src/app/features/orders/pages/order-actors.ts` |
| List screen | `src/app/features/orders/pages/order-list/` |
| Detail screen | `src/app/features/orders/pages/order-detail/` |
| Shared: `currency_id` → name projection (new) | `src/app/shared/utils/currency-lookup.ts` |

Wired into `app.routes.ts` (`/orders`), `layout/navigation/nav.config.ts` (new **Commerce** group),
`shared/utils/entity-destinations.ts` (`order` destination) and
`features/relationships/related-detail-tabs.ts` (the `orders` related list).

### Decisions taken during implementation

1. **`createCrudRoutes` is not used.** It emits `new` and `:id/edit` and requires `create`/`update`
   permission keys; Orders has neither. `orders.routes.ts` declares the two routes by hand, with no
   `unsavedChangesGuard` anywhere in the feature.
2. **Status labels come from the frontend dictionary, not `*_label`.** Constraint 7 establishes that
   the server labels *are* localized and permits rendering them. They are not rendered anyway, for
   three reasons: the app-wide rule is that generated enums own their copy; switching language would
   otherwise require a refetch to relabel a rendered row; and `from_status`/`to_status` in the
   timeline carry no label companion, so a dictionary is needed regardless — one source beats two.
   Chip **colour** is driven off the raw enum value exactly as Constraint 7 recommends, via
   `orderStatusVariant` / `orderPaymentStatusVariant` / `orderShippingStatusVariant`
   (`status-chip` derives polarity from `0 | 1`, which never matches a string-backed enum, so every
   lifecycle chip would otherwise render neutral).
3. **`per_page` and sort params are never put on the wire** (Constraint 2), not merely hidden from
   the UI. `orderListParams()` omits all three. The pager is given a single-option
   `pageSizeOptions=[15]`, which Material renders as static text rather than a select, so the fixed
   size is stated honestly instead of being silently ignored.
4. **404 *and* 500 both render the not-found state** on the detail screen (Constraint 8), with a
   comment at the branch pointing back here so the 500 arm can be removed once **ORDER-OPEN-2** is
   fixed.
5. **Actor class names are reduced to a basename before mapping** (`order-actors.ts`). The shared
   `auditEntityType()` helper handles the `Str::snake(class_basename())` aliases that *Resource*-
   serialized actors carry; these are unresourced and carry FQCNs, so they need their own mapper.
   It normalises `Modules\Admin\App\Models\Admin`, `Admin` and `admin` to one key, which also makes
   it correct if the backend later enforces a morph map. An unrecognised kind renders
   "Unknown actor #12", never the class name.
6. **The "All tenants" badge is on the list only.** Rev 1 asked for it on both screens; on a single
   order — which belongs to exactly one tenant, named right there in the summary — the badge would
   assert something false. This matches every other detail screen in the app.
7. **`couponId` is a scope-only filter** (**ORDER-OPEN-8**): declared in `ORDER_FILTER_SPEC` so a
   coupon detail page can pin it through `RELATED_LIST_SCOPE`, but absent from `orderFilters()`
   because no `/coupons/list-dropdown` exists to back a picker.
8. **`CurrencyLookup` is new shared infrastructure**, mirroring `TenantLookup`: one cached
   `GET /currencies/list-dropdown` per session, resolving `currency_id` on both the list column and
   the detail fact. A cross-tenant list of bare money strings is ambiguous without it. It returns
   `undefined` for a blank name as well as a miss, so the fallback is always `#id`, never an empty
   cell.
   **Rev 3:** 079 made this a fallback rather than the primary source on THIS screen — the order
   payload now embeds a `{id, name, code, symbol}` `currency` object on every row
   (`OrderResource.php:37-42`). Prefer the embedded object here; keep `CurrencyLookup` for the
   oversight screens that still receive bare `currency_id` (refunds do).

### Relationship navigation

`relatedDetailTabs()` gains an **Orders** tab on five parents, each backed by a verified
`OrderFilter` method: Tenant (`tenantId`), Customer (`userId`), Vendor (`vendor_id` — exact on
`orders.vendor_id` since rev 3.2; **ORDER-OPEN-7** resolved), Currency (`currencyId`) and Coupon
(`couponId`). Each tab reuses
`OrderListComponent` unchanged; the component hides whichever filter control the parent scope pins.

`order` is registered in `ENTITY_DESTINATIONS`, so every order reference across the app links to
`/orders/:id` behind `orders.show`. The coupon-redemptions table's previously hard-coded
`[routerLink]="['/orders', id]"` — written against a route that did not yet exist — is now an
`<app-entity-link type="order">` and is therefore permission-gated.

### Not built (and why)

No form, no confirm dialog, no export button, no import, no toggle, no row action menu, no
`unsavedChangesGuard`, no `ConfirmDialog`, no presigned upload. Every one of those would need an
endpoint that the nine-line route file does not declare.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Order/routes/admin-api.php:6-9`

| Operation  | Method | Path           | Permission middleware | Frontend method |
| ---------- | ------ | -------------- | --------------------- | --------------- |
| List orders| `GET`  | `/orders`      | `orders.show`         | `list(query)`   |
| Show order | `GET`  | `/orders/{id}` | `orders.show`         | `show(id)`      |

- **The route file carries no middleware at all** — `Route::prefix('v1')->name('admin-api.')` is
  the whole group (`admin-api.php:6`). Both `auth:admin-api` and `permission:orders.show` are
  applied in the **controller constructor** (`OrderController.php:25-26`,
  `->only(['index','show'])`). There is exactly one permission key for this module —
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

The **list** carries the visible "All tenants" badge required of aggregating oversight screens
(`frontend-implementation-plan.md:450-451`) and persists its `tenantId` selection in the URL query
rather than a store (`frontend-implementation-plan.md:452`). The **detail** screen does not: it
shows exactly one order belonging to exactly one named tenant, so the badge would be false there
(Implementation decision 6).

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
$paginator = $this->orderService->getAll(filters: $filters, with: ['currency', 'user', 'items', 'statusHistory', 'invoice']);
```
(`OrderController.php:34-35`; rev 2 quoted the pre-079 eager-load set — `currency` and `invoice`
joined it in 079.)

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
| `vendor_id` / `vendorId` | ✅ | exact `orders.vendor_id` (rev 3.2, 2026-09-05) — orders owned by that vendor; `NULL`-owned (tenant/platform) orders are excluded. Replaces the mutable `items.product` hop recorded in Constraint 9 (resolved) |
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
  "vendor_id": 12,                     // rev 3.2 — nullable; null = tenant/platform-owned products
  "vendor": { "id": 12, "name": "Nike", "slug": "nike" },   // whenLoaded('vendor') — eager-loaded on BOTH endpoints; null when vendor_id is null
  "order_number": "001-202609-00412",  // {tenantId 3-digit}-{YYYYMM}-{5-digit sequence}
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
  "currency_id": 1,                    // id only — no code, no symbol
  "currency": {                        // whenLoaded('currency') — eager-loaded on BOTH endpoints (079)
    "id": 1, "name": "UAE Dirham", "code": "AED", "symbol": "د.إ"
  },
  "invoice_id": 501,                   // 079: the umbrella invoice — present on EVERY row (never null via checkout)
  "invoice_number": "INV-202609-00501",// whenLoaded('invoice') — eager-loaded on BOTH endpoints (079)
  "placed_at": "2026-08-01T10:04:11.000000Z",   // nullable
  "created_at": "2026-08-01T10:03:58.000000Z",
  "updated_at": "2026-08-02T08:12:40.000000Z",

  // ---- relations: present only when eager-loaded (whenLoaded) ----
  "user": { "id": 118, "name": "Sara N.", "email": "s@example.com", "phone": "+9715…" },
  "items": [ /* OrderItemResource[] */ ],
  "addresses": [ /* OrderAddressResource[] — SHOW ONLY */ ],
  "status_history": [ /* raw OrderStatusHistory models */ ],
  "notes": [ /* raw OrderNote models — SHOW ONLY, and see Constraint 10 */ ],
  "payments": [ /* PaymentResource[] — SHOW ONLY (079 money trail); see the umbrella caveat below */ ]
}
```

Field source: `OrderResource.php:13-65`. Money casts: `Order.php:59-74` (`decimal:2` on all ten).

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

> **Backend `ce6e521b` (2026-09-05) — tender columns are now meaningful on every child order.**
> Checkout splits the buyer's cart-level gift-card / wallet / loyalty authorisations into
> per-order legs proportional to each vendor order's payable remainder (exact to the cent), so
> the identity above holds on **each** order of a multi-vendor invoice. Before this, all three
> tenders landed on the first vendor group's order and its siblings always showed
> `gift_card_total = wallet_total = 0.00`. Nothing changes in the response shape — the panel
> simply stops showing a misleading `0.00` on sibling orders. A vendor order's
> `external_payment_due` is now its true gateway share (the figure commission and settlement
> read), and a refund on a sibling order can restore that order's own store-credit legs.
> Two generated enums gained a terminal `SPLIT = 5` case (`WalletHoldStatus`,
> `LoyaltyReservationStatus`) for the parent hold/reservation that was divided; no admin
> screen renders either enum today.

### What `show` returns that `index` does not

This is the load-bearing difference between the two screens. The eager-load sets are hardcoded in
the controller, not driven by a `?with=` param:

| Relation         | `index` (`OrderController.php:35`)            | `show` (`OrderController.php:50`) | Serialized by |
| ---------------- | --------------------------------------------- | --------------------------------- | ------------- |
| `currency`       | ✅ eager-loaded (079)                          | ✅ eager-loaded (079)              | inline `{id, name, code, symbol}` literal, `OrderResource.php:37-42` |
| `user`           | ✅ eager-loaded                                 | ✅ eager-loaded                    | inline 4-field literal, `OrderResource.php:44-49` |
| `vendor`         | ✅ eager-loaded (rev 3.2)                       | ✅ eager-loaded (rev 3.2)          | inline `{id, name, slug}` literal; `null` for tenant-owned orders |
| `items`          | ✅ eager-loaded                                 | ✅ eager-loaded                    | `OrderItemResource` |
| `statusHistory`  | ✅ eager-loaded                                 | ✅ eager-loaded                    | **none** — raw model (Constraint 4) |
| `invoice`        | ✅ eager-loaded (079)                           | ✅ eager-loaded (079)              | scalar `invoice_number` only, `OrderResource.php:62` |
| `addresses`      | ❌ **absent** → key omitted                     | ✅ eager-loaded                    | `OrderAddressResource` |
| `notes`          | ❌ **absent** → key omitted                     | ✅ eager-loaded                    | **none** — raw model (Constraint 4) |
| `payments`       | ❌ **absent** → key omitted (079)               | ✅ eager-loaded (079)              | `PaymentResource` (`OrderResource.php:57`) |
| `tenant`         | ❌ never                                        | ❌ never                           | — (Constraint 6) |

So `show` adds exactly three things: **`addresses`**, **`notes`**, and the **`payments[]` money
trail**. `invoice_id` + `invoice_number` + the `currency` object are **already on every list
row**. Everything else — including the full `items` array and the full `status_history`
timeline — was already on every list row before 079.

Four consequences for the frontend:

1. The list endpoint is **heavy**. Each of the 15 rows carries its complete line-item array and
   its complete status-history array. Do not render them in the table; do fetch the list with the
   loading interceptor engaged, and expect noticeably larger payloads than other list screens.
2. The detail screen still needs its own `show` call (for `addresses` + `notes` + `payments`) —
   do not attempt to hydrate the detail view from a cached list row.
3. **Rev 2's `CurrencyLookup` shared service is now a fallback, not the primary source** — the
   `currency` object (name/code/symbol) rides on every order row since 079
   (`OrderResource.php:37-42`). Keep the lookup for surfaces that still receive bare
   `currency_id` (refunds still do), but the order screens should prefer the embedded object.
4. **The embedded `payments[]` is NOT the complete money trail for a 079 checkout order.**
   `Order::payments()` is `hasMany(Payment::class, 'order_id')` (`Order.php:132-135`), but an
   umbrella checkout payment is written against the **invoice** — `order_id` is NULL and
   `invoice_id` carries the link. Such a payment therefore does **not** appear in the order's
   embedded array, even though it is what marked the order `paid`. An order detail screen whose
   `payments[]` looks empty while `payment_status` is `paid` is showing an invoice-level
   payment; resolve those via `invoice_id` against the Payments list (`?invoiceId=`) — see
   `payments.md`.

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

Sources: `…_create_order_notes_table.php:50-68`,
`Modules/Order/App/Models/OrderStatusHistory.php:24-41`,
`Modules/Order/App/Models/OrderNote.php:86-98`.

> **Correction history.** Rev 1 cited `…_create_order_status_history_table.php:11-32` here; rev 2
> flagged that the file did not then exist (**ORDER-OPEN-1**) and derived the shape from
> `OrderStatusHistory::$fillable` + `$casts`. As of 2026-09-04 the migration exists
> (`2026_06_20_190300_create_order_status_history_table.php`, Constraint 13), so the shape below
> is again schema-backed — but re-verify the exact columns against the migration before building
> new timeline affordances on it.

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

### `payments[]` — the embedded money trail (show only, 079)

`OrderController::show` eager-loads `payments` and `OrderResource` serialises them through the
**Payment module's own admin `PaymentResource`** (`OrderResource.php:54-57`) — the same
projection `payments.md` documents, so both surfaces agree on the shape:

```jsonc
{ "id": 7001, "order_id": 9001, "payment_intent_id": "pi_…", "provider": "paymob",
  "provider_transaction_id": "…", "amount": "360.20", "currency_id": 1,
  "currency": { "id": 1, "name": "…", "code": "AED", "symbol": "…" },
  "status": "paid", "refunded_amount": "0.00", "paid_at": "…", "refunded_at": null,
  "metadata": { … }, "has_proof": false,
  "order": { "id": 9001, "order_number": "001-202609-00412", "user_id": 118 },
  "created_at": "…", "updated_at": "…" }
```

- `proof_path` is never serialized — only `has_proof` crosses the wire. `metadata` is free-form
  JSON; do not interpret it.
- Money is string-typed as everywhere else.
- **The umbrella caveat applies** (previous section): a 079 checkout payment is written at
  invoice level with `order_id` NULL, so it is absent from this array. Render whatever arrives,
  but treat an empty `payments[]` on a `paid` order as "paid via the umbrella invoice", not as
  data loss — and link `invoice_id` out to the invoice/payments surfaces rather than inventing a
  payment row.

### Cancellation side effects — auto-refund (2026-09-04)

A cancellation (tenant `POST /orders/{id}/cancel` or the buyer's
`POST /invoices/{invoice}/orders/{order}/cancel`) of an order whose
`payment_status` is `paid` or `partial_refund` now **automatically initiates a
refund** of the unrefunded remainder through the Refund module (idempotency key
`order-cancel:{id}`, dispatched after commit — a refund failure is logged and
never blocks the cancellation). On this dashboard that shows up as a new
`pending` / `manual_pending` row on the order's **Refunds** related tab, with
`payment_status` moving to `refunded` / `partial_refund` once it settles. When
the last live child order of an invoice is cancelled the invoice itself flips
to `cancelled` (5). Payment success/failure on the umbrella invoice confirms or
fails **every** child order (inventory, tenders, coupon, commission), so sibling
orders always share the same `payment_status`.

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
   `$perPage` nor `$sortBy` (`OrderController.php:35`), so `BaseService::getAll()`'s defaults win:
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
   column** (`…_create_orders_table.php`). `refunded_total` and `paid_at` are the painful
   omissions: the admin oversight screen cannot show how much of an order has been refunded
   or when it was paid, even though a `payment_status` of `refunded`/`partial_refund` is
   displayed. 079 closed part of this gap — `invoice_id`, `invoice_number`, a `currency` object
   and the `payments[]` trail are now serialised — but those three columns remain invisible.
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
   `OrderController::show()` has **no try/catch and does not extend the project `BaseController`**
   (it extends the bare `App\Http\Controllers\Controller`, `OrderController.php:16, 48-56`). It
   calls `OrderServiceInterface::findOneById()`, which is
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
9. **~~The `vendorId` filter derives ownership through the mutable product row, contradicting the
   snapshot column~~ — RESOLVED (rev 3.2, 2026-09-05).** `OrderFilter::vendorId()` now matches
   the order-level `orders.vendor_id` column stamped at checkout (query param `vendor_id`, alias
   `vendorId`), so the vendor filter and the Vendor → Orders tab are exact. The original finding
   is kept below as history. *Previously:* `OrderFilter::vendorId()` did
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
13. **~~No migration creates the `order_status_history` table~~ — RESOLVED (2026-09-04).**
    Rev 2 flagged **ORDER-OPEN-1** here: the `order_status_history` table had no migration, so a
    freshly migrated database 500'd on both endpoints (the relation is eager-loaded on both).
    The migration now exists — `2026_06_20_190300_create_order_status_history_table.php`
    (`Schema::create('order_status_history', …)` at line 11), sitting between
    `…_create_order_addresses_table.php` and `…_create_order_notes_table.php`. Both endpoints are
    safe on a fresh database and the timeline can be treated as a verified schema rather than
    model-derived intent.
14. **`orders.invoice_id` is the 079 umbrella-invoice link — and it is a bare indexed column,
    deliberately with no FK constraint.** The migration comment states the choice
    (`…_create_orders_table.php:20-27`); the model relation `Order::invoice()` is a plain
    `BelongsTo` (`Order.php:101-104`) and `invoice_id` is fillable but **not cast**. On the wire:
    `invoice_id` is always present on every row (a checkout order always has exactly one parent
    invoice), while `invoice_number` arrives only because both endpoints eager-load `invoice`.
    There is **no `?invoiceId=` filter** on `OrderFilter` — an invoice→orders drill-down must
    filter client-side or go through the invoice resource's own `orders[]` breakdown. `Note:` the
    `payment_status` shown on an order is mirrored from the invoice's payment state by the
    backend (`ConfirmOrderOnPaymentSucceeded` and siblings); the order itself never initiates a
    payment on this surface.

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
| Order list   | loading · error + retry · ready: table (order number, owning tenant — see Constraint 6, customer name from `user`, **vendor** from the embedded `vendor` object linking to `/vendors/:id` — "Tenant-owned" when null (rev 3.2), `status`/`payment_status`/`shipping_status` chips, `grand_total` formatted from the string, `placed_at`) · filtered (`search`, `tenantId`, `status`, `paymentStatus`, `shippingStatus`, `userId`, `currencyId`, `vendor_id`, `amountRange`, `dateRange`) · plain empty ("No orders match these filters" — **never** a "Create order" CTA) · out-of-range page recovery · **no** page-size control and **no** sortable headers (Constraint 2) |
| Order detail | loading · error + retry · not-found (covers both a real 404 and the current 500, Constraint 8) · ready: header (order number + three status chips + umbrella-invoice number link + vendor link from `vendor` — "Tenant-owned" when null, rev 3.2), tender-breakdown panel (the ten money strings), customer panel from `user`, billing/shipping address panels grouped by `addresses[].type`, line-items table from `items[]`, payments panel from `payments[]` (empty on invoice-paid orders — see the umbrella caveat), status timeline from `status_history[]` **sorted client-side**, internal-notes list from `notes[]` · **no action buttons of any kind** |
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

Four spec files, all passing (`npx ng test --watch=false` — 207 files / 1408 tests green):

| File | Covers |
| --- | --- |
| `services/orders-api.service.spec.ts` | Paths and verbs match the route file; every `OrderFilter` key is sent; `per_page`/`sortBy`/`sortDirection` are **never** sent (Constraint 2); ranges serialize as two-element query arrays and malformed ones are dropped; `X-Tenant-ID` is absent from list **and** show; the C1 envelope normalizes via `data.data`, not `items`. |
| `orders.routes.spec.ts` | Exactly `['', ':id']` — no create/edit route; both guarded by `permissionGuard` with `orders.show`; no `canDeactivate` anywhere; every permission comes from the feature allowlist. |
| `pages/order-list/order-list.component.spec.ts` | URL query round-trips into the request; `pageSizeOptions` is `[15]` and the component exposes no sort API at all; no create CTA is rendered; owning-tenant resolves from the cached lookup and falls back to `#id`; the all-tenants badge tracks `tenantId`; filters round-trip through the URL; the units column sums item quantities. Embedded mode: parent scope is forced onto every request and its filter control is hidden. |
| `pages/order-detail/order-detail.component.spec.ts` | Ready/404/**500**/error branches (Constraint 8 — 500 renders not-found); timeline sorted newest-first before render; actor FQCNs map to a friendly label and `Modules\` never appears in the DOM; embedded collections exposed whole with no simulated paging; address lines skip blank parts; currency name resolves with an `#id` fallback; no edit/delete control is rendered. |

Two suite-wide regressions were also repaired, both caused by `ORDER_FILTER_SPEC` joining the
tab-switch reset patch: `tenant-detail.component.spec.ts`'s exhaustive `queryParams` expectation
(which was **already stale on `master`** — it was missing `expired`, `amountRange`, `couponId` and
`currencyId` before this feature existed), and the `ar.json` catalogue parity check, which rejects
an Arabic value identical to its English counterpart.

**Not yet verified:** the screens have not been exercised against a live backend — light/dark,
LTR/RTL and narrow-width visual verification is outstanding. Rev 2 recorded this as blocked on
**ORDER-OPEN-1**; that blocker is gone (the `order_status_history` migration now exists,
Constraint 13), so the remaining work is purely visual QA plus absorbing the 079 response
additions (`currency`, `invoice_id`/`invoice_number`, `payments[]`).

## Known Limitations and Open Questions

Each of these is registered in `frontend-implementation-plan.md` §14.3 as `ORDER-OPEN-1` … `-9`.

- **~~The `order_status_history` table has no migration~~ — ORDER-OPEN-1 RESOLVED (2026-09-04).**
  The migration landed as `2026_06_20_190300_create_order_status_history_table.php`; see
  Constraint 13.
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
- **Vendor attribution is now order-level (rev 3.2).** Since checkout creates one order per
  vendor group, `OrderResource` exposes `vendor_id` + `vendor {id, name, slug}` and the list is
  filterable by `vendor_id`, so the admin screen shows which vendor fulfils each order (Vendor
  column on the list, vendor fact on the detail, Vendor → Orders tab). `order_items.vendor_id` is
  still omitted from `OrderItemResource`, but because every line of an order shares the order's
  vendor that omission no longer hides anything. Constraint 9 is resolved.
- **Umbrella payments are invisible in the embedded `payments[]` (079)** — a checkout payment is
  written at invoice level (`order_id` NULL), so `Order::payments()` never sees it. The detail
  screen's payments panel can look empty on a `paid` order. Until the backend embeds
  invoice-level payments (or serialises them through the invoice relation), the screen should say
  "paid via invoice {invoice_number}" and link out — see Constraint 14 and `payments.md`.
- **No `?invoiceId=` filter** — an invoice→orders drill-down cannot be expressed against this
  endpoint; `OrderFilter` gained nothing in 079. Use the invoice resource's own `orders[]`
  breakdown on the Invoices screen instead.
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

## Reports: profit & refunds (2026-09-04)

Order-book analytics live on `GET /api/admin/v1/reports/{type}` (permission `reports.show`;
snapshot-backed — `{available: false, reason: "not_yet_available"}` until the nightly job has
run for that window). Two `{type}` values were added alongside the existing
`revenue|orders|inventory|coupons|payments|shipping|products|users`, and `revenue` now returns
`{paid_total, refunded_total, net_revenue, payment_count}` (each `products` row also gains
`refunded`). Field definitions: [`documentation/modules/reports.md`](../../documentation/modules/reports.md).
The admin surface aggregates across all tenants; money is always a bcmath **string**.

`GET /reports/refunds` — refunds **created** in the period; `refunded_total` is measured on settlement:

```json
{
  "refund_count": 2,
  "by_status": { "pending": 1, "succeeded": 1 },
  "by_destination": { "original_payment": 2 },
  "refunded_total": "30.00",
  "pending_total": "10.00",
  "credit_note_count": 1,
  "credit_note_total": "30.00"
}
```

`GET /reports/profit` — the period P&L from the ledgers:

```json
{
  "gross_sales": "350.00",
  "refunds": "30.00",
  "net_sales": "320.00",
  "discounts": "10.00",
  "tax_collected": "20.00",
  "shipping_collected": "5.00",
  "commission_earned": "28.50",
  "commission_reversed": "3.00",
  "commission_adjustments": "-3.00",
  "net_commission": "25.50",
  "vendor_payable": "294.50",
  "platform_profit": "25.50",
  "first_party_sales": "50.00",
  "tenant_profit": "75.50",
  "order_count": 3,
  "refund_count": 1
}
```

`by_status` keys are `RefundStatus` names (`pending`, `manual_pending`, `succeeded`, `failed`)
and only statuses present appear — render missing keys as 0, not as an error.
