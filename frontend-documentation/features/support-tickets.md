# Support Tickets — Ops & Support

## Scope

Platform-admin triage of support tickets raised on tenant storefronts: a cross-tenant list, a
detail view, a moderation **update** (response text, status, priority, assignee — registered on
both `PUT` and `PATCH`), and a **synchronous** Excel export. There is **no create and no delete on
this surface** — tickets are created by customers through the `user-api` guard
(`Modules/SupportTicket/routes/user-api.php`), and no admin route deletes one.

The admin route file declares exactly five routes (`Modules/SupportTicket/routes/admin-api.php:18-22`),
matching the plan's inventory line "Support Tickets — 5 — index, show, update, PATCH, `/export`
(sync)" (`frontend-implementation-plan.md:979`) and the five requests in the **Support Tickets**
folder of `documentation/postman/Admin APIs.postman_collection.json`.

`support_tickets.tenant_id` is a **nullable** FK to `tenants`
(`2025_11_27_124529_create_support_tickets_table.php:17-18`) and — unlike
`ContactMessage` — the model does **not** use `BelongsToCurrentTenant`
(`SupportTicket.php:20-24`); see Constraint 2 for what that means for scoping and for the
owning-tenant column. `?tenantId=` is a legitimate list filter here
(plan §5.1, `frontend-implementation-plan.md:440-442`) and `X-Tenant-ID` is **never** sent
(`frontend-implementation-plan.md:412`, `:443`, `:1387`). `tenant_id` is **not** a writable body
field on this surface — there is no admin create endpoint, and the update request does not accept
it (`UpdateSupportTicketRequest.php:19-26`).

Built in **Phase 14** (Layer 11 — `SupportTicket`, alongside `Payment`, `Refund`,
`SettlementPayout`, `ShippingProvider`, `GiftCard`, `PriceList`, `Webhook`):
`frontend-implementation-plan.md:1141`, `:1201-1210` ("Support Tickets (+ **sync** export)"
`:1209`). Note this is a much later phase than Contact Messages (Phase 8) even though both sit in
the same **Support** sidebar group (`frontend-implementation-plan.md:278`) — the nav grouping and
the build order are deliberately different orderings
(`frontend-implementation-plan.md:883-887`).

Source: `Modules/SupportTicket/routes/admin-api.php`,
`Modules/SupportTicket/App/Http/Controllers/Admin/SupportTicketController.php`,
`Modules/SupportTicket/App/Http/Requests/Admin/SupportTickets/UpdateSupportTicketRequest.php`,
`Modules/SupportTicket/App/resources/Admin/SupportTicket/{SupportTicketResource,SupportTicketCollection}.php`,
`Modules/SupportTicket/App/Models/{SupportTicket,SupportTicketMessage,SupportTicketAttachment,SupportTicketLink}.php`,
`Modules/SupportTicket/App/Enums/{SupportTicketStatus,SupportTicketPriority,SupportTicketVisibility}.php`,
`Modules/SupportTicket/App/Filters/SupportTicketFilter.php`,
`Modules/SupportTicket/App/Services/SupportTicketService.php`,
`Modules/SupportTicket/App/Repositories/SupportTicketRepository.php`,
`Modules/SupportTicket/App/Exports/SupportTicketReportExport.php`,
`Modules/SupportTicket/config/acl.php`,
`Modules/SupportTicket/Database/migrations/2025_11_27_124529_create_support_tickets_table.php`,
`Modules/SupportTicket/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`,
`Modules/BaseModule/App/Services/BaseService.php`,
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php` and
`Modules/User/App/resources/Admin/User/UserResource.php`.

`documentation/modules/support-ticket.md:59-66` agrees with the route file on every path, verb and
body field; no code-vs-docs divergence was found for this surface.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/SupportTicket/routes/admin-api.php:14-23` · Middleware:
`SupportTicketController.php:31-34`

| Operation            | Method              | Path                        | Permission middleware    | Frontend method              |
| -------------------- | ------------------- | --------------------------- | ------------------------ | ---------------------------- |
| List tickets         | `GET`               | `/support-tickets`          | `support-tickets.show`   | `list(query)`                |
| Export tickets (SYNC)| `GET`               | `/support-tickets/export`   | `support-tickets.export` | `exportSync(filters)` (blob) |
| Show ticket          | `GET`               | `/support-tickets/{id}`     | `support-tickets.show`   | `show(id)`                   |
| Update ticket        | **`PUT`** \| `PATCH`| `/support-tickets/{id}`     | `support-tickets.update` | `update(id, payload)`        |

- **`PUT` and `PATCH` are two separate route registrations pointing at the same controller method
  and the same FormRequest** (`admin-api.php:21-22`) — `Route::put(...)->name('update')` and
  `Route::patch(...)` (the `PATCH` line carries **no route name**). Because every rule in
  `UpdateSupportTicketRequest` is `sometimes`/`nullable`
  (`UpdateSupportTicketRequest.php:19-26`), the two verbs behave **identically**: both are partial
  updates. Pick one in the API service and use it everywhere — this doc recommends **`PUT`**, the
  named route. Do **not** model `PATCH` as a distinct "partial" operation; it is not.
- **This is NOT `Route::apiResource`.** Routes are declared one by one inside
  `Route::controller(...)->prefix('support-tickets')` (`admin-api.php:14-23`), which is why
  `store` and `destroy` simply do not exist. Do not assume the standard resource verb set.
- **Route order matters and is already correct**: `/export` is declared *before* `/{id}`
  (`admin-api.php:19-20`), and `{id}` is constrained with `->whereNumber('id')` on show and both
  update verbs (`:20`, `:21`, `:22`) — so `/support-tickets/export` can never be swallowed by the
  show route.
- **The export is SYNCHRONOUS** — `handleExport(1000)` → `Excel::download()`
  (`SupportTicketController.php:103-106`, `SupportTicketService.php:105-107`), plan §6.5 pattern
  **B** (`frontend-implementation-plan.md:592-593`). Use `<app-export-button mode="sync">`; there is
  no `job_id`, no polling, no download endpoint.
- **There is NO throttle on this export.** `admin-api.php:19` carries no `throttle:` middleware —
  unlike `/reports/contact-messages/export` (`throttle:5,1`, see `contact-messages.md`) and
  `/coupons/export` (`throttle:10,1`, `frontend-implementation-plan.md:594-595`). A 429 is not part
  of this feature's contract; do not build cooldown UI for it here.
- **`export` has its own permission key** — `support-tickets.export`
  (`SupportTicketController.php:34`, `config/acl.php:17-20`) — unlike `brands.md`, where the toggle
  reuses `brands.update`. Three keys total: `show`, `update`, `export` (`config/acl.php:8-21`).
- No create, no delete, no `list-dropdown`, no import, no bulk action, and **no message/reply
  endpoint** (Constraint 6).

## Screens

Sidebar group **Support → Support Tickets** (`frontend-implementation-plan.md:278`); the entry is
hidden when `support-tickets.show` is not permitted. Routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (`frontend-implementation-plan.md:419`, `:674`).

| Route                       | Screen | Route permission         | Other guards                        |
| --------------------------- | ------ | ------------------------ | ----------------------------------- |
| `/support-tickets`          | List   | `support-tickets.show`   | —                                   |
| `/support-tickets/:id`      | Detail | `support-tickets.show`   | `unsavedChangesGuard` (see below)   |

There is **no `create` and no `:id/edit` route** — the standard four-route feature shape
(`frontend-implementation-plan.md:663-668`) does not apply, because the backend exposes neither a
create nor a standalone edit surface. The moderation form (response textarea, status, priority,
assignee) lives **inline on the detail screen**, so `unsavedChangesGuard` is attached to the detail
route itself rather than to a separate edit route — this is the one deviation from the plan's route
shape worth calling out in review.

## Models

`SupportTicket` (list + detail share one Resource — Constraint 4),
`SupportTicketUpdatePayload` (the only write), `SupportTicketListQuery` (filters), and a
**discriminated union** for `creator` (Constraint 5).

Enums, all int-backed, all with localized `label()`:

| Enum                     | Values                                                     | Source                                |
| ------------------------ | ---------------------------------------------------------- | ------------------------------------- |
| `SupportTicketStatus`    | `1 SUBMITTED` / `2 REVIEWING` / `3 RESOLVED` / `4 REJECTED` | `SupportTicketStatus.php:9-12`        |
| `SupportTicketPriority`  | `1 LOW` / `2 NORMAL` / `3 HIGH` / `4 URGENT`                | `SupportTicketPriority.php:9-12`      |
| `SupportTicketVisibility`| `1 PUBLIC` / `2 INTERNAL`                                   | `SupportTicketVisibility.php:9-10`    |

`status` defaults to `1` and `priority` to `2` at the DB level (migration `:30-31`), both cast on
the model (`SupportTicket.php:48-52`). **`SupportTicketVisibility` never appears on this admin
contract** — it belongs to `SupportTicketMessage`, which is not serialized anywhere
(Constraint 6). Generate it anyway if the codegen is exhaustive, but do not build UI for it.

Generate all enums from the backend per §6.4 (`frontend-implementation-plan.md:554`) — never
hardcode `1`/`3` in a template.

## Payload and Response Shapes

### List query and response

Query: `page`, `per_page` (**default 10**, `BaseController.php:176`), `sortBy` / `sort_by`,
`sortDirection` / `sort_direction`, plus the ten whitelisted filters
`search`, `status`, `priority`, `tenantId`, `creatorType`, `creatorId`, `assignedType`,
`assignedId`, `reviewedBy`, `dateRange` (`SupportTicketController.php:52-66`). **All ten are
implemented** in the filter class (`SupportTicketFilter.php:11-66`) — see Constraint 3.

```jsonc
// GET /support-tickets?page=1&per_page=10&tenantId=3&status=2&priority=4
//   &dateRange[]=2026-08-01&dateRange[]=2026-08-31&sortBy=created_at&sortDirection=desc
// → { success, statusCode, data: { data: [ … ], pagination: { … } } }   (plan §6.1)
{
  "id": 1204,
  "tenant_id": 3,                    // MAY BE null — see Constraint 2
  "tenant_name": "Acme Store",       // only when `tenant` is eager-loaded — it is, on both list and show
  "subject": "Order never arrived",
  "description": "…",
  "image_url": "https://…s3…?X-Amz-Signature=…",  // temporary signed URL or null — Constraint 8
  "status": 2,
  "status_label": "Reviewing",       // localized
  "priority": 4,
  "priority_label": "Urgent",        // localized
  "response": "We are checking with the carrier.",
  "creator": { /* heterogeneous — Constraint 5 */ },
  "assigned": { "id": 12, "type": "Admin" },      // only when `assigned` is eager-loaded
  "reviewed_by": { "id": 7, "name": "Ops Admin" },// only when `reviewedBy` is eager-loaded
  "reviewed_at": "2026-08-02T09:12:00+00:00",
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-02T09:12:00+00:00"
}
```

`SupportTicketResource.php:16-59`. `indexWith()` eager-loads `['tenant','creator','assigned',
'reviewedBy']` (`SupportTicketController.php:68-71`), so every `whenLoaded` key above **is**
present on list rows.

### `creator` — a discriminated union (Constraint 5)

```jsonc
// creator_type === Modules\User\App\Models\User  → a FULL UserResource
"creator": {
  "id": 45, "name": "Sara Ali", "username": "sara", "phone": "+20…", "email": "sara@example.com",
  "is_active": 1, "blocked": 0, "tenant_id": 3, "deleted_by_user_at": null,
  "login_attempts": 0, "last_failed_login_at": null, "verified_at": "…",
  "image_url": "…", "preferable_language": "ar", "dark_mode": 0, "registered_from": "…",
  "created_at": "…", "updated_at": "…", "last_login_at": "…"
  // …plus created_by / updated_by / tenant keys when those relations are loaded (they are not here)
}

// any other creator_type (Admin / TenantAdmin / VendorAdmin) → a two-key stub
"creator": { "id": 9, "type": "TenantAdmin" }

// no creator at all
"creator": null
```

### Detail response

`GET /support-tickets/{id}` returns the **same** `SupportTicketResource`
(`SupportTicketController.php:42-45`) with `showWith()` adding `messages` and `attachments`
(`:73-76`) — neither of which the Resource serializes. The detail payload is therefore
**shape-identical to a list row** (Constraint 4).

### Update (the only write)

```jsonc
// PUT /support-tickets/{id}      (application/json — NOT multipart, see Constraint 9)
{
  "subject": "Order never arrived",      // optional — admin can rewrite the customer's subject
  "response": "We are checking with the carrier.",  // optional, ≤ 5000 chars
  "status": 3,                            // optional, SupportTicketStatus value 1|2|3|4
  "priority": 4,                          // optional, SupportTicketPriority value 1|2|3|4
  "assigned_id": 12,                      // optional/nullable integer — UNVALIDATED, Constraint 7
  "assigned_type": "Modules\\Admin\\App\\Models\\Admin"  // optional/nullable string — UNVALIDATED
}
// → 200 { success: true, statusCode: 200, message: "Support ticket updated successfully" }
//   NO `data` — message-only (Constraint 1)
```

Sending `response` **or** `status` also stamps `reviewed_by` (the authenticated admin id) and
`reviewed_at = now()` server-side (`SupportTicketService.php:58-68`) — neither field is client-
writable (they are not in the validation rules, so `$request->validated()` strips them,
`BaseController.php:225-234`). Sending only `priority` or only `assigned_*` leaves the review stamp
untouched.

### Export

```
GET /support-tickets/export
  → 200 binary .xlsx  (Content-Type application/vnd.openxmlformats-…sheet,
                       filename support_tickets_export_<Y_m_d_H_i_s>.xlsx)
  → 400 JSON error envelope when zero rows match   (Constraint 10)
```

Sheet columns (`SupportTicketReportExport.php:18-37`): ID, Tenant ID, Subject, Description,
Creator ID, Creator Type, Assigned ID, Assigned Type, Status, Priority, Response, Reviewed By,
Reviewed At, Created At, Updated At. **Status and priority export as raw ints**
(`SupportTicketReportExport.php:50-51`), tenant as a bare `tenant_id`, and creator/assigned types
as **fully-qualified PHP class names** (`:47`, `:49`) — say so in the export tooltip.
`image_url` is **not** exported (only the raw `image` column is selected by the query and it is not
mapped, `SupportTicketRepository.php:35` vs `SupportTicketReportExport.php:39-57`).

## Validation Rules

One request class: `UpdateSupportTicketRequest` (`UpdateSupportTicketRequest.php:17-27`), extending
`BaseFormRequest` (which supplies the mandatory `failedValidation()` →
`{errors, message, statusCode: 422}` override).

| Field           | Rule                                                  | Notes                                                                     |
| --------------- | ----------------------------------------------------- | --------------------------------------------------------------------------- |
| `subject`       | `sometimes`, `string`, `max:255`                       | admin may rewrite the customer's subject — see Known Limitations            |
| `response`      | `sometimes`, `string`, `max:5000`                      | triggers the `reviewed_by`/`reviewed_at` stamp                             |
| `status`        | `sometimes`, `Rule::in(SupportTicketStatus::values())` | 1–4; triggers the review stamp                                             |
| `priority`      | `sometimes`, `Rule::in(SupportTicketPriority::values())` | 1–4                                                                      |
| `assigned_id`   | `nullable`, `integer`                                  | **no `exists:` rule** — Constraint 7                                       |
| `assigned_type` | `nullable`, `string`                                   | **no class/`Rule::in` constraint** — Constraint 7                          |

Nothing else is writable. `tenant_id`, `description`, `image`, `creator_*`, `reviewed_by`,
`reviewed_at` are not accepted by the admin request — do not render them as editable controls.

Note the asymmetry: `subject`/`response`/`status`/`priority` use `sometimes` (omit the key to leave
it alone) while `assigned_id`/`assigned_type` use `nullable` (send `null` to clear the assignee).
Both are partial-update-friendly, but only the `nullable` pair can be **cleared**; you cannot clear
`response` back to `null` through this contract, only overwrite it with new text.

## Verified Contract Constraints

1. **The update is message-only — the response carries no `data`.** `update()` delegates to
   `handleUpdate()`, which calls `messageResponse($this->updatedMessage(), true, 200)` and discards
   the boolean the service returns (`SupportTicketController.php:98-101`,
   `BaseController.php:225-234`). **Never read a status, priority, `reviewed_at` or assignee back
   from the mutation response**, and never apply an optimistic row update — refetch the ticket (and
   the list page) after a successful save. This matters more here than elsewhere because
   `reviewed_by`/`reviewed_at` are set server-side (`SupportTicketService.php:58-68`) and are
   invisible until the refetch.

2. **This model is NOT tenant-scoped at the repository level, and `tenant_id` can be `null`.**
   `SupportTicket` does **not** use `BelongsToCurrentTenant` (`SupportTicket.php:20-24`), so
   `CustomBaseRepository::applyTenantPredicate()` returns the query untouched at its very first
   branch (`CustomBaseRepository.php:295-300`) — no `withoutTenancy()` audit wrapper, no
   `whereRaw('1 = 0')` fail-closed path, and no `ActiveScope` removal. The admin list is therefore
   platform-wide by construction rather than by the deliberate admin branch that
   `contact-messages.md` Constraint 2 documents. Combined with `tenant_id` being **nullable**
   (migration `:17`), the practical consequences for the UI are:
   - the mandatory owning-tenant column (`frontend-implementation-plan.md:454`, `:1377`) must render
     an explicit **"— / Platform"** state for `tenant_id === null`, not an empty cell;
   - `?tenantId=` can never surface those null-tenant tickets, so a tenant-filtered view is not a
     partition of the unfiltered list — say so in the filter-bar copy or provide an explicit
     "No tenant" option that the backend currently **cannot** serve (there is no `tenantId=null`
     handling in `SupportTicketFilter::tenantId()`, `:29-32`). Flag as a backend gap.

3. **Every whitelisted filter is actually implemented — this feature is clean.** The controller
   whitelists ten keys (`SupportTicketController.php:52-66`) and `SupportTicketFilter` implements
   `search()`, `status()`, `priority()`, `tenantId()`, `creatorType()`, `creatorId()`,
   `assignedType()`, `assignedId()`, `reviewedBy()`, `dateRange()`
   (`SupportTicketFilter.php:11-66`) — 10 for 10. The whitelisted-but-unimplemented filter bug from
   `vendor-documents.md` Constraint 4 does **not** occur here. Three usage details:
   - `dateRange` must be a **two-element array** or it is silently ignored (`:59-66`);
   - `search` is an unanchored `LIKE %…%` over `subject` and `description` only (`:11-17`) — the
     `response` text is **not** searchable;
   - `creatorType` / `assignedType` compare against the **raw stored morph string**, i.e. a
     fully-qualified class name like `Modules\User\App\Models\User` (`:34-37`, `:44-47`) — not the
     `class_basename` the Resource returns. A "filter by creator type" select must therefore send
     FQCNs while the table displays short names; keep the mapping in one frontend constant.

   Sorting is separately whitelisted and **narrower**: `indexSortableColumns()` is not overridden,
   so only `id`, `created_at`, `updated_at` are accepted (`BaseController.php:78-81`); anything else
   silently falls back to `created_at DESC` with an `id` tiebreaker (`BaseController.php:113-122`,
   `CustomBaseRepository.php:212-249`). **Do not render sort affordances on `priority` or
   `status`** — the single most requested sort on a ticket queue is the one the backend refuses.

4. **List and detail share one Resource — the detail screen gains nothing over the row.**
   `resourceClass()` returns `SupportTicketResource` for `show`, and the collection wraps the same
   Resource (`SupportTicketController.php:42-50`, `SupportTicketCollection.php:22`). Every
   `whenLoaded` key is satisfied on **both** endpoints (`:68-71`, `:73-76`). The detail screen can
   render instantly from list cache and refetch in the background.

5. **`creator` is a heterogeneous, discriminated shape — type it as a union, not as one interface.**
   `SupportTicketResource::toArray()` branches on `creator_type`: a `User` creator is serialized as
   a **full `UserResource`** (~19 keys including `email`, `phone`, `login_attempts`,
   `last_failed_login_at`, `image_url`) while any other creator collapses to
   `{ id, type: class_basename }` (`SupportTicketResource.php:18-28`, `UserResource.php:16-36`).
   Two implications: (a) the frontend model must be
   `SupportTicketCreator = UserCreator | ActorStub | null`, discriminated by the presence of `name`
   (a stub has only `id`/`type`) — do not assume `creator.name` exists; (b) the customer's **email,
   phone and login-security fields are shipped on every list row** — render only what the screen
   needs and never dump the object.
   `assigned` and `reviewed_by` have their own distinct shapes: `assigned` is always the stub
   `{id, type}` (`:43-48`) while `reviewed_by` is `{id, name}` with **no type** because the relation
   is a plain `belongsTo(Admin::class)` (`:49-54`, `SupportTicket.php:72-75`) — reviewers are always
   platform admins, assignees can be anything.

6. **Ticket messages, attachments and links exist in the database but are never serialized.**
   `SupportTicketMessage`, `SupportTicketAttachment` and `SupportTicketLink` are real models with
   real tables (`2026_06_20_304000_…`, `_304100_…`, `_304200_…`) and real relations
   (`SupportTicket.php:87-100`), and `showWith()` eager-loads `messages` and `attachments`
   (`SupportTicketController.php:75`) — but `SupportTicketResource` contains **no key for any of
   them** (`SupportTicketResource.php:30-58`). `links` is not even loaded. **The conversation thread
   is invisible on this contract**: do not build a message list, a reply composer, an attachment
   gallery or a "N messages" badge. The single `response` string is the entire admin-authored
   surface. Same class of gap as `contact-messages.md` Constraint 6, and the eager-loads are pure
   waste today.

7. **`assigned_id` / `assigned_type` are completely unvalidated — this is the sharpest edge in the
   contract.** The rules are `['nullable','integer']` and `['nullable','string']`
   (`UpdateSupportTicketRequest.php:24-25`): **no `exists:` check, no `Rule::in` over allowed morph
   classes, no `morph_map` constraint**. Both are `$fillable` (`SupportTicket.php:39-40`) and go
   straight into `$model->update($data)` (`CustomBaseRepository.php:108-123`). So an arbitrary
   string can be persisted as `assigned_type`, and the next `show` that eager-loads `assigned`
   (`SupportTicketController.php:75`) will attempt to resolve it as a class — a corrupt value can
   turn a previously working detail request into a 500. **Mitigate entirely on the client**: the
   assignee picker must be a closed select over a hardcoded frontend allow-list of morph classes
   (per the migration's comment, `Admin` / `TenantAdmin` / `VendorAdmin`,
   `2025_11_27_124529_create_support_tickets_table.php:27-28`), paired with an id sourced from that
   actor's own list endpoint. Never expose a free-text `assigned_type` input. Raise the missing
   server-side validation with backend — it is the top escalation item on this feature.

8. **`image_url` is a temporary signed URL, and it is the customer's attachment, not an admin
   field.** `SupportTicket::$appends = ['image_url']` and `getImageUrlAttribute()` calls
   `getFileUrl($this->image)` from `UploadFileTrait` (`SupportTicket.php:30`, `:59-62`), the same
   expiring-S3-link mechanism documented in `vendor-documents.md` Constraint 6. Do not cache or
   persist the URL beyond the current screen session; re-fetch to refresh it. A failed URL
   generation resolves to `null` — render a "preview unavailable" state, not an error. The value is
   `null` whenever the customer attached nothing.

9. **The admin update cannot carry a file, even though the repository would happily upload one.**
   `SupportTicketRepository::fileFields()` returns `['image' => 'image']`
   (`SupportTicketRepository.php:21-24`), so `CustomBaseRepository::updateOne()` will upload
   whatever is in `request()->file('image')`, delete the previous object, and persist the new path
   (`CustomBaseRepository.php:109-119`) — **with no validation whatsoever**, because
   `UpdateSupportTicketRequest` has no `image` rule (`:19-26`). In practice this path is
   unreachable from a browser: PHP does not populate `$_FILES` for a `PUT`/`PATCH` body, and unlike
   `brands.md` (Constraint on `POST` + `_method=PUT`) **there is no `POST /support-tickets/{id}`
   route to spoof against** (`admin-api.php:18-22`) — a spoofed `POST` returns 405. **Send the
   update as JSON, never as `FormData`**, and do not build an image-replace control. Flag the
   unvalidated upload path to backend as latent risk.

10. **A zero-row export returns `400 JSON`, not an empty spreadsheet — and the client must sniff for
    it.** `SupportTicketService::export()` short-circuits with
    `['success' => false, 'message' => …no_support_tickets_found, 'data' => ['estimated_count' => 0]]`
    (`SupportTicketService.php:92-100`), which `handleExport()` → `handleExportResult()` →
    `handleImportResult()` converts to `errorResponse(..., 400)`
    (`BaseController.php:262-306`). With `responseType: 'blob'` Angular hands back a `Blob`
    containing JSON — **read the response `Content-Type` (or parse the blob) before saving the
    file**. Same handling as `brands.md` Constraint 10 and `contact-messages.md` Constraint 9.

11. **Export filters are `request()->all()`, not the index whitelist.** `handleExport()` uses
    `exportFilters(request())`, whose base implementation returns `$request->all()`
    (`BaseController.php:254-274`) and which this controller does not override. Unknown keys are
    silently ignored by `eloquentfilter`, so the practical rule is: **re-send the currently active
    filter query string on the export request** — the server does not remember the list's filters,
    and anything you omit widens the export.

12. **There is no status/priority state machine and no concurrency token.** `Rule::in(...values())`
    is the only guard (`UpdateSupportTicketRequest.php:22-23`); `RESOLVED` → `SUBMITTED` is
    accepted, as is re-resolving an already-resolved ticket. `reviewed_at` is overwritten on every
    response/status save (`SupportTicketService.php:64`). Two operators on stale screens will
    silently overwrite each other with no conflict signal. Any transition narrowing in the UI is a
    courtesy only.

13. **Gating is UX only.** All four controls sit behind `*appHasPermission` with generated keys
    (`support-tickets.show|update|export` — `config/acl.php:8-21`); the server re-checks via the
    constructor's `permission:` middleware (`SupportTicketController.php:32-34`).

## Error Handling

| Status | Where it occurs                              | Rendering                                                                                                                                     |
| ------ | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `422`  | update validation                            | Map `errors` onto `subject` / `response` / `status` / `priority` / `assigned_id` / `assigned_type` via `setErrors` (`frontend-implementation-plan.md:421`). Note `assigned_*` will almost never 422 — it is unvalidated (Constraint 7) |
| `404`  | unknown id on show or update                  | `handleNotFoundException()` maps `ModelNotFoundException` or a message containing "not found" to 404 carrying `supportticket::app.support-tickets.not-found` (`BaseController.php:321-336`, `SupportTicketController.php:78-81`). Not-found state or toast — never a logout (`frontend-implementation-plan.md:420`) |
| `400`  | export with zero matching rows                | Info toast from the envelope `message`; save nothing (Constraint 10)                                                                          |
| `405`  | a `POST` to `/support-tickets/{id}` (`_method` spoof attempt) | Should never be issued — the route does not exist (Constraint 9). Treat as a frontend bug, not a user-facing state                 |
| `403`  | permission denied at route middleware         | Redirect to `/forbidden`; never ends the session (`frontend-implementation-plan.md:419`)                                                      |
| `500`  | list failures; also a corrupt `assigned_type` resolving on `show` | `handleIndex()` wraps in `internalServerErrorResponse()` (`BaseController.php:182-184`); update failure surfaces via `updateOne()` throwing `update-failed` (`BaseService.php:62-71`). Error state + retry |

Never happens here: a `429` (no throttle on this export — see Endpoints); an async export `job_id`
or `202` (sync export); a returned entity after the update (Constraint 1); a `403` for a
cross-tenant row (the admin guard is global and the model is not tenant-scoped, Constraint 2); a
delete response (no route).

## Screen States

| Screen            | States                                                                                                                                                                                                                                                                              |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Ticket list       | loading · error + retry · ready: table (owning tenant from `tenant_name` with an explicit **"— / Platform"** cell when `tenant_id` is null (Constraint 2), `subject`, creator name/stub (Constraint 5), status chip, priority chip, assignee, `created_at`, actions) · "All tenants" header badge (`frontend-implementation-plan.md:449-451`) · filter bar: `search` (subject + description only), `tenantId` (`<app-tenant-select>`), `status`, `priority`, `creatorType`/`creatorId`, `assignedType`/`assignedId`, `reviewedBy`, `dateRange` · **sortable on `id`/`created_at`/`updated_at` only — not on priority or status** (Constraint 3) · filtered-empty (→ clear filters) vs plain empty · out-of-range page recovery · `per_page` default 10 |
| Ticket detail     | loading (or instant from list cache — Constraint 4) · error + retry · not-found · ready: subject + description (render as text with `dir="auto"`, never `innerHTML`), customer attachment preview from `image_url` with a "preview unavailable" fallback (Constraint 8), creator identity block that branches on the union shape, status/priority chips, `reviewed_by` + `reviewed_at`, current `response` · **no message thread, no attachment list** (Constraint 6) |
| Moderation form   | inline on detail · pristine → dirty (unsaved-changes confirm) → submitting (disabled) → success (refetch — the review stamp is only visible after refetch, Constraint 1 — toast from `updated-successfully`) → 422 (inline field errors) · assignee = closed select over an allow-listed morph class + an id from that actor's list endpoint, **never a free-text type field** (Constraint 7) · sent as **JSON, never `FormData`** (Constraint 9) |
| Export button     | `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file (Constraint 10) · failure → toast · **no polling, no job phases, no cooldown state** (no throttle on this route)                                            |

## i18n and RTL

- All UI strings come from `public/i18n/{en,ar}.json`. Server copy already exists in
  `Modules/SupportTicket/lang/{en,ar}/app.php` under `support-tickets.*`
  (`support-tickets`, `support-ticket`, `show`, `update`, `export`, `updated-successfully`,
  `not-found`, `status.*`, `priority.*`, `visibility.*`) and `export.*` — reuse those en/ar pairs
  rather than inventing copy. Note the lang file ships `created-successfully` / `created-failed`
  keys that this surface can never emit (no admin create).
- **`status_label` and `priority_label` are genuinely localized.** Both `label()` methods return
  `__('supportticket::app.support-tickets.{status,priority}.…')`
  (`SupportTicketStatus.php:14-22`, `SupportTicketPriority.php:14-22`), resolved against
  `Accept-Language` set by the locale interceptor (`frontend-implementation-plan.md:408`) — the
  opposite of `vendor-documents.md`'s English-only `label()` caveat. Still prefer the generated
  frontend enums + `status-chip` so colour and label stay under frontend control
  (`frontend-implementation-plan.md:554`, `:1381`), treating the `_label` fields as fallback.
- `tenant_name` resolves through `astrotomic/laravel-translatable` — `Tenant::$translatedAttributes`
  includes `name` (`Modules/Tenant/App/Models/Tenant.php:48-51`) — so the tenant column follows the
  active locale automatically.
- `subject`, `description` and the customer's name are **user-generated content in an unknown
  language**: wrap them in `dir="auto"`. The admin `response` textarea should follow the admin's
  active locale direction. Email, phone and any FQCN/type string are LTR-by-nature — force
  `dir="ltr"` on those cells even in RTL layout.
- Export sheet headings are hardcoded English (`SupportTicketReportExport.php:18-37`) — do not
  promise a localized spreadsheet.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL and narrow-width (stacked-card
  table) presentation (`frontend-implementation-plan.md:1382`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (bound to the generated `SupportTicketStatus`
and, as a second instance, `SupportTicketPriority`), `<app-tenant-select>`
(`frontend-implementation-plan.md:448`), `entity-select` for the assignee id, `not-found-state`,
`unsavedChangesGuard`, and `<app-export-button mode="sync">`
(`frontend-implementation-plan.md:599-600`). It reuses the **document/image viewer** concern
introduced by `vendor-documents.md` (Shared Building Blocks) in read-only mode for the customer's
`image_url`, and the **morph-type label pipe** introduced by `contact-messages.md` for
`assigned.type` / `creator.type` / the `creatorType` filter mapping.

It does **not** use `core/api/export-job.service.ts`, the import dialog, the presigned-upload flow,
or any file **uploader** — there is no writable upload on this surface (Constraint 9).

New concern introduced here: a **morph-actor picker** (closed class select + id lookup against the
selected actor's list endpoint), needed because the backend validates neither half of the pair
(Constraint 7). Build it as a shared control — the same pattern will be needed anywhere else a
polymorphic assignee is writable.

## Verification

- `support-tickets-api.service.spec.ts` should assert: path and verb for all four calls against
  `admin-api.php:14-23`; that `update` issues **`PUT`** to `/support-tickets/{id}` (one verb only —
  never both, never a `POST` + `_method` spoof); that the update body is **JSON** and contains only
  `subject`, `response`, `status`, `priority`, `assigned_id`, `assigned_type`; that `reviewed_by`
  and `reviewed_at` are never sent; that no request carries `X-Tenant-ID`; that `tenantId` is a
  query param and `dateRange` a two-element array; that `creatorType`/`assignedType` are serialized
  as fully-qualified class names; that unsupported `sortBy` values are never sent; that `exportSync`
  issues a single `GET` to `/support-tickets/export` with `responseType: 'blob'`, re-sending the
  active filters, and does **no** polling; and that a message-only `undefined` response is treated
  as success for `update`.
- Export spec: a `400` JSON body inside a blob is detected via `Content-Type` and surfaced as a
  message instead of being saved. There is **no** 429 case to test here.
- List/detail component specs: the owning-tenant column renders an explicit placeholder for
  `tenant_id === null`; `priority` and `status` headers expose **no** sort control; the `creator`
  union renders correctly for both a `User` (full object) and a non-user stub, and for `null`; the
  assignee control is a closed select and cannot emit an arbitrary `assigned_type`; the moderation
  form refetches after save rather than reading `reviewed_at` from the response; every control is
  gated by a **generated** permission key; no message-thread UI exists.

## Known Limitations and Open Questions

- **`assigned_id` / `assigned_type` have no server-side validation** (Constraint 7). This is the
  top backend escalation on this feature: a bad `assigned_type` is persisted silently and can break
  subsequent `show` requests. The client-side allow-list is a mitigation, not a fix.
- **The ticket conversation is unreachable** (Constraint 6): `messages`, `attachments` and `links`
  have tables, models and (for two of them) eager-loads, but no serialization and no endpoints. Any
  real ticketing workflow — threaded replies, internal-vs-public notes via
  `SupportTicketVisibility`, attachment downloads — requires new backend surface. Until then the
  admin sees a single `response` field and the customer's original attachment.
- **Priority and status are not sortable** (Constraint 3) even though they are filterable. On a
  ticket queue this is the most likely first complaint from operators; adding them to
  `indexSortableColumns()` is a one-line backend change worth requesting up front.
- **Null-tenant tickets cannot be filtered for** (Constraint 2) — `?tenantId=` has no "no tenant"
  mode, so those rows are only reachable from the unfiltered list.
- **`SupportTicket` is not tenant-scoped at the model level** (no `BelongsToCurrentTenant`,
  Constraint 2) while its sibling `ContactMessage` is. On the admin surface both read
  cross-tenant, so there is no client-visible difference today — but the tenant surface's
  isolation for this table rests entirely on its own controller/repository predicates rather than
  on the shared defence-in-depth path. Recorded here for contract-change awareness; verify with
  backend rather than assuming it is intentional.
- **`subject` is admin-writable**, meaning a platform operator can silently rewrite the customer's
  own wording with no audit trail beyond `updated_at` (`UpdateSupportTicketRequest.php:20`). This
  doc recommends rendering `subject` **read-only** in the moderation form unless product explicitly
  asks for it; there is no reason a triage operator needs it and it is an integrity risk.
- **`response` cannot be cleared** — it is `sometimes|string`, not `nullable` (`:21`), so an
  operator can only overwrite, never retract, a published response.
- **No delete, no bulk operations, no assignment queue**: no bulk status change, bulk assign, or
  merge exists. Triage is one row at a time.
- **The unvalidated `image` upload path in the repository** (Constraint 9) is currently unreachable
  from a browser only because no `POST` route exists. If a `POST` + `_method` route is ever added
  for multipart support, that path becomes live and unvalidated — worth noting on the backend
  ticket alongside Constraint 7.
