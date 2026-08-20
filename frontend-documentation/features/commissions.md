# Commissions — Finance

## Scope

Platform-admin oversight of marketplace commission economics: a **read-only** cross-tenant ledger
of per-order-item commission snapshots (`GET /commissions`, `GET /commissions/{id}`), a **flat
aggregate reporting endpoint** (`GET /commissions/reports`), and a **read + append-only** manual
adjustment ledger (`GET /commission-adjustments`, `POST /commission-adjustments`).

**There is no create, update, or delete for commissions themselves.** `OrderItemCommission` rows
are written by the capture pipeline (`CreateOrderItemCommissionAction`, driven by
`OnOrderConfirmedListener`) and are immutable once settled
(`Modules/Commission/App/Models/OrderItemCommission.php:79-97`). The only write this surface
exposes is `POST /commission-adjustments`, which **appends** a compensating row — it never edits or
reverses an existing commission in place. Commission **rules** (`CommissionRule`) are a
tenant-surface resource only; there is no admin route for them (see Constraint 3).

Users: platform finance operators holding `commission.show` / `commission.report` /
`commission.adjust`. Referenced in the implementation plan at §10 → Finance
(`frontend-implementation-plan.md:948`) and built in **Phase 11 — Layer 8**
(`frontend-implementation-plan.md:1174-1177`).

Source: `Modules/Commission/routes/admin-api.php`,
`Modules/Commission/App/Http/Controllers/Admin/{CommissionController,CommissionAdjustmentController}.php`,
`Modules/Commission/App/Http/Requests/Admin/CommissionAdjustment/StoreCommissionAdjustmentRequest.php`,
`Modules/Commission/App/Http/Resources/Tenant/{Commission,CommissionAdjustment}/`,
`Modules/Commission/App/Models/{OrderItemCommission,CommissionAdjustment}.php`,
`Modules/Commission/App/Enums/`, `Modules/Commission/App/Filters/`,
`Modules/Commission/App/Queries/{CommissionByVendorQuery,CommissionByCategoryQuery,MarketplaceTakeRateQuery,ClawbackRatioQuery}.php`,
`Modules/Commission/App/Actions/CreateCommissionAdjustmentAction.php`,
`Modules/Commission/App/Exceptions/CommissionConfigurationException.php`,
`Modules/Commission/config/acl.php`, `Modules/Commission/Database/migrations/`,
`Modules/Commission/lang/{en,ar}/app.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Commission/routes/admin-api.php:20-29`

| Operation           | Method | Path                      | Permission middleware  | Frontend method             |
| ------------------- | ------ | ------------------------- | ---------------------- | --------------------------- |
| List commissions    | `GET`  | `/commissions`            | `commission.show`      | `list(query)`               |
| Reports (aggregate) | `GET`  | `/commissions/reports`    | `commission.report`    | `reports(query)`            |
| Show commission     | `GET`  | `/commissions/{id}`       | `commission.show`      | `show(id)`                  |
| List adjustments    | `GET`  | `/commission-adjustments` | `commission.show`      | `listAdjustments(query)`    |
| Create adjustment   | `POST` | `/commission-adjustments` | `commission.adjust`    | `createAdjustment(payload)` |

- **The permission middleware is declared in the controller constructors, not the route file.**
  `admin-api.php:20` applies only `auth:admin-api`; the `permission:` layer lives at
  `CommissionController.php:28-29` and `CommissionAdjustmentController.php:29-30`. This differs from
  `loyalty.md`/`wallet.md`, where the permission sits inline on the route. Read the controller, not
  the route file, when auditing this module's gating.
- Route ordering is safe: `commissions/reports` is registered *before* `commissions/{commission}`
  and the wildcard is constrained with `->whereNumber('commission')` (`admin-api.php:22-25`), so
  `/commissions/reports` can never be swallowed by the show route.
- **No `/export`, no `/import`, no `/list-dropdown`, no `PUT`/`PATCH`/`DELETE` anywhere on this
  surface.** Do not build an export button for this feature — the async/sync export decision of
  §6.5 does not arise. (An `ExportVendorStatementJob` exists in the module but is wired only to the
  **tenant** surface, not to `admin-api.php`.)
- `X-Tenant-ID` is never sent (`frontend-implementation-plan.md:443`). Cross-tenant scoping is done
  with the `tenantId` query filter and the `tenant_id` body field — see §5.1.

## Screens

Sidebar group **Finance → Commissions**; group/entry hidden when `commission.show` is not
permitted. Routes lazy-loaded; guard failure redirects to `/forbidden`, never ends the session
(`frontend-implementation-plan.md:670-675`).

| Route                          | Screen                | Route permission     | Other guards          |
| ------------------------------ | --------------------- | -------------------- | --------------------- |
| `/commissions`                 | Commission ledger     | `commission.show`    | —                     |
| `/commissions/:id`             | Commission detail     | `commission.show`    | —                     |
| `/commissions/reports`         | Reports dashboard     | `commission.report`  | —                     |
| `/commission-adjustments`      | Adjustment ledger     | `commission.show`    | —                     |
| `/commission-adjustments/new`  | Record adjustment     | `commission.adjust`  | `unsavedChangesGuard` |

Deviations from the standard feature route shape (`frontend-implementation-plan.md:664-667`): there
is no `:id/edit` for either resource and no `:id` detail for adjustments — the API exposes neither.
`/commissions/reports` must be registered **before** `/commissions/:id` in the Angular route array
too, or the Angular router will match `reports` as an `:id`.

Because commissions and adjustments are two distinct backend resources sharing one permission for
read (`commission.show`), they can be presented as two tabs of one "Commissions" page or as two
sidebar entries — either satisfies the contract. Both lists carry the **"All tenants"** badge
required for cross-tenant oversight screens (`frontend-implementation-plan.md:450-452`).

## Models

`OrderItemCommission` (list + detail share one shape, see Constraint 5),
`CommissionAdjustment` (list + create-response share one shape),
`CommissionAdjustmentCreatePayload` (the only write payload),
`CommissionListQuery` / `CommissionAdjustmentListQuery` (filters),
`CommissionReports` (a **flat aggregate object**, not a list — Constraint 6).

**Enum backing types (state them per enum — `frontend-implementation-plan.md:554`).** The
assumption that "all `Commission\*` enums are string-backed" is **wrong**; the code is mixed:

| Enum                         | Backing    | Values                                                                                          | Appears on this surface as             |
| ---------------------------- | ---------- | ----------------------------------------------------------------------------------------------- | -------------------------------------- |
| `CommissionStatus`           | **int**    | 1 pending / 2 available / 3 settled / 4 reversed (`CommissionStatus.php:14-17`)                   | `status` (+ `status_label`)            |
| `CommissionAdjustmentType`   | **int**    | 1 refund / 2 return / 3 correction / 4 goodwill / 5 manual (`CommissionAdjustmentType.php:9-13`)  | `type` (+ `type_label`), `type` filter |
| `CommissionResolutionSource` | **string** | `product_rule`…`config_default` (`CommissionResolutionSource.php:11-17`)                          | `resolution_source`                    |
| `CommissionRuleType`         | **string** | `percentage` / `fixed` (`CommissionRuleType.php:11-12`)                                           | `commission_type` — **broken, Constraint 9** |
| `TaxTreatment`               | **string** | `exclusive` / `inclusive` / `inherit` (`TaxTreatment.php:11-13`)                                  | not serialised on this surface         |

`CommissionAdjustmentType::systemOnly()` returns `[1, 2]` (`CommissionAdjustmentType.php:30-33`) —
refund and return are written only by the clawback pipeline and are **rejected** on the admin
create form (Constraint 7).

## Payload and Response Shapes

### `GET /commissions` — paginated list

Query: `per_page` (default 15, `CommissionController.php:37`) plus any filter key implemented by
`OrderItemCommissionFilter` — `tenantId`, `orderId`, `orderItemId`, `vendorId`, `currencyId`,
`status`, `resolutionSource`, `amountRange[]` (2 elements, `commission_amount`), `dateRange[]`
(2 elements, `created_at`) (`OrderItemCommissionFilter.php:13-64`). There is **no `search` and no
`page`-independent sort control** — ordering is hardcoded `created_at DESC`
(`CommissionController.php:36`).

Envelope is `{data, success, statusCode, message}` (`ApiResponseTrait.php:17-27`) but the
pagination block is **`meta`, not `pagination`** — see Constraint 1.

```jsonc
// GET /commissions → NOT the standard Paginated<T>; see Constraint 1
{
  "data": {
    "data": [ /* OrderItemCommissionResource[] */ ],
    "meta": { "current_page": 1, "last_page": 7, "per_page": 15, "total": 100 }
    //         ^ no "from"/"to"; key is "meta", not "pagination"
  },
  "success": true,
  "statusCode": 200,
  "message": "Commissions retrieved."
}
```

Row / detail shape (`OrderItemCommissionResource.php:11-35` — identical for index and show):

```jsonc
{
  "id": 91,
  "tenant_id": 4,                       // int only — NO nested "tenant" object (Constraint 4)
  "order_id": 1201,
  "order_item_id": 5570,
  "vendor_id": 42,
  "currency_id": 1,                     // int only — NO nested "currency" object (Constraint 8)

  // ---- money: DECIMAL, cast decimal:2, explicitly (string)-cast in the Resource ----
  "gross_amount": "250.00",             // string
  "commission_base_amount": "250.00",   // string
  "commission_amount": "25.00",         // string
  "commission_percentage": "10.00",     // string | null (null for a fixed-rate rule)
  "commission_value": "10.00",          // string — the raw rule value (percent or fixed amount)

  "commission_type": "percentage",      // BROKEN in practice — Constraint 9
  "commission_rule_id": 7,              // int | null
  "resolution_source": "vendor_rule",   // raw string, NOT cast to the enum on the model
  "resolution_trace": { /* free-form JSON */ },   // array | null
  "base_components": { /* free-form JSON */ },    // array | null

  "status": 2,                          // CommissionStatus int
  "status_label": "Available",          // server-localised, see i18n
  "settled_at": "2026-08-01T10:00:00.000000Z",   // datetime | null
  "created_at": "2026-08-01T10:00:00.000000Z"
  // there is NO updated_at — const UPDATED_AT = null (OrderItemCommission.php:29)
}
```

`resolution_trace` and `base_components` are unbounded JSON blobs and are returned **on every list
row**, not only on detail. Render them as a collapsed "calculation trace" panel on the detail
screen and do not attempt to render them in a table cell.

### `GET /commissions/{id}` — single object

`data` is one `OrderItemCommissionResource` (`CommissionController.php:52-55`), same fields as
above. No eager loading at all (`CommissionController.php:47`).

### `GET /commissions/reports` — **flat aggregate object, NOT a paginated list**

This is the endpoint most likely to be mis-modelled. `data` is a plain object with four keys; the
shared `data-table` / `Paginated<T>` machinery **does not apply**. There is no `meta`, no
`pagination`, no `per_page`, and no way to page any of the four sections.

Query params (validated inline, `CommissionController.php:65-69`):

| Param       | Rule                        | Behaviour                                              |
| ----------- | --------------------------- | ------------------------------------------------------ |
| `tenant_id` | `nullable, integer, min:1`  | **snake_case, not `tenantId`.** Effectively required — Constraint 2 |
| `from`      | `nullable, date`            | Applied **only if `to` is also present** — Constraint 2 |
| `to`        | `nullable, date`            | Applied **only if `from` is also present** — Constraint 2 |

```jsonc
// GET /commissions/reports?tenant_id=4&from=2026-07-01&to=2026-07-31
{
  "data": {
    "by_vendor": [                       // CommissionByVendorQuery.php:34-39 — array, may be []
      { "vendor_id": 42,
        "commission_count": 118,         // number
        "gross_commission": "2950.00",   // STRING money
        "gross_base": "29500.00" }       // STRING money
    ],
    "by_category": [                     // CommissionByCategoryQuery.php:76-80
      { "category_id": 12,               // number | null  ← LEFT JOIN, null bucket is real
        "commission_count": 40,
        "gross_commission": "900.00" }   // STRING money
    ],
    "take_rate": {                       // MarketplaceTakeRateQuery.php:112-116 — single object
      "total_commission": "2950.00",     // STRING money
      "total_gross": "29500.00",         // STRING money
      "take_rate": "10.00"               // STRING percentage (already ×100, 2dp)
    },
    "clawback_ratio": {                  // ClawbackRatioQuery.php:160-164 — single object
      "total_commission": "2950.00",     // STRING money
      "total_clawback": "150.00",        // STRING money, sign-stripped to positive
      "clawback_ratio": "5.08"           // STRING percentage (already ×100, 2dp)
    }
  },
  "success": true,
  "statusCode": 200
}
```

Note there is **no `message`** on this response — `successResponse()` omits the key when the message
is empty (`ApiResponseTrait.php:22-24`), and `reports()` passes none
(`CommissionController.php:83-88`).

**Every money and percentage value above is a string produced by bcmath**
(`CommissionMath::normalizeScale`, `bcdiv`/`bcmul` at `MarketplaceTakeRateQuery.php:108-110`,
`ClawbackRatioQuery.php:156-158`). Per `frontend-implementation-plan.md:557`, keep them strings
end-to-end; never `parseFloat` them to compute a chart total or a percentage — sum with a decimal
library or let the server do it. `take_rate` and `clawback_ratio` are **already percentages** — do
not multiply by 100 again.

Without `tenant_id` the response is a completely different shape — Constraint 2.

### `GET /commission-adjustments` — paginated list

Query: `per_page` (default 15, `CommissionAdjustmentController.php:38`) plus any key implemented by
`CommissionAdjustmentFilter` — `search` (matches `reason`, plus tenant translated `name`/`code`),
`tenantId`, `vendorId`, `orderId`, `orderItemId`, `refundId`, `orderItemCommissionId`,
`currencyId`, `type`, `actorType`, `actorId`, `amountRange[]`, `dateRange[]`
(`CommissionAdjustmentFilter.php:13-90`). Ordering is hardcoded `created_at DESC`
(`CommissionAdjustmentController.php:37`). Same `meta`-not-`pagination` envelope as above
(`CommissionAdjustmentCollection.php:13-24`).

```jsonc
// one row (CommissionAdjustmentResource.php:11-31); identical to the 201 create response body
{
  "id": 33,
  "tenant_id": 4,                        // int only — no nested tenant (Constraint 4)
  "vendor_id": 42,
  "order_id": 1201,                      // int | null
  "order_item_id": 5570,                 // int | null
  "refund_id": null,                     // int | null — set only by the clawback pipeline
  "order_item_commission_id": 91,        // int | null
  "currency_id": 1,                      // int only (Constraint 8)
  "amount": "-25.00",                    // STRING money; signed — negative = clawback
  "type": 4,                             // CommissionAdjustmentType int
  "type_label": "Goodwill",              // server-localised
  "reason": "Goodwill credit for late delivery",
  "actor_id": 3,                         // int | null
  "actor_type": "Modules\\Admin\\App\\Models\\Admin",  // FQCN string | null — Constraint 10
  "metadata": { /* free-form JSON */ },  // array | null
  "created_at": "2026-08-02T09:12:00.000000Z"
  // no updated_at — const UPDATED_AT = null (CommissionAdjustment.php:19)
}
```

### `POST /commission-adjustments` — the one write on this surface

```jsonc
// POST /commission-adjustments  (application/json)
{
  "tenant_id": 4,                  // required — legitimate body field on the admin surface (§5.1)
  "vendor_id": 42,                 // required
  "currency_id": 1,                // required
  "amount": "-25.00",              // required STRING — see Validation Rules; NEVER send a number
  "type": 4,                       // required int; only 3 | 4 | 5 accepted (Constraint 7)
  "reason": "Goodwill credit…",    // effectively required for every admin-allowed type (Constraint 7)
  "order_id": 1201,                // optional
  "order_item_id": 5570,           // optional
  "order_item_commission_id": 91,  // optional — link to the commission being adjusted
  "metadata": { "ticket": "SUP-991" } // optional object
}
```

Response is **`201` with the full created object** (`CommissionAdjustmentResource`,
`CommissionAdjustmentController.php:66-70`) — this is **not** the message-only convention used by
`admins`/`roles`/`vendor-documents`. Read the returned `id` and `created_at` and prepend the row to
the ledger without a refetch (though a refetch is still safer given the lack of idempotency,
Constraint 11).

Fields you **cannot** send: `refund_id` is validated nowhere and is not read by the controller
(`CommissionAdjustmentController.php:51-64` builds the DTO without it) — it is reserved for the
refund-clawback pipeline. `actor_id`/`actor_type` are derived server-side from the authenticated
admin (`CommissionAdjustmentController.php:48`, `:62-63`) — never send them.

## Validation Rules

Mirrors `StoreCommissionAdjustmentRequest`
(`Modules/Commission/App/Http/Requests/Admin/CommissionAdjustment/StoreCommissionAdjustmentRequest.php:17-50`).

| Field                      | Rule                                                                        | Frontend handling |
| -------------------------- | --------------------------------------------------------------------------- | ----------------- |
| `tenant_id`                | required, integer, `min:1` — **no `exists:` rule** (Constraint 12)           | `<app-tenant-select>` from `/tenants/list-dropdown` |
| `vendor_id`                | required, integer, `min:1` — **no `exists:` rule**                          | vendor picker; the real check is the tenant-vendor approval (Constraint 13) |
| `currency_id`              | required, integer, `min:1` — **no `exists:` rule** (Constraint 12)          | currency select from the Currency feature |
| `amount`                   | required, **`string`**, `regex:/^-?\d+(\.\d{1,2})?$/`, `not_in:0,0.00,-0.00` | text input, not `<input type="number">` — Constraint 14 |
| `type`                     | required, integer, `Rule::in(getValues() minus systemOnly())` → **3, 4, 5**  | select restricted to correction/goodwill/manual |
| `reason`                   | nullable, string, `max:2000` — **but see the after-validator**              | required in practice for 3/4/5 (Constraint 7) |
| `order_id`                 | nullable, integer, `min:1`                                                   | optional link |
| `order_item_id`            | nullable, integer, `min:1`                                                   | optional link |
| `order_item_commission_id` | nullable, integer, `min:1`                                                   | optional link; drives cross-field checks (Constraint 13) |
| `metadata`                 | nullable, array                                                              | key/value editor or hidden |

422 body from this request follows the project envelope
(`BaseFormRequest.php:18-25`): `{errors: {field: [msg]}, message, statusCode: 422}` — note it does
**not** include `success: false`, unlike `errorResponse()`.

`GET /commissions/reports` validates with a bare `$request->validate()`
(`CommissionController.php:65-69`), **not** a `BaseFormRequest` — so its 422 is Laravel's default
`{message, errors}` with **no `statusCode` and no `success` key**. Any generic error-envelope parser
must tolerate a missing `statusCode` on this one endpoint.

## Verified Contract Constraints

1. **Both list collections use `meta`, not `pagination` — a third envelope outlier beyond the two
   documented in §6.1.** `OrderItemCommissionCollection.php:13-24` and
   `CommissionAdjustmentCollection.php:13-24` return
   `{data: [...], meta: {current_page, last_page, per_page, total}}`. The plan's normalizer
   (`frontend-implementation-plan.md:514-517`) reads `d.data ?? d.items` for rows — which works —
   but takes `d.pagination`, which is **`undefined` here**. `from` and `to` are absent entirely.
   Extend `toPaginated()` to `d.pagination ?? d.meta` and treat `from`/`to` as optional, or these
   two lists will render rows with a broken pager. §6.1's "197 of 204 collections" figure does not
   cover these two.
2. **`GET /commissions/reports` without `tenant_id` returns a 200 with a completely different
   payload.** `CommissionController.php:77-81`: when `tenant_id` is absent (or 0) the response is
   `{"data": {"message": "Specify a tenant_id for per-tenant reports (cross-tenant aggregation not
   supported in v1)."}, "success": true, "statusCode": 200}` — **not** an error, and none of
   `by_vendor`/`by_category`/`take_rate`/`clawback_ratio` are present. Treat `tenant_id` as
   **required** in the UI: block the request until a tenant is chosen and never render the reports
   dashboard in an "all tenants" mode. Guard the render on the presence of `data.take_rate`, not on
   `success`. The English sentence is hardcoded in PHP (not a lang key) and will never be Arabic —
   do not display it.
   Additionally, `from`/`to` are applied **only when both are non-null**
   (`CommissionByVendorQuery.php:30`, `CommissionByCategoryQuery.php:72`,
   `MarketplaceTakeRateQuery.php:101`, `ClawbackRatioQuery.php:145`). A half-filled date range is
   silently ignored and you get all-time figures labelled with the operator's partial range — make
   the date-range control atomic (both or neither) in the UI.
3. **Commission *rules* have no admin endpoint, but the ACL ships a key for them.**
   `config/acl.php:19-25` registers `commission-rules.show`, yet `admin-api.php` contains no
   `commission-rules` route — rules are tenant-surface only (`Modules/Commission/routes/tenant-api.php`).
   Do not build a rules screen on this surface and do not gate anything on `commission-rules.show`;
   it is an orphan key. (`commission.manage` appears in `lang/en/app.php:55` as a label but is not
   registered as a permission key at all.) Permission keys are opaque strings — never parse them
   (`frontend-implementation-plan.md:371-372`).
4. **`tenant` is neither eager-loaded nor serialised on either resource.** Both controllers query
   the model directly with no `with()` (`CommissionController.php:34-37`, `:47`;
   `CommissionAdjustmentController.php:35-38`) and both Resources emit only the scalar `tenant_id`
   (`OrderItemCommissionResource.php:13`, `CommissionAdjustmentResource.php:13`). The
   owning-tenant **column required for every cross-tenant list**
   (`frontend-implementation-plan.md:454-455`) therefore cannot be rendered from the row alone.
   Resolve it client-side from the cached `/tenants/list-dropdown` map (§6.7 permits caching
   dropdowns for the session) — do **not** issue a per-row request. Same applies to `vendor_id`:
   no `vendor` object is serialised either, despite the `vendor()` relation existing
   (`OrderItemCommission.php:115-118`). Flagged as a backend gap.
5. **List and detail share one Resource for commissions.** `OrderItemCommissionResource` is used by
   both index (via the collection's `$collects`, `OrderItemCommissionCollection.php:11`) and show
   (`CommissionController.php:53`). `BaseOrderItemCommissionResource` exists
   (`BaseOrderItemCommissionResource.php:11-20`, a 5-field slim shape) but is **unused on the admin
   surface** — every list row therefore carries the full `resolution_trace` and `base_components`
   JSON blobs. Expect large list payloads; keep `per_page` modest (15–25) and do not raise it for a
   "print all" view.
6. **`/reports` is a flat aggregate, not a list.** No pagination, no sorting, no filtering beyond
   the three query params. Model it as a single typed object and render it with cards + charts, not
   the shared `data-table`. `by_vendor` and `by_category` are plain arrays that may be empty and
   may be arbitrarily long — if they need paging, that must be done client-side.
7. **Refund (1) and Return (2) adjustment types are rejected on this surface, and `reason` is
   mandatory for every type that *is* accepted.** `StoreCommissionAdjustmentRequest.php:20`
   computes `array_diff(getValues(), systemOnly())` → `{3, 4, 5}`; `:36-50` adds an after-validator
   requiring a non-blank `reason` for **correction (3), goodwill (4), and manual (5)** — i.e. for
   all three remaining types. So `reason` is effectively `required`, and the `nullable` in the rules
   array is misleading. Mark the field required in the form. **The after-validator attaches the
   wrong message**: it pushes `__('commission::app.adjustments.not-found')` →
   "Commission adjustment not found." onto the `reason` key
   (`StoreCommissionAdjustmentRequest.php:47`, `lang/en/app.php:84`). Override that message
   client-side; showing the server string will confuse operators.
8. **Currency is an opaque `currency_id` and the reports do NOT segregate by currency.** No Resource
   serialises a currency code, symbol, or decimal precision — only `currency_id`
   (`OrderItemCommissionResource.php:17`, `CommissionAdjustmentResource.php:19`). Worse, all four
   report queries **sum across every currency**: `CommissionByVendorQuery.php:20-28` groups by
   `vendor_id` alone, `CommissionByCategoryQuery.php:61-70` by `products.category_id` alone, and
   `MarketplaceTakeRateQuery.php:105-106` / `ClawbackRatioQuery.php:150-151` sum with no currency
   predicate whatsoever. For a tenant trading in more than one currency these totals are
   **arithmetically meaningless**. Render the reports screen with an explicit
   "totals are not currency-segregated" caveat, and resolve `currency_id` to a code via the cached
   currency list on the ledger screens. Flagged as a backend correctness bug, not a display choice.
9. **`commission_type` is a data-type mismatch and will not round-trip.** The column is
   `unsignedTinyInteger('commission_type')->default(1)`
   (`2026_06_20_250100_create_order_item_commissions_table.php:26`), but the model casts it to the
   **string-backed** `CommissionRuleType` (`OrderItemCommission.php:58`) and the capture action
   writes the string value `'percentage'`/`'fixed'` into that integer column
   (`CreateOrderItemCommissionAction.php:116`). MySQL will coerce the string to `0` on write, and
   `0` is not a valid backing value for the enum, so hydrating the row throws before the Resource
   ever runs. **Treat `commission_type` as unreliable: type it `string | null`, never gate UI on it,
   and prefer `commission_percentage !== null` as the practical percentage-vs-fixed signal.** This
   is the highest-severity backend defect found in this module.
10. **`actor_type` is a raw PHP FQCN string, not a friendly type.** `CommissionAdjustmentController.php:63`
    stores `get_class($user)` (e.g. `Modules\Admin\App\Models\Admin`) and the Resource echoes it
    verbatim (`CommissionAdjustmentResource.php:24`). It is also a **usable filter value**
    (`CommissionAdjustmentFilter.php:60-63` matches `actor_type` exactly), so a "created by platform
    admin vs tenant admin" filter must send the full backslash-escaped class name. Map FQCN →
    display label in the frontend dictionary; never render the raw class path.
11. **`POST /commission-adjustments` is NOT idempotent — a repeat submit creates a duplicate row.**
    The only uniqueness guard is `unique(['refund_id', 'order_item_id'])`
    (`2026_06_20_250200_create_commission_adjustments_table.php:42`), and a manual admin adjustment
    has `refund_id = null`, which MySQL treats as always-distinct. There is no request-idempotency
    key, no `firstOrCreate`, and no duplicate check in
    `CreateCommissionAdjustmentAction::validate()` (`:67-120`). Two clicks = two ledger entries =
    two real money movements. **A `ConfirmDialog` before submit is mandatory** (also required by
    `frontend-implementation-plan.md:1380`), the submit button must be disabled for the whole
    in-flight request, and the success path must navigate away from the form rather than leaving it
    resubmittable.
12. **No `exists:` validation on `tenant_id` / `currency_id`.** `StoreCommissionAdjustmentRequest.php:23,25`
    check only `integer, min:1`. A non-existent `tenant_id` is caught indirectly by the
    tenant-vendor approval check (→ 422, Constraint 13), but a non-existent `currency_id` passes
    validation and every domain check, then violates the `currencies` foreign key at insert
    (`2026_06_20_250200_…:29`) → an unmapped `QueryException` → **500**. Source `currency_id` only
    from the currency dropdown; never allow free entry.
13. **The write enforces relationship invariants, not a state machine.**
    `CreateCommissionAdjustmentAction::validate()` (`:67-120`) checks, in order: amount ≠ 0; reason
    present for types 3/4/5; **the vendor is `approved` on that tenant** (a direct
    `tenant_vendors` lookup with `status = 2`, `:86-94`); and, when
    `order_item_commission_id` is supplied, that the commission exists **and** matches the same
    `tenant_id`, `vendor_id` and `currency_id` (`:100-109`), and that any supplied `order_id` /
    `order_item_id` match the commission's own (`:111-117`). Every failure raises
    `InvalidTenantRelationshipException` → **422**. There is **no** check that the adjustment
    keeps the commission's net balance sane, no check against `CommissionStatus::SETTLED`, and no
    reversal ceiling on this path (`ReversalExceedsCommissionException` belongs to the separate
    `ReverseCommissionAction`, not to manual adjustments). **A settled commission can be adjusted
    freely.** Unlike `tenant-vendors`, there is no transition validation to mirror in the UI —
    which makes the confirm dialog (Constraint 11) the only guard the operator gets.
    When `order_item_commission_id` is supplied, the action **overwrites** the submitted `order_id`
    and `order_item_id` with the linked commission's values (`:42-43`) — the returned object may
    therefore differ from what was posted; always read the 201 body rather than echoing the form.
14. **`amount` is a signed decimal *string*, and sign carries the semantics.** The regex
    `/^-?\d+(\.\d{1,2})?$/` (`StoreCommissionAdjustmentRequest.php:19,26`) accepts a leading minus
    and at most 2 decimal places; `not_in:0,0.00,-0.00` blocks zero. Use a **text** input with a
    regex mask, not `<input type="number">` (which will emit `25` or `2.5e1` and can drop the
    string form entirely), and never round-trip the value through a JS `number`
    (`frontend-implementation-plan.md:557`). Negative = a clawback/debit against the vendor;
    positive = a credit. The server re-scales the value with bcmath before persisting
    (`CreateCommissionAdjustmentAction.php:48`), so `"-25"` comes back as `"-25.00"`.
15. **Cross-tenant reads work despite `BelongsToCurrentTenant`.** Both models use the trait
    (`OrderItemCommission.php:24`, `CommissionAdjustment.php:20`), but its global tenant scope only
    engages when tenancy is initialised — which the `admin-api` route group never does
    (`admin-api.php:20` applies `auth:admin-api` only, with no tenancy middleware). Unfiltered
    lists on this surface really are cross-tenant, which is why the `tenantId` filter and the
    "All tenants" badge matter.
16. **Gating is UX only.** Every control sits behind `*appHasPermission` with the generated keys
    `commission.show` / `commission.report` / `commission.adjust` (`config/acl.php:14-16`); the
    server re-checks per action in the controller constructors
    (`CommissionController.php:28-29`, `CommissionAdjustmentController.php:29-30`).

## Error Handling

| Status | Where it occurs                                                       | Rendering |
| ------ | ---------------------------------------------------------------------- | --------- |
| `422`  | `POST /commission-adjustments` field validation                        | Standard field mapping onto `tenant_id`, `vendor_id`, `currency_id`, `amount`, `type`, `reason`, `metadata`; override the bogus `reason` message (Constraint 7) |
| `422`  | `POST /commission-adjustments` domain failure (vendor not approved on tenant; linked commission mismatch; amount 0; blank reason) | `CommissionConfigurationException::render()` (`:25-35`) returns `{success:false, message, statusCode:422, errors: {"commission": [msg]}}` — the errors key is the literal string **`commission`**, not a form field. Route this to a **form-level summary**, not to a control; a naive `setErrors` loop will silently drop it |
| `422`  | `GET /commissions/reports` bad `tenant_id`/`from`/`to`                 | Laravel default shape — `{message, errors}` with **no `statusCode`** (`CommissionController.php:65`); tolerate the missing key |
| `404`  | unknown id on `GET /commissions/{id}`                                  | `abort(404, __('commission::app.commissions.not-found'))` (`CommissionController.php:47-50`) — a bare `{"message": "…"}`, **not** the `{data, success, statusCode}` envelope. Not-found state, never a logout (`frontend-implementation-plan.md:420`) |
| `403`  | permission denied at the controller middleware                          | Toast + redirect to `/forbidden`; never ends the session |
| `500`  | non-existent `currency_id` on create (Constraint 12)                    | Generic error state with retry; the FK violation surfaces as an unmapped exception |
| `401`  | expired token                                                           | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:418`) |

Never happens here: a `400` "already adjusted" (no idempotency, Constraint 11); a settled-commission
rejection on the adjustment path (Constraint 13); a `429` (no `throttle:` middleware on any of the
five routes); a tenant-header refusal (`X-Tenant-ID` is never sent).

## Screen States

| Screen                  | States |
| ----------------------- | ------ |
| Commission ledger       | loading · error + retry · ready: table (owning tenant resolved client-side per Constraint 4, vendor, order/order-item, `commission_amount`, `commission_percentage`, `status` chip, `resolution_source` chip, `created_at`) · filtered by `tenantId`/`vendorId`/`currencyId`/`status`/`resolutionSource`/`orderId`/`orderItemId`/`amountRange`/`dateRange` — **no free-text search on this list** · "All tenants" badge when `tenantId` is unset · plain empty (no create action — read-only) · out-of-range page recovery (note the `meta` pager, Constraint 1) |
| Commission detail       | loading · error + retry · not-found (bare-`message` 404) · ready: money summary (all string-formatted), rule/resolution panel, collapsible `resolution_trace` and `base_components` JSON viewers, settled banner when `status === 3` · **no edit, no delete, no actions** |
| Reports dashboard       | **tenant-not-selected** (initial state — do not call the endpoint; Constraint 2) · loading · error + retry · ready: take-rate and clawback KPI cards + `by_vendor` / `by_category` tables, with a persistent "not currency-segregated" caveat (Constraint 8) · partially-empty (`by_vendor: []` while `take_rate` is present is normal for a period with no captures) · degraded (`data.take_rate` absent → the tenant-required message shape; re-render the tenant prompt) |
| Adjustment ledger       | loading · error + retry · ready: table (tenant, vendor, `amount` with sign colouring, `type` chip, `reason` truncated, actor label, `created_at`) · free-text `search` **is** supported here · create button gated on `commission.adjust` · plain empty |
| Record adjustment form  | ready: tenant select → vendor select → currency select → type select (3/4/5 only) → amount text input with regex mask → required reason → optional order/order-item/commission links → optional metadata · **ConfirmDialog summarising tenant, vendor, signed amount and type before submit (mandatory, Constraint 11)** · submitting (button disabled for the full round-trip) · success → navigate to the ledger with the 201 row highlighted · failure → field 422s inline, domain 422s in a form-level summary · unsaved-changes confirm on navigate-away |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists in
  `Modules/Commission/lang/{en,ar}/app.php` — reuse the en/ar pairs rather than inventing new
  wording: `commissions.*` (`list-retrieved`, `retrieved`, `not-found`), `adjustments.*`
  (`list-retrieved`, `created`, `not-found`), `commission-status.*`, `adjustment-type.*`,
  `resolution-source.*`, `rule-type.*`, `tax-treatment.*`, and `errors.*`
  (`lang/en/app.php:5-97 of 98`, mirrored in `lang/ar/app.php`).
- **Unlike `vendor-documents.md`/`roles.md`, this module's enum `label()` methods are genuinely
  bilingual** — they resolve through `__('commission::app.…')` and both `lang/en` and `lang/ar`
  carry every key (`CommissionStatus.php:20-26`, `CommissionAdjustmentType.php:15-24`). So
  `status_label` and `type_label` respond correctly to `Accept-Language`. Even so, prefer mapping
  the **int value** through the frontend dictionary and keep the server labels as a fallback: the
  chip colour has to be derived from the value anyway, and `resolution_source` and `commission_type`
  arrive with **no** `_label` companion at all and must be mapped client-side regardless.
- The hardcoded English sentence returned by `/reports` without `tenant_id`
  (`CommissionController.php:79`) is **not** translatable — never display it (Constraint 2).
- Money and percentage strings: render with the app's locale number formatter for **display only**,
  and keep the raw string for any copy/export affordance. In Arabic, force the sign and the
  currency affix into the correct logical position and verify a negative `amount` (`-25.00`) does
  not render with a trailing minus under RTL bidi — this is the classic failure on a signed-money
  column.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and the narrow-width stacked-card
  fallback for both ledgers, consistent with `admins.md`/`vendor-documents.md`.

## Shared Building Blocks

Consumes `data-table` (both ledgers **only** — never for `/reports`), `filter-bar`,
`status-chip`/`enumLabel` for `status`/`type`/`resolution_source`, `entity-select` for the
vendor/currency pickers, `<app-tenant-select>` fed by `/tenants/list-dropdown`
(`frontend-implementation-plan.md:448-449`) used both as a filter and as a form control,
`not-found-state`, and `ConfirmDialog` for the adjustment write.

New concerns this feature introduces:

- **A `meta`-aware pagination normalizer** — `toPaginated()` must accept `d.pagination ?? d.meta`
  and treat `from`/`to` as optional (Constraint 1). This is shared infrastructure, not a
  commissions-local hack; other Phase 11+ modules are likely to hit it.
- **A decimal-string money input** (`app-money-input`): text-based, regex-masked
  `^-?\d+(\.\d{1,2})?$`, never binding to a JS `number`, with explicit sign affordance
  (Constraint 14).
- **A JSON trace viewer** for `resolution_trace` / `base_components` / `metadata` — collapsible,
  read-only, syntax-highlighted; no equivalent exists in the Phase 4–10 features.
- **A KPI-card + aggregate-table layout** for `/reports`, distinct from the list layout. Reusable by
  `wallet.md` (`/wallet/overview`) and `loyalty.md` (`/loyalty/overview`), which are the same
  flat-aggregate shape.

## Verification

- `commissions-api.service.spec.ts` should assert: path and verb for all five methods against
  `admin-api.php:21-28`; that `list()`/`listAdjustments()` parse the **`meta`** pager and not
  `pagination` (Constraint 1); that `reports()` is typed as a flat object with no pagination and is
  **never called without `tenant_id`**; that `reports()` sends `tenant_id` in snake_case while the
  ledger filters send camelCase `tenantId`; that `from`/`to` are sent as a pair or not at all
  (Constraint 2); that `createAdjustment()` serialises `amount` as a string and never as a number;
  that no method ever sets `X-Tenant-ID`.
- Component specs should cover: the reports screen rendering the tenant-required prompt when
  `data.take_rate` is absent (Constraint 2); the ConfirmDialog blocking a double submit and the
  submit button staying disabled for the whole in-flight request (Constraint 11); the domain-422
  `errors.commission` payload landing in the form-level summary rather than being dropped
  (Error Handling); the owning-tenant column resolving from the cached dropdown rather than a
  per-row fetch (Constraint 4); `commission_type` never being used to branch rendering
  (Constraint 9).
- Manual: confirm on a real dataset that `by_vendor`/`by_category` sums match the ledger for a
  **single-currency** tenant, and record the discrepancy for a multi-currency tenant as evidence for
  the Constraint 8 backend ticket.

## Known Limitations and Open Questions

- **Reports are not currency-segregated (Constraint 8).** The single most impactful backend fix
  needed here: `by_vendor`, `by_category`, `take_rate` and `clawback_ratio` all need a
  `currency_id` group-by (or a required `currency_id` filter). Until then the reports screen is only
  trustworthy for single-currency tenants.
- **`commission_type` is stored in a column of the wrong type (Constraint 9)** — a `tinyInteger`
  holding what the model casts as a string enum. Either the column becomes a `varchar` or the enum
  becomes int-backed; either way it is a breaking contract change the frontend must be told about.
  Do not build anything on this field today.
- **Cross-tenant report aggregation is explicitly unimplemented** — the backend says so in the
  response body (`CommissionController.php:79`). The platform-wide take-rate view a platform admin
  would actually want does not exist; the current screen is a per-tenant report reached from the
  admin surface. Confirm with product whether a true cross-tenant roll-up is required, and if so
  raise it as a backend feature rather than looping the endpoint per tenant client-side.
- **No idempotency on the adjustment write (Constraint 11).** An idempotency key (or a
  `firstOrCreate` on a client-supplied UUID in `metadata`) would let the UI retry safely; today a
  network timeout on submit leaves the operator unable to tell whether the money moved. Flag to
  backend.
- **Adjustments are append-only with no correction path.** There is no `PUT`, `DELETE`, or void
  endpoint; a mistaken adjustment can only be neutralised by posting an equal-and-opposite one. The
  UI should say so explicitly in the confirm dialog.
- **No owning-tenant or vendor serialisation (Constraint 4)** — adding `tenant:id,name` /
  `vendor:id,name` to the two Resources (and a matching `with()` in the controllers) would remove a
  client-side join that every cross-tenant list on this surface otherwise needs.
- **The `reason` after-validator uses the wrong lang key (Constraint 7)** — a one-line backend fix
  (`adjustments.not-found` → a dedicated `adjustments.reason-required` key, which does not yet
  exist in either `lang/en/app.php` or `lang/ar/app.php`).
- **`commission-rules.show` is an orphan ACL key (Constraint 3)** and `commission.manage` appears as
  a label with no key. Both are documentation noise that will confuse role-editing screens listing
  available permissions — worth a backend cleanup ticket.
- **`documentation/modules/commission.md:134` describes the platform admin as owning "platform
  defaults, cross-tenant reports".** Neither exists on `admin-api.php`: there is no platform-default
  rule endpoint, and reports are per-tenant only. **The code is authoritative** — this doc is stale.
