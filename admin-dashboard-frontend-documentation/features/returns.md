# Returns — Commerce oversight

## Scope

Platform-admin **read-only cross-tenant oversight** of customer return requests (RMA): a list of
every return in the platform and a single return detail view. Two endpoints, both `GET`. There is
**no create, no update, no delete, no approve, no reject, no receive, no restock, no refund
trigger, and no export** on the admin surface. The route file says so in a comment —
*"Platform Admin has read-only, cross-tenant visibility into returns. Every write path lives on the
tenant surface."* (`Modules/OrderReturn/routes/admin-api.php:6-14`) — and the controller docblock
repeats it: *"a return is a tenant's commercial decision; the platform observes it"*
(`Modules/OrderReturn/App/Http/Controllers/Admin/OrderReturnController.php:16-20`). Verified
against the route file itself: two `Route::get` calls and nothing else (`admin-api.php:16-19`).

**Do not build Approve / Reject / Mark received / Restock / Issue refund buttons on this screen.**
Those transitions exist on the tenant surface (`routes/tenant-api.php`), which is a separate
application and out of scope (`frontend-implementation-plan.md:283-301`). The platform admin can
*read* an approver's identity (`approved_by_type`/`approved_by_id`) but can never *be* one from
this app.

Cross-tenant oversight rules apply (`frontend-implementation-plan.md:427-457`): `?tenantId=` is a
legitimate list filter (`:440`), every row must carry an owning-tenant column (`:454`),
`X-Tenant-ID` is **never** sent (`:443`), and 404 means "not found" (`:444`) — which this module,
unlike `orders.md`, actually implements (Constraint 6).

Built in **Phase 13** (Layer 10: `Order`, `Wallet`, `OrderReturn` —
`frontend-implementation-plan.md:1193-1196`); listed as "Returns — 2 — index, show"
(`frontend-implementation-plan.md:939`) and named in §6.3's "index + show only" note
(`frontend-implementation-plan.md:547`).

Users: platform operators holding the single permission `returns.show`.

Source: `Modules/OrderReturn/routes/admin-api.php`,
`Modules/OrderReturn/App/Http/Controllers/Admin/OrderReturnController.php`,
`Modules/OrderReturn/App/Http/Resources/Admin/OrderReturn/{ReturnRequestResource,ReturnRequestCollection}.php`,
`Modules/OrderReturn/App/Http/Resources/Tenant/OrderReturn/{ReturnItemResource,ReturnShipmentResource,ReturnStatusHistoryResource}.php`
(reused by the admin resource — Constraint 2),
`Modules/OrderReturn/App/Models/{ReturnRequest,ReturnItem,ReturnShipment,ReturnStatusHistory}.php`,
`Modules/OrderReturn/App/Enums/{ReturnStatus,ReturnRefundMethod,ReturnItemCondition,VendorReturnRecommendation}.php`,
`Modules/OrderReturn/App/Filters/ReturnRequestFilter.php`,
`Modules/OrderReturn/App/Services/ReturnService.php`,
`Modules/OrderReturn/App/Repositories/ReturnRequestRepository.php`,
`Modules/OrderReturn/config/acl.php`, `Modules/OrderReturn/Database/migrations/`,
`Modules/OrderReturn/lang/{en,ar}/app.php`.
Cross-checked against `documentation/postman/Admin APIs.postman_collection.json`
(folder "Returns (cross-tenant oversight)", 2 requests) and `documentation/modules/return.md`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/OrderReturn/routes/admin-api.php:16-19` · Controller middleware:
`OrderReturnController.php:28-30`

| Operation   | Method | Path                | Permission middleware | Frontend method |
| ----------- | ------ | ------------------- | --------------------- | --------------- |
| List returns| `GET`  | `/returns`          | `returns.show`        | `list(query)`   |
| Show return | `GET`  | `/returns/{return}` | `returns.show`        | `show(id)`      |

- The permission is enforced **twice**: once group-wide in the route file
  (`->middleware(['auth:admin-api', 'permission:returns.show'])`, `admin-api.php:16`) and again in
  the controller constructor (`$this->middleware('permission:returns.show')->only(['index','show'])`,
  `OrderReturnController.php:30`). Redundant but harmless — a single 403 either way.
- The path parameter is named `{return}`, not `{id}`, and is constrained by
  `->whereNumber('return')` (`admin-api.php:18`). **A non-numeric segment therefore does not reach
  the controller at all — it fails route matching and returns Laravel's route-not-found 404**
  (rendered as the project envelope by `bootstrap/app.php:126-140`). This is stricter and
  better-behaved than `orders.md`, which has no such constraint.
- `returns.show` is the only permission key in the module's admin ACL
  (`Modules/OrderReturn/config/acl.php:11`). There is no `returns.create/update/destroy/approve/
  reject/export` key anywhere — independent confirmation that no admin write surface exists or is
  planned. (Separate `tenant_acl.php` / `vendor_acl.php` keys exist for the other surfaces; they
  are not usable from this app.)
- No `/list-dropdown`, no `/export`, no `/import`, no `/{id}/…` sub-resources on this surface.

## Screens

Sidebar group **Commerce oversight → Returns** (`frontend-implementation-plan.md:270-271`);
group/entry hidden when `returns.show` is not permitted. Lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (`frontend-implementation-plan.md:414-425`).

| Route          | Screen | Route permission | Other guards |
| -------------- | ------ | ---------------- | ------------ |
| `/returns`     | List   | `returns.show`   | —            |
| `/returns/:id` | Detail | `returns.show`   | —            |

**No `/returns/new`, no `/returns/:id/edit`.** The standard four-route shape
(`frontend-implementation-plan.md:661-667`) collapses to two; no `unsavedChangesGuard` and no
reactive form exist in this feature.

Both screens carry the **"All tenants"** page-header badge required of aggregating oversight
screens (`frontend-implementation-plan.md:450-451`); the list persists `tenantId` in the URL query
(`frontend-implementation-plan.md:452`).

## Models

Read-only models only — no create/update payload types, because no write endpoint exists.

- `ReturnRequest` — one interface for both index and show (Constraint 2).
- `ReturnItem`, `ReturnShipment`, `ReturnStatusHistoryEntry` — nested, each with its own Resource
  class (unlike `orders.md`, where history/notes bypass the Resource layer).
- `ReturnListQuery` — filters.

### Enums — all four are INT-backed

Deliberate contrast with `orders.md`, where all three enums are string-backed. **This module's
enums are integers**, and the `status` column is a `unsignedTinyInteger` per the project
convention (`…_create_return_requests_table.php:23-25` — the migration comment says so explicitly).

| Field | Generated symbol | Backing | Values |
| ----- | ---------------- | ------- | ------ |
| `status` | `ReturnStatus` | **`int`** | 1 `PENDING`, 2 `APPROVED`, 3 `REJECTED`, 4 `RECEIVED`, 5 `RESTOCKED`, 6 `REFUNDED`, 7 `EXCHANGED` (`App/Enums/ReturnStatus.php:7-15`) |
| `refund_method` | `ReturnRefundMethod` | **`int`** | 1 `ORIGINAL_PAYMENT`, 2 `STORE_CREDIT`, 3 `EXCHANGE` (`App/Enums/ReturnRefundMethod.php:7-11`) |
| `items[].condition` | `ReturnItemCondition` | **`int`** | 1 `NEW`, 2 `GOOD`, 3 `DAMAGED`, 4 `UNUSABLE` (`App/Enums/ReturnItemCondition.php:7-12`) |
| `items[].vendor_recommendation` | `VendorReturnRecommendation` | **`int`** | 1 `APPROVE`, 2 `REJECT` (`App/Enums/VendorReturnRecommendation.php:13-16`) |

None of these four names collides with another module's enum, so all are emitted **bare** by the
generator (no module prefix) — unlike `OrderPaymentStatus` (`frontend-implementation-plan.md:858-862`).

`vendor_recommendation` is **advisory only** and never moves the parent request's status — the
enum's own docblock states *"Deliberately NOT a status: the Tenant Admin holds the only authority
that moves a ReturnRequest"* (`VendorReturnRecommendation.php:7-12`), and the migration repeats it
(`…_create_return_items_table.php:29-31`). Render it as an advisory badge on the line item, clearly
distinct from the request's `status` chip; an operator must not read "vendor recommends approve"
as "approved".

`status` is the **only** signal of where a return stands. The timestamp fields (`approved_at`,
`rejected_at`, `received_at`, `restocked_at`, `refunded_at`) are the audit stamps that accompany
each transition and are the best source for a compact "when did what happen" summary.

## Payload and Response Shapes

### Write payloads

**None.** Both endpoints are `GET`. No JSON body, no multipart, no `_method` spoof, no upload.

### List query

The controller forwards the raw query bag plus an explicit page size:

```php
$paginator = $this->returnService->listGlobal(
    $request->query(),
    (int) $request->get('per_page', 15),
);
```
(`OrderReturnController.php:35-38`)

There is no `indexFilters()` whitelist, so the working filter set is exactly the public method set
on `ReturnRequestFilter`. Verified one-by-one against
`Modules/OrderReturn/App/Filters/ReturnRequestFilter.php`:

| Query param | Implemented? | Behavior |
| ----------- | ------------ | -------- |
| `search`      | ✅ `:11-18` | `LIKE` across `return_number`, `reason`, `notes` — **local columns only**; it does **not** reach the customer, the order, or the tenant (unlike `OrderFilter::search()`). Searching a customer email or an order number here returns nothing. |
| `status`      | ✅ `:20-23` | exact match on the **int** enum value |
| `tenantId`    | ✅ `:25-28` | exact `tenant_id` — the cross-tenant filter (`frontend-implementation-plan.md:440`) |
| `orderId`     | ✅ `:30-33` | exact `order_id` |
| `userId`      | ✅ `:35-38` | exact `user_id` |
| `refundMethod`| ✅ `:40-43` | exact match on the **int** enum value |
| `dateRange`   | ✅ `:45-52` | `whereBetween('created_at', [a,b])`; **silently no-ops unless the value is an array of exactly 2** |
| `per_page`    | ✅ **honoured** | `$request->get('per_page', 15)`, cast to `int` (`OrderReturnController.php:37`) — see Constraint 4 for the missing bounds check |
| `page`        | ✅ (Laravel) | standard paginator page |
| `sortBy` / `sortDirection` | ❌ **ignored** | fixed `->latest()` — see Constraint 4 |

**No `vendorId` filter exists** on the admin returns list, even though returns carry vendor
recommendations. Do not offer a vendor filter here.

`dateRange` accepts either the positional form (`?dateRange[]=…&dateRange[]=…`) or the two-key form
(`?dateRange[from]=…&dateRange[to]=…`, as `frontend-implementation-plan.md:559` serializes it) —
the guard is `count($dates) === 2` and `whereBetween` consumes values positionally. A one- or
three-element value is discarded with no 422 (Constraint 3).

### List response — `GET /returns`

Standard `data` + `pagination` envelope (`ReturnRequestCollection.php:61-71`), matching
`frontend-implementation-plan.md:463-475` (C1). Not an `items` outlier.

```jsonc
{
  "success": true,
  "statusCode": 200,
  "message": "Returns retrieved.",          // orderreturn::app.returns.list-retrieved, localized
  "data": {
    "data": [ /* ReturnRequestResource[] — index variant, see below */ ],
    "pagination": { "total": 87, "per_page": 15, "current_page": 1,
                    "last_page": 6, "from": 1, "to": 15 }
  }
}
```

### Return row / detail — `ReturnRequestResource`

One class serves both index and show (`ReturnRequestResource.php:17`), with a docblock confirming
the admin shape intentionally matches the tenant shape: *"the difference between the two surfaces
is scope … and write access (none here), not fields"* (`:12-16`).

```jsonc
{
  "id": 3312,
  "tenant_id": 4,                 // ← the ONLY owning-tenant signal; no `tenant` object (Constraint 5)
  "order_id": 9001,               // soft reference, no FK — no `order` object either (Constraint 5)
  "user_id": 118,                 // soft reference — no `user` object either (Constraint 5)
  "return_number": "T4-RTN-202608-0007",
  "status": 2,                    // ReturnStatus — INT
  "status_label": "Approved",     // localized via Accept-Language (Constraint 7)
  "reason": "Item did not fit",   // customer's own words, nullable
  "notes": "…",                   // free text, nullable
  "refund_method": 1,             // ReturnRefundMethod — INT, nullable
  "refund_method_label": "Original payment",
  "approved_by_type": "Modules\\TenantAdmin\\App\\Models\\TenantAdmin",  // ⚠ FQCN, nullable
  "approved_by_id": 3,            // nullable — id only, NO actor name
  "approved_at": "2026-08-05T09:12:00.000000Z",   // nullable
  "rejected_at": null,
  "rejection_reason": null,       // the tenant's words — distinct from `reason`
  "received_at": null,
  "restocked_at": null,
  "refunded_at": null,
  "created_at": "2026-08-04T18:40:11.000000Z",
  "updated_at": "2026-08-05T09:12:00.000000Z",

  // ---- relations: SHOW ONLY (Constraint 1) ----
  "items":          [ /* ReturnItemResource[] */ ],
  "shipments":      [ /* ReturnShipmentResource[] */ ],
  "status_history": [ /* ReturnStatusHistoryResource[] */ ]
}
```

Field source: `ReturnRequestResource.php:21-46`. Casts: `ReturnRequest.php:49-57`.

**Money fields: there are none.** Searched the entire module — no `decimal` column appears in any
of the four `OrderReturn` migrations, and no monetary attribute appears in any admin or tenant
Resource. A return's financial value lives in the `Refund` module
(`ReturnRefundMethod::refundMethodKey()` hands off to `Refund::initiate()` —
`App/Enums/ReturnRefundMethod.php:22-30`) and is **not reachable from this feature's payload**. Do
not render a refund amount column or an "amount refunded" field on this screen; there is no field
to bind it to. See Known Limitations.

Note `rejection_reason` (the tenant's justification) is a **different field** from `reason` (the
customer's stated reason) — the migration calls this out explicitly
(`…_create_return_requests_table.php:39-40`). Label them distinctly in the UI; conflating them is
the obvious mistake.

`exchange_order_id` exists on the table (`…_create_return_requests_table.php:42`) and in
`$fillable` (`ReturnRequest.php:43`) but is **not serialised** by the resource — so an `EXCHANGED`
return cannot be linked to the replacement order from this screen (Known Limitations).

### What `show` returns that `index` does not

This is the load-bearing difference, and it is much sharper here than in `orders.md`:

| Relation | `index` | `show` | Serialized by |
| -------- | ------- | ------ | ------------- |
| `items` | ❌ **never loaded** → key omitted | ✅ `->load(['items', …])` (`OrderReturnController.php:55`) | `ReturnItemResource` |
| `shipments` | ❌ **never loaded** → key omitted | ✅ same | `ReturnShipmentResource` |
| `status_history` | ❌ **never loaded** → key omitted | ✅ same | `ReturnStatusHistoryResource` |
| `tenant` / `order` / `user` | ❌ never | ❌ never | — (Constraint 5) |

`ReturnRequestRepository::listGlobal()` is a bare `ReturnRequest::filter($filters)->latest()->paginate($perPage)`
with **no `with()` at all** (`ReturnRequestRepository.php:134-140`). So every list row is a flat
scalar record: **no nested arrays whatsoever**. `show` then calls `->load([...])` on the found
model (`OrderReturnController.php:55`) to attach all three collections.

Consequences:
1. The list endpoint is **light** (the opposite of `orders.md`, whose list rows carry full item and
   history arrays). A returns table renders fast; do not expect item counts or line details there.
2. The list **cannot** show "how many items are in this return" — there is no `items_count`
   (`withCount` is never used). If a count column is wanted, it needs a backend change.
3. The detail screen must always issue its own `show` call; a cached list row has none of the three
   collections.
4. Type all three as `T[] | undefined`, and treat `undefined` (absent on index) as distinct from
   `[]` (genuinely empty on show).

### `items[]` — `ReturnItemResource` (show only)

```jsonc
{
  "id": 771,
  "order_item_id": 5501,          // soft reference to the order line — no FK, no nested object
  "variant_id": 77,               // nullable
  "quantity_requested": 2,        // integer
  "quantity_received": 0,         // integer
  "condition": 2,                 // ReturnItemCondition — INT
  "condition_label": "Good",
  "restock": true,                // ⚠ a real JSON BOOLEAN, not 0|1 — see Constraint 8
  "vendor_recommendation": 1,     // VendorReturnRecommendation — INT, nullable, ADVISORY ONLY
  "vendor_recommendation_label": "Approve",
  "inspection_notes": "…",        // nullable
  "inspected_at": null,           // nullable
  "restocked_at": null            // nullable — per-line restock stamp
}
```
(`ReturnItemResource.php:17-31`; casts at `ReturnItem.php:38-46`.)

There is **no product name, no SKU, no variant name and no image** on a return line — only
`order_item_id` and `variant_id`. To display what was actually returned the operator must open the
order. Consider linking `order_id` → `/orders/:id` prominently on the detail screen for exactly
this reason (that link is buildable: `orders.md` covers the same admin guard and the same
`orders.show` permission — gate the link with `*appHasPermission="'orders.show'"`).

Restock gating is a **two-gate** rule worth surfacing in the UI: the line's `restock` flag **and**
`ReturnItemCondition::isRestockable()` must both pass (`ReturnItemCondition.php:24-29`). A line with
`restock: true` and `condition: 4 (UNUSABLE)` will never restock. Render both facts together rather
than implying `restock: true` alone means the goods go back on the shelf.

### `shipments[]` — `ReturnShipmentResource` (show only)

```jsonc
{ "id": 22, "carrier": "Aramex", "tracking_number": "123456789",
  "tracking_url": "https://…", "shipped_at": "…", "received_at": null }
```
(`ReturnShipmentResource.php:46-53`.) All six fields nullable except `id`
(`…_create_return_shipments_table.php:16-22`). `tracking_url` is a backend-provided absolute URL —
render it as an external link with `rel="noopener noreferrer"`, and fall back to plain
`tracking_number` text when it is `null`. **This is a *return* shipment (customer → warehouse) and
is a completely different table and module from the outbound `Shipment` documented in
`shipments.md`** — do not share a component or a model type between the two; they have different
fields and different lifecycles.

### `status_history[]` — `ReturnStatusHistoryResource` (show only)

```jsonc
{ "id": 90,
  "from_status": 1, "from_status_label": "Pending",   // ReturnStatus INT, from_status nullable
  "to_status": 2,   "to_status_label": "Approved",
  "comment": "Photos accepted",                        // nullable
  "changed_by_type": "Modules\\TenantAdmin\\App\\Models\\TenantAdmin",  // ⚠ FQCN
  "changed_by_id": 3,                                  // id only — NO actor name
  "created_at": "2026-08-05T09:12:00.000000Z" }
```
(`ReturnStatusHistoryResource.php:73-83`.)

Better than `orders.md`'s equivalent in two ways: it **has a Resource class**, and `from_status` /
`to_status` are **enum-cast with `_label` companions** (`ReturnStatusHistory.php:38-43`,
`ReturnStatusHistoryResource.php:75-78`). `tenant_id` is not leaked here.

Still carries the same two caveats:
- `changed_by_type` is a **PHP fully-qualified class name** — never render it; map to a friendly
  actor kind client-side. The actor's **name is not included**, only the id.
- The relation is loaded with **no explicit ordering** (`OrderReturnController.php:55`), so
  **sort client-side by `created_at` then `id`** before rendering the timeline.

## Validation Rules

**N/A — this feature is read-only.** No `FormRequest` exists for the admin surface; the controller
type-hints a bare `Illuminate\Http\Request` (`OrderReturnController.php:33`) and never validates
it. No field-level validation, no `failedValidation()` override, and no 422 envelope can be produced
by these two endpoints. Query params are not validated either — see Constraints 3 and 4.

## Verified Contract Constraints

1. **`index` eager-loads nothing; `show` eager-loads exactly three relations.**
   `listGlobal()` is `ReturnRequest::filter($filters)->latest()->paginate($perPage)` with no
   `with()` (`ReturnRequestRepository.php:134-140`); `show` calls
   `->load(['items', 'shipments', 'statusHistory'])` (`OrderReturnController.php:55`). Because the
   resource wraps each in `whenLoaded` (`ReturnRequestResource.php:41-43`), the three keys are
   **absent from list rows entirely** — not `[]`, not `null`, but missing. Do not write
   `row.items.length` against a list row.
2. **List and detail share one Resource class**, and it is a straight copy of the tenant one
   (`ReturnRequestResource.php:12-16`). One TypeScript interface covers both. The three nested
   Resource classes are literally imported from the `Tenant` namespace
   (`ReturnRequestResource.php:8-10`) — a backend change made "for the tenant portal" therefore
   changes this admin payload too. Treat those three shapes as shared contract surface.
3. **Unknown or malformed filter values fail open, never 422.** `$request->query()` reaches
   `filter()` unvalidated (`OrderReturnController.php:36`), and `tucker-eric/eloquentfilter`
   silently ignores keys with no matching method — so `?vendorId=5` (which does not exist here) is
   accepted and **does nothing**, returning the full unfiltered list with `200`. `?status=99`
   returns an empty list with `200`, not a validation error. `?dateRange=2026-01-01` (scalar) is
   discarded by the `count() === 2` guard (`ReturnRequestFilter.php:47`) and the list comes back
   **unfiltered** — the dangerous case, because the UI looks like the filter applied. Validate
   filter shapes client-side; never treat an empty result as proof the filter was understood.
4. **`per_page` IS honoured here (unlike `orders.md`) but is unbounded and uncast-safe;
   `sortBy`/`sortDirection` are ignored.** The controller reads
   `(int) $request->get('per_page', 15)` and passes it through
   (`OrderReturnController.php:37`) — so a page-size selector **is** legitimate on this screen,
   unlike Orders. But there is **no `max` clamp and no `min` guard**: `?per_page=100000` will
   attempt a 100k-row page, and `?per_page=0` or `?per_page=abc` casts to `0`, which Laravel's
   paginator treats as "no limit" — effectively an unbounded query. **Clamp client-side to a fixed
   allow-list (e.g. 15 / 25 / 50 / 100) and never let a user-typed value through.** Sorting is
   fixed: `->latest()` = `ORDER BY created_at DESC` (`ReturnRequestRepository.php:138`), so do not
   render sortable column headers.
5. **`tenant`, `order` and `user` are NOT loaded and NOT serialised — only their ids.**
   `tenant_id`, `order_id`, `user_id` are emitted as bare integers
   (`ReturnRequestResource.php:23-25`); none of the three relations appears in any eager-load set.
   The relations all exist on the model (`ReturnRequest.php:64-81`) — this is an omission, not a
   design constraint. **This blocks the mandatory owning-tenant column**
   (`frontend-implementation-plan.md:454`) and also means the list cannot show the customer's name
   or the order number. Workarounds: resolve `tenant_id → name` from the cached
   `GET /tenants/list-dropdown` that already backs `<app-tenant-select>`
   (`frontend-implementation-plan.md:448-449`, caching per `:626-628`); render `order_id` as a
   link to `/orders/:id` rather than trying to show the order number; accept that the customer is
   identified only by `user_id` unless a per-row lookup is added (do not build an N+1 of
   per-row user fetches). **Flagged as a backend gap.**
6. **`show` on an unknown id correctly returns 404 — but with a NON-envelope body.**
   `findGlobal()` returns `null` and the controller calls
   `abort(404, __('orderreturn::app.errors.not-found'))` (`OrderReturnController.php:48-52`).
   `abort()` raises a `NotFoundHttpException`, which has **no custom renderer** in
   `bootstrap/app.php:88-157`, so Laravel's default JSON handler emits `{"message": "Return not
   found."}` — **no `success`, no `statusCode`, no `data`**. The status code is correct (404) and
   the anti-enumeration contract holds (`frontend-implementation-plan.md:444`), but the error
   interceptor must tolerate a bare-`message` body. This is still materially better than
   `orders.md` Constraint 8, where the equivalent path produces a 500.
7. **`*_label` fields ARE localized.** `status_label`, `refund_method_label`, `condition_label`,
   `vendor_recommendation_label`, `from_status_label`, `to_status_label` all come from the enums'
   `label()` methods, which return `__('orderreturn::app.…')`
   (e.g. `ReturnStatus.php:17-28`), and both `lang/en/app.php:23-51` and `lang/ar/app.php:23-51`
   define full `en`/`ar` pairs. They honour the `Accept-Language` header set by the locale
   interceptor (`frontend-implementation-plan.md:408`) and may be rendered directly.
   Recommendation: drive `status-chip` **colour** off the raw int value (a stable contract) and use
   the label only as visible text.
8. **`items[].restock` is a real JSON boolean, not the project's `0|1` tinyint.** The column is
   `unsignedTinyInteger('restock')->default(1)` (`…_create_return_items_table.php:26`) but the
   model casts it `'restock' => 'boolean'` (`ReturnItem.php:42`), so the wire value is `true`/`false`.
   This is an exception to the general `0|1` rule in `frontend-implementation-plan.md:555` — type it
   `boolean` and do **not** run it through the tinyint→bool DTO converter, which would mangle it.
   Nothing else in this feature's payload is boolean.
9. **`whereNumber` on the route parameter means malformed ids never reach the controller.**
   `->whereNumber('return')` (`admin-api.php:18`) rejects `/returns/abc` at route-match time,
   producing the project-enveloped route-not-found 404 from `bootstrap/app.php:126-140` — a
   *different* body shape from Constraint 6's `abort(404)`. The frontend sees 404 in both cases;
   just do not assume a consistent body.
10. **`return_items` and `return_shipments` carry no `tenant_id` and no tenant scope.** Both
    migrations omit the column (`…_create_return_items_table.php`,
    `…_create_return_shipments_table.php`) and neither model uses `BelongsToCurrentTenant`
    (`ReturnItem.php`, `ReturnShipment.php`) — they are reachable only through their parent
    `return_request_id` FK with `cascadeOnDelete`. Nothing for the frontend to do, but it explains
    why those nested objects contain no tenant field while `ReturnRequest` and
    `ReturnStatusHistory` do (`ReturnStatusHistory` has `tenant_id` in `$fillable` but the Resource
    correctly does not expose it — `ReturnStatusHistoryResource.php:73-83`).
11. **No `X-Tenant-ID`, and the query is deliberately unscoped.** `listGlobal()` carries the
    comment *"Platform-admin surface only — deliberately unscoped by tenant"*
    (`ReturnRequestRepository.php:136`) and bypasses `CustomBaseRepository` entirely. Sending
    `X-Tenant-ID` is unnecessary and contrary to `frontend-implementation-plan.md:443`; use
    `?tenantId=`.
12. **Gating is UX only, one key.** `returns.show` (`Modules/OrderReturn/config/acl.php:11`) guards
    the nav entry and both routes. The server re-checks at the route group **and** in the
    controller constructor (`admin-api.php:16`, `OrderReturnController.php:30`); a hidden nav item
    is not access control (`frontend-implementation-plan.md:377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `401`  | missing/expired JWT; rendered as the project envelope by `bootstrap/app.php:103-123` | One refresh + replay, else clear session → `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`) |
| `403`  | admin lacks `returns.show` (raised at either middleware layer) | Toast "You don't have permission"; **do not log out** (`frontend-implementation-plan.md:419`) |
| `404`  | unknown id on `show` — body is `{"message": "Return not found."}`, **not** the envelope (Constraint 6); OR a non-numeric segment rejected by `whereNumber`, body **is** the envelope (Constraint 9) | `not-found-state`; never imply the record exists in another tenant; never log out |
| `5xx` / network | genuine server errors | Error state with retry (`frontend-implementation-plan.md:423`) |

**Never happens on this feature:** `422` (no FormRequest, no body, no query validation —
Constraint 3); `429` (no throttle middleware on `Modules/OrderReturn/routes/admin-api.php`);
`413` (no upload); `409`/state-machine errors (those live on the tenant surface — an invalid
transition can only be triggered there). If a `422` appears here, the contract changed — treat it
as a regression.

## Screen States

| Screen | States |
| ------ | ------ |
| Return list | loading · error + retry · ready: table (`return_number`, owning tenant — Constraint 5, `order_id` as a link, `status` chip, `refund_method_label`, `created_at`) · filtered (`search` — **local fields only**, `tenantId`, `status`, `orderId`, `userId`, `refundMethod`, `dateRange`) · page-size selector **from a clamped allow-list** (Constraint 4) · **no** sortable headers · plain empty ("No returns match these filters" — **never** a create CTA) · out-of-range page recovery |
| Return detail | loading · error + retry · not-found (Constraint 6) · ready: header (`return_number` + `status` chip), decision panel (`reason` vs `rejection_reason` clearly distinguished, `refund_method_label`, approver id/kind from `approved_by_*`), lifecycle stamps (`approved_at`/`rejected_at`/`received_at`/`restocked_at`/`refunded_at`), returned-lines table from `items[]`, return-shipment panel from `shipments[]`, timeline from `status_history[]` **sorted client-side** · **no action buttons of any kind** |
| Empty nested collections | `items`/`shipments`/`status_history` **absent** on a list row is normal, not an error (Constraint 1); `shipments: []` on show is common (a customer may not have shipped yet) — render "No return shipment recorded", not an error; `items: []` should not occur but must not crash |

## i18n and RTL

- UI chrome from `public/i18n/{en,ar}.json`. Server copy already exists in
  `Modules/OrderReturn/lang/{en,ar}/app.php` — `returns.list-retrieved`, `returns.retrieved`
  (`en:6-7` / `ar:6-7`) and `errors.not-found` (`en:52` / `ar:52`); reuse those English/Arabic pairs
  for toast and not-found copy rather than inventing strings.
- **All enum labels are localized server-side** (Constraint 7) across all four enums and both
  history status fields — this feature has no untranslated backend label anywhere, unlike
  `vendor-documents.md` / `roles.md`. You may render `*_label` directly.
- `return_number` (e.g. `T4-RTN-202608-0007`) and `tracking_number` are LTR tokens — wrap with bidi
  isolation so they do not reorder inside an Arabic sentence. Same for the FQCN-derived actor kind
  if you ever surface a raw value in a debug view (you should not — Constraint 5/timeline notes).
- The lifecycle-stamp strip and the status timeline both need RTL mirroring (rail flips to the
  right); use logical CSS properties. Quantities (`quantity_requested`/`quantity_received`) are
  plain integers — format with locale-aware number formatting.
- Verify light/dark, LTR/RTL, and narrow-width stacked-card presentation
  (`frontend-implementation-plan.md:1382`).

## Shared Building Blocks

Consumes `data-table` (with a **clamped** page-size selector, without sorting — Constraint 4),
`filter-bar`, `status-chip`/`enumLabel` driven by the **generated int-backed** `ReturnStatus`,
`ReturnRefundMethod`, `ReturnItemCondition`, `VendorReturnRecommendation`
(`frontend-implementation-plan.md:843-874`), `<app-tenant-select>` as the `?tenantId=` filter,
the "All tenants" page-header badge, and `not-found-state`.

Reuses two concerns introduced by `orders.md`: the **read-only detail layout** (panels + nested
tables, zero actions) and the **tenant-id → tenant-name resolver** standing in for the missing
`tenant` object. Reuses the **status-timeline** component too, but note this module's history rows
already carry `_label` fields whereas Orders' do not — the component should accept an optional
label and fall back to a client-side dictionary.

Does **not** consume: any form control, `unsavedChangesGuard`, `ConfirmDialog`,
`<app-export-button>` (no export endpoint — do not add one), `image-upload`, presigned upload, or
any money-formatting utility (there are no money fields).

Introduces one small new concern: an **external tracking link** control
(`shipments[].tracking_url` with a `tracking_number` text fallback) — `shipments.md` needs the same
thing, so build it shared.

## Verification

- `returns-api.service.spec.ts` should assert: exactly two methods (`list`, `show`) and **no**
  `store`/`update`/`destroy`/`action`; paths and verbs match
  `Modules/OrderReturn/routes/admin-api.php:16-19`, including the `/returns/{return}` shape;
  `X-Tenant-ID` is never attached; `per_page` is sent only from the clamped allow-list
  (Constraint 4); `sortBy` is never sent; `dateRange` is only sent as a 2-element value; a
  `vendorId` filter is never sent (it does not exist — Constraint 3); the paginated envelope
  normalizes via `data.data`.
- Model/DTO specs: `status`, `refund_method`, `condition`, `vendor_recommendation` are typed as
  **number** unions from the generated int enums (regression guard against copying `orders.md`'s
  string typing); `items`/`shipments`/`status_history` are `T[] | undefined`; `restock` is
  `boolean` and is excluded from the tinyint→bool converter (Constraint 8).
- List component spec: no sortable headers; the page-size control only offers allow-listed values;
  the owning-tenant column resolves from `tenant_id` and falls back to the raw id (Constraint 5);
  a list row never dereferences `items`; empty result renders an empty state with **no create CTA**.
- Detail component spec: a 404 with a bare `{message}` body renders the not-found state without
  clearing the session (Constraint 6); `status_history` is sorted by `created_at`/`id` before
  render; `changed_by_type`/`approved_by_type` FQCNs are never rendered; `reason` and
  `rejection_reason` render in visually distinct slots; the `order_id` link is gated by
  `*appHasPermission="'orders.show'"`.

## Known Limitations and Open Questions

- **No owning-tenant object, no order object, no customer object (Constraint 5)** — the biggest gap.
  A cross-tenant returns list that identifies the tenant, the order and the customer only by numeric
  id is close to unusable for an operator (`frontend-implementation-plan.md:454`). Ask the backend
  to add `'tenant'`, `'order'` (at least `order_number`) and `'user'` (at least `name`) to
  `listGlobal()`'s eager-load set and serialise minimal projections on `ReturnRequestResource`.
  The client-side tenant lookup is a workaround; there is no workaround for the order number or the
  customer name short of an N+1.
- **No monetary value anywhere** — the platform admin cannot see what a return is worth, in
  aggregate or individually, because refund amounts live in the `Refund` module and no link field
  (not even a `refund_id`) is exposed. Any finance-facing returns reporting must be built against
  `Refund`, not here.
- **`exchange_order_id` is not serialised** — an `EXCHANGED` return (status 7) cannot be traced to
  its replacement order from this screen even though the column exists
  (`…_create_return_requests_table.php:42`). One-line backend fix; worth requesting.
- **`search` covers only `return_number`, `reason`, `notes` (Constraint 3, filter table)** — an
  operator searching a customer email or an order number gets zero results with no indication the
  field was out of scope. Either widen the backend filter (as `OrderFilter::search()` already does
  via `whereHas`) or label the search box explicitly "Search return number / reason / notes". This
  doc recommends the explicit label until the backend changes.
- **`per_page` is unbounded (Constraint 4)** — a client-side clamp is the only protection today; a
  crafted request can still ask the server for an unbounded page. Raise with the backend as a
  DoS-adjacent hardening item, not a frontend blocker.
- **Actor identity is id-only** on both `approved_by_*` and `status_history[].changed_by_*` — the
  UI can say "changed by TenantAdmin #3" but never "changed by Sara". Resolving polymorphic actor
  names would need a backend projection; do not attempt it client-side across four possible actor
  models.
- **No `items_count`** on list rows (Constraint 1) — a "lines" column is not buildable without a
  `withCount(['items'])` on the backend.
- **The admin resource depends on the Tenant namespace's nested resources (Constraint 2)** — a
  latent coupling: a change made for the tenant portal silently alters this admin payload with no
  file under `Resources/Admin/` appearing in the diff. Worth flagging in backend review checklists.
- **No export** — bulk returns review/reporting does not exist on this surface. Do not synthesize
  one by paging the list.
