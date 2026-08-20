# Payments — Commerce Oversight

## Scope

Platform-admin **read-only, cross-tenant** oversight of payment transactions. Two endpoints only:
`index` and `show`. There is **no capture, no approve/reject, no refund-issuing, no void, no
export, and no gateway-configuration endpoint on the admin surface** — see Constraint 1, which is
verified line-by-line against the route file. Manual capture approve/reject lives on the **tenant**
guard (`Modules/Payment/routes/tenant-api.php`, `Tenant/PaymentController`), and gateway CRUD lives
on the tenant guard too (`Tenant/PaymentGatewayController`). Neither is reachable from this app.

The platform admin here is genuinely global: `PaymentRepository::listGlobal()` is deliberately
unscoped by tenant (`Modules/Payment/App/Repositories/PaymentRepository.php:48-55`), and the
controller docblock records that this replaced an earlier `X-Tenant-ID`-defaulting-to-0 bug that
always returned an empty page (`Modules/Payment/App/Http/Controllers/Admin/PaymentController.php:28-35`).
Narrowing to one tenant is done with the `tenantId` **filter**, never a header
(`frontend-implementation-plan.md:443`).

Users: platform operators holding `payments.transactions.show`. Build phase: **Phase 14 — Layer 11**
(`frontend-implementation-plan.md:1201-1209`). Feature inventory: "Payments — 2 — index, show"
(`frontend-implementation-plan.md:937`), inside the *Commerce oversight (read-only unless noted)*
group (`:932`).

Source: `Modules/Payment/routes/admin-api.php`,
`Modules/Payment/App/Http/Controllers/Admin/PaymentController.php`,
`Modules/Payment/App/Http/Resources/Admin/Payment/{PaymentResource,PaymentCollection}.php`,
`Modules/Payment/App/Services/PaymentService.php`,
`Modules/Payment/App/Repositories/PaymentRepository.php`,
`Modules/Payment/App/Models/Payment.php`,
`Modules/Payment/App/Enums/{PaymentStatus,PaymentGatewayProvider,PaymentIntentStatus,GatewayKind}.php`,
`Modules/Payment/App/Filters/PaymentFilter.php`, `Modules/Payment/config/acl.php`,
`Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php`,
`Modules/Payment/lang/{en,ar}/app.php`. Cross-checked against
`documentation/postman/Admin APIs.postman_collection.json` (folder *Payments (cross-tenant
oversight)*: exactly `GET /v1/payments`, `GET /v1/payments/:payment`) and
`documentation/modules/payment.md:44,242-247,214,220-221`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Payment/routes/admin-api.php:16-21` · Permission middleware is declared in the
**controller constructor**, not the route file (`PaymentController.php:24-25`).

| Operation     | Method | Path                | Permission middleware         | Frontend method |
| ------------- | ------ | ------------------- | ----------------------------- | --------------- |
| List payments | `GET`  | `/payments`         | `payments.transactions.show`  | `list(query)`   |
| Show payment  | `GET`  | `/payments/{id}`    | `payments.transactions.show`  | `show(id)`      |

- `{payment}` is constrained `->whereNumber('payment')` (`admin-api.php:19`) — a non-numeric id
  does not reach the controller, it 404s at the router.
- **That is the entire admin surface.** No `POST`, `PUT`, `PATCH` or `DELETE` route exists in
  `Modules/Payment/routes/admin-api.php` (the file is 21 lines; lines 16-21 are the whole group).
- `Modules/Payment/config/acl.php:12-13` declares two further admin permission keys —
  `payments.gateways.manage` and `payments.export` — that are **wired to no admin route at all**.
  `documentation/modules/payment.md:220-221` confirms this in prose. Do not build a gateway-manage
  screen or an export button for this feature; both keys are currently dead on this surface.
- Inbound gateway webhooks (`POST /api/webhooks/payments/{provider}`,
  `Modules/Payment/routes/webhook.php:25-29`) are **unauthenticated server-to-server endpoints whose
  trust boundary is the gateway HMAC signature, not a JWT** (`webhook.php:10-12`), rate-limited
  `throttle:500,1`. They appear in the Postman collection but are explicitly **out of scope for the
  browser** (`frontend-implementation-plan.md:986-990`). Never call them from Angular.

## Screens

Sidebar group **Commerce → Payments**; group/entry hidden when `payments.transactions.show` is not
permitted. Routes lazy-loaded; `permissionGuard` failure redirects to `/forbidden` and never ends
the session (`frontend-implementation-plan.md:670-675`, `:419`).

| Route            | Screen | Route permission              | Other guards |
| ---------------- | ------ | ----------------------------- | ------------ |
| `/payments`      | List   | `payments.transactions.show`  | —            |
| `/payments/:id`  | Detail | `payments.transactions.show`  | —            |

There is **no** `/payments/new` and **no** `/payments/:id/edit` — the standard feature route shape
(`frontend-implementation-plan.md:661-668`) is deliberately reduced to two of its four members. Do
not scaffold the create/edit routes "for later"; there is nothing behind them.

Because this list aggregates across tenants, the page header carries the shared **"All tenants"**
badge and every row shows its owning tenant (`frontend-implementation-plan.md:449-455`) — see
Constraint 6 for the gap that makes the tenant column expensive here.

## Models

`Payment` (one shape for list and detail — see Constraint 3), `PaymentListQuery` (filters).
No payload type: this feature never writes.

### Enum backing types (all four are **STRING**-backed)

| Generated symbol             | Backing    | Values                                                                                                          | Where it appears |
| ---------------------------- | ---------- | --------------------------------------------------------------------------------------------------------------- | ---------------- |
| `PaymentPaymentStatus`       | **string** | `pending`, `awaiting_confirmation`, `pending_approval`, `paid`, `failed`, `refunded`, `partial_refund`             | `Payment.status` |
| `PaymentGatewayProvider`     | **string** | `cod`, `bank_transfer`, `paymob`, `system_credit`                                                                | `Payment.provider` |
| `PaymentIntentStatus`        | **string** | `pending`, `requires_action`, `processing`, `succeeded`, `failed`, `cancelled`                                    | *not serialized on this surface* |
| `GatewayKind`                | **string** | `online`, `manual`                                                                                                | *not serialized on this surface* |

`PaymentStatus` is emitted **module-prefixed as `PaymentPaymentStatus`** by
`scripts/generate-backend-types.mjs` because the name collides with `Order`'s `PaymentStatus`
(`frontend-implementation-plan.md:858-863`). Both are `enum …: string`
(`Modules/Payment/App/Enums/PaymentStatus.php:7`, `Modules/Order/App/Enums/PaymentStatus.php:7`) and
currently carry **identical case sets** — but they are two separate backend enums and may diverge.
Import `PaymentPaymentStatus` on this screen; never `OrderPaymentStatus`, and never the bare
`PaymentStatus` (that symbol does not exist in the generated output).

`PaymentGatewayProvider` also exposes `selectableValues()` server-side, which excludes
`system_credit` (`PaymentGatewayProvider.php:75-81`) — that filter is for the tenant gateway-config
form. On this read-only surface **all four values can appear** in data, including `system_credit`
(zero-total settlement), so the provider chip/filter must render all four.

### Money fields — **string-typed, never `parseFloat`**

| Field             | Column                            | Frontend type |
| ----------------- | --------------------------------- | ------------- |
| `amount`          | `decimal(12,2)` (migration `:18`) | `string`      |
| `refunded_amount` | `decimal(12,2)` (migration `:27`) | `string`      |

Both are `(string)`-cast in the Resource (`PaymentResource.php:36,37`) on top of Eloquent
`decimal:2` casts (`Payment.php:50-51`). Treat both as opaque strings end-to-end and format for
display only (`frontend-implementation-plan.md:557`). Note the columns are `DECIMAL(12,2)`, not the
`DECIMAL(10,2)` the plan generalizes — wider, same rule.

`currency_id` exists on the model and table but is **not serialized by the admin Resource** — see
Constraint 5.

## Payload and Response Shapes

### Write payloads — none

This feature issues **no** write requests. There is no create/update/delete/action payload to
document.

### List query

`GET /api/admin/v1/payments`. Pagination: `page`, `per_page` (**default 15** —
`PaymentController.php:40`; note this differs from the `BaseController` default of 10 used by
CRUD features such as shipping-providers). Filters are camelCase query params serialized by
`query-params.util.ts` (`frontend-implementation-plan.md:559`).

The controller passes `$request->query()` **straight through with no whitelist**
(`PaymentController.php:38-41`), so the effective filter set is exactly what
`PaymentFilter` implements:

| Query param        | Implemented at                | Behavior |
| ------------------ | ----------------------------- | -------- |
| `search`           | `PaymentFilter.php:11-17`     | `LIKE %…%` on `provider` **or** `provider_transaction_id` only — **not** on order id, tenant, or customer |
| `status`           | `PaymentFilter.php:19-22`     | exact match; send the **string** value (`paid`), not an int |
| `tenantId`         | `PaymentFilter.php:24-27`     | exact `tenant_id` |
| `orderId`          | `PaymentFilter.php:29-32`     | exact `order_id` |
| `userId`           | `PaymentFilter.php:37-40`     | `whereHas('order', user_id = …)` — payments carry no `user_id` of their own |
| `paymentIntentId`  | `PaymentFilter.php:42-45`     | exact `payment_intent_id` |
| `provider`         | `PaymentFilter.php:47-50`     | exact match; string enum value |
| `currencyId`       | `PaymentFilter.php:52-55`     | exact `currency_id` — **but `currency_id` is not returned**, see Constraint 5 |
| `amountRange`      | `PaymentFilter.php:57-64`     | `whereBetween('amount', …)`; **two-element array only**, silently no-op otherwise |
| `dateRange`        | `PaymentFilter.php:66-73`     | `whereBetween('created_at', …)`; two-element array only |

Ordering is fixed: `->latest()` = `created_at DESC` (`PaymentRepository.php:52-53`). There is **no
`sortBy`/`sortDirection` support** on this endpoint — that machinery lives in `BaseController`,
which this controller does not extend. Render the table headers as non-sortable.

### List / detail row

`GET /payments` → `Paginated<Payment>` via `PaymentCollection` (`PaymentCollection.php:12-23`);
`GET /payments/{id}` → `Payment` via the **same** `PaymentResource`.

```jsonc
// PaymentResource — identical for index rows and show
{
  "id": 812,
  "tenant_id": 3,
  "order_id": 4471,
  "provider": "paymob",                       // PaymentGatewayProvider (STRING enum)
  "provider_transaction_id": "pm_9f21c7ab",   // gateway reference; null for manual/zero-total
  "amount": "249.00",                          // STRING money
  "status": "paid",                            // PaymentPaymentStatus (STRING enum)
  "refunded_amount": "0.00",                   // STRING money
  "paid_at": "2026-08-02T11:04:19+00:00",      // ISO-8601, nullable
  "refunded_at": null,                          // ISO-8601, nullable
  "metadata": { "rejection_reason": "…" },     // free-form JSON object or null — see Constraint 4
  "has_proof": false,                           // boolean; proof_path itself is never exposed
  "created_at": "2026-08-02T10:58:00+00:00",
  "updated_at": "2026-08-02T11:04:19+00:00"
}
```

```jsonc
// Envelope for the list (C1) — NOTE the non-standard pagination keys, Constraint 7
{
  "data": {
    "data": [ /* PaymentResource[] */ ],
    "pagination": {
      "total": 412, "count": 15, "per_page": 15,
      "current_page": 1, "total_pages": 28
    }
  },
  "success": true,
  "statusCode": 200
}
```

### What `show` adds over `index` — **nothing**

This is the headline finding of this document and it is deliberate to state plainly:
`PaymentController::show()` returns `new PaymentResource($this->paymentService->getPaymentGlobal($payment))`
(`PaymentController.php:49-54`) using the **same Resource class** the collection maps over
(`PaymentCollection.php:14`), and `PaymentRepository::findByIdGlobal()` performs a bare
`Payment::where('id', $id)->firstOrFail()` with **no `->with()` and no relation loading**
(`PaymentRepository.php:38-41`). See Constraint 3 for the consequences.

Therefore the detail screen's "gateway/provider metadata, transaction references, linked order,
status history" must be assembled as follows:

| Detail-screen concern    | Where it actually comes from |
| ------------------------ | ----------------------------- |
| Gateway / provider       | `provider` (string enum) + `provider_transaction_id` on the payment itself. There is **no** gateway record, no gateway name, no `GatewayKind` (`online`/`manual`) on this payload — the tenant's `payment_gateways` row is not exposed to the admin guard at all. Derive online-vs-manual client-side from the provider value if you must label it (`paymob` = online; `cod`/`bank_transfer`/`system_credit` = manual, per `Modules/Payment/App/Gateways/`), and mark that derivation as a client-side heuristic in code. |
| Transaction reference    | `provider_transaction_id`, nullable. The DB has `unique(['provider','provider_transaction_id'])` with NULLs distinct (migration `:40`), so manual/zero-total payments legitimately have `null` here. |
| Linked order             | `order_id` only — a bare integer. Render it as a deep-link into the Orders feature (`/orders/{order_id}`), gated on `orders.*.show`; the order number, customer, and totals are **not** in this payload. |
| Owning tenant            | `tenant_id` only — a bare integer, see Constraint 6. |
| Payment intent           | Not serialized. `payment_intent_id` exists on the model (`Payment.php:33`) and is filterable (`paymentIntentId`) but is **absent from `PaymentResource`** — you can filter by an id you can never read from this API. |
| Status history / audit   | **Does not exist on this surface.** There is a `payment_events` table and a `PaymentEvent` model, but no admin route, controller, resource, or eager-load exposes it. The only audit-ish data reaching the browser is whatever the gateway/manual-rejection flow happened to write into `metadata` — see Constraint 4. |
| Proof of payment         | `has_proof` boolean only. `proof_path` is in the model's `$hidden` (`Payment.php:61-63`) and the Resource comments that it is "hidden on the model and never serialized as a URL" (`PaymentResource.php:41`). There is **no admin endpoint that serves the proof file.** Render `has_proof: true` as an informational badge, never as a link. |
| Who confirmed a manual capture | Not serialized. `confirmed_by_id`/`confirmed_by_type` are a `nullableMorphs` pair on the table (migration `:30`) and fillable on the model, but absent from `PaymentResource`. |

## Validation Rules

**N/A — justified.** This surface has no `Store*`/`Update*` FormRequest of any kind: the module's
`App/Http/Requests/` tree contains only `Api/Payment/`, `Tenant/Payment/`, and
`Tenant/PaymentGateway/` directories — there is **no `Requests/Admin/`** directory at all. Both
admin actions take no body, and `{payment}` is validated by the router's `whereNumber` constraint
(`admin-api.php:19`), not by a request class. Consequently **422 is unreachable on this feature**;
do not wire form-error mapping, and do not build a reactive form.

Query parameters are likewise unvalidated — an unknown or malformed filter is silently dropped by
`tucker-eric/eloquentfilter` rather than rejected (see Constraint 2 for the one place that bites).

## Verified Contract Constraints

1. **Read-only is a hard fact of the route file, not a policy choice — do not build a
   refund-issuing or payment-capture control here.** `Modules/Payment/routes/admin-api.php` declares
   exactly two `Route::get` entries and nothing else (`:18-19`); its own header comment reads
   "Platform admin has read-only cross-tenant access to payment transactions" (`:11`).
   `PaymentService` *does* expose `approveManualCapture`/`rejectManualCapture`
   (`PaymentService.php:426-533`), but those are reachable only through
   `Tenant/PaymentController` on the `tenant-api` guard with `tenantPermission:` middleware — a
   different application. Refunds are likewise created only on the tenant guard (see
   `refunds.md`). **If a product request arrives for "refund this payment from the admin console",
   the correct answer is that the endpoint does not exist and must be added backend-side first.**
2. **`amountRange` and `dateRange` silently no-op unless sent as a two-element array.**
   `PaymentFilter::amountRange()`/`dateRange()` return `$this` unchanged when
   `is_array($range) && count($range) === 2` is false (`PaymentFilter.php:57-73`). A scalar, a
   one-sided range, or a `{from,to}` object produces **no error and no filtering** — the operator
   sees an unfiltered list that looks filtered. Serialize as `amountRange[]=10&amountRange[]=500`
   and `dateRange[]=…&dateRange[]=…`, and disable the "Apply" affordance until both ends of the
   range are set. (Unlike the confirmed whitelist/filter mismatches elsewhere in this repo — e.g.
   `vendor-documents.md` Constraint 4 — Payment has **no** controller whitelist, so every
   `PaymentFilter` method is genuinely reachable; this is the only silent-drop hazard here.)
3. **`show` returns byte-for-byte the same shape as an `index` row.** Same `PaymentResource`
   (`PaymentController.php:52`, `PaymentCollection.php:14`), no `->with()` anywhere in
   `findByIdGlobal` (`PaymentRepository.php:38-41`). Practically: the detail screen can be
   rendered **entirely from the list row already in memory** — the `show` call exists only to
   deep-link/refresh. Design the detail screen to hydrate optimistically from the list row and
   treat `show` as a refresh, and do **not** promise operators any field on detail that is not
   already on the list.
4. **`metadata` is an untyped free-form JSON blob — render it defensively.** Cast `'metadata' =>
   'array'` (`Payment.php:54`), column `json … nullable` (migration `:26`). Its contents are
   written by two unrelated code paths: gateway webhook normalization, and manual-capture rejection
   which merges `{rejection_reason, rejected_by_type, rejected_by_id, rejected_at}`
   (`PaymentService.php:512-517`). Nothing validates or documents its schema. Do **not** type it as
   an interface with named fields and do not build UI that depends on a key being present; render
   it as a collapsible key/value inspector, and if you surface `rejection_reason` specially, guard
   it with an existence check. It is also the only place a rejection reason is visible to a platform
   admin at all.
5. **`currency_id` is filterable but never returned — all money on this screen is
   currency-ambiguous.** `currencyId` is an implemented filter (`PaymentFilter.php:52-55`) and
   `currency_id` is a non-nullable FK on the table (migration `:19-20`), yet `PaymentResource`
   omits it entirely (`PaymentResource.php:29-45`). **You cannot render `amount` with its currency
   symbol from this endpoint.** Render the raw decimal string with a neutral/unspecified currency
   treatment, or add a platform-default-currency assumption *explicitly labelled as an assumption*
   in the UI. Flagged as a backend gap below; do not guess a currency.
6. **The owning-tenant column is an id, not a name — `tenant` is neither eager-loaded nor
   serialized.** The `Payment` model *does* define `tenant(): BelongsTo`
   (`Payment.php:70-73`), but neither `listGlobal` nor `findByIdGlobal` calls `->with('tenant')`
   (`PaymentRepository.php:38-55`), and `PaymentResource` emits only the scalar `tenant_id`
   (`PaymentResource.php:31`). This directly conflicts with the plan's requirement that "every row
   on a cross-tenant list shows its owning tenant as a column"
   (`frontend-implementation-plan.md:454-455`) and with the Definition of Done
   (`:1376`). **Workaround for the frontend:** resolve names client-side from the cached
   `GET /tenants/list-dropdown` reference data (`frontend-implementation-plan.md:448`, cached per
   §6.7 `:626-627`) and map `tenant_id → name` in the table — do not issue an N+1 per-row request.
   Raised as a backend gap below.
7. **The list `pagination` object uses non-standard keys — `count` and `total_pages` instead of
   `last_page`/`from`/`to`.** `PaymentCollection::toArray()` emits
   `{total, count, per_page, current_page, total_pages}` (`PaymentCollection.php:15-21`), whereas
   the documented envelope and the `Pagination` interface expect
   `{total, per_page, current_page, last_page, from, to}`
   (`frontend-implementation-plan.md:469-472`, `:492-499`). `ApiClient.toPaginated()` normalizes
   `data`-vs-`items` (`:514-517`) but **does not** remap pagination keys, so a naive binding gets
   `last_page === undefined` and the paginator renders with no last page and no "showing X–Y of Z".
   Handle it in the shared client with a tolerant mapper (`last_page ?? total_pages`,
   `from`/`to` derived from `current_page`/`per_page`/`count`) rather than in this feature.
   `Refund`'s and `ShippingProvider`'s collections use the standard keys — Payment is the odd one
   out, so a per-feature workaround would be wrong.
8. **404s from this feature are NOT in the project envelope, and the payment one leaks the model
   class name.** `findByIdGlobal` uses `firstOrFail()` (`PaymentRepository.php:40`), and there is no
   renderer for `ModelNotFoundException` in `bootstrap/app.php`'s `withExceptions` block (it
   registers renderers only for `TenantNotResolvable|TenantContextMissing`, `AuthenticationException`,
   `RouteNotFoundException`, and `WalletException` — `bootstrap/app.php:88-157`). The browser
   therefore receives Laravel's default 404 body, e.g.
   `{"message":"No query results for model [Modules\\Payment\\App\\Models\\Payment] 999"}` — **no
   `success`, no `statusCode`, and an internal namespace in the message.** The `error` interceptor
   must never render `message` from a 404 verbatim; substitute the local "Not found." copy
   (`frontend-implementation-plan.md:420`). Raised as a backend gap below.
9. **403 is correctly enveloped and must not log the user out.** `CheckPermission` throws an
   `HttpResponseException` with `{message, success:false, statusCode:403}` at HTTP 403
   (`Modules/Admin/App/Http/Middleware/CheckPermission.php:26-30`) — deliberately 403, not 401.
   Apply the standard policy: toast/redirect to `/forbidden`, never clear the session
   (`frontend-implementation-plan.md:419`).
10. **No `X-Tenant-ID`, ever.** The admin surface has no tenant-header interceptor
    (`frontend-implementation-plan.md:412`, `:443`). Tenant narrowing is the `tenantId` query
    filter. Confirmed at the repository level: `Payment` uses `BelongsToCurrentTenant`
    (`Payment.php:22`), but `listGlobal`/`findByIdGlobal` bypass `CustomBaseRepository`'s
    tenant predicate entirely by querying the model directly (`PaymentRepository.php:38-55`), and
    Stancl's scope is inert without initialized tenancy.
11. **Gating is UX only.** Both actions sit behind `*appHasPermission('payments.transactions.show')`
    using the generated key from `Modules/Payment/config/acl.php:11`; the server re-checks on every
    request via the constructor middleware (`PaymentController.php:25`).
    `frontend-implementation-plan.md:377-378`.

## Error Handling

| Status | Where it occurs                                    | Rendering |
| ------ | -------------------------------------------------- | --------- |
| `401`  | Missing/expired JWT on either call                 | One refresh + replay, else clear session → `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`). Enveloped by the `AuthenticationException` renderer (`bootstrap/app.php:103-123`). |
| `403`  | `payments.transactions.show` not held               | Redirect to `/forbidden`; **never** log out (Constraint 9) |
| `404`  | Unknown or non-existent payment id on `show`        | "Not found." — **discard the server `message`**, it is un-enveloped and leaks the model FQCN (Constraint 8) |
| `404`  | Non-numeric id in the URL                           | Rejected by the router's `whereNumber` before the controller (`admin-api.php:19`); same local copy |
| `5xx` / network | Query/serialization failure                | Error state + retry (`frontend-implementation-plan.md:423`) |

**Never happens here:** `422` (no FormRequest exists on this surface — see Validation Rules);
`429` (no `throttle:` middleware on either admin route); any write-conflict/state-machine error
(nothing is written); a domain error about capture or refund state (those endpoints are on other
guards, Constraint 1).

## Screen States

| Screen         | States |
| -------------- | ------ |
| Payment list   | loading · error + retry · ready: table (owning tenant *resolved client-side*, order deep-link, provider chip, status chip, `amount`, `refunded_amount`, `paid_at`, `created_at`) · filtered (`search`, `status`, `provider`, `tenantId`, `orderId`, `userId`, `paymentIntentId`, `currencyId`, `amountRange`, `dateRange`) · **no sortable headers** (fixed `created_at DESC`) · plain empty state with **no create CTA** (nothing to create) · out-of-range page recovery · "All tenants" scope badge in the header |
| Payment detail | loading · error + retry · not-found · ready: identity block (id, tenant, order deep-link), gateway block (provider chip, `provider_transaction_id` with copy-to-clipboard, `has_proof` badge), money block (`amount`, `refunded_amount`, both as opaque strings, currency unresolved — Constraint 5), timeline block built from `paid_at`/`refunded_at`/`created_at`/`updated_at` **only** (there is no status-history collection — see Known Limitations), `metadata` inspector (collapsible, defensive — Constraint 4) · **no action bar**: no capture, approve, reject, refund, void, or delete controls exist |
| Empty filter result | distinct from the plain empty state — offer "clear filters", since a mis-shaped `amountRange`/`dateRange` cannot cause this (it no-ops) but a legitimate narrow filter can |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Backend copy for the enums already exists in both
  locales: `Modules/Payment/lang/en/app.php:5-13` and `Modules/Payment/lang/ar/app.php` under
  `payment-status.*` and `gateway-provider.*`. Reuse those English/Arabic pairs as the source of
  truth for chip labels rather than inventing new wording.
- **The enum `label()` methods are not usable client-side and are not serialized here.**
  `PaymentStatus::label()` and `PaymentGatewayProvider::label()` return `__()` translation lookups
  (`PaymentStatus.php:17-28`, `PaymentGatewayProvider.php:21-29`), and — unlike the Refund admin
  resource — `PaymentResource` emits **no `*_label` field at all**. The generator emits only a
  humanized fallback map (`frontend-implementation-plan.md:864-868`), so map the string enum values
  through the frontend i18n dictionary via `status-chip`/`enumLabel`. Never render a raw
  `partial_refund` to an operator, and never hardcode a literal (`:554`).
- `Modules/Payment/lang/en/app.php:29-35` still contains `gateway-provider.stripe` and `.tap` keys
  for cases removed from the enum (`PaymentGatewayProvider.php:7-13` documents the removal as
  BUG-009). Harmless dead keys — **do not** add `stripe`/`tap` to the frontend provider dictionary
  or filter options; they can never appear in data.
- Numerals: money strings are rendered, not parsed; apply locale digit/separator formatting at the
  display layer only.
- Layout uses logical CSS properties; the `provider_transaction_id` and `metadata` inspector are
  LTR-locked technical content — force `dir="ltr"` on those specific values inside the RTL layout
  so gateway references are not visually reordered. Verify light/dark, LTR/RTL, and the narrow-width
  stacked-card table.

## Shared Building Blocks

Consumes `data-table` (pagination only, **sorting disabled**), `filter-bar`, `status-chip` /
`enumLabel` for the two string enums, `<app-tenant-select>` as the `tenantId` filter
(`frontend-implementation-plan.md:448`), `not-found-state`, and the "All tenants" page-header badge
(`:449-451`). Needs a **date-range control that emits a two-element array** and refuses to submit a
half-filled range (Constraint 2) — reusable by `refunds.md` and every other `dateRange` filter in
the app. Needs a small **JSON inspector** for `metadata` (Constraint 4), not yet exercised by the
CRUD blueprint features. Does **not** consume: forms, `unsavedChangesGuard`, `ConfirmDialog`,
`image-upload`, `<app-export-button>` (no export route — Endpoints).

The tolerant pagination mapper required by Constraint 7 belongs in `ApiClient`, not in this feature.

## Verification

- `payments-api.service.spec.ts` should assert: exactly two methods exist, `GET /payments` and
  `GET /payments/{id}`, verified against `admin-api.php:18-19`; **no** store/update/destroy/action
  method is defined on the service class (a compile-time or reflective assertion, so a future
  contributor cannot quietly add one); `per_page` defaults to 15, not 10
  (`PaymentController.php:40`); `X-Tenant-ID` is never present on either request; `amountRange` and
  `dateRange` serialize as repeated array params and are omitted entirely when only one end is set;
  `status`/`provider` are sent as **strings**.
- Component specs should cover: the paginator renders correctly from the non-standard
  `{count, total_pages}` pagination object (Constraint 7); a 404 renders local "Not found." copy and
  the raw server `message` never reaches the DOM (Constraint 8); `metadata: null` and
  `metadata: {}` both render without throwing; `provider_transaction_id: null` renders a dash, not
  "null"; `amount` is never passed through `parseFloat` (lint rule or explicit assertion); the
  detail screen renders fully from a list row with no additional fields expected (Constraint 3);
  no action buttons are present on the detail screen at all.

## Known Limitations and Open Questions

- **No status history / audit trail on this surface.** `payment_events` rows exist
  (`Modules/Payment/App/Models/PaymentEvent.php`, `PaymentEventFilter.php`,
  `2026_06_20_210300_create_payment_events_table.php`) and drive webhook idempotency, but **no
  admin route, controller, or Resource exposes them**. The "status history" a payments-oversight
  detail screen would normally show cannot be built today. Backend follow-up: add
  `GET /payments/{id}/events` (or a `whenLoaded('events')` block on `PaymentResource`) behind
  `payments.transactions.show`. Until then, present the four timestamps as the timeline and do not
  imply completeness.
- **No currency on the payload (Constraint 5)** — the single most user-visible gap. Every amount
  renders without a symbol. Backend follow-up: add `currency_id` (ideally an embedded
  `{id, code, symbol}`) to `PaymentResource`.
- **No tenant name (Constraint 6)** — the plan's cross-tenant column rule cannot be satisfied from
  this payload alone. Backend follow-up: `->with('tenant')` in `listGlobal`/`findByIdGlobal` plus a
  `tenant` block on the Resource, matching how other cross-tenant admin lists do it. The
  client-side dropdown-join workaround is acceptable but adds a reference-data dependency to a
  screen that otherwise has none.
- **`payment_intent_id` is filterable but unreadable** — an operator can never obtain an intent id
  from this UI to type into the filter. Either serialize it or drop the filter; currently it is
  reachable only by someone reading the database.
- **`payments.gateways.manage` and `payments.export` are declared permissions with no admin route**
  (`config/acl.php:12-13`; confirmed in prose at `documentation/modules/payment.md:220-221`).
  Assigning them to a role grants nothing. Do not render nav entries or buttons for them. Flag to
  backend as either "wire the routes" or "remove the keys" — a permission that grants nothing is a
  latent audit/UX trap.
- **Un-enveloped 404 leaking the model FQCN (Constraint 8)** is a cross-cutting backend issue, not
  specific to payments, but this feature is one of the places it surfaces. Recommend a global
  `ModelNotFoundException` / `NotFoundHttpException` renderer in `bootstrap/app.php` returning
  `{data:null, success:false, statusCode:404, message}` with a generic message.
- **`status` is a database-native `enum(...)` column** (migration `:24`), which contradicts the
  project's own standing convention that closed sets persist as `tinyInteger` (CLAUDE.md,
  *Conventions used everywhere*). Where prose and code disagree, this document follows the code:
  the value on the wire **is a string**. Noted only so that a future migration to int-backing is
  recognized as a breaking contract change for this screen, not a cosmetic one.
- **`documentation/modules/payment.md` is accurate on this surface** — its admin table (`:242-247`)
  and its "admin surface is read-only today" statement (`:220-221`) match the route file. No
  prose-vs-code conflict to resolve for the admin guard. (Its broader narrative covers the tenant
  and webhook surfaces, which are out of scope here.)
