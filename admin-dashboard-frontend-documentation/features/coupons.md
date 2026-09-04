# Coupons — Catalog

## Scope

Platform-admin **cross-tenant coupon management**: full CRUD, a per-coupon redemption history at
`GET /{id}/redemptions`, and a **synchronous** spreadsheet export at `GET /export` protected by
`throttle:10,1` (`frontend-implementation-plan.md:921` — "CRUD + `/{id}/redemptions`, `/export`
(sync, `throttle:10,1`)"; `frontend-implementation-plan.md:591-594`). Seven endpoints.

This is the most feature-complete of the four Catalog surfaces documented here — it is the only one
with an export, the only one with a nested sub-resource, and the only one that returns a real
domain-rule refusal (`422` on deleting a redeemed coupon, `CouponController.php:129-147`).

`tenant_id` is a **required create-body field** and, unusually, is **also mutable on update** — the
admin may reassign a coupon to another tenant (`UpdateCouponRequest.php:28`;
`CouponService.php:74-82`). That is stricter-than-usual behaviour to expose in a UI; see
Constraint 4. **`X-Tenant-ID` is never sent** (`frontend-implementation-plan.md:442`).

Two things to internalise before writing any code: **`CouponType` and `CouponRedemptionStatus` are
STRING-backed enums**, not int-backed like almost everything else in the platform (C3,
`frontend-implementation-plan.md:553`, `:871`) — and money fields are `DECIMAL(10,2)` strings that
must never be `parseFloat`ed for arithmetic (`frontend-implementation-plan.md:556`).

Users: platform operators holding `coupons.*`. Nav group **Catalog**
(`frontend-implementation-plan.md:268`), Phase 7 (`frontend-implementation-plan.md:1055`).
Cross-tenant list rules apply in full (`frontend-implementation-plan.md:426-454`).

Source: `Modules/Coupon/routes/admin-api.php`,
`Modules/Coupon/App/Http/Controllers/Admin/CouponController.php`,
`Modules/Coupon/App/Http/Requests/Admin/Coupon/{Store,Update}CouponRequest.php`,
`Modules/Coupon/App/resources/BaseCouponResource.php`,
`Modules/Coupon/App/resources/Admin/Coupon/{CouponResource,CouponCollection}.php`,
`Modules/Coupon/App/resources/Admin/CouponRedemption/{CouponRedemptionResource,CouponRedemptionCollection}.php`,
`Modules/Coupon/App/Services/CouponService.php`,
`Modules/Coupon/App/Repositories/{CouponRepository,CouponRedemptionRepository}.php`,
`Modules/Coupon/App/Models/{Coupon,CouponTranslation,CouponRedemption}.php`,
`Modules/Coupon/App/Enums/{CouponType,CouponRedemptionStatus}.php`,
`Modules/Coupon/App/Filters/{CouponFilter,CouponRedemptionFilter}.php`,
`Modules/Coupon/App/Exports/CouponsExport.php`, `Modules/Coupon/config/acl.php`,
`Modules/Coupon/Database/migrations/2026_06_20_170000_create_coupons_table.php`,
`Modules/Coupon/Database/migrations/2026_06_20_170001_create_coupon_translations_table.php`,
`Modules/Coupon/Database/migrations/2026_06_20_170300_create_coupon_redemptions_table.php`,
`Modules/Coupon/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`.
Cross-checked against the `Coupons` Postman folder in
`documentation/postman/Admin APIs.postman_collection.json` (seven requests, matching) and
`documentation/modules/coupon.md:102-106` (agrees, including the throttle).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Coupon/routes/admin-api.php:19-30` · Middleware: `CouponController.php:30-36`

| Operation           | Method   | Path                        | Permission middleware        | Frontend method              |
| ------------------- | -------- | --------------------------- | ---------------------------- | ---------------------------- |
| List coupons        | `GET`    | `/coupons`                  | `coupons.show`               | `list(query)`                |
| Show coupon         | `GET`    | `/coupons/{id}`             | `coupons.show`               | `show(id)`                   |
| Create coupon       | `POST`   | `/coupons`                  | `coupons.create`             | `create(payload)`            |
| Update coupon       | `PUT`    | `/coupons/{id}`             | `coupons.update`             | `update(id, payload)`        |
| Delete coupon       | `DELETE` | `/coupons/{id}`             | `coupons.destroy`            | `destroy(id)`                |
| Redemption history  | `GET`    | `/coupons/{id}/redemptions` | `coupons.redemptions.show`   | `listRedemptions(id, query)` |
| Export (**sync**)   | `GET`    | `/coupons/export`           | `coupons.export` + `throttle:10,1` | `exportSync(filters)` (blob) |

- **`/coupons/export` is declared before `/coupons/{id}`** so `export` is not captured as an id
  (`admin-api.php:22-26`, with the reason in the route comment). Nothing to do client-side, but it
  means the literal path is safe.
- **The export is SYNCHRONOUS.** `GET` streams the `.xlsx` directly — **no `202`, no `job_id`, no
  polling, no download route** (`frontend-implementation-plan.md:591-594`;
  `CouponController.php:149-152` → `BaseController::handleExport(1000)` →
  `CouponService::export()` → `Excel::download(...)`, `CouponService.php:118-149`). Use
  `<app-export-button mode="sync">` (`frontend-implementation-plan.md:598-599`). Do **not** reach
  for the `ExportJobService` polling machinery that `admins`/`users`/`tenants` use
  (`admins.md:184-190`) — there is no job here.
- **The export is rate-limited `throttle:10,1`** = 10 requests per minute per client
  (`admin-api.php:25`). **Surface `429` as a cooldown, not an error**
  (`frontend-implementation-plan.md:594`, `:421`, `:1128`). It is the only throttled route in the
  four Catalog features documented here.
- **`coupons.redemptions.show` is a three-segment permission key**
  (`Modules/Coupon/config/acl.php:26-28`) — one of the verified non-two-segment keys
  (`frontend-implementation-plan.md:367-371`). Never parse it.
- **No `/toggle-is-active`, no `/list-dropdown`, no import, no bulk actions.** Unlike Banners
  (`banners.md`, Endpoints), activation is a normal `is_active` field on the update payload.

## Screens

Sidebar group **Catalog → Coupons**; group/entry hidden when `coupons.show` is not permitted.
Lazy-loaded; guard failure redirects to `/forbidden` and never ends the session
(`frontend-implementation-plan.md:669-674`).

| Route                        | Screen              | Route permission           | Other guards          |
| ---------------------------- | ------------------- | -------------------------- | --------------------- |
| `/coupons`                   | List                | `coupons.show`             | —                     |
| `/coupons/new`               | Create form         | `coupons.create`           | `unsavedChangesGuard` |
| `/coupons/:id`               | Detail              | `coupons.show`             | —                     |
| `/coupons/:id/edit`          | Edit form           | `coupons.update`           | `unsavedChangesGuard` |
| `/coupons/:id/redemptions`   | Redemption history  | `coupons.redemptions.show` | —                     |

The redemption history is a **separately permissioned child route**, not a tab that inherits
`coupons.show` — an operator may hold `coupons.show` without `coupons.redemptions.show`, in which
case the tab/link must not render at all. The export button on the list toolbar is gated by
`coupons.export`, independently of everything else.

The list header carries the **"All tenants"** badge whenever no `tenantId` filter is set
(`frontend-implementation-plan.md:449-450`).

## Models

`Coupon` (one Resource for list and detail, differing only by loaded relations — Constraint 7),
`CouponRedemption`, `CouponCreatePayload` / `CouponUpdatePayload`, `CouponListQuery`,
`CouponRedemptionListQuery`.

Generated enums — **both string-backed** (C3, `frontend-implementation-plan.md:553`):

- `CouponType` — `'percentage'`, `'fixed'`, `'free_shipping'` (`CouponType.php:14-16`). The DB
  column is a native `enum('percentage','fixed','free_shipping')` with default `'percentage'`
  (`…create_coupons_table.php:21`) — a documented departure from the project's
  "tinyInteger-backed enum" convention, which is exactly why the enum is string-backed
  (`CouponType.php:7-11` explains it).
- `CouponRedemptionStatus` — `'pending'`, `'confirmed'`, `'released'`
  (`CouponRedemptionStatus.php:16-18`); DB `string(20)` default `'pending'`
  (`…create_coupon_redemptions_table.php:112` region). Semantics matter for the UI:
  **`pending` and `confirmed` both consume a usage slot; `released` gives it back**
  (`CouponRedemptionStatus.php:8-12`, `:31-34`).

**Do not treat these like the int enums elsewhere.** A `status` filter must send `"confirmed"`, not
`2`. The generator preserves the backing type (`frontend-implementation-plan.md:848`,
`:1118`), so use the generated union rather than literals.

Money fields — `value`, `min_order_amount`, `max_discount_amount`, `discount_amount` — are all
`DECIMAL(10,2)` (`…create_coupons_table.php:23-25`,
`…create_coupon_redemptions_table.php:109` region) cast to `decimal:2`
(`Coupon.php:63-67`, `CouponRedemption.php:38-41` region), so they serialize as **strings**
(`"25.00"`). Keep them strings end to end; format for display only
(`frontend-implementation-plan.md:556`).

`is_active`, `is_stackable`, `first_order_only` are `0|1` tinyints in the DB
(`…create_coupons_table.php:31-37`). `is_stackable` and `first_order_only` are cast to booleans on
the model (`Coupon.php:70-71`) and `is_stackable` is additionally re-cast by the Resource
(`BaseCouponResource.php:31`), so those two arrive as `true`/`false`; **`is_active` has no cast and
arrives as `1`/`0`** (`CouponResource.php:18`). Mixed — handle each explicitly at the DTO boundary.

## Payload and Response Shapes

### Create

```jsonc
// POST /coupons   (JSON — no file fields anywhere in this feature)
{
  "tenant_id": 7,                     // REQUIRED — the admin carve-out
  "code": "EID50",                    // REQUIRED — uppercased server-side; unique per tenant
  "type": "percentage",               // REQUIRED — STRING enum value
  "value": "50.00",                   // REQUIRED — string decimal, >= 0; <= 100 when percentage
  "min_order_amount": "100.00",       // optional
  "max_discount_amount": "200.00",    // optional
  "usage_limit_global": 1000,         // optional, integer >= 1 (omit = unlimited)
  "usage_limit_per_user": 1,          // optional, integer >= 1 (omit = unlimited)
  "is_active": 1,                     // REQUIRED — "0" | "1", never true/false
  "is_stackable": 0,                  // optional
  "first_order_only": 0,              // optional
  "starts_at": "2026-09-01 00:00:00", // optional
  "ends_at":   "2026-09-30 23:59:59", // optional, strictly AFTER starts_at

  "en": { "name": "Eid 50%", "description": "…" },
  "ar": { "name": "عيد ٥٠٪", "description": "…" },

  "product_ids":  [12, 13],           // optional — must belong to tenant_id (Constraint 3)
  "category_ids": [4]                 // optional — must belong to tenant_id
}
```

The translatable block is the **locale-keyed** `{locale}.{field}` shape
(`StoreCouponRequest.php:26-29`) — `<app-translatable-input>`
(`frontend-implementation-plan.md:555`). **`{locale}.slug` is never sent**: it is server-generated
from `name` + `id` by `eloquent-sluggable` (`CouponTranslation.php:27-35`;
`frontend-implementation-plan.md:557`).

### Update

Same shape, all fields `sometimes` (`UpdateCouponRequest.php:18-47`) — this **is** a true partial
patch, unlike Banners (`banners.md`, Constraint 1). `tenant_id` is accepted and **reassigns the
coupon to another tenant** (`:28`; `CouponService.php:74-82`) — see Constraint 4.

Omitting `product_ids` / `category_ids` **leaves the existing restrictions untouched**; sending
`[]` **clears them** (`CouponService.php:87-97`, `:194-212` region — the service distinguishes
"key absent" from "empty array"). This is a real three-state control, not a checkbox list.

### List query and response

Query: `page`, `per_page` (**default 10** — `BaseController.php:176`), `sortBy`/`sortDirection`
(Constraint 8), plus exactly the eight filters the controller whitelists
(`CouponController.php:66-72`): `search`, `tenantId`, `type`, `isActive`, `active`,
`firstOrderOnly`, `valueRange`, `dateRange`.

- `search` matches `code` and the translated `name`/`slug` — **not the tenant name**, unlike
  Products/Banners/Flash Sales (`CouponFilter.php:11-18`).
- `isActive` is the raw flag; **`active` is the composite "live right now"** predicate
  (`is_active` **and** the schedule window contains `now()`) — `CouponFilter.php:35-50`. Both are
  whitelisted; expose them as two distinct controls, not one.
- `valueRange` and `dateRange` must each be a **two-element array**
  (`CouponFilter.php:77-93`).
- `type` must be the **string** enum value.

**Two implemented filters are not reachable from the list**: `expired`
(`CouponFilter.php:66-75`) is whitelisted only by `exportFilters()`
(`CouponController.php:43-49`) and **not** by `indexFilters()`, and `isStackable`
(`CouponFilter.php:57-60`) is whitelisted by neither. Sending either to `GET /coupons` produces no
error and no filtering — see Constraint 9.

List/detail row (`BaseCouponResource.php:19-52` + `CouponResource.php:11-25`):

```jsonc
{
  "id": 55,
  "code": "EID50",
  "type": "percentage",
  "type_label": "Percentage",         // server-rendered, locale-dependent
  "value": "50.00",                   // string decimal
  "min_order_amount": "100.00",       // nullable string decimal
  "max_discount_amount": "200.00",    // nullable string decimal
  "is_stackable": false,              // boolean
  "starts_at": "2026-09-01T00:00:00+00:00",   // nullable
  "ends_at":   "2026-09-30T23:59:59+00:00",   // nullable
  "name": "Eid 50%",                  // active-locale translated value
  "description": "…",                 // active-locale translated value

  "product_ids":  [12, 13],           // whenLoaded('products')  — SHOW ONLY (Constraint 7)
  "category_ids": [4],                // whenLoaded('categories')— SHOW ONLY
  "products_count":   /* absent */,   // whenCounted — never populated (Constraint 7)
  "categories_count": /* absent */,   // whenCounted — never populated

  "tenant_id": 7,
  "usage_limit_global": 1000,         // nullable
  "usage_limit_per_user": 1,          // nullable
  "used_count": 214,
  "is_active": 1,                     // 0 | 1 — NOT a boolean
  "first_order_only": false,          // boolean
  "redemptions_count": 214,           // whenCounted — LIST ONLY (Constraint 7)
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-01T10:00:00+00:00",

  "translations": [                   // ALWAYS present (Constraint 6)
    { "id": 91, "coupon_id": 55, "locale": "en", "name": "Eid 50%", "slug": "eid-50-55",
      "description": "…" },
    { "id": 92, "coupon_id": 55, "locale": "ar", "name": "عيد ٥٠٪", "slug": "…",
      "description": "…" }
  ]
}
```

**There is no `tenant` object** — only `tenant_id` (`CouponResource.php:14`), even though the
controller eager-loads `'tenant'` on both index and show (`CouponController.php:74-87`). See
Constraint 5.

### Redemption history

`GET /coupons/{id}/redemptions` → `CouponRedemptionCollection`
(`CouponController.php:154-172`). Query: `per_page` (**default 10**, `:165`) plus
`search`, `userId`, `orderId`, `status`, `amountRange`, `dateRange` (`:164`) — all implemented in
`CouponRedemptionFilter` (`CouponRedemptionFilter.php:11,31,36,41,46,55`). `amountRange` and
`dateRange` are **two-element arrays**. Ordered `created_at desc`, **not client-sortable**
(`CouponRedemptionRepository.php:54-59`).

```jsonc
{
  "id": 3001,
  "coupon_id": 55,
  "tenant_id": 7,
  "user_id": 402,              // nullable — ID ONLY, no user object (Constraint 10)
  "order_id": 9100,            // nullable — ID ONLY, no order object
  "discount_amount": "50.00",  // string decimal
  "status": "confirmed",       // STRING enum
  "status_label": "Confirmed",
  "created_at": "2026-09-02T14:20:00+00:00"
  // no updated_at — the table has none (Constraint 10)
}
```

Envelopes: both collections emit the standard `{ data: [...], pagination: {...} }`
(`CouponCollection.php:11-21` region, `CouponRedemptionCollection.php:11-21` region) inside
`successResponse()` (`ApiResponseTrait.php:17-27`) — `data.data[]`, per C1
(`frontend-implementation-plan.md:466-472`).

## Validation Rules

Mirrors `StoreCouponRequest` (`:22-53`) / `UpdateCouponRequest` (`:18-47`).

| Field                  | Create                                                      | Update                                  | Notes |
| ---------------------- | ------------------------------------------------------------ | --------------------------------------- | ----- |
| `tenant_id`            | **required**, integer, `exists:tenants,id` (`Store…:32`)       | `sometimes|required`, same (`Update…:28`) | `<app-tenant-select>`; **mutable on update** — Constraint 4 |
| `code`                 | **required**, string, max 64, `regex:/^[A-Za-z0-9_-]+$/` (`Store…:33`) | `sometimes|required`, same (`Update…:29`) | uppercased + trimmed in `prepareForValidation()` (`Store…:95-100`) **and** again in the service (`CouponService.php:167-175` region); uniqueness checked per tenant in `withValidator()` → **422 on `code`** (`Store…:68-93`, `Update…:64-89`) |
| `type`                 | **required**, `Rule::in(CouponType::getValues())` (`Store…:34`) | `sometimes|required`, same (`Update…:30`) | **string** values |
| `value`                | **required**, numeric, `min:0` (`Store…:35`)                   | `sometimes|required`, same (`Update…:31`) | plus a percentage cap → 422 on `value` (Constraint 2) |
| `min_order_amount`     | `nullable`, numeric, `min:0`                                   | same                                    | |
| `max_discount_amount`  | `nullable`, numeric, `min:0`                                   | same                                    | **no cross-check against `value`** |
| `usage_limit_global`   | `nullable`, integer, **`min:1`**                                | same                                    | `0` is a 422; omit for unlimited |
| `usage_limit_per_user` | `nullable`, integer, **`min:1`**                                | same                                    | same |
| `is_active`            | **required**, `in:0,1` (`Store…:40`)                            | `sometimes`, `in:0,1` (`Update…:36`)     | `1`/`0`, never `true`/`false` |
| `is_stackable`         | `sometimes`, `in:0,1`                                           | same                                    | DB default `1` (`…create_coupons_table.php:32`) |
| `first_order_only`     | `sometimes`, `in:0,1`                                           | same                                    | DB default `0` (`:37`) |
| `starts_at`            | `nullable`, `date`                                              | same                                    | |
| `ends_at`              | `nullable`, `date`, **`after:starts_at`**                        | same                                    | strictly after — a zero-length window is a 422. Only cross-checked when `starts_at` is in the same request |
| `{locale}.name`        | **required**, string, max 255 (`Store…:27`)                     | `sometimes|required`, same (`Update…:24`) | required for **every** supported locale on create |
| `{locale}.description` | `nullable`, string                                              | same                                    | |
| `{locale}.slug`        | **not accepted**                                                 | **not accepted**                        | server-generated (`CouponTranslation.php:27-35`) |
| `product_ids[]`        | `sometimes` array; each `integer` + **tenant-scoped** `exists` (`Store…:49-50`) | same (`Update…:42-43`) | Constraint 3 |
| `category_ids[]`       | `sometimes` array; each `integer` + **tenant-scoped** `exists` (`Store…:51-52`) | same (`Update…:44-45`) | Constraint 3 |

422 bodies are `{ errors, message, statusCode }` with **no `success` key**
(`BaseFormRequest.php:18-25`); nested keys arrive dotted (`en.name`) and array-element keys arrive
indexed (`product_ids.0`) — the mapper must handle both.

## Verified Contract Constraints

1. **`code` is normalised server-side and the change is not echoed back on write.**
   `prepareForValidation()` uppercases and trims it before validation
   (`StoreCouponRequest.php:95-100`, `UpdateCouponRequest.php:91-96` region) and
   `CouponService::normalizeCode()` does it again (`CouponService.php:167-175` region). Writes are
   message-only (Constraint 12), so **uppercase the code client-side before submit** — otherwise the
   operator sees `eid50` in the form and `EID50` after the refetch. The uniqueness check is
   case-insensitive by construction, so `save10` and `SAVE10` collide.
2. **A percentage coupon over 100 is a 422 on `value`, but the check is type-sensitive.**
   `withValidator()` compares `$this->input('type') === CouponType::PERCENTAGE->value`
   (`StoreCouponRequest.php:88-91`, `UpdateCouponRequest.php:84-88` region) — a **strict** string
   comparison, which works for a JSON body. There are no file fields in this feature, so the
   payload is always JSON and the check always fires; do not switch this feature to
   `multipart/form-data` for any reason, or the cap silently stops being enforced. Enforce
   `value <= 100` client-side when `type === 'percentage'` regardless.
3. **Product and category restrictions are validated against the coupon's tenant, not globally.**
   `tenantScopedExists()` builds `Rule::exists(table,'id')->where('tenant_id', …)`
   (`StoreCouponRequest.php:59-66`, `UpdateCouponRequest.php:55-62` region). On update the tenant is
   the body's `tenant_id` **if present**, otherwise the coupon's current owner
   (`UpdateCouponRequest.php:56-57`). Consequences for the form: the product/category pickers must
   be **filtered by the selected `tenant_id`** (`?tenantId=` on the respective list endpoints), and
   **changing the tenant must clear both selections** — otherwise every previously chosen id 422s
   as `product_ids.N` / `category_ids.N`. This is the reason a naive "reassign tenant" edit fails.
4. **`tenant_id` is mutable on update — the admin can move a coupon between tenants.**
   `UpdateCouponRequest.php:28` accepts it and `CouponService::updateOne()` explicitly preserves it
   for the admin guard (`CouponService.php:74-82`, "Admin may reassign it for cross-tenant
   management"). This is unlike Banners, where update omits it entirely
   (`banners.md`, Endpoints/Validation), and unlike Products, where it is dropped
   (`products.md`, Payload). Reassignment silently invalidates existing restrictions
   (Constraint 3) and orphans the coupon from its redemption history's `tenant_id`
   (`coupon_redemptions.tenant_id` is stamped at redemption time and is **not** rewritten). **Put
   the tenant control behind an explicit "move to another tenant" affordance with a confirm dialog
   that states both consequences** — do not leave it as an ordinary editable select.
5. **The admin Resource never returns the tenant object** — only `tenant_id`
   (`CouponResource.php:14`) — despite `indexWith()`/`showWith()` eager-loading `'tenant'`
   (`CouponController.php:74-87`). §5.2 requires an owning-tenant column on a cross-tenant list
   (`frontend-implementation-plan.md:453-454`), so the frontend must **join client-side against the
   cached `GET /tenants/list-dropdown` data** (`frontend-implementation-plan.md:447-448`, cached per
   session, `:625-627`). Identical limitation to Banners (`banners.md`, Constraint 4). Note the
   export **does** carry `Tenant ID` (`CouponsExport.php:36`) but likewise no tenant name.
6. **`translations[]` is always returned, and there is also a flat active-locale `name`.**
   `CouponResource.php:24` emits `getTranslationsArray()`
   (`vendor/astrotomic/laravel-translatable/src/Translatable/Translatable.php:264`) while
   `BaseCouponResource.php:34-35` emits the active-locale `name` and `description`. Use the flat
   values for list display and `translations[]` to hydrate the edit form — the best of both, and
   better than Banners, which has only the array (`banners.md`, Constraint 2).
7. **List and detail differ, and both are missing a count they declare.** `CouponResource` backs
   both (`CouponController.php:56-64`), but:
   - `redemptions_count` is populated on **list only** (`indexWithCount()` returns
     `['redemptions']`, `:79-82`) and is **absent on show** (`showWithCount()` is not overridden).
   - `product_ids` / `category_ids` are populated on **show only** (`showWith()` loads
     `'products','categories'`, `:84-87`) and are **absent on list**.
   - `products_count` / `categories_count` are declared (`BaseCouponResource.php:49-50`) but
     **never populated on either** — no `withCount` includes them.

   So the detail screen must carry `redemptions_count` forward from the list row (or derive the
   total from the redemptions endpoint's `pagination.total`), and the list cannot show restriction
   counts at all. Do not render a "restrictions" column on the list.
8. **Sorting is limited to `id`, `created_at`, `updated_at`.**
   `BaseController::indexSortableColumns()` (`BaseController.php:77-80`) is not overridden by
   `CouponController`. `sortBy`/`sort_by` and `sortDirection`/`sort_direction` are accepted
   (`:86-111`); a non-whitelisted value is **silently ignored** and the list falls back to
   `created_at` (`CustomBaseRepository.php:212-244`). `used_count`, `ends_at` and `value` — the
   three columns most worth sorting a coupon list by — are **not sortable**. The redemption history
   is not sortable at all (`CouponRedemptionRepository.php:54-59`).
9. **Two implemented filters are unreachable from the list.** `expired`
   (`CouponFilter.php:66-75`) is whitelisted by `exportFilters()` but **not** by `indexFilters()`
   (`CouponController.php:43-49` vs `:66-72`) — so **the export can be filtered to expired coupons
   while the on-screen list cannot**, which is a genuinely confusing asymmetry if the export button
   reuses the current list filters. `isStackable` (`CouponFilter.php:57-60`) is whitelisted by
   neither. `eloquentfilter` silently ignores an unmatched key, so both produce a 200 with no
   filtering and no warning (same failure mode as `vendor-documents.md:172-181`). **Do not build an
   "expired" or "stackable" list filter**, and make the export button send **only the eight
   list-whitelisted filters** so its output always matches what is on screen.
10. **Redemption rows are ids only, and have no `updated_at`.**
    `CouponService::getRedemptions()` eager-loads `['user','order']`
    (`CouponService.php:151-157` region) but `CouponRedemptionResource` renders **neither** — only
    `user_id` and `order_id` (`CouponRedemptionResource.php:12-24`). To show a customer name or an
    order number the frontend needs a second lookup, or must link out to `/users/:id` and
    `/orders/:id` by id alone. The table also has **no `updated_at`**
    (`CouponRedemption::UPDATED_AT = null`, `CouponRedemption.php:25`;
    `…create_coupon_redemptions_table.php:116` region declares only `created_at`), and
    `confirmed_at` / `released_at` exist in the DB (`:113-114` region) but are **not serialized** —
    so the history shows *when a redemption was created*, never when it was confirmed or released.
11. **Deleting a redeemed coupon is a 422 with a domain message — the one real business refusal in
    these four features.** `CouponController::destroy()` pre-checks
    `$coupon->redemptions()->exists()` and returns
    `errorResponse([], __('coupon::app.coupons.has-redemptions'), 422)`
    (`CouponController.php:129-147`) — note this 422 has **`message` but no `errors` map**
    (`ApiResponseTrait.php:37-47` omits an empty `errors`), so the form-field 422 mapper must not
    assume `errors` is present. Render it as a toast/dialog message, not a field error. The service
    repeats the guard (`CouponService.php:105-115`), so a race between the check and the delete
    surfaces as a **500** instead (`handleDestroy` → `handleNotFoundException` → no "not found" in
    the message → `internalServerErrorResponse`). Rare, but the delete error handler should tolerate
    both.
12. **Writes are message-only, with module-specific copy.** Create → `201`, update/delete → `200`,
    all `{ message, statusCode, success }` with **no `data`** (`BaseController.php:211-248`).
    `CouponController` overrides all four message hooks (`:89-107`), so the server returns
    `coupon::app.coupons.created-successfully` / `updated-successfully` /
    `deleted-successfully` / `not-found` (`Modules/Coupon/lang/en/app.php:5-9`). Still use **local**
    i18n copy for toasts (`admins.md:192-193`); never parse the server message.
13. **The synchronous export can return JSON instead of a file.** When zero coupons match,
    `CouponService::export()` returns `['success' => false, 'message' => …no-coupons-found…]`
    (`CouponService.php:121-127`), which `BaseController::handleImportResult()` turns into an
    **HTTP 400 error envelope**, not a blob (`BaseController.php:280-306`). Same class of behaviour
    as the async empty-export `400` in `admins.md:178-179`, but here it arrives on a request the
    client issued expecting `responseType: 'blob'`. **The export call must inspect the response
    content type / status before treating the body as a file** and surface
    `coupon::app.export.no-coupons-found` as a message with no download. An internal failure
    likewise returns a 400 envelope with `coupon::app.export.failed`
    (`CouponService.php:142-148`).
14. **Cross-tenant reads are widened *and* the active-status filter is lifted for the admin guard.**
    `Coupon` uses both `BelongsToCurrentTenant` and `HasActiveScope` (`Coupon.php:25-32`). The
    `ActiveScope` global scope no-ops when the `admin-api` guard is authenticated
    (`app/Scopes/ActiveScope.php:15-23`), and `CustomBaseRepository::applyTenantPredicate()` runs
    the admin branch `withoutTenancy()` + `withoutGlobalScope(ActiveScope::class)`
    (`CustomBaseRepository.php:293-321`). Net: **inactive coupons are visible in the admin list** —
    required for an `isActive` filter to be meaningful. A missing admin context fails **closed**
    (`whereRaw('1 = 0')`, `:321`), so an empty list is possible after a session hiccup; offer a
    retry.
15. **Uniqueness is enforced twice, and only the first layer produces a 422.** The FormRequest's
    `withValidator()` yields a proper `422` on `code`
    (`StoreCouponRequest.php:68-93`); `CouponService::assertCodeIsAvailable()` throws a bare
    `Exception` (`CouponService.php:179-185` region) which would surface as a **500**. In normal
    single-request use only the 422 path fires; the 500 is a concurrency edge. Map the 422 onto the
    `code` field and treat the 500 as a generic error state with a "code may already be in use"
    hint.
16. **Gating is UX only.** Controls sit behind `*appHasPermission` with the generated keys
    `coupons.show|create|update|destroy|redemptions.show|export`
    (`Modules/Coupon/config/acl.php:9-32`); the server re-checks per action
    (`CouponController.php:31-36`) (`frontend-implementation-plan.md:376-377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation; **duplicate `code`** (Constraint 15); **percentage > 100** (Constraint 2); a `product_ids`/`category_ids` entry outside the coupon's tenant (Constraint 3); `ends_at` not after `starts_at` | Field mapping via dotted (`en.name`) and indexed (`product_ids.0`) keys; no `success` key (`BaseFormRequest.php:20-24`) |
| `422`  | **delete of a redeemed coupon** (Constraint 11) | `{ message: "This coupon has been redeemed and can no longer be deleted.", success: false, statusCode: 422 }` — **no `errors` map**. Render as a dialog/toast message; the mapper must not assume `errors` exists |
| `404`  | unknown id on show/update/delete/redemptions | `handleNotFoundException` (`BaseController.php:321-336`); message `coupon::app.coupons.not-found` (`CouponController.php:104-107`). Not-found state; **never** a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission middleware — including `coupons.redemptions.show` and `coupons.export` independently of `coupons.show` | Toast / `/forbidden`; never ends the session (`frontend-implementation-plan.md:418`) |
| **`429`** | **export beyond 10/min** (`admin-api.php:25`) | **Cooldown, not an error** — disable the export button, show the retry window, honour `Retry-After` (`frontend-implementation-plan.md:421`, `:594`, `:1128`) |
| `400`  | **export matching zero coupons**, or an export that failed internally (Constraint 13) | JSON error envelope on a request that expected a blob — inspect status/content-type first; show `export.no-coupons-found` / `export.failed`, offer no download |
| `500`  | duplicate-code race (Constraint 15); delete/redemption race (Constraint 11); any repository failure | `{ message: "Something went wrong", success: false, statusCode: 500, errors: ["…"] }` (`BaseController.php:312-319`). `errors` is a **numeric list**, not the `{field:[msg]}` 422 map |
| `401`  | expired token | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:417`) |

Never happens here: an async export `202`/`job_id` (the export is synchronous), a
`toggle-is-active` call (no such route), a cross-tenant `403` (it would be a 404), or a returned
entity after a write.

## Screen States

| Screen | States |
| ------ | ------ |
| Coupon list | loading · error + retry · ready: table (`code` in an LTR `<bdi>`, translated `name`, **owning tenant name joined client-side** (Constraint 5), type chip, formatted `value`, `used_count` / `usage_limit_global`, `redemptions_count`, active chip, schedule window, `created_at`, actions) · "All tenants" badge when no `tenantId` filter · filtered-empty vs plain empty (→ create when permitted) · out-of-range page recovery · only ID/Created/Updated headers sortable (Constraint 8) · toolbar: create + **sync export button** (`mode="sync"`), independently gated |
| Coupon form | loading (edit) · error + retry · not-found · ready: tenant select — on edit behind an explicit **"move to another tenant"** confirm (Constraint 4) — `code` input that uppercases as you type (Constraint 1), type select (string enum), `value` with a live `<= 100` rule when percentage (Constraint 2), the four limit/threshold money inputs, three `0|1` switches, schedule pickers with client-side ordering validation, per-locale name (required) + description, and **tenant-filtered product/category multi-selects that clear when the tenant changes** (Constraint 3) · unsaved-changes confirm · 422 dotted + indexed key mapping |
| Coupon detail | loading · error + retry · not-found · ready: code, translated name/description, type + value, thresholds, usage (`used_count` vs limits), active/stackable/first-order flags, schedule, **restriction lists** (`product_ids`/`category_ids`, show-only — Constraint 7), timestamps, and a link to the redemption history gated by `coupons.redemptions.show`. `redemptions_count` carried over from the list row (Constraint 7) |
| Redemption history | loading · error + retry · not-found (bad coupon id) · ready: table (`created_at`, `user_id` link, `order_id` link, formatted `discount_amount`, status chip) · filters: `search`, `userId`, `orderId`, `status` (string enum), `amountRange`, `dateRange` · **no sorting** (Constraint 8) · empty state ("no redemptions yet") that doubles as the explanation for why delete is allowed |
| Export button | `mode="sync"`: idle → downloading (spinner, button disabled) → file saved (object URL revoked) · **`429` → cooldown copy with the retry window, button stays disabled** · `400` → "no coupons match these filters" message, no download (Constraint 13) · never any polling |
| Delete | confirm dialog "permanently delete" → submitting → **`422` "has redemptions" rendered in the dialog without closing it** (Constraint 11) → or success → refetch list → toast |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy exists in
  `Modules/Coupon/lang/{en,ar}/app.php`: `coupons.*` (`created-successfully`,
  `updated-successfully`, `deleted-successfully`, `not-found`, `code-already-taken` (with a `:code`
  placeholder), `percentage-out-of-range`, `has-redemptions`, `type.*`), `redemptions.status.*`,
  `export.no-coupons-found`, `export.failed`, and the six `admin.coupons.*` ACL labels
  (`Modules/Coupon/lang/en/app.php:4-53`) — reuse those English/Arabic pairs.
- Type and redemption-status chips render from the **generated string-backed** enum maps wired
  through the i18n service (`frontend-implementation-plan.md:864-866`), not from the response's
  `type_label` / `status_label`.
- **`code` is a strictly LTR uppercase identifier** — wrap it in `<bdi dir="ltr">` everywhere in the
  Arabic layout, the same treatment `admins.md:233-234` gives phone numbers. Without it a code like
  `EID-50` renders with the hyphen in the wrong place in RTL.
- **Money formatting is display-only.** `value`, `min_order_amount`, `max_discount_amount` and
  `discount_amount` are `DECIMAL(10,2)` strings — format with the shared `money` component and never
  `parseFloat` for arithmetic (`frontend-implementation-plan.md:556`, `:811`). A percentage-type
  coupon's `value` is a percentage, not a currency amount — the display component must branch on
  `type`, and there is **no currency field on the coupon at all**, so the tenant's currency has to
  come from elsewhere (see Known Limitations).
- `name`/`description` in the response are **active-locale** values resolved by Astrotomic from the
  `Accept-Language` header (`frontend-implementation-plan.md:407`), so the list must refetch on a
  locale switch rather than re-render cached rows.
- `starts_at`/`ends_at` are timestamps; render in the operator's timezone with `date-fns`
  (`frontend-implementation-plan.md:774`) and label the timezone — a coupon expiring "today" is
  ambiguous otherwise.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and the stacked-card table below
  768 px (`frontend-implementation-plan.md:795`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (type + active + redemption status),
`translatable-input`, **`tenant-select`** (the `?tenantId=` filter, the create form's `tenant_id`,
the guarded reassignment control, **and** the client-side tenant-name join of Constraint 5),
`entity-select` (the tenant-filtered product and category multi-selects of Constraint 3),
`date-range-picker` (`dateRange`, `valueRange`, `amountRange` — all **two-element arrays**),
**`money`** (the only feature of these four that uses it), `confirm-dialog`, `empty-state`,
`error-state`, `skeleton`, `not-found-state`, and **`export-button` in `mode="sync"`**
(`frontend-implementation-plan.md:598-599`, `:809-812`).

Introduces two concerns:

- a **sync-export handler** that inspects status/content-type before treating a response as a blob
  and maps `429` to a cooldown (Constraint 13) — the first synchronous export in this doc set, and
  the reference implementation for the other sync-export resources
  (`frontend-implementation-plan.md:591-594`);
- a **three-state restriction editor** (untouched / cleared / replaced) for `product_ids` and
  `category_ids`, since omitting the key and sending `[]` mean different things
  (Payload → Update).

**Not used:** `image-upload` (no file fields anywhere), `import-dialog`, `permission-matrix`,
the async `ExportJobService`.

## Verification

- `coupons-api.service.spec.ts` should assert: the export is a **`GET`** returning a blob with **no
  job id and no polling**, and a `429` maps to a cooldown (`frontend-implementation-plan.md:1128`);
  a `400`/JSON export response is not treated as a file (Constraint 13); the export sends only the
  eight list-whitelisted filters (Constraint 9); `type` and redemption `status` serialize as
  **strings** and never ints (C3, `frontend-implementation-plan.md:1118`); `is_active` serializes as
  `1`/`0` and never `true`/`false`; `code` is uppercased before submit (Constraint 1); `slug` is
  never sent (Validation); `tenant_id` is present on create and only present on update when the
  reassignment path was explicitly confirmed (Constraint 4); omitting `product_ids` and sending
  `product_ids: []` produce different request bodies (Payload → Update); `valueRange`,
  `amountRange` and `dateRange` serialize as two-element arrays; `sortBy` is only ever
  `id`/`created_at`/`updated_at`; `per_page` defaults to 10 on both the coupon list and the
  redemption list; `data.data[]` unwraps to `Paginated.items`
  (`frontend-implementation-plan.md:1106`); message-only `undefined` counts as success for all
  three mutating calls.
- `coupon-list.component.spec.ts` — the owning-tenant column renders a **name** joined from the
  cached tenant dropdown, not a bare id (Constraint 5); `tenantId` round-trips through the URL query
  (`frontend-implementation-plan.md:451-452`, `:1140`); no "expired" or "stackable" filter control
  exists (Constraint 9); the export button is gated by `coupons.export` alone and the redemptions
  link by `coupons.redemptions.show` alone; non-whitelisted headers are inert; no request carries
  `X-Tenant-ID` (`frontend-implementation-plan.md:1141`).
- `coupon-form.component.spec.ts` — `value > 100` with `type: 'percentage'` is rejected before any
  request and the server's 422 maps onto `value` (Constraint 2); changing `tenant_id` clears both
  restriction selections and re-scopes both pickers (Constraint 3); the reassignment confirm dialog
  is required before `tenant_id` is included in an update payload (Constraint 4); a duplicate code
  422 maps onto `code`; indexed 422 keys (`product_ids.0`) map onto the right chip; `ends_at` before
  `starts_at` is rejected client-side; **cancelling** the reassignment confirm reverts `tenant_id`
  *and* restores the restriction picks the pending change had cleared, so the next save sends
  neither `tenant_id` nor `product_ids`/`category_ids`; `first_order_only` hydrates from the JSON
  boolean the model cast produces (`Coupon.php:71`), not from `1`.
- `coupon-form-payload.spec.ts` — the sparse diff compares `starts_at`/`ends_at` **as instants**.
  The API serializes with `toISO8601String()` (`+00:00`) while the form emits `toISOString()`
  (`.000Z`); a literal string compare marked an untouched schedule as changed and re-sent both
  timestamps on every PUT. Fixtures must use the `+00:00` wire form or the test cannot see this.
- `coupon-delete.spec.ts` — the `422` "has redemptions" refusal renders **inside** the confirm
  dialog without removing the row, and does not go through the field-error mapper (there is no
  `errors` map — Constraint 11).

## Known Limitations and Open Questions

> **2026-09-02 — RESOLVED in backend commit `460cf3b2` + the matching frontend changeset:**
> `expired` is now whitelisted in `indexFilters()` (and has a list filter control);
> `CouponResource` serializes the `tenant` object and `currency_id`/`currency`;
> `redemptions_count` is populated on show (`showWithCount`) and `products_count`/
> `categories_count` on both surfaces that load the relations; redemption rows now carry
> `user`/`order` objects plus `confirmed_at`/`released_at`; `coupons.currency_id` exists
> (nullable FK, backfilled from `tenant_settings.currency_id`) with validation on both requests
> and a Currency column in the sync export. The items below are retained as the historical
> contract record of the pre-fix API.

- **`expired` is exportable but not filterable (Constraint 9).** `exportFilters()` whitelists it and
  `indexFilters()` does not (`CouponController.php:43-49` vs `:66-72`), so the export could produce
  a row set the operator cannot reproduce on screen. Frontend mitigates by never sending it;
  backend fix is to add `expired` (and `isStackable`) to `indexFilters()`.
- **The admin Resource never returns the tenant object (Constraint 5)** despite eager-loading it —
  identical to Banners. One-line fix: add a `tenant` projection to `CouponResource`, matching
  `ProductResource.php:29-33`.
- **`products_count` / `categories_count` are declared and never populated (Constraint 7)**, and
  `redemptions_count` is missing from `show`. Both are `withCount` hook omissions on the controller.
- **Redemption rows expose no user or order detail, and no confirmation timestamps
  (Constraint 10).** `user` and `order` are eager-loaded and discarded; `confirmed_at` /
  `released_at` exist in the schema and are not serialized. A redemption history that cannot show
  *when a redemption was confirmed* is of limited forensic use — worth requesting before Phase 7.
- **There is no currency on a coupon.** `value`, `min_order_amount` and `max_discount_amount` are
  bare decimals with no currency column anywhere in `…create_coupons_table.php`. On a cross-tenant
  list where different tenants may transact in different currencies
  (`frontend-implementation-plan.md:944` — multi-currency is a real platform concern), a bare
  `100.00` is ambiguous. Open question for product: should the display resolve the owning tenant's
  currency, and if so from which endpoint?
- **`max_discount_amount` is not cross-checked against `value`**, and neither is
  `usage_limit_per_user` against `usage_limit_global`. Both are plausible operator errors that only
  surface as odd storefront behaviour.
- **`used_count` and `redemptions_count` can disagree.** `used_count` is a denormalised counter on
  the coupon (`…create_coupons_table.php:29`) while `redemptions_count` counts rows of **every**
  status, including `released` ones that gave their slot back
  (`CouponRedemptionStatus.php:31-34`). The export splits them properly into confirmed/released
  columns (`CouponsExport.php:45-47`), but the API does not. Label the two numbers distinctly in the
  UI rather than presenting either as "times used", and note the export as the accurate source.
- **Not sortable by `used_count`, `ends_at` or `value` (Constraint 8)**, and the redemption history
  is not sortable at all. One-line `indexSortableColumns()` overrides on the backend.
- **Duplicate-code and delete-race conditions surface as 500s (Constraints 11, 15)** because the
  service throws bare `Exception`s that `handleNotFoundException()` cannot classify. Same structural
  issue as Products' duplicate SKU (`products.md`, Constraint 4) — worth raising as one backend
  ticket covering both modules.

## Implementation record

Implemented on the current architecture (Angular 22 standalone, zoneless, signals, Vitest). Files:

- `src/app/domain/models/coupon.model.ts` — `Coupon`, `CouponRedemption`, translation fields,
  create/update payloads (`CouponUpdatePayload` keeps the restriction three-state contract).
- `src/app/features/coupons/coupons.permissions.ts` — six generated keys incl. the independent
  `coupons.redemptions.show` and `coupons.export`.
- `src/app/features/coupons/coupons.routes.ts` — `createCrudRoutes()` + separately guarded
  `:id/redemptions`.
- `models/coupon-filters.model.ts`, `models/coupon-redemption-filters.model.ts`,
  `services/coupon-query.util.ts`, `services/coupons-api.service.ts` — URL pipeline, whitelisted
  filters only, PUT sparse update, `listRedemptions`, sync blob export (no ExportJobService).
- `pages/coupon-list/` — ListPageController, filter-bar, all-tenants badge, sync export button,
  row menu with independently gated redemption link; tenant resolved from the eager-loaded
  cached tenant lookup with `#id` fallback (the Coupon resource does not serialize `tenant`).
- `pages/coupon-form/` + `components/entity-multi-picker/` — tenant select, uppercase code,
  generated type select, decimal-string money fields, `app-date-field` + `app-time-field` pairs
  serialized to ISO, EN/AR translatable input, product/category multi-pickers fed by real list
  endpoints (products: `listRecords` adapted; categories: `dropdown`), explicit confirm before
  tenant reassignment (which clears the restriction picks), sparse update diffing.
- `pages/coupon-detail/`, `pages/coupon-redemptions/` — shared detail primitives, entity-detail
  composition, restriction chips, redemption table (string status chips, nullable user/order ids,
  newest-first, no sorting).
- Shared enhancement: `export-button.component.ts` gained a real 429 cooldown phase for sync
  mode — reads `ApiError.retryAfter` (interceptor-parsed `Retry-After`), disables repeat attempts,
  shows a localized countdown, re-enables on expiry, and clears its timer on destroy. Async mode
  untouched.

Deviations / notes:
- `valueRange`/`dateRange` (coupons) and `amountRange`/`dateRange` (redemptions) are exposed as
  comma-separated range inputs; the URL/query serializers normalize each valid pair to the
  backend's two-element array syntax.
- The redemption-history page resolves the parent coupon with one `show` call to display its
  code; no N+1 lookups for users/orders (rendered as `#id` links/labels only).
- `used_count` is labeled "Used / global limit" and `redemptions_count` "Redemptions" — distinct
  labels per the plan; the show response carries no `redemptions_count`, so the detail page
  accepts it as optional navigation state and renders `—` otherwise.

### 2026-09-02 update — backend gap closure (frontend side)

Consumes the new fields from backend `460cf3b2`:

- `coupon.model.ts` — `Coupon.tenant` / `Coupon.currency_id` / `Coupon.currency`;
  `CouponRedemption.user` / `.order` / `.confirmed_at` / `.released_at`;
  `currency_id` on the create payload.
- List/detail tenant names prefer the row's own `tenant` object (client-side lookup retained
  as fallback). Detail renders `redemptions_count` from show (router-state value now the
  fallback) and the currency ISO code next to the value.
- `coupon-filters.model.ts` + `coupon-list-view.ts` — `expired` filter (0|1) wired through the
  URL pipeline; new `coupons.filters.expired*` keys.
- Form — `currency_id` entity select (active currencies, hidden for percentage type),
  sparse-PUT diffing against the loaded value, ISO-code suffix on the fixed value input
  (`CurrencyLookupService.codes()` shareReplay map).
- Redemptions — user column shows the name under the id link; order column links by
  `order_number` with `grand_total` sub-line; new Confirmed/Released timestamp column
  (falls back to `released_at` display for released rows).
- `CouponSeeder` (backend) stamps the tenant's default currency on seeded coupons.
