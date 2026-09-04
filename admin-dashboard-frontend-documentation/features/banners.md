# Banners — Catalog

## Scope

Platform-admin **cross-tenant management of storefront banner placements**: full CRUD plus a
`PATCH /{id}/toggle-is-active` action (`frontend-implementation-plan.md:922` — "CRUD +
`/toggle-is-active`"). Unlike Products and Flash Sales, this is a genuine write surface — the
platform admin creates, edits and deletes banners on behalf of any tenant — so "moderation surface"
understates it. What it is **not** is a scheduling console: the storefront-facing
`GET /api/user/v1/banners/{placement}` endpoint is a separate guard
(`documentation/modules/banner.md:76`) and is not part of this app.

Six endpoints. `tenant_id` is a **required create-body field** — the explicitly sanctioned admin
carve-out (`frontend-implementation-plan.md:434-438`; `StoreBannerRequest.php:13-23`, `:40`) — and
is **immutable on update** (`UpdateBannerRequest.php:13-20`, `:26-48`; there is no `tenant_id` rule).
**`X-Tenant-ID` is never sent** (`frontend-implementation-plan.md:442`).

The toggle uses **`PATCH`**, not `PUT` — one of the verified PATCH-vs-PUT irregularities the plan
warns about (`frontend-implementation-plan.md:544-547`, `:918-920`; Tenants and Vendors use `PUT`
for their toggles, `:895`, `:905`).

Users: platform operators holding `banners.*`. Nav group **Catalog**
(`frontend-implementation-plan.md:268`), Phase 7 (`frontend-implementation-plan.md:1055`).
Cross-tenant list rules apply in full (`frontend-implementation-plan.md:426-454`).

Source: `Modules/Banner/routes/admin-api.php`,
`Modules/Banner/App/Http/Controllers/Admin/BannerController.php`,
`Modules/Banner/App/Http/Requests/Admin/Banner/{Store,Update}BannerRequest.php`,
`Modules/Banner/App/resources/Admin/Banner/{BannerResource,BannerCollection}.php`,
`Modules/Banner/App/Services/BannerService.php`,
`Modules/Banner/App/Repositories/BannerRepository.php`,
`Modules/Banner/App/Models/{Banner,BannerTranslation}.php`,
`Modules/Banner/App/Enums/BannerPlacement.php`, `Modules/Banner/App/Filters/BannerFilter.php`,
`Modules/Banner/config/acl.php`,
`Modules/Banner/Database/migrations/2026_06_20_090000_create_banners_table.php`,
`Modules/Banner/Database/migrations/2026_06_20_090100_create_banner_translations_table.php`,
`Modules/Banner/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.
Cross-checked against the `Banners (cross-tenant moderation)` Postman folder in
`documentation/postman/Admin APIs.postman_collection.json` (six requests, matching) and
`documentation/modules/banner.md:65-68` (agrees, including the `PATCH`).

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Banner/routes/admin-api.php:15-27` · Middleware: `BannerController.php:32-35`

| Operation        | Method   | Path                          | Permission middleware | Frontend method       |
| ---------------- | -------- | ----------------------------- | --------------------- | --------------------- |
| List banners     | `GET`    | `/banners`                    | `banners.show`        | `list(query)`         |
| Show banner      | `GET`    | `/banners/{id}`               | `banners.show`        | `show(id)`            |
| Create banner    | `POST`   | `/banners`                    | `banners.create`      | `create(payload)`     |
| Update banner    | `PUT`    | `/banners/{id}`               | `banners.update`      | `update(id, payload)` |
| Toggle is-active | `PATCH`  | `/banners/{id}/toggle-is-active` | **`banners.update`** | `toggleIsActive(id)`  |
| Delete banner    | `DELETE` | `/banners/{id}`               | `banners.destroy`     | `destroy(id)`         |

- **The toggle is `PATCH`.** `Route::patch('/{id}/toggle-is-active', 'toggleIsActive')`
  (`admin-api.php:16`), declared **before** the `apiResource` so `toggle-is-active` is not captured
  as an `{id}` (`:16` vs `:19`). Sending `PUT` or `POST` there is a 405. Contrast Tenants/Vendors,
  which use `PUT` for the same idea (`frontend-implementation-plan.md:895`, `:905`).
- **There is no `banners.toggle` permission key.** `config/acl.php` registers exactly four keys —
  `show`, `create`, `update`, `destroy` (`Modules/Banner/config/acl.php:9-23`) — and the toggle is
  gated by `banners.update` (`BannerController.php:34`). Never invent a key
  (`frontend-implementation-plan.md:370-371`).
- **The toggle flips `1 ⇄ 0`; it is not idempotent.** `BannerRepository::toggleIsActive()` writes
  `! $banner->is_active` (`BannerRepository.php:38-43`). Same hazard as `admins`' `toggle-status`
  (`admins.md:40-42`, BUG-002): it may back a labelled switch, never a one-way "deactivate" button,
  and never a control that can be double-fired.
- **No `/export`, `/import`, `/list-dropdown`, `/reorder`, `/bulk-*`** on this guard. Compare
  Categories/Brands/Taxes, which do have `/export` (sync) and `/list-dropdown`
  (`frontend-implementation-plan.md:918-920`). Banners have neither.

## Screens

Sidebar group **Catalog → Banners**; group/entry hidden when `banners.show` is not permitted.
Lazy-loaded; guard failure redirects to `/forbidden` and never ends the session
(`frontend-implementation-plan.md:669-674`).

| Route                | Screen      | Route permission  | Other guards          |
| -------------------- | ----------- | ----------------- | --------------------- |
| `/banners`           | List        | `banners.show`    | —                     |
| `/banners/new`       | Create form | `banners.create`  | `unsavedChangesGuard` |
| `/banners/:id`       | Detail      | `banners.show`    | —                     |
| `/banners/:id/edit`  | Edit form   | `banners.update`  | `unsavedChangesGuard` |

The standard four-route shape (`frontend-implementation-plan.md:660-667`). The toggle lives as a
switch on the list row and on the detail screen, gated by `banners.update` — the **same** key as the
edit action, so it is never independently hideable.

The list header carries the **"All tenants"** badge whenever no `tenantId` filter is set
(`frontend-implementation-plan.md:449-450`).

## Models

`Banner` (one Resource for list and detail — Constraint 7), `BannerCreatePayload` /
`BannerUpdatePayload`, `BannerListQuery`.

Generated enum (int-backed, C3): `BannerPlacement` — `1 HOMEPAGE_HERO`, `2 HOMEPAGE_PROMO`,
`3 CATEGORY_TOP`, `4 PRODUCT_PAGE_SIDE`, `5 POPUP`, `6 SIDEBAR_STICKY`
(`BannerPlacement.php:7-13`); DB default `1` (`…create_banners_table.php:46`). The enum carries an
extra `key()` machine string per case (`homepage_hero`, `homepage_promo`, `category_top`,
`product_page_side`, `popup`, `sidebar_sticky` — `BannerPlacement.php:31-41`) which the Resource
also emits as `placement_key` and which the list filter accepts (Constraint 3). The generator emits
value + label maps only (`frontend-implementation-plan.md:846-849`), so **`placement_key` has no
generated counterpart** — if the frontend needs it (e.g. for a storefront preview deep link), read
it from the response rather than re-deriving it.

`is_active` is a `0|1` tinyint end to end: DB `unsignedTinyInteger` (`…create_banners_table.php:48`),
**no boolean cast on the model** (`Banner.php:63-70` — only `sort_order`, `placement`, `starts_at`,
`ends_at` are cast), and the Resource passes it straight through (`BannerResource.php:27`). So it
arrives as **`1` / `0`, not `true` / `false`** — matching the plan's boolean rule
(`frontend-implementation-plan.md:554`) and unlike Products' `is_featured`
(`products.md`, Models).

## Payload and Response Shapes

### Write transport

Both `image` and `mobile_image` are file fields (`StoreBannerRequest.php:41-42`,
`UpdateBannerRequest.php:31-32` region), so create is `multipart/form-data` whenever a file is
attached and JSON otherwise. **Update is the problem case** — see Constraint 5; the recommendation
is to serialize update as `multipart/form-data` only if a true multipart `PUT` is verified on the
target stack, and otherwise to omit image replacement from the edit form.

### Create

```jsonc
// POST /banners   (multipart/form-data when a file is attached, JSON otherwise)
{
  "tenant_id": 7,             // REQUIRED — the admin carve-out; exists:tenants,id
  "placement": 1,             // REQUIRED — BannerPlacement int
  "is_active": 1,             // REQUIRED — "0" | "1", never true/false
  "link_url": "https://acme.example/sale",   // optional, must be a valid URL
  "link_target": "_blank",    // optional; one of _self | _blank | _parent | _top
  "sort_order": 1,            // optional, integer, min 1
  "starts_at": "2026-09-01 00:00:00",        // optional
  "ends_at":   "2026-09-30 23:59:59",        // optional, >= starts_at

  "en": { "title": "Eid Sale", "subtitle": "Up to 50% off", "description": "…" },
  "ar": { "title": "تخفيضات العيد", "subtitle": "…", "description": "…" },

  "image": "<File>",          // optional, appended as a file part
  "mobile_image": "<File>"    // optional, appended as a file part
}
```

The translatable block is the **locale-keyed** `{locale}.{field}` shape
(`StoreBannerRequest.php:34-38`) — `<app-translatable-input>`
(`frontend-implementation-plan.md:555`). **`{locale}.slug` is never sent**: it is
server-generated per locale from `title` by `eloquent-sluggable`
(`BannerTranslation.php:27-38`; `frontend-implementation-plan.md:557`). See Constraint 2.

### Update

Identical to create **minus `tenant_id`** (`UpdateBannerRequest.php:13-20` documents the
immutability explicitly). Note that `placement`, `is_active` and every `{locale}.title` remain
**`required`** on update (`:41`, `:43`, `:29` region) — this is a **full replace, not a patch**
(Constraint 1).

### List query and response

Query: `page`, `per_page` (**default 10** — `BaseController.php:176`), `sortBy`/`sortDirection`
(Constraint 8), plus exactly the five filters the controller whitelists
(`BannerController.php:59`): `search`, `isActive`, `tenantId`, `placement`, `dateRange`. All five
are implemented in `BannerFilter` (`BannerFilter.php:12,51,26,34,56`) — no dead keys. `search`
matches `link_url`, translated `title`/`slug`/`subtitle`, **and** the owning tenant's translated
name and `code` (`BannerFilter.php:12-22`). `dateRange` must be a **two-element array** on
`created_at` (`BannerFilter.php:56-63`).

List/detail row (`BannerResource.php:12-51`):

```jsonc
{
  "id": 31,
  "tenant_id": 7,
  "image": "banners/abc.jpg",                       // raw storage key — do not render directly
  "image_url": "https://…s3…?X-Amz-Signature=…",     // temporary signed URL — Constraint 6
  "mobile_image": "banners/def.jpg",
  "mobile_image_url": "https://…s3…",
  "link_url": "https://acme.example/sale",
  "link_target": "_blank",
  "placement": 1,
  "placement_label": "Homepage Hero",               // server-rendered, locale-dependent
  "placement_key": "homepage_hero",                 // machine key, no generated counterpart
  "sort_order": 1,
  "is_active": 1,                                   // 0 | 1
  "starts_at": "2026-09-01T00:00:00+00:00",         // nullable
  "ends_at":   "2026-09-30T23:59:59+00:00",         // nullable
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-01T10:00:00+00:00",

  "tenant":     { "id": 7, "name": "Acme Store", "code": "ACME" },  // whenLoaded — NEVER PRESENT, Constraint 4
  "created_by": { … },                                              // whenLoaded — never present
  "updated_by": { … },                                              // whenLoaded — never present

  "translations": [                                 // ALWAYS present — Constraint 2
    { "id": 61, "banner_id": 31, "locale": "en", "title": "Eid Sale", "slug": "eid-sale",
      "subtitle": "Up to 50% off", "description": "…" },
    { "id": 62, "banner_id": 31, "locale": "ar", "title": "تخفيضات العيد", "slug": "…",
      "subtitle": "…", "description": "…" }
  ]
}
```

Envelope: `BannerCollection` emits `{ data: [...], pagination: {...} }`
(`BannerCollection.php:17-30` region) inside `successResponse()` (`ApiResponseTrait.php:17-27`) —
`data.data[]`, per C1 (`frontend-implementation-plan.md:466-472`).

## Validation Rules

Mirrors `StoreBannerRequest` (`:28-52`) / `UpdateBannerRequest` (`:26-48`). The two rule sets are
identical except that `tenant_id` exists only on create.

| Field                  | Create                                                   | Update                    | Notes |
| ---------------------- | -------------------------------------------------------- | ------------------------- | ----- |
| `tenant_id`            | **required**, `exists:tenants,id` (`Store…:40`)            | **not accepted**          | `<app-tenant-select>` from `GET /tenants/list-dropdown` (`frontend-implementation-plan.md:447-448`) |
| `{locale}.title`       | **required**, string, max 255 (`Store…:35`)                | **required** (`Update…:29` region) | required for **every** supported locale — `en` **and** `ar` (Constraint 1) |
| `{locale}.subtitle`    | `nullable`, string, max 255                                | same                      | |
| `{locale}.description` | `nullable`, string                                         | same                      | plain `string`, and the DB column is a `string`, not `text` (`…create_banner_translations_table.php:21` region) — keep it short, not rich text |
| `{locale}.slug`        | **not accepted**                                           | **not accepted**          | server-generated from `title` (Constraint 2) |
| `image`                | `nullable`, `image` (`Store…:41`)                          | same (`Update…:31` region)| **no `mimes` and no `max`** — Constraint 5 |
| `mobile_image`         | `nullable`, `image`                                        | same                      | same caveat |
| `link_url`             | `nullable`, `url`, max 255                                 | same                      | Laravel's `url` rule requires a scheme — a bare `acme.example` is a 422 |
| `link_target`          | `nullable`, `in:_self,_blank,_parent,_top`                 | same                      | **string** values, not an enum; DB default `_self` (`…create_banners_table.php:44`) |
| `placement`            | **required**, integer, `Rule::in(BannerPlacement::values())` (`Store…:45`) | **required** (`Update…:41`) | select bound to the generated enum |
| `sort_order`           | `nullable`, integer, **`min:1`**                            | same                      | `0` is a 422; DB default is `1` (`…create_banners_table.php:47`) |
| `is_active`            | **required**, `in:0,1` (`Store…:47`)                        | **required** (`Update…:43`) | send `1`/`0` (or `"1"`/`"0"` under multipart), never `true`/`false` |
| `starts_at`            | `nullable`, `date`                                          | same                      | |
| `ends_at`              | `nullable`, `date`, **`after_or_equal:starts_at`**           | same                      | note: `after_or_equal`, unlike Flash Sales' stricter `after` (`flash-sales.md`, Validation Rules) |

`core()->getSupportedLanguagesKeys()` drives the locale loop (`Store…:30,34`;
`Update…:26 region`) — `en` + `ar` (`frontend-implementation-plan.md:1205`).

422 bodies are `{ errors, message, statusCode }` with **no `success` key**
(`BaseFormRequest.php:18-25`). Nested keys arrive dotted (`en.title`), so the mapper must resolve
`setErrors` through the translatable form group.

## Verified Contract Constraints

1. **Update is a full replace, not a partial patch.** `UpdateBannerRequest` marks
   `{locale}.title`, `placement` and `is_active` as **`required`** (not `sometimes`) —
   `UpdateBannerRequest.php:29 region, :41, :43`. A partial payload 422s. **The edit form must load
   the entity first and resubmit every required field**, including the titles for *both* locales,
   even when only `sort_order` changed. Corollary: an operator who can only speak one language still
   has to have the other locale's title present in the form model, so hydrate the form from
   `translations[]` (Constraint 2) rather than from the active-locale accessors.
2. **`slug` is server-generated per locale and read back from `translations[]`.**
   `BannerTranslation` uses `cviebrock/eloquent-sluggable` with `source: title`
   (`BannerTranslation.php:27-38`), the column is `NOT NULL`
   (`…create_banner_translations_table.php:19`), and neither admin request accepts a `slug`. Never
   send it (`frontend-implementation-plan.md:557`). The **only** way to read the per-locale title,
   subtitle, description and slug is the Resource's `translations` array
   (`BannerResource.php:49`, `getTranslationsArray()` from
   `vendor/astrotomic/laravel-translatable/src/Translatable/Translatable.php:264`) — the Resource
   emits **no** flat active-locale `title` accessor at all, unlike `ProductResource.php:40` or
   `FlashSaleResource.php:16-18`. **Both the list and the detail screen must pick the display title
   out of `translations[]` themselves**, falling back to another locale when the active one is
   missing. This is the single most likely rendering bug in this feature.
3. **The `placement` filter accepts two different value types.** `BannerFilter::placement()` takes
   either the int enum value or the machine key string (`BannerFilter.php:34-49`); an unknown key
   yields a literal `1 = 0` predicate — i.e. an **empty result set, not a 422**
   (`BannerFilter.php:47-48`). Always send the **int** from the generated enum so a typo cannot
   masquerade as "no banners in this placement".
4. **`tenant`, `created_by` and `updated_by` are declared on the Resource but never populated.**
   All three are `whenLoaded` (`BannerResource.php:34-48`), but `indexWith()` and `showWith()` both
   return **`['translations']` only** (`BannerController.php:62-70`). So on a cross-tenant list the
   response gives you `tenant_id` and nothing else — **no tenant name and no tenant code**. §5.2
   still requires an owning-tenant column (`frontend-implementation-plan.md:453-454`), so the
   frontend must **join client-side against the cached `GET /tenants/list-dropdown` data**
   (`frontend-implementation-plan.md:447-448`, cached per session per
   `frontend-implementation-plan.md:625-627`) to render a tenant name. Same for audit actors: they
   never arrive, so do not render a "created by" field. Compare `admins.md:225`, which hits the
   identical `showWith()` limitation.
5. **Image handling is under-validated and unreliable on update.**
   - Validation is only `['nullable', 'image']` for both fields (`StoreBannerRequest.php:41-42`) —
     **no `mimes:` list and no `max:` size**, unlike `vendor-documents` (15 MB / 5 mimes,
     `vendor-documents.md:138`) or Flash Sales (`max:5000`, 4 mimes). Laravel's `image` rule accepts
     jpeg/png/bmp/gif/svg/webp with no size cap beyond PHP's own limits. **Enforce a size and mime
     whitelist client-side** — reuse the presigned-upload limits as the house default (5 MB,
     jpeg/jpg/png/gif/svg+xml/webp — `frontend-implementation-plan.md:618-621`) even though this is
     a direct multipart upload, not the presigned flow.
   - `BannerRepository::fileFields()` maps both fields (`BannerRepository.php:22-28`) and
     `CustomBaseRepository` reads them off the **raw** request
     (`request()->hasFile(...)`, `CustomBaseRepository.php:78-85`, `:109-119`), deleting the old
     file before storing the replacement (`:110-113`). On the `PUT` update route PHP does not
     populate `$_FILES` for a `PUT` body (`admins.md:78`) and **there is no `POST` + `_method=PUT`
     fallback route** (`admin-api.php:19-27`). Treat image replacement on edit as unverified: either
     confirm experimentally that a true multipart `PUT` works on the target stack, or restrict image
     upload to the create form and treat images as immutable afterwards. A 200 with an unchanged
     `image_url` is a **failure**, not a success.
6. **`image_url` / `mobile_image_url` are temporary signed S3 URLs.**
   `Banner::getImageUrlAttribute()` / `getMobileImageUrlAttribute()` call `getFileUrl()`
   (`Banner.php:84-92` region) with the trait default `expirationDays = 6`
   (`UploadFileTrait.php:49-65`). Do not cache or persist them; refetch for fresh links. Generation
   failure yields `null`, not an exception (`UploadFileTrait.php:60-64`) — render a placeholder.
   The raw `image` / `mobile_image` keys are also exposed (`BannerResource.php:17,19`) — **never
   render those directly**, they are storage paths, not URLs.
7. **List and detail share one Resource.** `BannerResource` backs both
   (`BannerController.php:43-51`); no `Base…Resource` split, and — because `indexWith()` and
   `showWith()` are identical (`:62-70`) — **the list row and the detail response are byte-for-byte
   the same shape.** The detail screen therefore needs no extra request when navigated to from the
   list; a show call is only needed on deep-link or after a mutation.
8. **Sorting is limited to `id`, `created_at`, `updated_at`.**
   `BaseController::indexSortableColumns()` (`BaseController.php:77-80`) is not overridden.
   `sortBy`/`sort_by` and `sortDirection`/`sort_direction` are accepted (`:86-111`); a
   non-whitelisted value is **silently ignored** and the list falls back to `created_at`
   (`CustomBaseRepository.php:212-244`). **`sort_order` — the column that actually governs banner
   display order — is not sortable**, which is a real usability gap for this feature specifically.
   Mark only the three supported headers as sortable and surface `sort_order` as a plain numeric
   column.
9. **Cross-tenant reads are widened *and* the active-status filter is lifted for the admin guard.**
   `Banner` uses both `BelongsToCurrentTenant` and `HasActiveScope` (`Banner.php:24-29`). The
   `ActiveScope` global scope no-ops entirely when the `admin-api` or `tenant-api` guard is
   authenticated (`app/Scopes/ActiveScope.php:15-23`), and
   `CustomBaseRepository::applyTenantPredicate()` additionally runs the admin branch
   `withoutTenancy()` + `withoutGlobalScope(ActiveScope::class)`
   (`CustomBaseRepository.php:293-321`). Net: **the admin list shows inactive banners** — which is
   exactly what a toggle-is-active screen needs. A missing admin context fails **closed**
   (`whereRaw('1 = 0')`, `:321`), producing an empty list rather than a leak; the empty state should
   therefore offer a retry.
10. **Every write busts a per-tenant storefront cache.** Create, update, delete and toggle all call
    `BannerService::clearBannerCache()`, which forgets every placement key for that tenant
    (`BannerService.php:48,65,85,102,122,152-163`) — a 10-minute TTL cache
    (`BannerService.php:22`). Nothing is client-visible, but it means a save has effects beyond the
    row and the delete/toggle confirm copy can honestly say "this changes the live storefront
    immediately".
11. **404s are correct on every id-bearing action, including the toggle.**
    `BannerService::updateOne`, `deleteOne` and `toggleIsActive` each resolve the record through
    `findOneById()` first, specifically so a missing id raises the standard not-found exception
    (→ 404) instead of the repository's `ModelNotFoundException` (→ 500) —
    `BannerService.php:70-127` with the reasoning in its docblocks. This is better behaviour than
    several sibling modules; rely on it.
12. **Writes are message-only, but with module-specific copy.** Create → `201`, update/delete/toggle
    → `200`, all `{ message, statusCode, success }` with **no `data`**
    (`BaseController.php:211-248`; toggle uses `messageResponse()` directly,
    `BannerController.php:122-126`). `BannerController` overrides all four message hooks
    (`:72-90`), so the server returns real module copy —
    `banner::app.banners.created-successfully`, `updated-successfully`, `deleted-successfully`,
    `is-active-updated-successfully`, `not-found` (`Modules/Banner/lang/en/app.php:12-16`). Still
    use **local** i18n copy for toasts (`admins.md:192-193`); never parse the server message.
13. **Deletes are hard deletes.** `banners` has no `deleted_at`
    (`…create_banners_table.php:35-58`) and `Banner` uses no `SoftDeletes`; translations cascade
    (`…create_banner_translations_table.php:15` region). The S3 objects for `image` and
    `mobile_image` are deleted too (`CustomBaseRepository.php:143-147` iterating
    `fileFields()` values). There is no restore — the confirm dialog must say "permanently".
14. **Gating is UX only.** Controls sit behind `*appHasPermission` with the generated keys
    `banners.show|create|update|destroy` (`Modules/Banner/config/acl.php:9-23`); the server
    re-checks per action (`BannerController.php:32-35`)
    (`frontend-implementation-plan.md:376-377`).

## Error Handling

| Status | Where it occurs | Rendering |
| ------ | --------------- | --------- |
| `422`  | create/update validation — most often a **missing required field on an intended partial update** (Constraint 1), a bare-hostname `link_url`, `sort_order: 0`, or `ends_at` before `starts_at` | Field mapping via dotted keys (`tenant_id`, `en.title`, `ar.title`, `placement`, `is_active`, `link_url`, `link_target`, `sort_order`, `starts_at`, `ends_at`, `image`, `mobile_image`); no `success` key (`BaseFormRequest.php:20-24`) |
| `404`  | unknown id on show/update/delete/**toggle** | `handleNotFoundException` (`BaseController.php:321-336`); message is `banner::app.banners.not-found` (`BannerController.php:87-90`). Not-found state or toast; **never** a logout (`frontend-implementation-plan.md:419`) |
| `403`  | permission middleware | Toast / `/forbidden`; never ends the session (`frontend-implementation-plan.md:418`) |
| `405`  | calling the toggle with `PUT`/`POST` instead of `PATCH` | Should never happen — assert the verb in the service spec |
| `500`  | any repository failure (oversized upload rejected downstream, DB constraint) | `{ message: "Something went wrong", success: false, statusCode: 500, errors: ["…"] }` (`BaseController.php:312-319`, `ApiResponseTrait.php:37-47`). `errors` is a **numeric list**, not the `{field:[msg]}` 422 map — do not feed it to the 422 mapper |
| `401`  | expired token | One refresh + replay, else `/auth/login?returnUrl=…` (`frontend-implementation-plan.md:417`) |

Never happens here: a scheduling-conflict refusal (overlapping banners in one placement are
allowed — there is no uniqueness rule on `(tenant_id, placement)` anywhere in
`…create_banners_table.php`), a `429` (no throttle on these routes), a cross-tenant 403 (it would be
a 404), or a returned entity after a write.

## Screen States

| Screen | States |
| ------ | ------ |
| Banner list | loading · error + retry · ready: table (image thumb from `image_url`, **title picked out of `translations[]`** (Constraint 2), **owning tenant name joined client-side from the tenant dropdown** (Constraint 4), placement chip, `sort_order`, active switch, schedule window, `created_at`, actions) · "All tenants" badge when no `tenantId` filter · filtered-empty (clear filters) vs plain empty (→ create when permitted) · out-of-range page recovery · only ID/Created/Updated headers sortable (Constraint 8) |
| Banner form | loading (edit) · error + retry · not-found (bad id) · ready: tenant select (create-only, read-only on edit), **per-locale title (required for every locale) / subtitle / description tabs hydrated from `translations[]`**, placement select, active switch, `sort_order`, `link_url` + `link_target`, schedule pickers, desktop + mobile image pickers with **client-side mime/size preflight** (Constraint 5) · unsaved-changes confirm · 422 dotted-key mapping · **on edit the form always resubmits every required field** (Constraint 1) |
| Banner detail | loading · error + retry · not-found · ready: desktop and mobile previews (placeholder when the URL is `null`), all translations side by side, placement chip, active switch, schedule, link, `sort_order`, timestamps. **No "created by" / "updated by"** (Constraint 4) |
| Toggle action | idle → submitting (switch disabled, no optimistic flip) → success (refetch row, toast) → failure (revert the switch, toast). **Never double-fireable** — the toggle is not idempotent (Endpoints) |
| Delete | confirm dialog wording "permanently delete … this changes the live storefront immediately" (Constraints 10, 13) → submitting → refetch list → toast |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy exists in
  `Modules/Banner/lang/{en,ar}/app.php` under `banners.*`
  (`created-successfully`, `updated-successfully`, `deleted-successfully`,
  `is-active-updated-successfully`, `not-found`, `invalid-placement`, and `placements.*` for all six
  cases — `Modules/Banner/lang/en/app.php:6-29`) — reuse those English/Arabic pairs.
- Placement chips render from the **generated** `BannerPlacement` map wired through the i18n service
  (`frontend-implementation-plan.md:864-866`), not from the response's `placement_label`.
- **Banner copy is genuinely bilingual content, not just UI chrome.** Because the Resource returns
  the whole `translations[]` array rather than an active-locale accessor (Constraint 2), the list
  and detail screens choose which locale to display — pick the active locale, fall back to the other,
  and mark the fallback visually so an operator can see a missing Arabic title at a glance. This is
  the one screen in the Catalog group where a translation gap is directly actionable.
- `link_url` is strictly LTR — wrap it in `<bdi dir="ltr">` in the Arabic layout, the same treatment
  `admins.md:233-234` gives phone numbers.
- `starts_at`/`ends_at` are timestamps, not date-only values, so no UTC-midnight pinning is needed
  (contrast `admins.md:235-236`); render in the operator's timezone with `date-fns`
  (`frontend-implementation-plan.md:774`) and label the timezone.
- Banner artwork itself is not mirrored in RTL — render the image as-is and only mirror the
  surrounding layout, using logical CSS properties. Verify light/dark, LTR/RTL, and the stacked-card
  table below 768 px (`frontend-implementation-plan.md:795`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (placement + active), `translatable-input`
(title/subtitle/description per locale), **`tenant-select`** (the `?tenantId=` filter **and** the
create form's `tenant_id` **and** the client-side tenant-name join of Constraint 4),
`date-range-picker` (the `dateRange` filter as a **two-element array**, `BannerFilter.php:56-63`),
`image-upload` in **direct multipart mode** — the same code path `admins`' avatar and
`vendor-documents` use, not the presigned variant (`vendor-documents.md:192-202`) — `confirm-dialog`,
`empty-state`, `error-state`, `skeleton`, `not-found-state`
(`frontend-implementation-plan.md:809-812`).

Introduces two concerns not yet exercised elsewhere in this folder:

- a **dual image picker** (desktop + mobile) with independent preview and clear actions, and
- a **translations-array reader** — a small helper that resolves a display value out of a
  `translations[]` array with locale fallback, needed because this Resource has no flat accessor
  (Constraint 2). Worth building as a shared pipe, since Coupons' admin Resource has the same shape
  (`coupons.md`, Constraint on `translations`).

**Not used:** `export-button`, `import-dialog` (no admin export/import route),
`permission-matrix`, `money`.

## Verification

- `banners-api.service.spec.ts` should assert: the toggle issues **`PATCH`** to
  `/banners/{id}/toggle-is-active` and never `PUT`/`POST`; update issues `PUT`; `tenant_id` is
  present on create and **absent** from every update payload; `is_active` serializes as `1`/`0` and
  never `true`/`false` (a `0` survives); `slug` is never sent in any locale block (Constraint 2);
  translatable fields serialize as `{ en: {...}, ar: {...} }`; the update payload always carries
  every required field even for a single-field change (Constraint 1); `placement` is always sent as
  the **int** enum value, never the machine key (Constraint 3); `dateRange` serializes as a
  two-element array; only `search`/`isActive`/`tenantId`/`placement`/`dateRange` are sent as
  filters; `sortBy` is only ever `id`/`created_at`/`updated_at`; `per_page` defaults to 10;
  `data.data[]` unwraps to `Paginated.items` (`frontend-implementation-plan.md:1106`); message-only
  `undefined` counts as success for all four mutating calls.
- `banner-list.component.spec.ts` — the display title is resolved from `translations[]` with locale
  fallback and never from a non-existent flat `title` (Constraint 2); the owning-tenant column
  renders a **name**, joined from the cached tenant dropdown, not a bare id (Constraint 4);
  `tenantId` round-trips through the URL query (`frontend-implementation-plan.md:451-452`,
  `:1140`); the active switch fires exactly one `PATCH` per interaction and is disabled while
  in-flight; a failed toggle reverts the switch; non-whitelisted headers are inert; no request
  carries `X-Tenant-ID` (`frontend-implementation-plan.md:1141`).
- `banner-form.component.spec.ts` — every locale's `title` is required before any request; the form
  hydrates from `translations[]` on edit; a single-field edit still submits `placement`,
  `is_active` and both titles (Constraint 1); oversized / disallowed images are rejected before any
  request (Constraint 5); 422 dotted keys (`en.title`) map onto the right nested control; a bare
  hostname in `link_url` is rejected client-side before the server's `url` rule fires.

## Known Limitations and Open Questions

- **The admin Resource never returns the tenant object (Constraint 4)** even though the field is
  declared, because `indexWith()`/`showWith()` load only `translations`
  (`BannerController.php:62-70`). §5.2 requires an owning-tenant column, so the frontend has to
  join client-side. One-line backend fix: add `'tenant'` to both hooks, matching
  `ProductController.php:55-63`. Same for `createdBy`/`updatedBy` — currently declared and never
  populated, which is dead weight in the Resource.
- **No flat active-locale `title` accessor (Constraint 2).** Every other admin Resource in this
  folder exposes one (`ProductResource.php:40`, `FlashSaleResource.php:16`). Adding
  `'title' => $this->title` would remove a whole class of client-side fallback logic. Documented as
  a backend follow-up rather than worked around silently.
- **Update requires a full payload (Constraint 1).** Marking `placement`, `is_active` and
  `{locale}.title` as `sometimes|required` instead of `required` would make partial updates possible
  and remove the "resubmit everything" rule from the form. Low-risk backend change; worth
  requesting.
- **Image fields have no `mimes`/`max` rules (Constraint 5)** — the loosest upload contract of any
  feature documented here. A 20 MB SVG is currently valid input. Recommend aligning with
  `vendor-documents`' explicit `mimes` + `max` pattern
  (`vendor-documents.md:138`).
- **Image replacement on the `PUT` update route is unverified (Constraint 5)** and there is no
  `POST` + `_method=PUT` fallback the way `admins` has. Either add the fallback route or
  document images as create-only. This blocks shipping image editing on the edit form.
- **`sort_order` is not sortable (Constraint 8)** even though it is the column that decides banner
  display order — a one-line `indexSortableColumns()` override on the backend.
- **No uniqueness or overlap rule on `(tenant_id, placement)` or on scheduling windows.** Two active
  `HOMEPAGE_HERO` banners with overlapping windows are accepted; which one the storefront picks is
  decided by `sort_order` in `BannerRepository::getActiveForPlacement()`
  (`BannerRepository.php:49-65`). The admin UI cannot warn about conflicts without an extra query;
  flagged as a product question rather than a bug.
- **No export/import and no `/list-dropdown`**, unlike the sibling Catalog resources
  (`frontend-implementation-plan.md:918-920`). If bulk banner management is ever needed, it does not
  exist on this contract today.

## Form UX hardening (implementation update)

- **Errors now render on the inputs**, in both create and edit: `placement` and `link_target`
  selects gained `mat-error` slots; `image`/`mobile_image` upload failures (client-side validator
  *and* backend 422 `image`/`mobile_image` keys) render as inline `role="alert"` paragraphs under
  the matching drop zone instead of only the summary banner. Backend 422 image errors are mapped in
  the submit failure handler.
- **Client-side validation runs before any request** (it already did for title/URL/sort/period via
  reactive validators + `submitState.begin`); this update guarantees the visible-error coverage and
  adds the date-range and upload errors to that gate. `focusFirstInvalidControl` marks everything
  touched, which the tabbed translator surfaces as the red-flag icon on the invalid locale tab.
- **Translation section redesigned to the product-form treatment**: the shared
  `app-translatable-input` (tabbed EN/AR editor with per-locale `dir`, required markers and
  per-control errors) is now framed in a titled section card ("Localized banner content" /
  `banners.form.translations.*`) with an icon header, matching the create-product form's grouped
  section styling. Dark-mode and mobile rules included.
- `app-avatar-field` grew a `labelKey` input so the two banner upload zones are labelled
  "Desktop"/"Mobile" (reusing `banners.detail.desktopImage`/`mobileImage`) instead of the generic
  profile-avatar copy.
