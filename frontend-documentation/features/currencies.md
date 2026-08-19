# Currencies — Platform

## Scope

Platform-admin management of the global ISO 4217 currency catalog: full CRUD plus a
`/list-dropdown` picker feed and two dedicated status actions (`/activate`, `/deactivate`).
Currency is **platform-level reference data**, not tenant-owned — there is no `tenant_id` column,
no `X-Tenant-ID` header, and no tenant filter anywhere on this resource
(`CurrencyController.php:19-25` states this explicitly; the migration
`2026_06_20_004000_create_currencies_table.php:13-46` has no `tenant_id`). The admin surface is
the **only** write surface for currency rows — tenant, vendor and user surfaces are read-only and
active-only (`Modules/Currency/routes/vendor-api.php`, `documentation/modules/currency.md:164-183`).

Users: platform operators holding `currencies.*` permissions. Referenced in the implementation
plan under **Platform** nav (`frontend-implementation-plan.md:274`), in the endpoint inventory as
"Currencies — 8 — CRUD + `/list-dropdown`, `/activate`, `/deactivate`"
(`frontend-implementation-plan.md:960`), and in the Phase 4 CRUD-blueprint batch
(`frontend-implementation-plan.md:1089`).

Source: `Modules/Currency/routes/admin-api.php`,
`Modules/Currency/App/Http/Controllers/Admin/CurrencyController.php`,
`Modules/Currency/App/Http/Requests/Admin/Currency/{StoreCurrencyRequest,UpdateCurrencyRequest}.php`,
`Modules/Currency/App/resources/Admin/Currency/`,
`Modules/Currency/App/Services/CurrencyService.php`,
`Modules/Currency/App/Repositories/CurrencyRepository.php`,
`Modules/Currency/App/Models/Currency.php`, `Modules/Currency/App/Filters/CurrencyFilter.php`,
`Modules/Currency/config/acl.php`, `Modules/Currency/lang/{en,ar}/app.php`,
`Modules/BaseModule/App/Http/Controllers/BaseController.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Currency/routes/admin-api.php:18-27` · Middleware map:
`CurrencyController.php:40-44`

| Operation         | Method   | Path                          | Permission middleware | Frontend method         |
| ----------------- | -------- | ----------------------------- | --------------------- | ----------------------- |
| List currencies   | `GET`    | `/currencies`                 | `currencies.show`     | `list(query)`           |
| Dropdown feed     | `GET`    | `/currencies/list-dropdown`   | `currencies.show`     | `listDropdown(query)`   |
| Create currency   | `POST`   | `/currencies`                 | `currencies.create`   | `create(payload)`       |
| Show currency     | `GET`    | `/currencies/{id}`            | `currencies.show`     | `show(id)`              |
| Update currency   | `PUT`    | `/currencies/{id}`            | `currencies.update`   | `update(id, payload)`   |
| Delete currency   | `DELETE` | `/currencies/{id}`            | `currencies.destroy`  | `destroy(id)`           |
| Activate          | `POST`   | `/currencies/{id}/activate`   | `currencies.update`   | `activate(id)`          |
| Deactivate        | `POST`   | `/currencies/{id}/deactivate` | `currencies.update`   | `deactivate(id)`        |

- **Activate/deactivate are `POST`, not `PATCH`/`PUT`** (`admin-api.php:24-25`) — unlike Geo's
  `PATCH …/toggle-is-active` (see `geo-areas.md`) and unlike Tenants/Vendors' `PUT` toggles
  (`frontend-implementation-plan.md:546-547`). They are also **two separate idempotent endpoints,
  not one toggle**: the frontend decides the target state, the server does not flip it
  (`CurrencyRepository.php:46-58`).
- Both status actions sit behind `currencies.update`, **not** a dedicated permission key —
  `Modules/Currency/config/acl.php:16-32` registers only `show`/`create`/`update`/`destroy`.
- Route order matters and is already correct: `/list-dropdown` is registered at `admin-api.php:20`
  **before** `/{id}` at `:26`, so `GET /currencies/list-dropdown` never resolves to `show`.
- No export, no import, no bulk endpoints for this resource.

## Screens

Sidebar group **Platform → Currencies**; the entry is hidden when `currencies.show` is not
permitted. Routes lazy-loaded; `permissionGuard` failure redirects to `/forbidden` and never ends
the session (`frontend-implementation-plan.md:670-675`).

| Route              | Screen      | Route permission     | Other guards          |
| ------------------ | ----------- | -------------------- | --------------------- |
| `/currencies`      | List        | `currencies.show`    | —                     |
| `/currencies/new`  | Create form | `currencies.create`  | `unsavedChangesGuard` |
| `/currencies/:id`  | Detail      | `currencies.show`    | —                     |
| `/currencies/:id/edit` | Edit form | `currencies.update` | `unsavedChangesGuard` |

Shape follows the standard feature child-route contract
(`frontend-implementation-plan.md:663-668`). Activate/deactivate live on both the list row-action
menu and the detail header, gated by `currencies.update`. The detail screen is the only place
`created_by_admin` / `updated_by_admin` are available (see Constraint 5).

## Models

- `Currency` — the list row shape (`BaseCurrencyResource.php:15-27`).
- `CurrencyDetail` — the show shape; a **superset** of `Currency` with `translations`,
  `created_by`, `updated_by`, `created_by_admin`, `updated_by_admin`
  (`CurrencyResource.php:12-30`). List and detail are **different shapes** here, unlike
  `vendor-documents.md`.
- `CurrencyDropdownOption` — `{ id, name }` only (`CurrencyDropdownResource.php:14-18` →
  `app/Traits/AdminDropdownResourceTrait.php:12-24`, called with `includeImage: false`).
- `CurrencyCreatePayload` / `CurrencyUpdatePayload` — identical rule sets (see Validation Rules).
- `CurrencyListQuery` — `search`, `code`, `isActive`, `createdBy`, `updatedBy`, plus `page`,
  `per_page`, `sortBy`, `sortDirection`.

There is **no enum on this resource.** `is_active` is a plain `0 | 1` tinyint
(`2026_06_20_004000_create_currencies_table.php:40-43`), per the boolean convention at
`frontend-implementation-plan.md:555` — render it through the shared `status-chip` with a local
active/inactive dictionary, not through a generated enum.

## Payload and Response Shapes

### Create / update (JSON — no file fields on this resource)

`CurrencyRepository::fileFields()` returns `[]` (`CurrencyRepository.php:21-24`), so nothing on
this resource is multipart. Always send `application/json`.

```jsonc
// POST /currencies   ·   PUT /currencies/{id}   (identical body)
{
  "en": { "name": "US Dollar" },      // required for every supported locale
  "ar": { "name": "دولار أمريكي" },   // supported locales are en + ar (config/laravellocalization.php:45,239)
  "code": "USD",                      // required, exactly 3 uppercase A–Z
  "symbol": "$",                      // optional, ≤ 10 chars
  "exchange_rate": "1.250000",        // optional, numeric string, ≤ 6 decimal places
  "is_active": 1                      // optional, 0 | 1
}
```

### List response

`GET /currencies` → the standard paginated envelope (`frontend-implementation-plan.md:467-473`),
normalized by `ApiClient.toPaginated()` to `Paginated<Currency>.items`
(`frontend-implementation-plan.md:511-518`). Collection: `CurrencyCollection.php:11-24`.

```jsonc
{
  "id": 3,
  "name": "US Dollar",          // translated to the Accept-Language locale
  "code": "USD",
  "symbol": "$",
  "exchange_rate": "1.000000",  // STRING — cast at the resource boundary, see Constraint 3
  "is_active": 1,
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z"
}
```

### Detail response

`GET /currencies/{id}` → `CurrencyResource.php:12-30`, wrapped in `data` (not paginated):

```jsonc
{
  "id": 3,
  "name": "US Dollar",
  "code": "USD",
  "symbol": "$",
  "exchange_rate": "1.000000",
  "is_active": 1,
  "translations": [                       // raw translation rows, always present on show
    { "id": 5, "currency_id": 3, "locale": "en", "name": "US Dollar" },
    { "id": 6, "currency_id": 3, "locale": "ar", "name": "دولار أمريكي" }
  ],
  "created_by": 1,
  "updated_by": 1,
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z",
  "created_by_admin": { /* raw Admin model — see Constraint 5 */ },
  "updated_by_admin": { /* raw Admin model — see Constraint 5 */ }
}
```

### Dropdown response

`GET /currencies/list-dropdown` → **paginated**, not a flat array
(`CurrencyDropdownCollection.php:11-24`); `per_page` defaults to **10**
(`CurrencyController.php:115` → `AdminDropdown::perPageFromRequestDefault(10)`,
`app/Support/AdminDropdown.php:56-59`).

```jsonc
{ "data": { "data": [ { "id": 3, "name": "US Dollar" } ], "pagination": { … } } }
```

### Mutation responses

Create returns `201`, all other mutations `200`, and **none of them carry `data`** — they are
message-only (`BaseController.php:211-248`; activate/deactivate call `messageResponse()` directly,
`CurrencyController.php:144-172`).

```jsonc
{ "message": "Currency created successfully", "statusCode": 201, "success": true }
```

## Validation Rules

From `StoreCurrencyRequest.php:17-33` and `UpdateCurrencyRequest.php:15-32`. The two rule sets are
**identical except for the unique rule**, and update is a **full replacement** — there is no
`sometimes`, so every required field must be resent on edit.

| Field             | Create                                                              | Update                                                    | Notes |
| ----------------- | ------------------------------------------------------------------- | --------------------------------------------------------- | ----- |
| `{locale}.name`   | required, string, `max:255` — for **every** supported locale        | same                                                       | `en` and `ar` today (`config/laravellocalization.php:45,239`); build with `<app-translatable-input>` (`frontend-implementation-plan.md:556`). Locale set is server-driven via `core()->getSupportedLanguagesKeys()` — do not hardcode two tabs if the locale list may grow |
| `code`            | required, string, `regex:/^[A-Z]{3}$/`, `max:10`, `unique:currencies,code` | same, with `Rule::unique(...)->ignore($this->route('id'))` | Uppercase-only: `"usd"` fails. Force-uppercase the input client-side before submit |
| `symbol`          | nullable, string, `max:10`                                          | same                                                       | `$`, `€`, `ر.س` — 10 **characters**, and multi-byte symbols count as 1 char under Laravel's `max` on strings |
| `exchange_rate`   | nullable, numeric, `min:0`, `decimal:0,6`                           | same                                                       | 0–6 decimal places; DB column is `DECIMAL(15,6)` with default `1.000000` (`…create_currencies_table.php:27-29`) — **not** the `DECIMAL(10,2)` money default at `frontend-implementation-plan.md:557` |
| `is_active`       | nullable, `in:0,1`                                                  | same                                                       | Omitting it on **update** clears nothing (the key is simply absent from `validated()`), but sending `null` is also accepted and will write `NULL`-ish `0` — always send an explicit `0` or `1` |

Validation failures return the project-standard 422 body via
`BaseFormRequest::failedValidation()` (`Modules/BaseModule/App/Http/Requests/BaseFormRequest.php:18-25`):
`{ errors: { "en.name": ["…"] }, message, statusCode: 422 }`. **Locale-scoped error keys are
dotted** (`en.name`, `ar.name`) — the reactive form must map them onto the nested translatable
group, not onto a flat `name` control.

Activate/deactivate take **no body at all** — unlike `vendor-documents.md`'s approve/reject, there
is no request class and no validated field (`CurrencyController.php:144-172`). Send an empty body.

## Verified Contract Constraints

1. **Activate and deactivate are absolute, not a toggle.** `CurrencyRepository::activate()` writes
   `is_active = 1` and `deactivate()` writes `is_active = 0` (`CurrencyRepository.php:46-58`). Both
   are idempotent — activating an already-active currency succeeds and returns
   `"Currency activated successfully"`. There is **no state machine and no "already active" 400**;
   a stale screen can re-send the same state harmlessly, but two operators can still fight over the
   value. Refetch the row after the call; the response carries no status echo (Constraint 2).
2. **Every mutation is message-only.** Create/update/delete/activate/deactivate return
   `{ message, statusCode, success }` with **no `data`** (`BaseController.php:211-248`,
   `CurrencyController.php:149-153`, `:164-168`). Treat `undefined` as success; never read back an
   id or an `is_active` value. After any mutation, refetch the list/detail **and invalidate the
   dropdown cache** (Constraint 9).
3. **`exchange_rate` is a string in every response, a number-or-string in every request.** The
   resources cast with `(string) $this->exchange_rate` (`BaseCurrencyResource.php:22`,
   `CurrencyResource.php:18`) over an Eloquent `decimal:6` cast (`Currency.php:40-42`), so a read
   always yields e.g. `"1.000000"`. Keep it a string end-to-end and never `parseFloat` for
   arithmetic (`frontend-implementation-plan.md:557`); format for display only. On write, the
   `decimal:0,6` rule accepts a numeric string — send the raw input string, not a rounded float.
4. **List and detail are different shapes; the list is column-restricted.**
   `indexSelected()` selects only `id, code, symbol, exchange_rate, is_active, created_at,
   updated_at` (`CurrencyController.php:72-75`) and `indexWith()` eager-loads only `translations`
   (`:67-70`), so `created_by`/`updated_by` and the admin relations are **absent from list rows**.
   Do not render a "created by" column on the list — it requires a per-row `show` call.
5. **`created_by_admin` / `updated_by_admin` are raw Eloquent models, not a Resource.**
   `CurrencyResource.php:27-28` emits `$this->whenLoaded('createdBy')` with no wrapping resource
   class, so the payload is whatever `Admin`'s serialization yields (minus `$hidden`). The shape is
   **not contract-stable** — read only `id` and a display name from it, defensively, and do not
   generate a typed model against it. `showWith()` loads `translations, createdBy, updatedBy`
   (`CurrencyController.php:77-80`), so the keys are present on every `show`.
6. **Filters that actually work: `search`, `code`, `isActive`, `createdBy`, `updatedBy`.** The
   controller whitelists exactly those five (`CurrencyController.php:62-65`) and `CurrencyFilter`
   implements all five (`CurrencyFilter.php:11-38`). `search` is a real server-side search across
   `code`, `symbol` **and the translated name** (`CurrencyFilter.php:11-18`) — unlike
   `vendor-documents.md`, a free-text box here is safe to build. `exchangeRateRange` and
   `dateRange` are implemented in the filter (`CurrencyFilter.php:40-56`) but are **dropped by the
   controller whitelist** — sending them produces no error and no effect. Do not build UI for them.
   `isActive` is truthy-coerced server-side (`… ? 1 : 0`, `CurrencyFilter.php:25-28`), so send
   `isActive=1` / `isActive=0`; **`isActive=0` correctly filters to inactive** because `"0"` is
   falsy in PHP — but `isActive=false` as a literal string would be truthy and match **active**
   rows. Serialize the numeric form only (`frontend-implementation-plan.md:559`).
7. **Sorting exists and is whitelisted to three columns.** `handleIndex()` reads `sortBy`/`sort_by`
   and `sortDirection`/`sort_direction` (`BaseController.php:86-111`), and `CurrencyController`
   does not override `indexSortableColumns()`, so the allowed set is the base default
   `['id', 'created_at', 'updated_at']` (`BaseController.php:77-80`). Anything else — including
   `code` or `name` — is silently ignored and falls back to `created_at desc`
   (`CustomBaseRepository.php:211-246`). **Do not offer sortable headers on `code`, `name`,
   `symbol` or `exchange_rate`**; they would appear to work while changing nothing.
8. **No `ActiveScope` filtering for admins.** `Currency` uses `HasActiveScope`
   (`Currency.php:20-23`), whose global scope short-circuits when the `admin-api` guard is
   authenticated (`app/Scopes/ActiveScope.php:15-23`). The admin list therefore shows **both active
   and inactive** currencies by default — and so does `/list-dropdown`, which passes no default
   `isActive` (`CurrencyController.php:110`). If a dropdown must offer only usable currencies,
   the frontend must pass `isActive=1` explicitly.
9. **This is cacheable reference data with precise invalidation.** Per
   `frontend-implementation-plan.md:626-628`, cache `GET /currencies/list-dropdown` with
   `shareReplay(1)` for the session. **Invalidate that cache after every one of the five mutations**
   (create, update, delete, activate, deactivate) — the backend does **no** cache busting of its own
   for currencies (there is no `deleteCache` call anywhere in `CurrencyController`/`CurrencyService`,
   unlike Geo's `CacheKeysType` invalidation described in `geo-areas.md`). The paginated
   `GET /currencies` **list is not cacheable** (`frontend-implementation-plan.md:628`).
10. **Delete is a hard delete and can fail with a 500, not a 409.** `Currency` has no soft deletes
    (`Currency.php:18-23`, no `SoftDeletes`), so `destroy` removes the row. When a foreign-key
    constraint blocks it, `CustomBaseRepository::deleteOne()` catches the throwable and returns
    `false` (`CustomBaseRepository.php:138+`), `BaseService::deleteOne()` then throws
    `"…delete-failed"` (`BaseService.php:73-82`), and `handleNotFoundException()` does not match
    "not found" in that message, so the client receives **500 "Something went wrong"**
    (`BaseController.php:321-336`). Render a generic "could not delete — it may still be in use"
    message for 500 on this action specifically; do not surface a raw server-error toast.
    `documentation/modules/currency.md:249-253` claims currencies are "never hard-deleted" — the
    route and repository disagree; **follow the code**: `DELETE /currencies/{id}` is a real delete.
11. **`code` uniqueness is global, not per-tenant.** `unique:currencies,code`
    (`StoreCurrencyRequest.php:27`) plus the DB unique index
    (`…create_currencies_table.php:19-21`). This is a deliberate exception to the platform's
    "unique per tenant" rule, because currencies are not tenant-owned (Scope).
12. **No `X-Tenant-ID`, ever.** `frontend-implementation-plan.md:412,443`. There is no tenant
    dimension in the model, request, response or filter set on this resource; the tenant predicate
    in `CustomBaseRepository` no-ops for models without `BelongsToCurrentTenant`, which `Currency`
    does not use.
13. **Gating is UX only.** Every control is wrapped in `*appHasPermission` with generated keys
    (`currencies.show|create|update|destroy`, `Modules/Currency/config/acl.php:16-32`); the server
    re-checks with per-action `permission:` middleware (`CurrencyController.php:41-44`) and returns
    403 with a matching body `statusCode`
    (`Modules/Admin/App/Http/Middleware/CheckPermission.php:17-35`).

## Error Handling

| Status | Where it occurs                                                     | Rendering                                                                                                             |
| ------ | -------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                                             | Field mapping onto `en.name`, `ar.name`, `code`, `symbol`, `exchange_rate`, `is_active`; dotted locale keys map into the translatable group |
| `404`  | `show` / `update` / `destroy` / `activate` / `deactivate` on an unknown id | `"Currency not found."` (`CurrencyController.php:97-100` → `lang/en/app.php:22`); not-found state or toast, never a logout (`frontend-implementation-plan.md:420`) |
| `403`  | permission denied at route middleware                                | Redirect to `/forbidden` on route entry; toast for in-page actions — **never log out** (`frontend-implementation-plan.md:419`) |
| `500`  | `index` failure, **or a delete blocked by a foreign key** (Constraint 10) | On `destroy`: "This currency could not be deleted — it may still be referenced." Elsewhere: error state + retry |
| `401`  | expired/invalid token                                                | One refresh + replay, else session clear (`frontend-implementation-plan.md:418`)                                        |

Never happens here: a 409/400 conflict on activate/deactivate (no state machine, Constraint 1); a
tenant-scope refusal; a paginated `data` payload on any mutation (Constraint 2); a `413` (no file
uploads on this resource).

## Screen States

| Screen           | States                                                                                                                                                                                                                                        |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Currency list    | loading · error + retry · ready: table (`code`, `name`, `symbol`, `exchange_rate` right-aligned, active chip, `created_at`, actions) · filter bar (`search`, `code`, `isActive`) · sortable headers on `created_at`/`updated_at`/`id` **only** (Constraint 7) · empty (→ create when permitted) · out-of-range page recovery |
| Currency form    | loading (edit) · error + retry · not-found (bad id) · ready: translatable name tabs (en/ar), uppercase-forced `code`, `symbol`, `exchange_rate` (string-safe numeric input, ≤ 6 dp), active switch · submitting · 422 field mapping · unsaved-changes confirm |
| Currency detail  | loading · error + retry · not-found · ready: identity block, exchange-rate block, audit block (`created_by_admin`/`updated_by_admin`, defensively rendered — Constraint 5), activate/deactivate buttons gated by `currencies.update` and rendered as the *opposite* of the current state |
| Status action    | idle → submitting (button disabled) → success (refetch row + invalidate dropdown cache, toast) → failure (toast per Error Handling)                                                                                                             |
| Delete           | `ConfirmDialog` (`frontend-implementation-plan.md:1380`) naming the currency `code` → submitting → success (refetch + cache invalidation) → 500 "may still be in use" (Constraint 10)                                                            |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists under
  `currency::app.admin.currencies.*` (`Modules/Currency/lang/en/app.php:7-23`,
  `Modules/Currency/lang/ar/app.php`) — `currencies`, `show`, `create`, `update`, `destroy`,
  `created-successfully`, `updated-successfully`, `deleted-successfully`,
  `activated-successfully`, `deactivated-successfully`, `created-failed`, `updated-failed`,
  `deleted-failed`, `not-found`. Reuse those en/ar pairs rather than inventing new copy.
- **`name` is locale-resolved server-side** from the `Accept-Language` header set by the locale
  interceptor (`frontend-implementation-plan.md:408`). Switching the UI language must refetch the
  list/detail and **bust the dropdown cache**, or the picker will keep showing the previous
  language's names (Constraint 9).
- The edit form must show **all** locales at once (both are `required`), so use the tabbed
  translatable input, not a single locale-following field.
- Currency **symbols are not translated** and must render LTR-neutral: wrap `symbol` and
  `exchange_rate` in an isolation span (`unicode-bidi: isolate` / `dir="ltr"`) so `$`, `€` and
  numeric rates do not reorder inside Arabic RTL rows. `code` is always Latin uppercase — same
  treatment.
- Verify light/dark, LTR/RTL, and narrow-width (stacked-card table) consistent with
  `admins.md`/`roles.md`.

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (active/inactive from a local `0|1` dictionary —
there is no generated enum here, Models), `confirm-dialog`, `not-found-state`, and
`translatable-input` (introduced by `tenant-branches.md`/`roles.md` usage of
`frontend-implementation-plan.md:556`). Contributes one reusable block back:
`currency-select` — an `entity-select` bound to `GET /currencies/list-dropdown` with
`shareReplay(1)` caching and an explicit `isActive=1` filter, which Pricing/Tax/Order screens will
consume later. No file uploader, no export button, no import dialog on this feature.

## Verification

- `currencies-api.service.spec.ts` should assert: path and verb for all eight operations against
  `admin-api.php:18-27`; `activate`/`deactivate` issue `POST` with an **empty** body and are never
  collapsed into a single toggle call (Constraint 1); `exchange_rate` survives a round trip as a
  **string** and is never parsed to a float (Constraint 3); `list-dropdown` responses are unwrapped
  from the **paginated** envelope, not treated as a flat array; only `search`/`code`/`isActive`/
  `createdBy`/`updatedBy` are ever serialized as filters, and `exchangeRateRange`/`dateRange` are
  not (Constraint 6); `sortBy` is only ever emitted for `id`/`created_at`/`updated_at`
  (Constraint 7); every mutating call resolves `undefined` and triggers dropdown-cache invalidation
  (Constraints 2, 9).
- Component specs should cover: 422 mapping of `en.name`/`ar.name` onto the translatable group;
  lowercase `code` input is upper-cased before submit and a server 422 on `code` is still mapped;
  the detail screen renders when `created_by_admin` is `null`/absent (Constraint 5); the delete
  confirm path renders the "may still be in use" copy on a 500 (Constraint 10); locale switch
  refetches and busts the dropdown cache.

## Known Limitations and Open Questions

- **No export/import.** Currencies are in neither the async list nor the sync list at
  `frontend-implementation-plan.md:566-595`, and the route file has no `/export`. If ops need a
  currency dump, it does not exist on this contract.
- **No sort on `code` or `name`** (Constraint 7) — the most natural sort columns for this table are
  not whitelisted. Overriding `indexSortableColumns()` in `CurrencyController` would be a one-line
  backend fix; flagged as a follow-up rather than worked around client-side (client-side sorting of
  a server-paginated list is wrong and must not be added).
- **Delete-blocked-by-FK surfaces as 500, not 409** (Constraint 10). The frontend can only guess at
  the cause from the status code. A backend mapping of FK violations to 409 with a referencing-count
  payload would let the UI say *which* records still use the currency; raise with backend.
- **`documentation/modules/currency.md:249-253` contradicts the code** on hard delete (Constraint 10)
  and lists `code` as an index filter in prose while the controller whitelist is the authority.
  Code followed; docs flagged.
- **`created_by_admin` has no Resource wrapper** (Constraint 5) — a future change to `Admin`'s
  serialization silently changes this payload. Keep consumption to `id` + name and re-verify if the
  detail screen ever needs more.
- **Open question for product:** the plan lists Currencies under Platform reference data
  (`frontend-implementation-plan.md:274,960`) but multi-currency behaviour (which rate applies to
  an order, when rates are refreshed, whether `exchange_rate` is ever machine-updated) lives in the
  Multi-Currency phase and is **not** part of this contract. Nothing here writes rates on a
  schedule; the admin form is the only writer today.
