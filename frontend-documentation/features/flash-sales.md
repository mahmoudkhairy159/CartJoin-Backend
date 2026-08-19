# Flash Sales — Catalog

## Scope

Platform-admin **cross-tenant oversight of tenant flash-sale campaigns**. Three endpoints only:
`index`, `show`, `update` (`frontend-implementation-plan.md:923` — "index, show, update
(moderation only)"). There is **no create, no delete, and no status action** on the admin guard:
`activate` / `end` / `cancel` exist as service methods and as tenant routes, but not here
(`FlashSaleService.php:88-165`; `documentation/modules/flash-sale.md:117-121`). The ACL registers
exactly two keys, `flash-sales.show` and `flash-sales.update`
(`Modules/FlashSale/config/acl.php:8-15`) — there is no `flash-sales.create` or
`flash-sales.destroy` key to hide a button behind, because no such button can exist.

Read the update contract carefully before building the form: **the only fields that actually reach
the database are `starts_at`, `ends_at` and `image`** (Constraint 1). The name/description/slug
inputs the request rules appear to accept are a no-op or an error, in both of the two shapes a
caller might reasonably send.

Users: platform operators holding `flash-sales.*`. Nav group **Catalog**
(`frontend-implementation-plan.md:268`), Phase 7 (`frontend-implementation-plan.md:1055`).
Cross-tenant list rules apply (`frontend-implementation-plan.md:426-454`): `?tenantId=` filter,
owning-tenant column, "All tenants" badge. **`X-Tenant-ID` is never sent**
(`frontend-implementation-plan.md:442`), and unlike Products/Banners/Coupons **no `tenant_id` is
accepted in any request body here** either — there is no create endpoint and the update rules omit
it entirely.

Source: `Modules/FlashSale/routes/admin-api.php`,
`Modules/FlashSale/App/Http/Controllers/Admin/FlashSaleController.php`,
`Modules/FlashSale/App/Http/Requests/Admin/FlashSale/UpdateFlashSaleRequest.php`,
`Modules/FlashSale/App/resources/Admin/FlashSale/{FlashSaleResource,FlashSaleCollection}.php`,
`Modules/FlashSale/App/Services/FlashSaleService.php`,
`Modules/FlashSale/App/Repositories/FlashSaleRepository.php`,
`Modules/FlashSale/App/Models/FlashSale.php`, `Modules/FlashSale/App/Enums/FlashSaleStatus.php`,
`Modules/FlashSale/App/Filters/FlashSaleFilter.php`, `Modules/FlashSale/config/acl.php`,
`Modules/FlashSale/Database/migrations/2026_06_20_100000_create_flash_sales_table.php`,
`Modules/FlashSale/Database/migrations/2026_06_20_100001_create_flash_sale_translations_table.php`,
`Modules/FlashSale/lang/{en,ar}/app.php`,
`Modules/FlashSale/Tests/Feature/FlashSaleControllerTest.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`.
Cross-checked against the `Flash Sales (cross-tenant moderation)` Postman folder in
`documentation/postman/Admin APIs.postman_collection.json` (three requests, matching) and
`documentation/modules/flash-sale.md:112-114` (agrees).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/FlashSale/routes/admin-api.php:8-12` · Middleware: `FlashSaleController.php:23-25`

| Operation         | Method | Path                 | Permission middleware | Frontend method       |
| ----------------- | ------ | -------------------- | --------------------- | --------------------- |
| List flash sales  | `GET`  | `/flash-sales`       | `flash-sales.show`    | `list(query)`         |
| Show flash sale   | `GET`  | `/flash-sales/{id}`  | `flash-sales.show`    | `show(id)`            |
| Update flash sale | `PUT`  | `/flash-sales/{id}`  | `flash-sales.update`  | `update(id, payload)` |

- **No module prefix** — the path is `/flash-sales`, not `/flash-sale/flash-sales` (contrast
  Products, `products.md`). The `flash-sale/flash-sale-products` prefix exists only on the tenant
  guard (`documentation/modules/flash-sale.md:122-123`).
- **`PUT` only, no `PATCH`, no `POST`+`_method` spoof** (`admin-api.php:11`). Because the request
  declares an `image` file rule (`UpdateFlashSaleRequest.php:16`) and PHP does not populate
  `$_FILES` for a `PUT` body (`admins.md:78`), image replacement on this route is unreliable — see
  Constraint 5.
- **No `POST /flash-sales`, no `DELETE /flash-sales/{id}`, no `/activate`, `/end`, `/cancel`,
  `/export`, `/import`, `/list-dropdown`.** Do not build them speculatively; the service methods
  behind them are reachable only from the tenant guard.
- No `flash-sale-products` (enrolment) endpoint on this guard, so a platform admin cannot see or
  change which variants are in a sale — only how many (Constraint 3).

## Screens

Sidebar group **Catalog → Flash Sales**; group/entry hidden when `flash-sales.show` is not
permitted. Lazy-loaded; guard failure redirects to `/forbidden` and never ends the session
(`frontend-implementation-plan.md:669-674`).

| Route                    | Screen    | Route permission     | Other guards          |
| ------------------------ | --------- | -------------------- | --------------------- |
| `/flash-sales`           | List      | `flash-sales.show`   | —                     |
| `/flash-sales/:id`       | Detail    | `flash-sales.show`   | —                     |
| `/flash-sales/:id/edit`  | Edit form | `flash-sales.update` | `unsavedChangesGuard` |

**The standard four-route feature shape (`frontend-implementation-plan.md:660-667`) is deliberately
reduced to three** — there is no `create` route because there is no create endpoint. The list
toolbar must not render a "New flash sale" button at all (not merely hide it behind a permission).

## Models

`FlashSale` (one Resource for both list and detail — Constraint 4), `FlashSaleUpdatePayload`,
`FlashSaleListQuery`.

Generated enum (int-backed, C3): `FlashSaleStatus` — `1 DRAFT`, `2 ACTIVE`, `3 ENDED`,
`4 CANCELLED` (`FlashSaleStatus.php:9-12`); DB default `1`
(`…create_flash_sales_table.php:18`). **`status` is read-only on this surface** — it is absent from
`UpdateFlashSaleRequest` and there is no status action (Constraint 2).

The scheduler owns the lifecycle: `ActivateScheduledFlashSalesJob` promotes `DRAFT → ACTIVE` once
`starts_at` passes, and `EndExpiredFlashSalesJob` promotes `ACTIVE → ENDED` once `ends_at` passes
(`FlashSaleService.php:167-228`). This is why editing the schedule *is* the moderation lever
(Constraint 2).

## Payload and Response Shapes

### Update

```jsonc
// PUT /flash-sales/{id}   — the only write on this surface
{
  "starts_at": "2026-09-01 09:00:00",   // nullable; drives the DRAFT -> ACTIVE scheduler
  "ends_at":   "2026-09-03 09:00:00"    // nullable; must be after starts_at; drives ACTIVE -> ENDED
}
```

That is the whole usable payload. `image` is declared but unreliable on a `PUT` (Constraint 5), and
`name` / `description` / `slug` do not work in either shape (Constraint 1). **Send neither.**

### List query and response

Query: `page`, `per_page` (**default 10** — `BaseController.php:176`), `sortBy`/`sortDirection`
(Constraint 7), plus exactly the four filters the controller whitelists
(`FlashSaleController.php:45`): `search`, `tenantId`, `status`, `dateRange`. All four are
implemented in `FlashSaleFilter` (`FlashSaleFilter.php:11,24,29,34`) — no dead keys. `search`
matches the translated `name`/`slug`/`description` **and** the owning tenant's translated name and
`code` (`FlashSaleFilter.php:11-21`). `dateRange` must be a **two-element array** on `created_at`
(`FlashSaleFilter.php:34-40`); an object filters nothing.

List/detail row (`FlashSaleResource.php:11-24`):

```jsonc
{
  "id": 14,
  "tenant_id": 7,
  "name": "Eid Weekend",              // active-locale translated value
  "slug": "eid-weekend",              // active-locale translated value
  "description": "…",                 // active-locale translated value
  "status": 2,
  "status_label": "Active",           // server-rendered, locale-dependent — Constraint 8
  "starts_at": "2026-09-01T09:00:00.000000Z",  // raw Carbon serialization, NOT toIso8601String
  "ends_at":   "2026-09-03T09:00:00.000000Z",
  "image_url": "https://…s3…?X-Amz-Signature=…",   // temporary signed URL — Constraint 6
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z",

  "tenant": { … },                    // whenLoaded — FULL Tenant model, not a projection
  "products_count": 12                // LIST ONLY — absent on show (Constraint 3)
}
```

Two shape notes that differ from every other doc in this folder:

- **Timestamps are not `toIso8601String()`ed.** `FlashSaleResource` returns the raw casted Carbon
  values (`FlashSaleResource.php:16-21`), so they serialize as
  `"2026-09-01T09:00:00.000000Z"` (microseconds, `Z`) rather than the `+00:00` offset form used by
  `ProductResource.php:24-26` and `BannerResource.php:30-33`. Both parse fine with `Date`/`date-fns`,
  but a strict format assertion tuned to one will fail on the other.
- **`tenant` is the whole related model**, not a `{id,name,code}` projection —
  `$this->whenLoaded('tenant')` with no callback (`FlashSaleResource.php:22`). It therefore carries
  every `Tenant` column plus whatever that model appends. Read only `id`, `name` and `code` from it
  and type it as a partial; do not assume the projection shape used by Products/Banners.

Envelope: `FlashSaleCollection` emits the standard `{ data: [...], pagination: {...} }`
(`FlashSaleCollection.php:11-21`) inside `successResponse()` (`ApiResponseTrait.php:17-27`) —
`data.data[]`, per C1 (`frontend-implementation-plan.md:466-472`).

## Validation Rules

`UpdateFlashSaleRequest` is the only request class on this surface
(`Modules/FlashSale/App/Http/Requests/Admin/FlashSale/UpdateFlashSaleRequest.php:13-23`).

| Field           | Rule                                                            | Usable? | Notes |
| --------------- | --------------------------------------------------------------- | ------- | ----- |
| `starts_at`     | `sometimes`, `nullable`, `date` (`:14`)                          | **yes** | drives the activation job |
| `ends_at`       | `sometimes`, `nullable`, `date`, `after:starts_at` (`:15`)       | **yes** | `after`, not `after_or_equal` — a zero-length window is a 422 |
| `image`         | `sometimes`, `image`, `mimes:jpeg,png,jpg,webp`, `max:5000` (`:16`) | **unreliable** | `max:5000` is **kilobytes** ≈ 5 MB; see Constraint 5 for the `PUT` problem |
| `name`          | `sometimes`, `array` + `name.*` `required_with:name`, string, max 255 (`:17-18`) | **no** | Constraint 1 |
| `description`   | `sometimes`, `array` + `description.*` nullable string (`:19-20`) | **no**  | Constraint 1 |
| `slug`          | `sometimes`, `array` + `slug.*` nullable string, max 255 (`:21-22`) | **no**  | Constraint 1 |

`ends_at`'s `after:starts_at` only fires when `starts_at` is present in the same request. Sending
`ends_at` alone against a stored `starts_at` **is not cross-checked** — the frontend must always
submit the pair together and validate the ordering client-side, or an inverted window will be
persisted silently.

422 bodies are `{ errors, message, statusCode }` with **no `success` key**
(`BaseFormRequest.php:18-25`), consistent with the plan's recorded correction
(`frontend-implementation-plan.md:330-332`).

## Verified Contract Constraints

1. **Translations cannot be edited from this endpoint, in either shape. This is the headline
   finding.** `UpdateFlashSaleRequest` declares `name`, `description` and `slug` as **arrays**
   (`UpdateFlashSaleRequest.php:17-22`), i.e. the `{"name": {"en": "…", "ar": "…"}}` shape. But:
   - The project's actual translatable convention — and the one Astrotomic's `fill()` handles — is
     the **locale-keyed** `{"en": {"name": "…"}}` shape (`frontend-implementation-plan.md:555`;
     `vendor/astrotomic/laravel-translatable/src/Translatable/Translatable.php:115-149`;
     compare `Modules/Product/App/Http/Requests/Admin/Product/StoreProductRequest.php:23-27`, which
     gets it right). That shape has **no rule in this request**, so `$request->validated()`
     discards the `en`/`ar` keys before `handleUpdate()` ever passes them to the service
     (`BaseController.php:225-234`) — a **silent no-op that still returns 200**.
   - The declared `{"name": {"en": …}}` shape *does* survive `validated()`, but Astrotomic's
     `setAttribute()` (`Translatable.php:313-322`) treats `name` as a translated attribute for the
     **current** locale and assigns the array to a `string` column — an "Array to string conversion"
     / SQL failure, swallowed by `CustomBaseRepository::updateOne()`'s `catch (\Throwable)`
     (`CustomBaseRepository.php:124-129`), returning `false` → `BaseService::updateOne()` throws
     `update-failed` (`BaseService.php:62-71`) → `handleNotFoundException()` finds no "not found" in
     the message → **HTTP 500**.

   The module's own feature test sends the locale-keyed shape and asserts only `assertOk()`, never
   that the name changed (`Modules/FlashSale/Tests/Feature/FlashSaleControllerTest.php:128-139`), so
   the no-op is not caught by the suite. **Do not render editable name/description/slug inputs on
   the admin flash-sale form.** Show them read-only, with a hint that campaign copy is edited by the
   tenant. Flagged as a backend bug in Known Limitations.
2. **`status` is not writable and there is no status action.** `UpdateFlashSaleRequest` has no
   `status` rule, and `activate()` / `end()` / `cancel()` (`FlashSaleService.php:88-165`, each with
   a real state-machine guard that throws `invalid-status-transition`) have **no admin route**. The
   platform admin therefore cannot pause, cancel or force-start a campaign directly. The only lever
   is the schedule: moving `ends_at` into the past lets `EndExpiredFlashSalesJob` end an active sale
   on its next run, and moving `starts_at` into the future keeps a draft from activating
   (`FlashSaleService.php:167-228`). **Say this in the UI** — an operator who edits `ends_at`
   expecting an immediate status flip will see a stale `ACTIVE` chip until the job runs.
3. **`products_count` is on the list but not on show; the products themselves are on neither.**
   `indexWithCount()` returns `['products']` (`FlashSaleController.php:53-56`) so the list carries
   `products_count` via `whenCounted` (`FlashSaleResource.php:23`). `showWith()` eager-loads
   `'products'` (`:58-61`) but `showWithCount()` is not overridden, so on **show**
   `products_count` is **absent** (`whenCounted` on an uncounted relation emits nothing) and the
   loaded `products` relation is **never serialized** — the Resource has no products field. Net:
   the detail screen knows less about enrolment than the list row does. Carry `products_count`
   forward from the list row into the detail view state, or re-derive it, rather than expecting it
   in the show response.
4. **List and detail share one Resource.** `FlashSaleResource` backs both
   (`FlashSaleController.php:33-41`); no `Base…Resource` split. The only differences are the loaded
   relations, per Constraint 3.
5. **`image` is declared but the route is `PUT`-only.** `UpdateFlashSaleRequest.php:16` validates
   an uploaded `image`, and `FlashSaleRepository::fileFields()` maps it
   (`FlashSaleRepository.php:17-20`) so `CustomBaseRepository` would delete the old file and store
   the replacement (`CustomBaseRepository.php:109-119`). But it reads `request()->hasFile('image')`,
   which is false for a `PUT` body under PHP's standard parsing — the classic silent-drop failure
   `admins.md:78` documents, and there is no `POST` + `_method=PUT` route here to work around it.
   **Recommendation: do not ship image replacement on this surface.** If it is required, verify
   experimentally that Angular's `HttpClient` `PUT` with `FormData` actually populates `$_FILES` on
   the target PHP/server config before relying on it, and treat a 200 with an unchanged `image_url`
   as failure, not success.
6. **`image_url` is a temporary signed S3 URL.** `FlashSale::getImageUrlAttribute()` calls
   `getFileUrl()` (`FlashSale.php:85-88`) with the trait's default `expirationDays = 6`
   (`UploadFileTrait.php:49-65`). Do not cache or persist it; refetch for a fresh link. Generation
   failure yields `null`, not an exception (`UploadFileTrait.php:60-64`) — render a placeholder.
7. **Sorting is limited to `id`, `created_at`, `updated_at`.**
   `BaseController::indexSortableColumns()` (`BaseController.php:77-80`) is not overridden by
   `FlashSaleController`. `sortBy`/`sort_by` and `sortDirection`/`sort_direction` are both accepted
   (`:86-111`); a non-whitelisted value is **silently ignored** and the list falls back to
   `created_at` (`CustomBaseRepository.php:212-244`). Sorting by `starts_at` or `ends_at` — the two
   columns an operator most wants to sort a campaign list by — is **not available**. Mark only the
   three supported headers as sortable.
8. **`status_label` is server-rendered and locale-dependent** (`FlashSaleStatus.php:14-…` resolving
   `flashsale::app.flash-sales.status.*` through the `Accept-Language` set by the `locale`
   interceptor, `frontend-implementation-plan.md:407`). Usable, but the plan requires chips driven
   by the **generated** enum maps (`frontend-implementation-plan.md:553`, `:1243`) — render `status`
   through `<app-status-chip>` and treat `status_label` as debug only.
9. **Cross-tenant reads are explicitly widened for the admin guard.** `FlashSale` uses
   `BelongsToCurrentTenant` (`FlashSale.php:23`); with no initialized tenancy,
   `CustomBaseRepository::applyTenantPredicate()` takes the `admin-api` branch and runs
   `withoutTenancy()` + `withoutGlobalScope(ActiveScope::class)`
   (`CustomBaseRepository.php:293-321`). A missing admin context fails **closed**
   (`whereRaw('1 = 0')`, `:321`) — an empty list, never a leak. The empty state should therefore
   offer a retry rather than only a "create one" prompt (which does not exist here anyway).
10. **Updates are message-only.** `handleUpdate()` returns `{ message, statusCode, success }` with
    **no `data`** (`BaseController.php:225-234`, `ApiResponseTrait.php:57-66`). Treat `undefined` as
    success and refetch. `FlashSaleController` overrides **no** message hooks, so the copy is the
    generic `basemodule::app.updated-successfully` = "Updated successfully"
    (`Modules/BaseModule/lang/en/app.php:20`) and the 404 message is the generic
    `basemodule::app.not-found` = "Not found" (`:72`) — **not** the module's own
    `flashsale::app.flash-sales.updated-successfully`. Use local i18n copy for both.
11. **Gating is UX only.** The two controls sit behind `*appHasPermission` with the generated keys
    `flash-sales.show` / `flash-sales.update` (`Modules/FlashSale/config/acl.php:9,13`); the server
    re-checks per action (`FlashSaleController.php:24-25`)
    (`frontend-implementation-plan.md:376-377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | `ends_at` not after `starts_at`; bad `date`; oversized/wrong-mime `image`; a `name`/`description`/`slug` value that is not an array | Field mapping onto `starts_at` / `ends_at` / `image`; body has no `success` key (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id on show/update | `handleNotFoundException` (`BaseController.php:321-336`); message is the **generic** "Not found" (Constraint 10). Not-found state; never a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission middleware | Toast / `/forbidden`; never ends the session (`frontend-implementation-plan.md:418`) |
| `500`  | a `{"name": {...}}` write reaching the model (Constraint 1); any repository failure | `{ message: "Something went wrong", success: false, statusCode: 500, errors: ["…"] }` (`BaseController.php:312-319`). `errors` is a **numeric list**, not the `{field:[msg]}` map — do not feed it to the 422 mapper. Since the frontend never sends that shape, treat any 500 here as a genuine server fault |
| `401`  | expired token | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:417`) |

Never happens here: an `invalid-status-transition` refusal (no admin status route — the message
`flashsale::app.flash-sales.invalid-status-transition` exists but is unreachable from this guard,
`Modules/FlashSale/lang/en/app.php:11`), a `429` (no throttle on these routes), a create/delete
error (no such endpoints), or a returned entity after a write.

## Screen States

| Screen | States |
| ------ | ------ |
| Flash-sale list | loading · error + retry · ready: table (image thumb, translated name, **owning tenant**, status chip, `starts_at`, `ends_at`, `products_count`, `created_at`, actions) · "All tenants" badge when no `tenantId` filter · filtered-empty (clear filters) vs plain empty (**no create CTA** — Screens) · out-of-range page recovery · only ID/Created/Updated headers sortable (Constraint 7) |
| Flash-sale detail | loading · error + retry · not-found · ready: image (placeholder when `image_url` is `null`), read-only name/slug/description, status chip, schedule window with a "scheduler-driven" hint (Constraint 2), enrolment count carried over from the list row (Constraint 3), timestamps. Edit action gated by `flash-sales.update` |
| Flash-sale edit form | loading · error + retry · not-found · ready: **only** `starts_at` and `ends_at` date-time pickers, always submitted as a pair, with client-side ordering validation; name/description/slug rendered read-only with an explanatory hint; **no image control** (Constraint 5); no status control (Constraint 2) · unsaved-changes confirm · 422 field mapping · success → refetch + toast, with copy that warns the status change is applied by a background job, not immediately |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy exists in
  `Modules/FlashSale/lang/{en,ar}/app.php` under `flash-sales.*` and `admin.flash_sales.*`
  (`status.draft|active|ended|cancelled`, `updated-successfully`, `not-found`,
  `invalid-status-transition`, and the two ACL labels `show`/`update`) — reuse those English/Arabic
  pairs. Note the admin controller does **not** use the module's own success/not-found strings
  (Constraint 10), so the frontend's local copy is the only place consistent wording can come from.
- Status chips render from the **generated** `FlashSaleStatus` map wired through the i18n service
  (`frontend-implementation-plan.md:864-866`), not from `status_label` (Constraint 8).
- `name`, `slug` and `description` in the response are **active-locale** values resolved by
  Astrotomic from the `Accept-Language` header (`frontend-implementation-plan.md:407`), so the list
  must refetch on a locale switch rather than re-render cached rows.
- Dates: `starts_at`/`ends_at` are timestamps, not date-only values, so the local-timezone shift
  caveat that `admins.md:235-236` applies to `birth_date` does **not** apply — render them in the
  operator's timezone with `date-fns` (`frontend-implementation-plan.md:774`), and label the
  timezone explicitly, because a campaign window is exactly the kind of value an operator will
  misread by a few hours otherwise.
- `slug` is an LTR identifier — wrap in `<bdi dir="ltr">` in the Arabic layout.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and the stacked-card table below
  768 px (`frontend-implementation-plan.md:795`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip`, **`tenant-select`** (the `?tenantId=` filter),
`date-range-picker` (the `dateRange` filter, serialized as a **two-element array**,
`FlashSaleFilter.php:34-40`), `empty-state`, `error-state`, `skeleton`, `not-found-state`
(`frontend-implementation-plan.md:809-812`). Needs a **date-time range editor** for the
`starts_at`/`ends_at` pair — a stricter variant of `date-range-picker` that emits two individual
timestamps rather than a filter tuple, with cross-field ordering validation; this is the one new
shared concern the feature introduces.

**Not used:** `translatable-input` (Constraint 1 — copy is read-only here), `image-upload`
(Constraint 5), `confirm-dialog` (no destructive action), `export-button`, `import-dialog`,
`entity-select`, `permission-matrix`.

## Verification

- `flash-sales-api.service.spec.ts` should assert: exactly three methods exist and no `create`,
  `destroy`, `activate`, `end` or `cancel` method is defined; paths are `/flash-sales…` with **no**
  module prefix; update issues `PUT`; the update payload contains **only** `starts_at` and
  `ends_at` and never `name`, `description`, `slug`, `status`, `image` or `tenant_id`
  (Constraints 1, 2, 5); `dateRange` serializes as a two-element array; only
  `search`/`tenantId`/`status`/`dateRange` are sent as filters; `sortBy` is only ever
  `id`/`created_at`/`updated_at`; `per_page` defaults to 10; `data.data[]` unwraps to
  `Paginated.items` (`frontend-implementation-plan.md:1106`); a message-only `undefined` counts as
  success.
- `flash-sale-list.component.spec.ts` — the owning-tenant column is always rendered; **no create
  control exists in the DOM at all** (not merely hidden); `tenantId` round-trips through the URL
  query (`frontend-implementation-plan.md:451-452`); the "All tenants" badge shows only when
  unfiltered; non-whitelisted headers are inert; no request carries `X-Tenant-ID`
  (`frontend-implementation-plan.md:1141`).
- `flash-sale-form.component.spec.ts` — name/description/slug controls are `readonly`/`disabled` and
  never serialized; `ends_at` before `starts_at` is rejected client-side before any request and the
  server's 422 maps onto `ends_at`; the pair is always submitted together even when only one changed
  (Validation Rules); the success message states that the status change is applied by a background
  job.

## Known Limitations and Open Questions

- **Admin translation edits are broken end to end (Constraint 1) — the highest-value finding in
  this feature.** `UpdateFlashSaleRequest.php:17-22` declares the attribute-keyed array shape while
  every other module (and Astrotomic itself) uses the locale-keyed `{locale}.field` shape. One shape
  is dropped by `validated()` (silent 200 no-op), the other reaches the model and 500s. The module's
  own test (`FlashSaleControllerTest.php:128-139`) sends the locale-keyed shape and asserts only
  `assertOk()`, so CI is green. Backend fix: replace those three rules with the
  `foreach (core()->getSupportedLanguagesKeys() as $locale)` loop used in
  `Modules/Product/App/Http/Requests/Admin/Product/StoreProductRequest.php:23-27`, and tighten the
  test to assert the persisted value. Until then the frontend renders copy read-only.
- **No admin status control (Constraint 2).** Platform admins cannot cancel or force-end a tenant's
  campaign; the only lever is a schedule edit that a background job later acts on. If real
  moderation (e.g. taking down an abusive campaign immediately) is a requirement, three admin routes
  onto the existing `activate()`/`end()`/`cancel()` service methods plus matching ACL keys are
  needed. Worth raising before Phase 7.
- **`products_count` missing from show (Constraint 3)** is a one-line `showWithCount()` override on
  the backend; the loaded-but-unserialized `products` relation should either be rendered or dropped
  from `showWith()`.
- **`starts_at`/`ends_at` are not sortable (Constraint 7)** — the two most useful sort keys for a
  campaign list. A one-line `indexSortableColumns()` override would fix it.
- **`ends_at` is only cross-checked against a `starts_at` sent in the same request.** Sending
  `ends_at` alone can persist an inverted window. Frontend mitigates by always sending the pair; a
  backend `after:` rule resolved against the stored value would be more robust.
- **Image replacement is unverified on a `PUT` route (Constraint 5)** and is therefore not shipped.
  Either add a `POST` + `_method=PUT` route (the `admins` pattern) or drop the `image` rule so the
  contract stops advertising a capability it may not deliver.
- **`tenant` is serialized as the full model, not a projection.** Harmless today, but it makes the
  response payload sensitive to any future `Tenant` field — including anything an operator should
  not necessarily see in a catalog list. Worth asking backend to narrow it to `{id, name, code}`
  the way `ProductResource.php:29-33` and `BannerResource.php:35-39` already do.
