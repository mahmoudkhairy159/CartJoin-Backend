# FAQs and FAQ Categories — Ops & Support

## Scope

Platform-admin management of tenant-owned FAQ content: **two resources in one feature**.

- **FAQs** — full CRUD plus a `PUT /faqs/reorder` bulk sort action, a **synchronous** Excel export,
  and a `PATCH /{id}/toggle-is-active` switch.
- **FAQ Categories** — full CRUD plus a `list-dropdown` picker feed, a **synchronous** Excel export,
  and its own `PATCH /{id}/toggle-is-active` switch.

Sixteen routes total (`Modules/Faqs/routes/admin-api.php:16-41`), matching the plan's inventory line
"FAQs — 16 — faqs CRUD + `/reorder`, `/export`, `/toggle-is-active`; faq-categories CRUD +
`/list-dropdown`, `/export`, `/toggle-is-active`" (`frontend-implementation-plan.md:980`) and the
16 requests in the **FAQs** folder of `documentation/postman/Admin APIs.postman_collection.json`.

Both models are **tenant-owned** — `faqs.tenant_id` and `faq_categories.tenant_id` are non-nullable
FKs to `tenants` (`2026_06_20_120200_create_faqs_table.php:14-15`,
`2026_06_20_120000_create_faq_categories_table.php:14-15`) — and both use
`BelongsToCurrentTenant` (`Faq.php:23`, `FaqCategory.php:23`). The platform-admin guard is global
and reads across every tenant (Constraint 2), so:

- **`tenant_id` IS a legitimate, required request-body field on create** for both resources
  (plan §5.1, `frontend-implementation-plan.md:435-439`, which names `/faqs` and `/faq-categories`
  explicitly) — `StoreFaqRequest.php:25`, `StoreFaqCategoryRequest.php:23`;
- **`?tenantId=` is a legitimate list filter** (`frontend-implementation-plan.md:440-442`);
- **`X-Tenant-ID` is never sent** (`frontend-implementation-plan.md:412`, `:443`, `:1387`).

Both models are **translatable** (`astrotomic/laravel-translatable`, locales `en` + `ar` only —
`config/laravellocalization.php:45`, `:239`, resolved through
`core()->getSupportedLanguagesKeys()`, `app/Helpers/Core.php:72-75`) and the category's **slug is
server-generated** by `cviebrock/eloquent-sluggable` — the client never sends `slug`
(`FaqCategoryTranslation.php:13`, `:26-34`; plan §6.4, `frontend-implementation-plan.md:558`).

Built in **Phase 8** (Layer 4 — `Faqs`), alongside Categories, Brands, CMS, ContactMessage and SEO
(`frontend-implementation-plan.md:1142`, `:1148-1152`).

Source: `Modules/Faqs/routes/admin-api.php`,
`Modules/Faqs/App/Http/Controllers/Admin/{FaqController,FaqCategoryController}.php`,
`Modules/Faqs/App/Http/Requests/Admin/Faq/{StoreFaqRequest,UpdateFaqRequest,ReorderFaqsRequest}.php`,
`Modules/Faqs/App/Http/Requests/Admin/FaqCategory/{StoreFaqCategoryRequest,UpdateFaqCategoryRequest}.php`,
`Modules/Faqs/App/resources/{BaseFaqResource,BaseFaqCategoryResource}.php`,
`Modules/Faqs/App/resources/Admin/Faq/*.php`, `Modules/Faqs/App/resources/Admin/FaqCategory/*.php`,
`Modules/Faqs/App/Models/{Faq,FaqCategory,FaqTranslation,FaqCategoryTranslation}.php`,
`Modules/Faqs/App/Filters/{FaqFilter,FaqCategoryFilter}.php`,
`Modules/Faqs/App/Services/{FaqService,FaqCategoryService}.php`,
`Modules/Faqs/App/Repositories/{FaqRepository,FaqCategoryRepository}.php`,
`Modules/Faqs/App/Exports/{FaqsExport,FaqCategoriesExport}.php`,
`Modules/Faqs/config/acl.php`, `Modules/Faqs/Database/migrations/`,
`Modules/Faqs/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`,
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`,
`app/Scopes/ActiveScope.php`, `app/Traits/{HasActiveScope,AdminDropdownResourceTrait}.php`,
`app/Support/AdminDropdown.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Faqs/routes/admin-api.php:16-41` · Middleware: `FaqController.php:33-38`,
`FaqCategoryController.php:34-39`

### FAQs

| Operation            | Method              | Path                             | Permission middleware | Frontend method              |
| -------------------- | ------------------- | -------------------------------- | --------------------- | ---------------------------- |
| List FAQs            | `GET`               | `/faqs`                          | `faqs.show`           | `list(query)`                |
| Export FAQs (SYNC)   | `GET`               | `/faqs/export`                   | `faqs.export`         | `exportSync(filters)` (blob) |
| Show FAQ             | `GET`               | `/faqs/{faq}`                    | `faqs.show`           | `show(id)`                   |
| Create FAQ           | `POST`              | `/faqs`                          | `faqs.create`         | `store(payload)`             |
| Update FAQ           | `PUT` \| `PATCH`    | `/faqs/{faq}`                    | `faqs.update`         | `update(id, payload)`        |
| Delete FAQ           | `DELETE`            | `/faqs/{faq}`                    | `faqs.destroy`        | `destroy(id)`                |
| Reorder FAQs         | **`PUT`**           | `/faqs/reorder`                  | **`faqs.update`**     | `reorder(ids)`               |
| Toggle active state  | **`PATCH`**         | `/faqs/{id}/toggle-is-active`    | **`faqs.update`**     | `toggleIsActive(id)`         |

### FAQ Categories

| Operation             | Method           | Path                                    | Permission middleware      | Frontend method              |
| --------------------- | ---------------- | --------------------------------------- | -------------------------- | ---------------------------- |
| List categories       | `GET`            | `/faq-categories`                       | `faq-categories.show`      | `list(query)`                |
| Dropdown feed         | `GET`            | `/faq-categories/list-dropdown`         | **`faq-categories.show`**  | `listDropdown(query)`        |
| Export (SYNC)         | `GET`            | `/faq-categories/export`                | `faq-categories.export`    | `exportSync(filters)` (blob) |
| Show category         | `GET`            | `/faq-categories/{faq_category}`        | `faq-categories.show`      | `show(id)`                   |
| Create category       | `POST`           | `/faq-categories`                       | `faq-categories.create`    | `store(payload)`             |
| Update category       | `PUT` \| `PATCH` | `/faq-categories/{faq_category}`        | `faq-categories.update`    | `update(id, payload)`        |
| Delete category       | `DELETE`         | `/faq-categories/{faq_category}`        | `faq-categories.destroy`   | `destroy(id)`                |
| Toggle active state   | **`PATCH`**      | `/faq-categories/{id}/toggle-is-active` | **`faq-categories.update`**| `toggleIsActive(id)`         |

- **`toggle-is-active` is `PATCH` for both resources** (`admin-api.php:19`, `:33`) — same as
  `brands.md` and Categories, and **not** the `PUT` that Tenants and Vendors use
  (`frontend-implementation-plan.md:546-548`). Model the verb per feature.
- **`reorder` is `PUT /faqs/reorder`, a collection-level route with no `{id}`**
  (`admin-api.php:17`) — not `POST`, not `PATCH`. There is **no** category reorder endpoint;
  categories are ordered only through each row's `sort_order` field.
- **Update accepts both `PUT` and `PATCH`** because `Route::apiResource` registers update as
  `match(['PUT','PATCH'])` (`admin-api.php:21`, `:35`). Both run the same FormRequest, in which
  `is_active` and every locale's text are **`required`** — so **neither verb is a true partial
  update** (Constraint 5). Use `PUT` and always send the complete form.
- **Route-collision ordering is already correct**: the literal routes (`/reorder`, `/export`,
  `/{id}/toggle-is-active`, `/list-dropdown`) are declared **before** the `apiResource` blocks
  (`admin-api.php:16-20` before `:21`, `:30-34` before `:35`), so `/faqs/export` is never captured
  by the show route. **Do not reorder these in any backend change** — and note the show route's
  parameter is **not** digit-constrained (no `whereNumber`), so ordering is the only protection.
- **Both exports are SYNCHRONOUS** — `handleExport(1000)` → `Excel::download()`
  (`FaqController.php:155-158`, `FaqService.php:103-105`; `FaqCategoryController.php:155-158`,
  `FaqCategoryService.php:96-98`), plan §6.5 pattern **B**
  (`frontend-implementation-plan.md:592-593`, which names FAQs). Use
  `<app-export-button mode="sync">`; no `job_id`, no polling.
- **Neither export is throttled** — `admin-api.php:18`, `:32` carry no `throttle:` middleware,
  unlike `/reports/contact-messages/export` (`throttle:5,1`) and `/coupons/export`
  (`throttle:10,1`, `frontend-implementation-plan.md:594-595`). No 429 cooldown UI is needed here.
- **`reorder` and `toggle-is-active` reuse the `*.update` permission** — there is no
  `faqs.reorder` or `faqs.toggle` key (`FaqController.php:36`, `config/acl.php:8-29`), the same
  arrangement as `brands.md`. The dropdown likewise reuses `faq-categories.show`
  (`FaqCategoryController.php:35`).
- **Ten permission keys total**, five per resource: `faqs.{show,create,update,destroy,export}` and
  `faq-categories.{show,create,update,destroy,export}` (`config/acl.php:5-57`).
- No import, no tree endpoint, no bulk delete on either resource.

## Screens

Sidebar group **Support → FAQs** with two entries (`frontend-implementation-plan.md:278`), each
hidden when its own `*.show` key is missing. Routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (`frontend-implementation-plan.md:419`, `:674`).

| Route                          | Screen           | Route permission          | Other guards          |
| ------------------------------ | ---------------- | ------------------------- | --------------------- |
| `/faqs`                        | FAQ list         | `faqs.show`               | —                     |
| `/faqs/create`                 | FAQ create form  | `faqs.create`             | `unsavedChangesGuard` |
| `/faqs/:id`                    | FAQ detail       | `faqs.show`               | —                     |
| `/faqs/:id/edit`               | FAQ edit form    | `faqs.update`             | `unsavedChangesGuard` |
| `/faq-categories`              | Category list    | `faq-categories.show`     | —                     |
| `/faq-categories/create`       | Category create  | `faq-categories.create`   | `unsavedChangesGuard` |
| `/faq-categories/:id`          | Category detail  | `faq-categories.show`     | —                     |
| `/faq-categories/:id/edit`     | Category edit    | `faq-categories.update`   | `unsavedChangesGuard` |

Both follow the plan's standard four-route feature shape
(`frontend-implementation-plan.md:663-668`) — this is the only one of the three Ops & Support
features documented here that does.

The **reorder** interaction lives on the FAQ list as a drag-handle mode: entering it requires
`faqs.update`, and it **must be scoped to a single tenant** (Constraint 6) — the reorder control is
disabled until a `tenantId` filter is selected.

## Models

`Faq` and `FaqCategory` both use a `Base…Resource` / `…Resource` split — the pattern `brands.md`
Constraint 6 notes is *absent* there is **present here**: `BaseFaqResource::baseFields()` and
`BaseFaqCategoryResource::baseFields()` hold the cross-surface intersection, and the Admin
resources merge admin-only extras on top (`BaseFaqResource.php:25-39`, `FaqResource.php:16-36`;
`BaseFaqCategoryResource.php:25-32`, `FaqCategoryResource.php:16-25`). Both admin Resources are
still reused for **both** list and show (Constraint 4).

Frontend models: `Faq`, `FaqCategory`, `FaqCategoryDropdownOption` (`{id, name}` only —
Constraint 8), `FaqCreatePayload` / `FaqUpdatePayload`, `FaqCategoryCreatePayload` /
`FaqCategoryUpdatePayload`, `FaqReorderPayload` (`{ids: number[]}`), plus the two list-query types.

**There is no enum on this feature.** `is_active` is a `0 | 1` tinyint
(`2026_06_20_120200_create_faqs_table.php:21`,
`2026_06_20_120000_create_faq_categories_table.php:18`), handled per §6.4's boolean convention
(`frontend-implementation-plan.md:555`) — convert at the DTO boundary, and note the model exposes
`IS_ACTIVE = 1` / `IS_INACTIVE = 0` constants (`Faq.php:55-57`) that confirm the encoding.

## Payload and Response Shapes

### FAQ list query and response

Query: `page`, `per_page` (**default 10**, `BaseController.php:176`), `sortBy` / `sort_by`,
`sortDirection` / `sort_direction`, plus the whitelisted filters `search`, `isActive`, `tenantId`,
`faqCategoryId`, `dateRange` (`FaqController.php:56-60`). **All five are implemented**
(`FaqFilter.php:11-55`) — see Constraint 3.

```jsonc
// GET /faqs?page=1&per_page=10&tenantId=3&faqCategoryId=8&isActive=1&search=refund
// → { success, statusCode, data: { data: [ … ], pagination: { … } } }   (plan §6.1)
{
  "id": 41,
  "faq_category_id": 8,
  "question": "How do I request a refund?",   // active-locale value (astrotomic accessor)
  "answer": "<p>…</p>",
  "sort_order": 3,
  "faq_category": { "id": 8, "name": "Payments" },  // only when `faqCategory` is loaded — it is
  "tenant_id": 3,                                    // raw id only — NO tenant name, Constraint 7
  "is_active": 1,
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-02T09:12:00+00:00",
  "translations": {                                  // full per-locale map, Constraint 9
    "en": { "question": "How do I request a refund?", "answer": "<p>…</p>" },
    "ar": { "question": "كيف أطلب استرداد المبلغ؟",   "answer": "<p>…</p>" }
  }
  // `created_by` / `updated_by` are declared but NEVER present — Constraint 10
}
```

`BaseFaqResource.php:25-39` + `FaqResource.php:16-36`. `indexWith()` /`showWith()` both load
`['translations', 'faqCategory.translations']` (`FaqController.php:62-75`).

### FAQ category list query and response

Query: `page`, `per_page` (default 10), `sortBy`/`sortDirection`, filters `search`, `isActive`,
`tenantId`, `dateRange` (`FaqCategoryController.php:57-60`), all implemented
(`FaqCategoryFilter.php:11-50`).

```jsonc
{
  "id": 8,
  "name": "Payments",              // active-locale value
  "slug": "payments-8",            // server-generated, per-locale — never sent by the client
  "tenant_id": 3,                  // raw id only — NO tenant name, Constraint 7
  "sort_order": 2,
  "is_active": 1,
  "faqs_count": 12,                // present on the LIST only — Constraint 4
  "created_at": "…",
  "updated_at": "…",
  "translations": { "en": { "name": "Payments", "slug": "payments-8" },
                    "ar": { "name": "المدفوعات", "slug": "المدفوعات-8" } }
}
```

`BaseFaqCategoryResource.php:25-32` + `FaqCategoryResource.php:16-25`.

### Category dropdown

```jsonc
// GET /faq-categories/list-dropdown?tenantId=3&per_page=100
// → PAGINATED, not a flat array — Constraint 8
{ "success": true, "statusCode": 200,
  "data": { "data": [ { "id": 8, "name": "Payments" } ],
            "pagination": { "total": 24, "per_page": 10, "current_page": 1, … } } }
```

`FaqCategoryController.php:102-117`, `FaqCategoryDropdownResource.php:14-17`,
`AdminDropdownResourceTrait.php:12-24`, `FaqCategoryDropdownCollection.php:11-24`.

### Writes — translatable payloads

Per §6.4, `<app-translatable-input>` builds `{ en: {...}, ar: {...} }`
(`frontend-implementation-plan.md:556`); the validation rules are keyed `"{locale}.question"` etc.
(`StoreFaqRequest.php:20-23`), which a **nested JSON object** satisfies. The Postman collection
shows the equivalent flat `"en.question"` form-field spelling — both reach the same rules; send
**nested JSON**, which is what the shared control produces.

```jsonc
// POST /faqs   (application/json)
{
  "en": { "question": "How do I request a refund?", "answer": "<p>…</p>" },
  "ar": { "question": "كيف أطلب استرداد المبلغ؟",   "answer": "<p>…</p>" },
  "tenant_id": 3,             // REQUIRED on create, must exist in `tenants`
  "faq_category_id": 8,       // optional/nullable — must belong to the SAME tenant_id
  "sort_order": 1,            // optional, integer, min 1
  "is_active": 1              // REQUIRED, 0 or 1
}
// → 201 { success: true, statusCode: 201, message: "FAQ created successfully" }  — no `data`

// PUT /faqs/{id}   (application/json)
{
  "en": { … }, "ar": { … },   // BOTH locales still REQUIRED — Constraint 5
  "faq_category_id": null,     // see Constraint 11 — a non-null value currently always 422s
  "sort_order": 1,
  "is_active": 1               // REQUIRED
  // tenant_id is NOT accepted on update — immutable (Constraint 12)
}
// → 200 { success: true, statusCode: 200, message: "FAQ updated successfully" }  — no `data`
```

```jsonc
// POST /faq-categories
{ "en": { "name": "Payments" }, "ar": { "name": "المدفوعات" },
  "tenant_id": 3, "sort_order": 1, "is_active": 1 }
// PUT /faq-categories/{id}
{ "en": { "name": "Payments" }, "ar": { "name": "المدفوعات" },
  "sort_order": 1, "is_active": 1 }        // no tenant_id, no slug
```

```jsonc
// PUT /faqs/reorder
{ "ids": [12, 7, 41] }        // full ordered list; ALL ids must share ONE tenant — Constraint 6
// → 200 { success: true, statusCode: 200, message: "FAQs reordered successfully" }
```

```
PATCH /faqs/{id}/toggle-is-active               → 200 message only
PATCH /faq-categories/{id}/toggle-is-active     → 200 message only
GET   /faqs/export | /faq-categories/export     → 200 binary .xlsx | 400 JSON when zero rows
```

FAQ export columns (`FaqsExport.php:19-33`): ID, Tenant ID, Category, English Question, Arabic
Question, English Answer, Arabic Answer, Sort Order, Status (`Active`/`Inactive` text), Created At,
Updated At. Category export columns (`FaqCategoriesExport.php:19-32`): ID, Tenant ID, English Name,
Arabic Name, Slug (**active-locale slug only**, `:29`), Sort Order, Status, Created At, Updated At.
Both export **Tenant ID as a bare integer** — no tenant name in either file.

## Validation Rules

### FAQ

| Field             | Create (`StoreFaqRequest.php:15-33`)                                        | Update (`UpdateFaqRequest.php:16-35`)                    | Notes |
| ----------------- | ---------------------------------------------------------------------------- | --------------------------------------------------------- | ----- |
| `{locale}.question` | **required**, string, `max:500` — for **every** supported locale (en + ar) | same, still **required** for every locale                  | both language tabs must be filled; a partial save is impossible (Constraint 5) |
| `{locale}.answer` | **required**, string (no max)                                                | same                                                       | `longText` column (`2026_06_20_120300_…:19`) — safe for rich text |
| `tenant_id`       | **required**, `exists:tenants,id`                                            | **not accepted**                                           | immutable after creation (Constraint 12) |
| `faq_category_id` | nullable, `exists:faq_categories,id` **where `tenant_id` = the submitted `tenant_id`** | nullable, same rule but scoped to a **broken** tenant lookup | Constraint 11 — this is the feature's headline bug |
| `sort_order`      | nullable, integer, **`min:1`**                                                | same                                                       | conflicts with `reorder`, which writes 0 (Constraint 13) |
| `is_active`       | **required**, `in:0,1`                                                        | **required**, `in:0,1`                                     | send the current value on every edit |

### FAQ category

| Field           | Create (`StoreFaqCategoryRequest.php:14-27`)          | Update (`UpdateFaqCategoryRequest.php:14-26`) |
| --------------- | ------------------------------------------------------ | ---------------------------------------------- |
| `{locale}.name` | **required**, string, `max:255`, every locale           | same                                           |
| `tenant_id`     | **required**, `exists:tenants,id`                       | **not accepted** — immutable                   |
| `sort_order`    | nullable, integer, `min:1`                              | same                                           |
| `is_active`     | **required**, `in:0,1`                                  | **required**, `in:0,1`                         |
| `slug`          | **never sent** — generated per locale from `name` + `id` (`FaqCategoryTranslation.php:26-34`) | same |

### Reorder

`ReorderFaqsRequest.php:13-25`: `ids` required array with `min:1`; every `ids.*` required integer
that must `exist` in `faqs` **with `tenant_id` equal to the tenant of `ids[0]`** (`:15`, `:22`).
See Constraint 6.

All five request classes extend `BaseFormRequest`, which supplies the mandatory
`failedValidation()` → `{errors, message, statusCode: 422}` override.

## Verified Contract Constraints

1. **Every write is message-only — no `data` in any response.** Create returns `201`
   (`BaseController.php:211-220`), update and delete return `200` (`:225-248`), and both toggles
   return `messageResponse(..., true, 200)` directly (`FaqController.php:122-136`,
   `FaqCategoryController.php:139-153`), as does reorder (`FaqController.php:138-153`). **Never read
   an id, an `is_active` value, a generated slug, or a `sort_order` back from a mutation.** After
   create you do not know the new id — navigate back to the list and refetch. After a toggle you do
   not know the new state — refetch the row; never flip the switch optimistically.

2. **Cross-tenant reads work by the deliberate admin branch.** Both models use
   `BelongsToCurrentTenant`, so `CustomBaseRepository::applyTenantPredicate()` finds
   `TenantContextInterface::id() === null` on the admin guard and takes the
   `Auth::guard('admin-api')->check()` branch, wrapping the query in
   `CentralTenantService::withoutTenancy()` and dropping `ActiveScope`
   (`CustomBaseRepository.php:293-321`). Separately, `ActiveScope` itself **returns early for the
   admin and tenant guards** (`app/Scopes/ActiveScope.php:15-23`), so inactive FAQs and inactive
   categories are visible on this surface either way. Non-admin callers with no tenant context fail
   closed via `whereRaw('1 = 0')` (`:320`). Consequence: the list spans all tenants — the
   "All tenants" header badge (`frontend-implementation-plan.md:449-451`) and an owning-tenant
   column are mandatory (but see Constraint 7 for what the API actually gives you to fill it).

3. **Every whitelisted filter is implemented — both resources are clean.** `FaqController` whitelists
   `['search','isActive','tenantId','faqCategoryId','dateRange']` (`FaqController.php:56-60`) and
   `FaqFilter` implements all five plus two extra aliases `active()` and `status()` that the
   controller does **not** whitelist and that are therefore unreachable
   (`FaqFilter.php:11-55` — `:38-46` are dead from this surface). `FaqCategoryController` whitelists
   `['search','isActive','tenantId','dateRange']` (`:57-60`) against the same complete
   implementation (`FaqCategoryFilter.php:11-50`, with the same two dead aliases `:28-41`). So the
   `vendor-documents.md` Constraint 4 bug (whitelisted-but-unimplemented) does **not** occur here;
   the inverse (implemented-but-unwhitelisted) does, harmlessly — **do not send `active` or
   `status`, they are dropped before `filter()` and would do nothing anyway.** Two usage details:
   `dateRange` must be a **two-element array** or it is silently ignored (`FaqFilter.php:48-55`);
   `search` runs `whereTranslationLike` across the FAQ's `question`/`answer` **and** its category's
   `name`/`slug` (`FaqFilter.php:11-21`) — i.e. searching a category name returns its FAQs, which is
   worth saying in the search-box placeholder.
   Sorting is separately whitelisted and **much narrower**: `indexSortableColumns()` is not
   overridden on either controller, so only `id`, `created_at`, `updated_at` are accepted
   (`BaseController.php:78-81`); anything else silently falls back to `created_at DESC`
   (`BaseController.php:113-122`, `CustomBaseRepository.php:212-249`). **`sort_order` is NOT
   sortable** — on a resource whose entire point is manual ordering, the list cannot be
   server-sorted by the order field. Sort client-side by `sort_order` within the fetched page, or
   raise it with backend (it is a one-line `indexSortableColumns()` override).

4. **List and detail share one Resource, with exactly one difference.** Both controllers return the
   same `…Resource` for `show` and wrap it in the collection for `index`
   (`FaqController.php:46-54`, `FaqCategoryController.php:47-55`). The single divergence is
   **`faqs_count`**: `FaqCategoryController::indexWithCount()` returns `['faqs']` (`:67-70`) while
   `showWithCount()` inherits the empty default (`BaseController.php:134-137`), and the Resource
   emits it only `when(isset($this->faqs_count))` (`FaqCategoryResource.php:20`). So
   **`faqs_count` is present on the category list and absent on the category detail** — do not build
   a detail header that depends on it; carry it from the list row or omit it. FAQs have no
   equivalent (`FaqController::indexWithCount()` is explicitly `[]`, `:67-70`).

5. **Update is NOT a partial update, on either resource, under either verb.** `apiResource`
   registers `PUT|PATCH` (`admin-api.php:21`, `:35`), but `UpdateFaqRequest` marks every locale's
   `question`/`answer` and `is_active` as **`required`** (`UpdateFaqRequest.php:22-23`, `:32`), and
   `UpdateFaqCategoryRequest` does the same for `{locale}.name` and `is_active`
   (`:20`, `:24`). A `PATCH` carrying only `{"is_active": 0}` **422s on the missing translations**.
   Consequences: (a) the edit form must always submit the full payload, seeded from a fresh `show`;
   (b) **use the dedicated `toggle-is-active` endpoint** for activation changes, never a
   `PATCH` on the resource; (c) there is no way to edit one language without also supplying the
   other — both tabs are effectively required on every save.

6. **`reorder` is single-tenant, and the tenant is inferred from the FIRST id in the array.**
   `ReorderFaqsRequest` computes `$tenantId` from `Faq::find($this->input('ids.0'))?->tenant_id`
   and validates every other id against that tenant (`ReorderFaqsRequest.php:15-23`); the controller
   then re-resolves the same tenant from `ids[0]` (`FaqController.php:140-143`) and the repository
   re-checks that **all** ids belong to it, throwing `ModelNotFoundException` otherwise
   (`FaqRepository.php:75-85`). Practical rules for the UI: the reorder drag mode must be **enabled
   only when the list is filtered to a single tenant** via `?tenantId=`, and the submitted `ids`
   array must contain **only** that tenant's FAQs. A mixed-tenant array 422s on `ids.*` (or, past
   validation, surfaces as a 500 from the repository's `ModelNotFoundException` — `reorder()` catches
   with `internalServerErrorResponse()`, **not** `handleNotFoundException()`,
   `FaqController.php:150-152`, so a stale/deleted id yields **500, not 404**).
   Also note the array is positional and **absolute**: positions are assigned by array index over
   the ids you send (`FaqRepository.php:90-105`), so you must send the **complete** ordered list for
   that tenant, not just the moved rows — sending a partial list renumbers only those rows and
   leaves the rest at their old values, producing duplicate `sort_order`s.

7. **Neither Resource exposes a tenant name, and neither controller eager-loads `tenant` — the
   mandatory owning-tenant column cannot be filled from the API.** `FaqResource` and
   `FaqCategoryResource` emit `tenant_id` only (`FaqResource.php:17`, `FaqCategoryResource.php:17`);
   there is no `tenant` key and no `tenant_name` key anywhere in `BaseFaqResource`,
   `BaseFaqCategoryResource` or either admin Resource, and `indexWith()` loads
   `['translations', 'faqCategory.translations']` / `['translations']` with **no `tenant`**
   (`FaqController.php:62-65`, `FaqCategoryController.php:62-65`) — even though both models define
   the relation (`Faq.php:88-91`, `FaqCategory.php:87-90`). This is the repo-wide gap called out in
   the review brief, and it directly blocks the plan's "every row on a cross-tenant list shows its
   owning tenant as a column" rule (`frontend-implementation-plan.md:454`, `:1377`).
   **Workaround:** resolve `tenant_id` → name **client-side** from the `<app-tenant-select>`
   dropdown feed (`GET /tenants/list-dropdown`, `frontend-implementation-plan.md:448`) cached per
   §6.7 (`:626`) — the same workaround `brands.md` Constraint 5 documents, and the same one
   `contact-messages.md` needs for its report table. Escalate to backend: adding `'tenant'` to
   `indexWith()`/`showWith()` and a `tenant_name` key to the two admin Resources would remove the
   workaround from three features at once.

8. **`list-dropdown` is PAGINATED and includes inactive categories.** Two surprises relative to a
   normal dropdown feed:
   - it returns the standard `{data: {data: [...], pagination: {...}}}` envelope
     (`FaqCategoryDropdownCollection.php:11-24`), **not** a flat array — `ApiClient.toPaginated()`
     handles it (`frontend-implementation-plan.md:514-518`), but a picker built to expect an array
     will break;
   - `per_page` defaults to **10** (`AdminDropdown::perPageFromRequestDefault(10)`,
     `FaqCategoryController.php:110`, `app/Support/AdminDropdown.php:31-34`), so a tenant with more
     than ten categories yields a **silently truncated picker**. Always pass an explicit
     `per_page` (or paginate/search the picker).
   - the controller calls `getAll()` with `selected: ['id','is_active','sort_order','created_at']`
     (`:106-111`) — **not** the repository's `listForDropdown()`, which is `->active()`-scoped and
     `sort_order`-ordered but **is dead code from this surface**
     (`FaqCategoryRepository.php:72-82`, never called by the admin controller). So the admin dropdown
     **includes inactive categories** and is ordered by the default `created_at DESC`, not by
     `sort_order`. Filter/label inactive options in the UI yourself.
   - the selected columns omit `tenant_id`, so **you cannot filter the picker client-side by
     tenant** — you must pass `?tenantId=` on the request (`FaqCategoryController.php:105` whitelists
     `['search','isActive','tenantId']`). This is mandatory on the FAQ create form, where
     `faq_category_id` must belong to the submitted `tenant_id`.

9. **`translations` is the full per-locale map and it is always present.**
   `getTranslationsArray()` (astrotomic) is called unconditionally in both admin Resources
   (`FaqResource.php:35`, `FaqCategoryResource.php:24`), and both controllers eager-load
   `translations`, so the edit form can be seeded directly from a `show` response without a second
   call. The top-level `question`/`answer`/`name`/`slug` fields are the **active-locale** accessors
   (resolved from `Accept-Language` via the locale interceptor,
   `frontend-implementation-plan.md:408`) — use those for table cells and `translations` for the
   form. `slug` is per-locale too (`FaqCategoryTranslation.php:19-24`, unique per
   `(faq_category_id, locale, slug)`, `2026_06_20_120100_…:21`).

10. **`created_by` / `updated_by` are declared on `FaqResource` but never emitted.** They are
    `whenLoaded('createdBy')` / `whenLoaded('updatedBy')` (`FaqResource.php:22-33`), and neither
    `indexWith()` nor `showWith()` loads those relations (`FaqController.php:62-75`) — nor does the
    model even declare `createdBy`/`updatedBy` relations (`Faq.php:88-101` defines only `tenant`,
    `faqCategory`, `translations`), although the columns exist via `nullableMorphs`
    (`2026_06_20_120200_…:23-24`) and `TracksUserActionsTrait` (`Faq.php:27`) writes them.
    **Do not build an audit/attribution column** — the data is stored but unreachable on this
    contract. `FaqCategoryResource` does not even declare the keys.

11. **`faq_category_id` on FAQ *update* appears to be permanently unsatisfiable — the tenant lookup
    reads a route parameter that does not exist.** `UpdateFaqRequest` resolves the owning tenant with
    `Faq::query()->find((int) $this->route('id'))?->tenant_id` (`UpdateFaqRequest.php:26`), but the
    update route is registered by `Route::apiResource('faqs', …)` (`admin-api.php:21`), whose URI
    parameter is **`{faq}`**, not `{id}` — Laravel's resource registrar singularizes the resource
    name. `$this->route('id')` therefore returns `null`, `(int) null` is `0`, `Faq::find(0)` is
    `null`, and the rule becomes
    `Rule::exists('faq_categories','id')->where('tenant_id', 0)` (`:29`) — which **no row can
    satisfy**, since `faq_categories.tenant_id` is a non-nullable FK to `tenants`
    (`2026_06_20_120000_…:14-15`). Net effect: **`PUT /faqs/{id}` with any non-null
    `faq_category_id` should return 422 on that field, while `faq_category_id: null` passes.**
    (The controller method still receives the right id — Laravel binds `int $id` positionally from
    the route parameters, `FaqController.php:112` — so only the FormRequest is affected. The create
    path is unaffected: `StoreFaqRequest.php:28` reads `$this->input('tenant_id')`, which is a body
    field and resolves correctly. `ReorderFaqsRequest.php:15` also reads `input()`, not `route()`,
    and is fine.) **Verify this against a live `PUT` before shipping the edit form** — it is a code
    reading, not an observed response, and it is the single most important thing to confirm on this
    feature. If confirmed: either the frontend must clear `faq_category_id` on edit (destroying data)
    or the backend must fix the parameter name — **escalate rather than working around it**. The
    repo's only test of this rule exercises the `Rule` in isolation, not the FormRequest
    (`Tests/Feature/FaqsScopedValidationTest.php:18-30`), so it would not catch this.

12. **`tenant_id` is create-only and immutable.** It is `required` on both create requests
    (`StoreFaqRequest.php:25`, `StoreFaqCategoryRequest.php:23`) and **absent from both update
    requests** — so `$request->validated()` can never carry it into `updateOne()`, regardless of the
    admin-guard branch in the services that would otherwise permit it
    (`FaqService.php:58-65`, `FaqCategoryService.php:56-63`). Render the tenant picker on the
    **create form only**; show it read-only on edit, with a "fixed at creation" hint (same treatment
    as `brands.md` Constraint 4).

13. **`reorder` writes a `sort_order` of `0`, which the forms then reject.** The repository assigns
    positions from `array_values()` starting at **0** (`FaqRepository.php:90-94`), while both the
    create and update requests validate `sort_order` as `min:1`
    (`StoreFaqRequest.php:30`, `UpdateFaqRequest.php:31`) and the column defaults to `1`
    (`2026_06_20_120200_…:20`). So after a reorder, the first FAQ in the list has `sort_order = 0`,
    and **round-tripping that value through the edit form 422s**. Frontend mitigation: on the edit
    form, coerce a loaded `sort_order` of `0` up to `1` (or leave the field blank — it is
    `nullable`) rather than submitting the raw value. Flag the off-by-one to backend.

14. **Both toggles are `PATCH` and NOT idempotent.** Each flips the stored value —
    `$faq->update(['is_active' => ! $faq->is_active])` (`FaqRepository.php:63-68`,
    `FaqCategoryRepository.php:62-67`) — so a double-submit returns to the original state. Disable
    the switch while in flight, never optimistic, and refetch after success (the response is
    message-only, Constraint 1). Same semantics as `brands.md` Constraint 2. Note the controllers
    resolve the record first via `findOneById()` and pass **its own** `tenant_id` into the toggle
    (`FaqController.php:125-126`, `FaqCategoryController.php:142-143`), so on the admin surface the
    tenant check can never fail — a 404 here only ever means the id does not exist.

15. **A zero-row export returns `400 JSON`, not an empty spreadsheet — sniff the blob.** Both
    services short-circuit with
    `['success' => false, 'message' => …no_faqs_found | …no_faq_categories_found, 'data' =>
    ['estimated_count' => 0]]` (`FaqService.php:92-98`, `FaqCategoryService.php:85-91`), converted
    to `errorResponse(..., 400)` by `handleExport()` → `handleExportResult()` →
    `handleImportResult()` (`BaseController.php:262-306`). With `responseType: 'blob'` the client
    must **check the response `Content-Type` (or parse the blob) before saving**. Same handling as
    `brands.md` Constraint 10.

16. **Export filters are `request()->all()`, not the index whitelist.** `handleExport()` uses
    `exportFilters(request())`, whose base implementation returns `$request->all()`
    (`BaseController.php:254-274`); neither controller overrides it. Unknown keys are ignored by
    `eloquentfilter`, so the operative rule is: **re-send the currently active filter query string
    on the export request** — anything you omit widens the export to all tenants.

17. **Deleting a category does not delete its FAQs.** `faqs.faq_category_id` is
    `->onDelete('set null')` (`2026_06_20_120200_…:17-18`), so the FAQs survive and become
    uncategorized. Deleting a **tenant**, by contrast, cascades both tables
    (`2026_06_20_120000_…:15`, `2026_06_20_120200_…:15`). Both deletes here are **hard deletes** —
    neither model uses `SoftDeletes` and neither table has a `deleted_at`. Word the category
    confirm dialog accordingly ("N FAQs will become uncategorized", using the `faqs_count` you
    already have from the list row — Constraint 4) and the FAQ confirm dialog as permanent.

18. **Gating is UX only.** All sixteen controls sit behind `*appHasPermission` with generated keys
    (`faqs.{show,create,update,destroy,export}`,
    `faq-categories.{show,create,update,destroy,export}` — `config/acl.php:5-57`); the server
    re-checks via each constructor's `permission:` middleware (`FaqController.php:33-38`,
    `FaqCategoryController.php:34-39`). Remember `reorder`, both toggles and the dropdown have **no
    dedicated key** — gate them on `*.update` / `faq-categories.show` respectively.

## Error Handling

| Status | Where it occurs                                                    | Rendering                                                                                                                                             |
| ------ | ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `422`  | create/update on both resources; `reorder`                          | Map `errors` onto the reactive form via `setErrors` (`frontend-implementation-plan.md:421`). Locale-scoped keys arrive as **`"en.question"` / `"ar.name"`** — the translatable control must map dotted keys onto the right language tab and surface a tab-level error badge. `ids.*` errors from reorder have **no visible control** — surface as a form-level summary |
| `404`  | unknown id on show / update / delete / toggle                       | `handleNotFoundException()` maps `ModelNotFoundException` or a message containing "not found" to 404 carrying `faqs::app.faqs.not-found` / `…faq-categories.not-found` (`BaseController.php:321-336`, `FaqController.php:92-95`, `FaqCategoryController.php:92-95`). Not-found state or toast — never a logout (`frontend-implementation-plan.md:420`) |
| `500`  | **`reorder` with a stale/deleted id**                               | `reorder()` catches with `internalServerErrorResponse()`, not `handleNotFoundException()` (`FaqController.php:150-152`), so the repository's `ModelNotFoundException` surfaces as **500, not 404** (Constraint 6). Treat as "the list changed underneath you" — refetch and ask the operator to retry, not a generic crash toast |
| `400`  | either export with zero matching rows                               | Info toast from the envelope `message`; save nothing (Constraint 15)                                                                                  |
| `403`  | permission denied at route middleware                               | Redirect to `/forbidden`; never ends the session (`frontend-implementation-plan.md:419`)                                                              |
| `500`  | list failures; create/update failures                               | `handleIndex()` wraps in `internalServerErrorResponse()` (`BaseController.php:182-184`); `createOne`/`updateOne` throw `create-failed`/`update-failed` on a falsy repository result (`BaseService.php:40-71`) — error state + retry |

Never happens here: a `429` (neither export is throttled); an async export `job_id` or `202`; a
returned entity or generated slug after any write (Constraint 1); a `403` for a cross-tenant row
(the admin guard is global, Constraint 2).

## Screen States

| Screen              | States                                                                                                                                                                                                                                                                     |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| FAQ list            | loading · error + retry · ready: table (owning tenant resolved **client-side** from `tenant_id` (Constraint 7), `question` (active locale, truncated), category name from `faq_category.name`, `sort_order`, active chip, `created_at`, actions) · "All tenants" badge · filter bar: `search`, `tenantId` (`<app-tenant-select>`), `faqCategoryId` (dropdown scoped by the selected tenant — Constraint 8), `isActive`, `dateRange` · **sortable on `id`/`created_at`/`updated_at` only — not `sort_order`** (Constraint 3) · filtered-empty vs plain empty (→ create) · out-of-range page recovery · toolbar: sync export + create + "Reorder" mode, each gated independently |
| FAQ reorder mode    | disabled with an explanatory tooltip until a single `tenantId` is selected (Constraint 6) · idle → dragging → dirty (save/cancel bar) → submitting → success (refetch, toast from `reordered-successfully`) → 422 (form-level summary) → **500** ("the list changed — refresh and retry") |
| FAQ form            | loading (edit) · error + retry · not-found · ready: per-locale tabbed `question`/`answer` (**both `en` and `ar` required** — Constraint 5; answer as a rich-text control given the `longText` column), tenant picker (create only; read-only on edit — Constraint 12), category picker filtered by the chosen tenant, `sort_order` (blank-or-≥1, coerce a loaded `0` — Constraint 13), required active toggle · unsaved-changes confirm · **known risk:** a non-null `faq_category_id` on edit may 422 (Constraint 11) |
| FAQ detail          | loading · error + retry · not-found · ready: both locales side by side from `translations`, category, tenant, order, active chip · answer rendered as sanitized rich text, never raw `innerHTML` of server content (`frontend-implementation-plan.md:386`) |
| Category list       | loading · error + retry · ready: table (owning tenant client-side, `name`, `slug`, `faqs_count`, `sort_order`, active chip, actions) · filter bar: `search`, `tenantId`, `isActive`, `dateRange` · same sort restrictions · toolbar: sync export + create |
| Category form       | loading (edit) · error + retry · not-found · ready: per-locale tabbed `name` (both required), read-only slug on edit with a "generated" hint (never sent — Constraint on §6.4), tenant picker create-only, `sort_order`, required active toggle · unsaved-changes confirm |
| Category detail     | loading · error + retry · not-found · ready: both locales, per-locale slugs, tenant, order, active chip · **no `faqs_count`** (Constraint 4) — carry it from the list row or omit |
| Active toggle (both)| idle → submitting (switch disabled) → success (refetch + toast from `is-active-updated-successfully`) → failure (revert switch, toast). **Never optimistic** — the response carries no state (Constraints 1, 14) |
| Delete confirm      | FAQ: permanent-deletion wording. Category: permanent **plus** "N FAQs will become uncategorized" using the row's `faqs_count` (Constraint 17) → submitting → success (refetch, toast) → 404 (already gone: refetch silently) |
| Export button (both)| `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file · failure → toast · **no polling, no job phases, no cooldown** |

## i18n and RTL

- All UI strings come from `public/i18n/{en,ar}.json`. Server copy already exists in
  `Modules/Faqs/lang/{en,ar}/app.php` under `faqs.*` and `faq-categories.*`
  (`show`, `create`, `update`, `destroy`, `export`, `created-successfully`,
  `updated-successfully`, `deleted-successfully`, `is-active-updated-successfully`,
  `reordered-successfully`, `not-found`, and the `*-failed` variants) plus `export.*` — reuse those
  en/ar pairs rather than inventing copy.
- **This feature has no enums**, so none of the enum-label localization caveats from
  `vendor-documents.md` / `contact-messages.md` apply. `is_active` renders through the shared
  active chip with frontend-owned copy.
- **Content is translatable and both locales are mandatory on every write** (Constraint 5): the
  language-tab control must show a per-tab validity indicator, because a user can otherwise submit
  from the English tab and receive a 422 whose keys (`ar.question`, `ar.answer`) point at a tab they
  never opened. This is the single most important i18n UX detail on this feature.
- Slugs are generated **per locale** from the localized `name` (`FaqCategoryTranslation.php:26-34`),
  so the Arabic slug contains Arabic characters — render it `dir="auto"` and never assume ASCII.
- The FAQ `answer` is long-form rich text in either language — wrap the rendered block in
  `dir="auto"` and ensure the rich-text editor switches direction with the active language tab, not
  with the shell locale.
- Export sheet headings are hardcoded English (`FaqsExport.php:19-33`,
  `FaqCategoriesExport.php:19-32`) and the FAQ export ships **both** locales as separate columns,
  while the category export ships the **active-locale slug only** (`FaqCategoriesExport.php:29`) —
  the exported file therefore depends on the `Accept-Language` sent with the export request. Say so,
  or pin the export request's locale explicitly.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL and narrow-width (stacked-card
  table) presentation (`frontend-implementation-plan.md:1382`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `<app-translatable-input>` (per-locale tabs, §6.4
`frontend-implementation-plan.md:556`), `<app-tenant-select>` (`:448`, used both as a list filter
and as the create-form tenant picker, **and** to resolve tenant names client-side per
Constraint 7), `entity-select` for the category picker (fed by `list-dropdown` with an explicit
`per_page` and a `tenantId`, Constraint 8), the shared active/status chip, `confirm-dialog`,
`not-found-state`, `unsavedChangesGuard`, and `<app-export-button mode="sync">` — twice, one per
resource (`frontend-implementation-plan.md:599-600`).

It does **not** use `core/api/export-job.service.ts`, `shared/components/import-dialog`, the
presigned-upload flow, or any file uploader — there are no uploads and no async jobs here
(both models declare `fileFields(): []`, `FaqRepository.php:29-32`,
`FaqCategoryRepository.php:28-31`).

New shared concern introduced here: a **drag-to-reorder list mode** that emits a complete ordered
`ids` array for a single tenant and is disabled until a tenant filter is active (Constraint 6). No
other feature documented so far needs it; build it generically, since Categories (`/category/…`)
may want the same pattern.

## Verification

- `faqs-api.service.spec.ts` / `faq-categories-api.service.spec.ts` should assert: path and verb for
  all sixteen calls against `admin-api.php:16-41` — in particular that `toggle-is-active` is
  **`PATCH`** on both resources, that `reorder` is **`PUT /faqs/reorder`** with a body of
  `{ids: number[]}` and no id in the path, and that `/export` and `/list-dropdown` are never
  swallowed by the show route; that create sends `tenant_id` and update **never** does
  (Constraint 12); that `slug` is never sent; that every write serializes translations as nested
  `{en:{…}, ar:{…}}` with **both** locales always populated (Constraint 5); that `is_active` is
  always present on create and update; that no request carries `X-Tenant-ID`; that `tenantId` is a
  query param and `dateRange` a two-element array; that `active`/`status` are never sent as filters
  (Constraint 3); that unsupported `sortBy` values (notably `sort_order`) are never sent; that
  `listDropdown` sends an explicit `per_page` and a `tenantId`, and parses the **paginated**
  envelope (Constraint 8); that both `exportSync` calls re-send the active filters with
  `responseType: 'blob'` and do no polling; and that message-only `undefined` responses are treated
  as success for all eight mutating calls.
- **Add a dedicated integration check for Constraint 11**: `PUT /faqs/{id}` with a valid,
  same-tenant `faq_category_id` — assert whether it 200s or 422s, and record the answer here. The
  edit form's category control depends on it and the existing backend test
  (`Modules/Faqs/Tests/Feature/FaqsScopedValidationTest.php:18-30`) does not cover it.
- Export specs: a `400` JSON body inside a blob is detected via `Content-Type` and surfaced as a
  message instead of being saved. There is **no** 429 case on either export.
- Component specs: both list screens render an owning-tenant column populated from the client-side
  tenant cache (Constraint 7); `sort_order` exposes no server-sort affordance; the reorder mode is
  disabled without a `tenantId` and submits a complete ordered list (Constraint 6); a loaded
  `sort_order` of `0` is coerced before submit (Constraint 13); the toggle never optimistically
  flips and always refetches (Constraints 1, 14); the language-tab control surfaces `ar.*` 422 keys
  on the Arabic tab; the category delete dialog names the `faqs_count`; the category detail screen
  does not depend on `faqs_count` (Constraint 4); every control is gated by a **generated**
  permission key.

## Known Limitations and Open Questions

- **OPEN — `faq_category_id` on FAQ update may be permanently unsatisfiable** (Constraint 11):
  `UpdateFaqRequest.php:26` reads `$this->route('id')` while `apiResource` names the parameter
  `{faq}`. This is the top escalation on this feature and must be confirmed with a live request
  before the edit form ships. A backend fix (`->parameters(['faqs' => 'id'])` on the resource, or
  reading the route's first parameter) is one line.
- **Neither Resource carries a tenant name and neither controller eager-loads `tenant`**
  (Constraint 7) — the mandatory owning-tenant column is satisfied only by a client-side lookup.
  Same gap as `brands.md` and the contact-messages report; worth fixing once, centrally.
- **`sort_order` is not server-sortable** (Constraint 3) on a feature whose purpose is ordering, and
  the `reorder` action writes a **0-based** `sort_order` that the forms then reject as `< 1`
  (Constraint 13). These two should be raised together as one small backend ticket.
- **`created_by` / `updated_by` are written but unreachable** (Constraint 10) — the columns and the
  `TracksUserActionsTrait` exist, the Resource keys exist, but the relations are never defined on
  `Faq` and never loaded. No attribution UI is possible today.
- **`FaqCategoryRepository::listForDropdown()` is dead code** (`:72-82`) — the admin controller
  builds its own dropdown query instead, which is why the picker is unsorted by `sort_order` and
  includes inactive categories (Constraint 8). Either wire it up or drop it; the current split is a
  trap for the next reader.
- **`FaqFilter::active()` / `::status()` and `FaqCategoryFilter::active()` / `::status()` are
  unreachable** from this surface (Constraint 3) — harmless, but they duplicate `isActive()` and
  should be removed or whitelisted deliberately.
- **`countForExport()` is overridden on both repositories to bypass `applyTenantPredicate()`**
  (`FaqRepository.php:51-54`, `FaqCategoryRepository.php:33-36`) while the export **query** goes
  through `getAll()` and therefore does apply it (`FaqsExport.php:13-17`,
  `FaqCategoriesExport.php:13-17`). On the admin guard both resolve to the same cross-tenant result,
  so there is **no client-visible difference today** — recorded as a defence-in-depth inconsistency
  worth raising, not a frontend concern.
- **No category reorder endpoint** — categories can only be ordered by editing each row's
  `sort_order`, which (given `min:1` and the lack of server-side sorting) is awkward. If the
  operator expects drag-ordering on categories too, that is new backend surface.
- **No import** for either resource, unlike `admins`/`users`/`tenants`. Bulk FAQ authoring is
  create-one-at-a-time.
