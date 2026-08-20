# Refunds — Commerce Oversight

## Scope

Platform-admin **read-only, cross-tenant** oversight of refunds. Two endpoints only: `index` and
`show`. **No refund can be created, previewed, settled, withdrawn, or retried from this surface** —
see Constraint 1, verified against the route file. Every write in the Refund domain lives on the
`tenant-api` guard (`Modules/Refund/routes/tenant-api.php`, `Tenant/RefundController`, with
`PreviewRefundRequest` / `StoreRefundRequest` / `SettleRefundRequest` / `WithdrawRefundRequest`);
the vendor and user guards are read-only too. This app sees none of them.

The read is genuinely global: `RefundRepository::listGlobal()` is "deliberately unscoped by tenant"
(`Modules/Refund/App/Repositories/RefundRepository.php:45-51`). Narrow to one tenant with the
`tenantId` **filter**, never a header (`frontend-implementation-plan.md:443`).

Users: platform operators holding `refunds.show` — the module's **only** admin permission key
(`Modules/Refund/config/acl.php:10-12`). Build phase: **Phase 14 — Layer 11**
(`frontend-implementation-plan.md:1201-1209`). Feature inventory: "Refunds — 2 — index, show"
(`:938`), inside *Commerce oversight (read-only unless noted)* (`:932`).

Source: `Modules/Refund/routes/admin-api.php`,
`Modules/Refund/App/Http/Controllers/Admin/RefundController.php`,
`Modules/Refund/App/Http/Resources/Admin/Refund/{RefundResource,RefundCollection}.php`,
`Modules/Refund/App/Services/RefundService.php:1365-1373`,
`Modules/Refund/App/Repositories/RefundRepository.php:40-51`,
`Modules/Refund/App/Models/{Refund,RefundItem,RefundStatusHistory}.php`,
`Modules/Refund/App/Enums/{RefundStatus,RefundDestination}.php`,
`Modules/Refund/App/Filters/RefundFilter.php`, `Modules/Refund/config/acl.php`,
`Modules/Refund/Database/migrations/2026_06_20_2200*.php`, `Modules/Refund/lang/{en,ar}/app.php`.
Cross-checked against `documentation/postman/Admin APIs.postman_collection.json` (folder *Refunds
(cross-tenant oversight)*: exactly `GET /v1/refunds`, `GET /v1/refunds/:refund`) and
`documentation/modules/refund.md:89,174,206-208`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Refund/routes/admin-api.php:15-18`.

| Operation    | Method | Path              | Permission middleware | Frontend method |
| ------------ | ------ | ----------------- | --------------------- | --------------- |
| List refunds | `GET`  | `/refunds`        | `refunds.show`        | `list(query)`   |
| Show refund  | `GET`  | `/refunds/{id}`   | `refunds.show`        | `show(id)`      |

- `{refund}` is constrained `->whereNumber('refund')` (`admin-api.php:17`).
- **The permission middleware is applied twice** — once on the route group
  (`admin-api.php:15`) and again in the controller constructor
  (`RefundController.php:25`). Functionally identical and harmless (`CheckPermission` is
  idempotent), but worth knowing when tracing a 403: either layer can be the one that fired.
- **That is the entire admin surface.** No `POST`/`PUT`/`PATCH`/`DELETE`, no `/preview`,
  `/settle`, `/withdraw`, `/retry`, and **no export** route exists in
  `Modules/Refund/routes/admin-api.php` (the file is 18 lines).
- No inbound webhook receiver belongs to this module. Refund provider callbacks arrive through the
  **payment** gateway webhook (`POST /api/webhooks/payments/{provider}`) — an unauthenticated,
  HMAC-signed server-to-server endpoint that is explicitly **out of scope for the browser**
  (`frontend-implementation-plan.md:986-990`, `Modules/Payment/routes/webhook.php:10-12`). Never
  call it from Angular.

## Screens

Sidebar group **Commerce → Refunds**; group/entry hidden without `refunds.show`. Lazy-loaded;
`permissionGuard` failure redirects to `/forbidden` and never ends the session
(`frontend-implementation-plan.md:670-675`, `:419`).

| Route           | Screen | Route permission | Other guards |
| --------------- | ------ | ---------------- | ------------ |
| `/refunds`      | List   | `refunds.show`   | —            |
| `/refunds/:id`  | Detail | `refunds.show`   | —            |

No `/refunds/new`, no `/refunds/:id/edit` — the standard four-route feature shape
(`frontend-implementation-plan.md:661-668`) is reduced to two. The list is cross-tenant, so the
page header carries the shared **"All tenants"** badge (`:449-451`) and rows must show the owning
tenant (`:454-455`) — see Constraint 6 for the gap that makes that column client-side work.

## Models

`Refund` (list shape), `RefundDetail` (list shape **plus** `items` and `status_history` — the one
real index/show difference in this document, see Constraint 3), `RefundItem`,
`RefundStatusHistoryEntry`, `ActorRef` (`{type: string, id: number}`), `RefundListQuery`.
No payload type: this feature never writes.

### Enum backing types (both are **INT**-backed)

| Generated symbol     | Backing | Values                                                                    | Field |
| -------------------- | ------- | ------------------------------------------------------------------------- | ----- |
| `RefundStatus`       | **int** | `1` pending · `2` manual_pending · `3` succeeded · `4` failed              | `Refund.status`, and `from_status`/`to_status` on every history entry |
| `RefundDestination`  | **int** | `1` original_payment · `2` wallet                                          | `Refund.destination` |

`enum RefundStatus: int` (`RefundStatus.php:7`), `enum RefundDestination: int`
(`RefundDestination.php:15`), both persisted as `unsignedTinyInteger` with default `1`
(`create_refunds_table.php:23,25`; `create_refund_status_history_table.php:16-17`). Neither name
collides across modules, so both are emitted **bare** by the generator — unlike Payment's
`PaymentPaymentStatus` (`frontend-implementation-plan.md:858-863`). Send and compare **integers**
here; sending `"succeeded"` to the `status` filter yields `(int) "succeeded" === 0`, which matches
nothing and returns an empty page with no error (Constraint 2).

`from_status` is nullable on the first transition (`create_refund_status_history_table.php:15-16`) —
type it `RefundStatus | null`.

### Money fields — **string-typed, never `parseFloat`**

| Field                        | Column                                        | Frontend type |
| ---------------------------- | --------------------------------------------- | ------------- |
| `amount` (refund header)     | `decimal(12,2)` (`create_refunds_table.php:17`) | `string`      |
| `items[].amount`             | `decimal(12,2)` (`create_refund_items_table.php:16`) | `string` |
| `items[].tax_amount`         | `decimal(12,2)` default 0 (`…items_table.php:17`)    | `string` |

All three are explicitly `(string)`-cast in the Resource (`RefundResource.php:18,44,45`) on top of
Eloquent `decimal:2` casts (`Refund.php:53`, `RefundItem.php:25-26`). Opaque strings end-to-end,
formatted for display only (`frontend-implementation-plan.md:557`). `items[].quantity` is a genuine
`integer` (`RefundItem.php:27`) — the only numeric field on the line items.

Unlike Payments, **`currency_id` *is* serialized here** (`RefundResource.php:19`) — as a bare FK id,
not a code or symbol. Resolve it against cached currency reference data
(`frontend-implementation-plan.md:626-627`) to render a symbol.

## Payload and Response Shapes

### Write payloads — none

This feature issues **no** write requests. There is no create/settle/withdraw payload to document
on this surface (`Modules/Refund/App/Http/Requests/` contains only a `Tenant/Refund/` directory —
there is **no `Requests/Admin/`**).

### List query

`GET /api/admin/v1/refunds`. Pagination: `page`, `per_page` (**default 15** —
`RefundController.php:32`). The controller passes `$request->query()` through with **no whitelist**
(`RefundController.php:30-33`), so the effective filter set is exactly what `RefundFilter`
implements — and it is very small:

| Query param | Implemented at            | Behavior |
| ----------- | ------------------------- | -------- |
| `status`    | `RefundFilter.php:13-16`  | exact match, `(int)`-cast — send the **int** enum value |
| `orderId`   | `RefundFilter.php:18-21`  | exact `order_id`, `(int)`-cast |
| `paymentId` | `RefundFilter.php:23-26`  | exact `payment_id`, `(int)`-cast |
| `tenantId`  | `RefundFilter.php:28-31`  | exact `tenant_id`, `(int)`-cast |

**That is all four methods on the class.** There is **no `search`, no `dateRange`, no
`destinationFilter`, no `userId`, no `amountRange`** — see Constraint 2. Ordering is fixed
`->latest()` = `created_at DESC` (`RefundRepository.php:48-49`); there is **no `sortBy`/
`sortDirection`** (this controller does not extend `BaseController`). Render headers as
non-sortable.

### List row (`GET /refunds` → `Paginated<Refund>`)

```jsonc
// RefundResource without items/status_history — index rows
{
  "id": 90,
  "tenant_id": 3,
  "order_id": 4471,
  "payment_id": 812,                       // nullable — a refund may precede its payment leg
  "amount": "60.00",                        // STRING money
  "currency_id": 1,
  "status": 3,                              // RefundStatus — INT enum
  "status_label": "Succeeded",              // server-rendered, locale-aware — Constraint 5
  "destination": 1,                         // RefundDestination — INT enum
  "destination_label": "Original Payment",  // server-rendered, ENGLISH-ONLY — Constraint 5
  "reason": "Customer changed mind",        // nullable string(255)
  "provider_refund_id": "re_71ab99",        // nullable — gateway reference
  "initiated_by":  { "type": "Modules\\TenantAdmin\\App\\Models\\TenantAdmin", "id": 12 },
  "settled_at":    "2026-08-03T09:12:44.000000Z",
  "settled_by":    { "type": "…", "id": 12 },
  "failure_reason": null,                    // nullable text
  "withdrawn_at":  null,
  "withdrawn_by":  null,
  "created_at":    "2026-08-03T08:55:10.000000Z",
  "updated_at":    "2026-08-03T09:12:44.000000Z"
}
```

```jsonc
// Envelope — standard C1 shape, standard pagination keys
{
  "data": {
    "data": [ /* Refund[] */ ],
    "pagination": { "total": 214, "per_page": 15, "current_page": 1,
                    "last_page": 15, "from": 1, "to": 15 }
  },
  "success": true,
  "statusCode": 200,
  "message": "Refunds retrieved."
}
```

### What `show` adds over `index` — **`items` and `status_history`, and only those**

`RefundController::show()` calls `$found->load(['items', 'statusHistory'])`
(`RefundController.php:50`) before wrapping in the same `RefundResource`;
`RefundRepository::listGlobal()` performs **no** `->with()` (`RefundRepository.php:45-51`). Both
blocks are `whenLoaded()`-guarded (`RefundResource.php:41,47`), so they are **absent from index rows
entirely** — not `null`, not `[]`, but missing keys. Type them optional and never index into them
on the list screen.

```jsonc
// GET /refunds/{id} — the same object, plus exactly these two keys
{
  // … every field from the list row above …

  "items": [
    {
      "order_item_id": 8801,
      "quantity": 1,                    // integer
      "amount": "50.00",                // STRING money
      "tax_amount": "10.00"             // STRING money
    }
  ],

  "status_history": [
    {
      "from_status": null,              // RefundStatus | null — null on first transition
      "to_status": 1,                   // RefundStatus (INT)
      "comment": "Refund initiated from RMA #221",
      "changed_by": { "type": "Modules\\TenantAdmin\\App\\Models\\TenantAdmin", "id": 12 },
      "created_at": "2026-08-03T08:55:10.000000Z"
    },
    { "from_status": 1, "to_status": 3, "comment": null,
      "changed_by": { "type": "…", "id": 12 },
      "created_at": "2026-08-03T09:12:44.000000Z" }
  ]
}
```

Mapping the detail-screen concerns to their real sources:

| Detail-screen concern    | Where it actually comes from |
| ------------------------ | ----------------------------- |
| Provider / gateway metadata | **`provider_refund_id` only.** There is no provider/gateway *name* anywhere on this payload — the `provider` string lives on the linked `Payment`, which is neither eager-loaded nor serialized here (Constraint 4). To label the gateway you must fetch `GET /payments/{payment_id}` separately (`payments.md`), which requires the operator to also hold `payments.transactions.show`. |
| Transaction reference    | `provider_refund_id` (nullable — manual and wallet-destination refunds have none) plus `payment_id` as a deep-link |
| Linked order             | `order_id` only, a bare integer → deep-link `/orders/{order_id}` gated on the Orders permission |
| Linked payment           | `payment_id`, **nullable** by design ("a refund can exist before its payment leg is fully resolved", `create_refunds_table.php:34-38`) → deep-link `/payments/{payment_id}` when non-null |
| Status history           | **Genuinely present**, `status_history[]`, ordered as returned (insertion order; the table has `created_at` with `useCurrent()` and no explicit ordering in the load — sort client-side by `created_at` ascending to be safe). This is the one oversight feature in this group with a real audit trail. |
| Refunded lines           | `items[]`, keyed by `order_item_id` — a bare id again, with **no product name, SKU, or variant**. Rendering line names requires the Order detail payload. |
| Actors                   | `initiated_by`, `settled_by`, `withdrawn_by`, and each history entry's `changed_by` — all `{type, id}` where `type` is a **raw PHP FQCN** from the `nullableMorphs` columns. See Constraint 7. |
| Failure                  | `failure_reason` (nullable `text`, `create_refunds_table.php:21`) — free text, present when `status === 4` (failed) |
| Wallet vs original payment | `destination` (int enum). `2` = credited to the customer's store-credit wallet (`RefundDestination.php:7-18`); such refunds succeed through Refund's internal path and never carry a `provider_refund_id`. |

## Validation Rules

**N/A — justified.** No FormRequest exists for this surface: `Modules/Refund/App/Http/Requests/`
contains only `Tenant/Refund/{Preview,Settle,Store,Withdraw}RefundRequest.php` — there is **no
`Requests/Admin/`** directory. Both admin actions take no request body, and `{refund}` is validated
by the router's `whereNumber` constraint (`admin-api.php:17`), not a request class. **422 is
unreachable on this feature**; do not wire form-error mapping and do not build a reactive form.

Query parameters are unvalidated — an unknown filter key is silently dropped by
`tucker-eric/eloquentfilter`, and a wrong-typed known key is silently `(int)`-cast (Constraint 2).

## Verified Contract Constraints

1. **Read-only is a hard fact of the route file — do not build a refund-issuing, settle, or
   withdraw control here.** `Modules/Refund/routes/admin-api.php` declares exactly two `Route::get`
   entries (`:16-17`) under a header comment reading "Platform Admin has read-only, cross-tenant
   visibility into refunds" (`:11`). `RefundService` does implement create/preview/settle/withdraw,
   but those are reachable only through `Tenant/RefundController` on the `tenant-api` guard with
   `tenantPermission:refunds.{create,settle,withdraw}`
   (`Modules/Refund/config/tenant_acl.php`, `Modules/Refund/lang/en/app.php:33-39`). The admin ACL
   file offers **one** key, `refunds.show` (`config/acl.php:10-12`) — there is not even a
   permission that *could* authorize a write. **If a product request arrives for "issue a refund
   from the admin console", the endpoint does not exist and must be added backend-side first.**
2. **Only four filters exist, all int-coerced, and everything else is silently ignored.**
   `RefundFilter` implements `status`, `orderId`, `paymentId`, `tenantId` and nothing else
   (`RefundFilter.php:13-31`); `public $relations = []` (`:11`) means no relation filtering either.
   Because the controller sends the raw query string with no whitelist, an unrecognized key such as
   `search` or `dateRange` produces **no 422 and no filtering** — the operator sees an unfiltered
   list that appears filtered. Two concrete consequences:
   - **Do not build a free-text search box** against this endpoint (unlike Payments, which has a
     working `search`).
   - **Do not build a date-range filter**; `RefundFilter` has no `dateRange()` method at all,
     whereas `PaymentFilter` and `ShippingProviderFilter` both do. This is a real asymmetry between
     the three Phase-14 oversight screens, not an oversight in this document.
   Additionally, every filter runs `(int)` on its input (`:15,20,25,30`), so a non-numeric value
   becomes `0` and matches nothing — an empty page with a 200, never an error. Client-side, reject
   non-numeric filter input before dispatch.
3. **`items` and `status_history` are `whenLoaded()`-gated and therefore absent (not empty) on the
   list.** `RefundResource.php:41,47` with `$found->load([...])` only in `show()`
   (`RefundController.php:50`). Type them `items?: RefundItem[]` / `status_history?: […]`, and never
   render a "0 items" badge on the list — you cannot distinguish "no items" from "not loaded" there.
   Conversely, the detail screen genuinely needs its `show` call; unlike `payments.md` Constraint 3,
   hydrating detail from a cached list row is **not** sufficient here.
4. **The linked `Payment` is never eager-loaded or serialized — cross-feature navigation only.**
   `Refund` defines `payment(): BelongsTo` (`Refund.php:70-73`), but `listGlobal`/`findGlobal` call
   neither `->with('payment')` nor include it in `show()`'s `load([...])`
   (`RefundRepository.php:40-51`, `RefundController.php:50`), and `RefundResource` emits only the
   scalar `payment_id`. Same for `order`, `currency`, and `command`. Any enrichment requires a
   second request to another feature's endpoint, gated on that feature's permission.
5. **The Resource ships two server-rendered labels with *different* localization behavior — trust
   neither for the Arabic UI.** `RefundResource` is unusual in emitting `status_label` and
   `destination_label` alongside the raw enums (`:21,23`):
   - `status_label` comes from `RefundStatus::label()`, which is a real `__()` lookup
     (`RefundStatus.php:14-22`) resolved against `Modules/Refund/lang/{en,ar}/app.php`
     (`refund-status.*`) using the request's `Accept-Language` — so it **is** locale-aware.
   - `destination_label` comes from `RefundDestination::label()`, which is
     `str($this->name)->replace('_',' ')->title()` (`RefundDestination.php:45-48`) — a hardcoded
     humanization of the PHP case name. It returns **"Original Payment" / "Wallet" in English
     regardless of `Accept-Language`**, and there are no `refund-destination.*` translation keys in
     either lang file.
   **Do not render either label directly.** Map the int enum values through the frontend i18n
   dictionary via `status-chip`/`enumLabel` (`frontend-implementation-plan.md:554`, `:864-868`),
   exactly as `vendor-documents.md` and `roles.md` prescribe for English-only backend labels. The
   two `*_label` fields are useful only as a cross-check that the frontend dictionary has not
   drifted from the backend enum.
6. **The owning-tenant column is an id — `tenant` is neither eager-loaded nor serialized.**
   `Refund::tenant()` exists (`Refund.php:65-68`) but is never loaded; `RefundResource` emits the
   scalar `tenant_id` (`:15`). Same gap as `payments.md` Constraint 6, same workaround: resolve
   names client-side from the cached `GET /tenants/list-dropdown`
   (`frontend-implementation-plan.md:448`, `:626-627`); never an N+1 per row. This is a documented
   deviation from `frontend-implementation-plan.md:454-455` and the DoD at `:1376`.
7. **Actor blocks expose raw PHP class names — never render `type` verbatim.** `initiated_by`,
   `settled_by`, `withdrawn_by`, and `changed_by` are built directly from the `*_type` morph columns
   (`RefundResource.php:26-40,51-54`), i.e. values like
   `Modules\TenantAdmin\App\Models\TenantAdmin`. There is **no name, email, or display label** for
   the actor anywhere on this payload. Map the FQCN to a friendly role label
   ("Tenant Admin" / "Platform Admin" / "Customer" / "System") through a frontend lookup keyed on
   the class basename, and render the `id` as a plain reference. Leaking an internal namespace into
   an operator-facing timeline is both ugly and an information-disclosure smell — flag it below as
   a backend follow-up.
8. **Timestamps here are Eloquent-default ISO strings with microseconds, not `toIso8601String()`.**
   `RefundResource` passes `settled_at`, `withdrawn_at`, `created_at`, `updated_at` and each history
   entry's `created_at` through unmodified (`:30,36,55,57,58`), so they serialize as
   `2026-08-03T09:12:44.000000Z`. `payments.md`'s payload uses the compact
   `2026-08-02T11:04:19+00:00` form because `PaymentResource` calls `toIso8601String()` explicitly.
   Both parse fine with a standards-compliant date parser — **do not hand-roll a format-specific
   parser or a substring slice** shared between the two features.
9. **404 from `show` is un-enveloped.** `RefundController::show()` calls
   `abort(404, __('refund::app.errors.not-found'))` (`:45-47`) rather than returning
   `errorResponse(...)` via `ApiResponseTrait`, and `bootstrap/app.php`'s `withExceptions` block
   registers renderers only for `TenantNotResolvable|TenantContextMissing`,
   `AuthenticationException`, `RouteNotFoundException` and `WalletException`
   (`bootstrap/app.php:88-157`) — nothing for `NotFoundHttpException`. The browser receives
   Laravel's default body `{"message":"Refund not found."}` with **no `success` and no
   `statusCode`**. (It is at least a clean translated message, unlike `payments.md` Constraint 8,
   which leaks the model FQCN.) The `error` interceptor must synthesize `statusCode` from the HTTP
   status rather than reading it from the body. Apply the standard 404 policy: "Not found.", never
   a logout, never implying the record exists elsewhere (`frontend-implementation-plan.md:420`).
10. **403 is correctly enveloped and must not log the user out** —
    `Modules/Admin/App/Http/Middleware/CheckPermission.php:26-30` returns
    `{message, success:false, statusCode:403}` at HTTP 403 (deliberately 403, not 401).
    `frontend-implementation-plan.md:419`.
11. **No `X-Tenant-ID`, ever** (`frontend-implementation-plan.md:412`, `:443`). `Refund` uses
    `BelongsToCurrentTenant` (`Refund.php:25`), but `listGlobal`/`findGlobal` query the model
    directly and bypass `CustomBaseRepository::applyTenantPredicate()` entirely
    (`RefundRepository.php:40-51`); Stancl's scope is inert without initialized tenancy, so the
    admin read is genuinely cross-tenant.
12. **Gating is UX only.** Both actions sit behind `*appHasPermission('refunds.show')` using the
    generated key from `Modules/Refund/config/acl.php:11`; the server re-checks on every request at
    both the route group and the controller (`frontend-implementation-plan.md:377-378`).

## Error Handling

| Status | Where it occurs                              | Rendering |
| ------ | -------------------------------------------- | --------- |
| `401`  | Missing/expired JWT                          | One refresh + replay, else clear session → `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`) |
| `403`  | `refunds.show` not held                      | Redirect to `/forbidden`; never log out (Constraint 10) |
| `404`  | Unknown refund id on `show`                  | "Not found." — **synthesize the status from the HTTP code, not the body** (Constraint 9) |
| `404`  | Non-numeric id in the URL                    | Rejected by the router's `whereNumber` (`admin-api.php:17`); same local copy |
| `5xx` / network | Query/serialization failure         | Error state + retry (`frontend-implementation-plan.md:423`) |

**Never happens here:** `422` (no FormRequest on this surface); `429` (no `throttle:` on either
route); `409`/`400` from the refund state machine — `InvalidRefundTransitionException`,
`RefundAmountExceededException`, and `InvalidRefundLineException` (`Modules/Refund/App/Exceptions/`)
are raised only by the write paths on the tenant guard and are unreachable from this app
(Constraint 1).

## Screen States

| Screen        | States |
| ------------- | ------ |
| Refund list   | loading · error + retry · ready: table (owning tenant *resolved client-side*, order deep-link, payment deep-link when `payment_id` non-null, status chip, destination chip, `amount` + resolved currency, `created_at`) · filtered by `status` / `orderId` / `paymentId` / `tenantId` **only** — no search box and no date filter (Constraint 2) · **no sortable headers** (fixed `created_at DESC`) · plain empty state with **no create CTA** · out-of-range page recovery · "All tenants" scope badge |
| Refund detail | loading · error + retry · not-found · ready: header (id, tenant, order/payment deep-links, status + destination chips, `amount`), **refunded-lines table** from `items[]` (`order_item_id`, `quantity`, `amount`, `tax_amount` — ids only, no product names), **status timeline** from `status_history[]` sorted ascending by `created_at`, each entry showing `from_status → to_status`, `comment`, mapped actor label and `created_at`, actor summary block (`initiated_by` / `settled_by` / `withdrawn_by`, FQCN mapped per Constraint 7), failure block rendered only when `failure_reason` is non-null · **no action bar**: no settle, withdraw, retry, or delete controls exist |
| Wallet-destination refund | detail renders the same, but `provider_refund_id` is expected `null` — render "credited to wallet" rather than an empty gateway-reference row, keyed on `destination === 2` |
| Empty filter result | distinct from the plain empty state — offer "clear filters"; note that a non-numeric filter value silently becomes `0` and yields this state (Constraint 2) |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Backend copy for status chips exists in both
  locales at `Modules/Refund/lang/en/app.php:16-21` and `Modules/Refund/lang/ar/app.php` under
  `refund-status.*` (`pending`, `manual-pending`, `succeeded`, `failed`) — reuse those pairs.
- **There are no `refund-destination.*` translation keys in either lang file.** The Arabic copy for
  "Original Payment" / "Wallet" must be authored on the frontend (Constraint 5). Coordinate the
  wording with the Wallet feature's terminology so store-credit language is consistent across the
  app.
- Success `message` values (`"Refunds retrieved."`, `"Refund retrieved."` —
  `Modules/Refund/lang/en/app.php:6-7`) are returned on every 200. They are locale-aware via the
  `locale` interceptor's `Accept-Language` (`frontend-implementation-plan.md:408`), but they are
  transport chatter, not UI copy — **do not toast them**.
- Render enums through `status-chip`/`enumLabel` from the **generated int enums**, never a literal
  and never the server's `*_label` (`frontend-implementation-plan.md:554`, Constraint 5).
- `provider_refund_id`, actor `type` values, and `order_item_id` references are LTR-locked technical
  strings — force `dir="ltr"` on those values inside the RTL layout. The status timeline's
  directional arrow (`from → to`) must mirror in RTL; use a logical connector or an icon that flips,
  not a literal `→` character.
- Money strings are rendered, never parsed; apply locale digit/separator formatting at the display
  layer only. Verify light/dark, LTR/RTL, and the narrow-width stacked-card table, including the
  two nested tables on the detail screen.

## Shared Building Blocks

Consumes `data-table` (pagination only, **sorting disabled**), `filter-bar` (four numeric/enum
filters — no free-text control), `status-chip`/`enumLabel` for the two int enums,
`<app-tenant-select>` as the `tenantId` filter (`frontend-implementation-plan.md:448`),
`not-found-state`, and the "All tenants" page-header badge (`:449-451`).

Introduces two concerns shared with the wider Phase 13/14 group and worth building generically:
- **`<app-status-timeline>`** — an ordered from→to transition list with actor and comment, fed by
  `status_history[]`. Orders, Returns and Settlements have the same shape; build it once here since
  Refund is the first Phase-14 feature that actually ships history data (Payments does not — see
  `payments.md`).
- **`actorLabel(type, id)`** — a pure mapper from a morph FQCN basename to a localized role label
  (Constraint 7). Reusable anywhere a `nullableMorphs` actor is serialized.

Does **not** consume: forms, `unsavedChangesGuard`, `ConfirmDialog`, `image-upload`,
`<app-export-button>` (no export route), or any date-range control (no `dateRange` filter exists —
Constraint 2).

## Verification

- `refunds-api.service.spec.ts` should assert: exactly two methods, `GET /refunds` and
  `GET /refunds/{id}`, verified against `admin-api.php:16-17`; **no** store/settle/withdraw/action
  method is defined on the service class (compile-time or reflective assertion, so a contributor
  cannot quietly add one); `per_page` defaults to 15 (`RefundController.php:32`); `X-Tenant-ID` is
  never present; `status` is sent as an **int**; `search` and `dateRange` are never emitted as query
  params (Constraint 2); non-numeric filter input is rejected before dispatch.
- Component specs should cover: an index row with **no** `items`/`status_history` keys renders
  without throwing (Constraint 3); `payment_id: null`, `provider_refund_id: null`,
  `settled_by: null`, `withdrawn_by: null` and `failure_reason: null` each render a neutral state,
  never "null"; `from_status: null` renders as an initial-transition marker; `status_label` /
  `destination_label` are **never** bound into the template (a template-scan assertion is the
  cheapest guard — Constraint 5); actor `type` is never rendered raw (Constraint 7); `amount`,
  `items[].amount`, `items[].tax_amount` are never passed through `parseFloat`; a 404 renders local
  "Not found." copy and the interceptor derives `statusCode` from the HTTP status, not the body
  (Constraint 9).

## Known Limitations and Open Questions

- **No free-text search and no date filter (Constraint 2).** Operators can only reach a refund by
  `status`, `orderId`, `paymentId`, or `tenantId` — i.e. they must already know an id. There is no
  way to answer "which refunds failed last week?" from this UI. Backend follow-up: add
  `search()` (over `provider_refund_id` / `reason`) and `dateRange()` to `RefundFilter`, matching
  `PaymentFilter.php:11-17,66-73`. **Do not work around this client-side** by fetching all pages and
  filtering in the browser — this is a financial ledger with unbounded growth.
- **No `destination` filter** even though `destination` is indexed in the DB
  (`create_refunds_table.php:49`, `refunds_tenant_destination_status_index`). Wallet-vs-original-
  payment segmentation is a natural finance-ops question that the index was clearly built for and
  the filter never exposed. Backend follow-up.
- **No tenant name and no currency code (Constraint 6, `currency_id`)** — the plan's cross-tenant
  column rule and money formatting both need client-side reference-data joins. Backend follow-up:
  eager-load and serialize `tenant` and `currency` on the admin Resource.
- **Actor identity is an FQCN + id with no display name (Constraint 7).** The timeline can say
  *when* and *what*, but "who" is only ever "Tenant Admin #12". Backend follow-up: serialize a
  resolved `{type, id, name}` block, and stop shipping the raw namespace to the browser.
- **Line items carry no product identity** — `items[].order_item_id` only, no name/SKU/variant. A
  useful refund detail screen needs a second call into the Orders feature, which couples this screen
  to `orders.*.show` permission. Flagged as a UX/contract gap; do not silently degrade to showing
  bare ids without labelling them as order-item references.
- **Un-enveloped 404 (Constraint 9)** is a cross-cutting backend issue that also affects
  `payments.md`. Recommend a global `NotFoundHttpException` / `ModelNotFoundException` renderer in
  `bootstrap/app.php` returning the project envelope.
- **Doubled permission middleware** (route group + controller constructor) is harmless today but
  makes the effective policy non-obvious. Cosmetic backend cleanup; documented so nobody assumes one
  of the two is dead code and removes the wrong one.
- **`documentation/modules/refund.md` agrees with the code on this surface** — `:89` ("Platform
  Admin … Read-only cross-tenant oversight (`listGlobal`/`findGlobal`)"), `:174` (admin ACL =
  `refunds.show`), `:206-208` ("Read-only `index` + `show`"). Its `:317` claim about
  "Destination/audit-actor fields on Tenant/Admin resources" is also verified present
  (`RefundResource.php:22-40`). No prose-vs-code conflict for the admin guard. Its `:616-618`
  narrative about a Platform Admin performing "dispute-driven overrides" describes a **planned
  capability with no endpoint** — follow the code: there is no such route.
