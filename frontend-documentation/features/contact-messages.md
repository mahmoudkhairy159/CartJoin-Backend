# Contact Messages — Ops & Support

## Scope

Platform-admin triage of inbound "contact us" messages submitted by customers on tenant
storefronts: a cross-tenant list, a detail view, a **status/assignment update** (`PATCH
/update-status`), a hard delete, plus a **separate report surface** (`/reports/contact-messages`)
with its own permission keys and a **synchronous** Excel export behind `throttle:5,1`.

There is **no create and no update-in-full on this surface** — messages are created by the
customer via the `user-api` guard (`Modules/ContactMessage/routes/user-api.php`), and the only
admin write is the status transition. The admin route file declares exactly four resource routes
plus two report routes (`Modules/ContactMessage/routes/admin-api.php:20-33`) — six requests,
matching the plan's inventory line "Contact Messages — 6 — index, show, `/update-status` (PATCH),
destroy, `/reports/contact-messages` (+ export, `throttle:5,1`)"
(`frontend-implementation-plan.md:978`) and the six requests in the **Contact Messages** folder of
`documentation/postman/Admin APIs.postman_collection.json`.

The resource is **tenant-owned**: `contact_messages.tenant_id` is a non-nullable FK to `tenants`
(`2024_08_13_095651_create_contact_messages_table.php:17-18`) and the model uses
`BelongsToCurrentTenant` (`ContactMessage.php:22`). The platform-admin guard is global and reads
across every tenant (Constraint 2), so `?tenantId=` is a legitimate list filter
(plan §5.1, `frontend-implementation-plan.md:440-442`) and every row must carry an owning-tenant
column (`frontend-implementation-plan.md:454`, `:1377`). `X-Tenant-ID` is **never** sent
(`frontend-implementation-plan.md:412`, `:443`, `:1387`). Unlike `brands.md` / `faqs.md`,
`tenant_id` is **not** a writable body field here, because there is no admin create endpoint at
all — the plan's §5.1 list of `tenant_id`-accepting create endpoints does not include
contact-messages (`frontend-implementation-plan.md:435-439`).

Built in **Phase 8** (Layer 4 — `ContactMessage`), alongside Categories, Brands, CMS, FAQs and SEO
(`frontend-implementation-plan.md:1142`, `:1148-1152`).

Source: `Modules/ContactMessage/routes/admin-api.php`,
`Modules/ContactMessage/App/Http/Controllers/Admin/ContactMessageController.php`,
`Modules/ContactMessage/App/Http/Controllers/Admin/Reports/ContactMessageReportController.php`,
`Modules/ContactMessage/App/Http/Requests/Admin/ContactMessages/UpdateContactStatusRequest.php`,
`Modules/ContactMessage/App/resources/Admin/ContactMessage/{ContactMessageResource,ContactMessageCollection}.php`,
`Modules/ContactMessage/App/resources/Admin/Reports/{ContactMessageReportResource,ContactMessageReportCollection}.php`,
`Modules/ContactMessage/App/Models/{ContactMessage,ContactMessageReply}.php`,
`Modules/ContactMessage/App/Enums/ContactMessageStatus.php`,
`Modules/ContactMessage/App/Filters/ContactMessageFilter.php`,
`Modules/ContactMessage/App/Services/ContactMessageService.php`,
`Modules/ContactMessage/App/Repositories/ContactMessageRepository.php`,
`Modules/ContactMessage/App/Exports/ContactMessageReportExport.php`,
`Modules/ContactMessage/config/acl.php`,
`Modules/ContactMessage/Database/migrations/2024_08_13_095651_create_contact_messages_table.php`,
`Modules/ContactMessage/lang/{en,ar}/app.php`, plus the shared
`Modules/BaseModule/App/Http/Controllers/BaseController.php`,
`Modules/BaseModule/App/Services/BaseService.php` and
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.

`documentation/modules/contact-message.md:59-71` agrees with the route file on every path, verb and
body field; no code-vs-docs divergence was found for this surface.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/ContactMessage/routes/admin-api.php:16-33` · Middleware:
`ContactMessageController.php:30-33` and `ContactMessageReportController.php:30-32`

| Operation             | Method    | Path                                  | Permission middleware              | Frontend method            |
| --------------------- | --------- | ------------------------------------- | ---------------------------------- | -------------------------- |
| List messages         | `GET`     | `/contact-messages`                   | `contact-messages.show`            | `list(query)`              |
| Show message          | `GET`     | `/contact-messages/{id}`              | `contact-messages.show`            | `show(id)`                 |
| Update status         | **`PATCH`** | `/contact-messages/{id}/update-status` | `contact-messages.update`        | `updateStatus(id, payload)` |
| Delete message        | `DELETE`  | `/contact-messages/{id}`              | `contact-messages.destroy`         | `destroy(id)`              |
| List report           | `GET`     | `/reports/contact-messages`           | `reports.contact-messages.show`    | `reportList(query)`        |
| Export report (SYNC)  | `GET`     | `/reports/contact-messages/export`    | `reports.contact-messages.export`  | `exportSync(filters)` (blob) |

- **`update-status` is `PATCH`, not `PUT`, and it is not `apiResource`-registered** — the route is
  declared explicitly as `Route::patch('/{id}/update-status', 'updateStatus')`
  (`admin-api.php:22`). There is no `PUT` alias and no `_method` spoof; a `PUT` returns 405. This
  differs from `support-tickets.md`, where the update route accepts both `PUT` and `PATCH`.
- **`{id}` is constrained to digits** on show / update-status / destroy via `->whereNumber('id')`
  (`admin-api.php:21`, `:22`, `:23`). A non-numeric id never reaches the controller — it falls
  through to Laravel's 404 route-miss, not the module's `not-found` envelope.
- **The export is SYNCHRONOUS** — `GET /reports/contact-messages/export` streams the `.xlsx`
  directly via `Excel::download()` (`ContactMessageService.php:113-115`), plan §6.5 pattern **B**
  (`frontend-implementation-plan.md:592-595`). Use `<app-export-button mode="sync">`; there is no
  `job_id`, no status poll, no download endpoint, and none of the async machinery listed at
  `frontend-implementation-plan.md:566-591` applies.
- **The export route is rate-limited `throttle:5,1`** (`admin-api.php:32`) — 5 requests per minute
  per client. See Constraint 8: 429 is a cooldown, not an error.
- **The report list and the message list are two different permission scopes.** `contact-messages.*`
  and `reports.contact-messages.*` are four distinct keys (`config/acl.php:10-19`, `:29-34`); an
  operator can hold one group without the other. Note the report keys are **three-segment**
  (`reports.contact-messages.export`) — exactly the shape the plan warns never to parse
  (`frontend-implementation-plan.md:368-372`).
- No create, no full update, no `list-dropdown`, no import, no bulk action, and **no reply
  endpoint** on this surface (Constraint 6).

## Screens

Sidebar group **Support → Contact Messages** (`frontend-implementation-plan.md:278`); the entry is
hidden when `contact-messages.show` is not permitted. The **Report** screen is a sibling entry
gated on `reports.contact-messages.show`. Routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (`frontend-implementation-plan.md:419`, `:674`).

| Route                              | Screen        | Route permission                 | Other guards |
| ---------------------------------- | ------------- | -------------------------------- | ------------ |
| `/contact-messages`                | List          | `contact-messages.show`          | —            |
| `/contact-messages/:id`            | Detail        | `contact-messages.show`          | —            |
| `/reports/contact-messages`        | Report list   | `reports.contact-messages.show`  | —            |

There is **no `create` and no `:id/edit` route** — this feature deliberately breaks the standard
four-route feature shape (`frontend-implementation-plan.md:663-668`) because the backend exposes no
admin create/update endpoints. Status changes happen in a modal/side-panel on the detail screen (and
optionally inline from the list row), not on a separate edit page, so `unsavedChangesGuard` is not
wired to a route here — attach it to the modal's dismiss instead.

The report screen is read-only: filter bar + table + sync export button. It is a **separate screen,
not a tab of the list**, because it is separately permissioned and separately shaped
(Constraint 5).

## Models

`ContactMessage` (list + detail share one Resource — Constraint 4),
`ContactMessageReportRow` (the report's slightly different shape — Constraint 5),
`ContactMessageUpdateStatusPayload` (the only write), `ContactMessageListQuery` (filters).

`status` is the int-backed enum `ContactMessageStatus`: `1 NEW` / `2 IN_REVIEW` / `3 REPLIED` /
`4 CLOSED` (`ContactMessageStatus.php:9-12`), persisted as `tinyInteger` defaulting to `1`
(migration `:27`) and cast on the model (`ContactMessage.php:43-45`). Generate the enum from the
backend per §6.4 (`frontend-implementation-plan.md:554`) — never hardcode `1`/`2` in a template.

`updated_by_type` is a **morph class string** (`Modules\Admin\App\Models\Admin` or
`Modules\TenantAdmin\App\Models\TenantAdmin`, `ContactMessageService.php:86-94`) — see
Constraint 7 before rendering it.

## Payload and Response Shapes

### List query and response

Query: `page`, `per_page` (**default 10**, `BaseController.php:176`), `sortBy` / `sort_by`,
`sortDirection` / `sort_direction`, plus the whitelisted filters
`search`, `status`, `userId`, `tenantId`, `assignedToId`, `dateRange`
(`ContactMessageController.php:51-54`). **All six are implemented** in the filter class
(`ContactMessageFilter.php:11-48`) — see Constraint 3, this feature is the exception to the
repo-wide dead-filter bug.

```jsonc
// GET /contact-messages?page=1&per_page=10&tenantId=3&status=1&search=refund
//   &dateRange[]=2026-08-01&dateRange[]=2026-08-31&sortBy=created_at&sortDirection=desc
// → { success, statusCode, data: { data: [ … ], pagination: { … } } }   (plan §6.1)
{
  "id": 812,
  "tenant_id": 3,
  "user_id": 45,                       // null for a guest submission
  "name": "Sara Ali",
  "email": "sara@example.com",
  "phone": "+201000000000",
  "subject": "Refund not received",
  "message": "…",
  "status": 1,                         // ContactMessageStatus int
  "status_label": "New",               // localized — see i18n section
  "feedback": null,                    // admin's internal note, set via update-status
  "ip_address": "197.0.0.1",
  "assigned_to_id": 7,
  "assigned_to_name": "Ops Admin",     // only when `assignedTo` is eager-loaded
  "updated_by_id": 7,
  "updated_by_type": "Modules\\Admin\\App\\Models\\Admin",  // morph class string
  "updated_by_name": "Ops Admin",      // only when `updatedBy` is eager-loaded
  "user_name": "Sara Ali",             // only when `user` is eager-loaded
  "tenant_name": "Acme Store",         // only when `tenant` is eager-loaded — present here
  "created_at": "2026-08-01T10:00:00+00:00",
  "updated_at": "2026-08-02T09:12:00+00:00"
}
```

`ContactMessageResource.php:16-39`. `replies_count` is declared in the Resource
(`:36`) but **never emitted** — see Constraint 6.

### Detail response

`GET /contact-messages/{id}` returns the **same** `ContactMessageResource` (`:41-44`) with the same
eager-loads plus `replies` (`ContactMessageController.php:61-64`) — which the Resource does not
serialize. Practically: **the detail payload is byte-identical in shape to a list row**
(Constraint 4).

### Update status (the only write)

```jsonc
// PATCH /contact-messages/{id}/update-status   (application/json)
{
  "status": 2,                 // required, ContactMessageStatus value 1|2|3|4
  "feedback": "Escalated to billing",   // optional, ≤ 5000 chars
  "assigned_to_id": 7          // optional, must exist in `admins`
}
// → 200 { success: true, statusCode: 200, message: "Contact message updated successfully" }
//   NO `data` — message-only (Constraint 1)
```

### Report list and export

```jsonc
// GET /reports/contact-messages?per_page=15&tenantId=3&status=2
// same envelope; row shape differs from the list row — see Constraint 5:
{
  "id": 812, "tenant_id": 3, "user_id": 45,
  "name": "…", "email": "…", "phone": "…", "subject": "…", "message": "…",
  "status": 2, "status_label": "In Review",
  "feedback": "…", "assigned_to_id": 7,
  "updated_by_id": 7, "updated_by_type": "Modules\\Admin\\App\\Models\\Admin",
  "ip_address": "197.0.0.1",
  "created_at": "…", "updated_at": "…"
  // NO assigned_to_name, NO updated_by_name, NO user_name, NO tenant_name
}
```

`ContactMessageReportResource.php:16-34`.

```
GET /reports/contact-messages/export
  → 200 binary .xlsx  (Content-Type application/vnd.openxmlformats-…sheet,
                       filename contact_messages_export_<Y_m_d_H_i_s>.xlsx)
  → 400 JSON error envelope when zero rows match   (Constraint 9)
  → 429 when the throttle trips                    (Constraint 8)
```

Sheet columns (`ContactMessageReportExport.php:18-38`): ID, Tenant ID, User ID, Name, Email, Phone,
Subject, Message, Status, Assigned To ID, Updated By ID, Updated By Type, IP Address, Feedback,
Created At, Updated At. **Status exports as the raw int, not the label**
(`ContactMessageReportExport.php:51`) and Tenant is exported as a bare `tenant_id`, not a name —
tell the operator that in the export tooltip so a spreadsheet of `3`s is not a surprise.

## Validation Rules

Only one request class exists on this surface: `UpdateContactStatusRequest`
(`UpdateContactStatusRequest.php:16-23`), extending `BaseFormRequest` (which supplies the mandatory
`failedValidation()` → `{errors, message, statusCode: 422}` override).

| Field            | Rule                                                    | Notes                                                                                       |
| ---------------- | ------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| `status`         | `required`, `Rule::in(ContactMessageStatus::values())`   | 1–4. **Always required**, even when the operator only wants to add feedback (Constraint 10)  |
| `feedback`       | `nullable`, `string`, `max:5000`                         | internal note; bind a textarea with a 5000-char counter                                     |
| `assigned_to_id` | `nullable`, `integer`, `exists:admins,id`                | **platform `admins` table**, not `tenant_admins` (Constraint 11)                             |

No other admin field is writable. `tenant_id`, `user_id`, `name`, `email`, `phone`, `subject`,
`message`, `ip_address` are read-only on this surface — do not render them as editable controls.

## Verified Contract Constraints

1. **The status update is message-only — the response carries no `data`.**
   `ContactMessageController::updateStatus()` calls `$this->messageResponse($this->updatedMessage(),
   true, 200)` (`ContactMessageController.php:94-103`), discarding the model the service returns
   (`ContactMessageService.php:59-77` returns `$record->fresh()`). Delete is likewise message-only
   via `handleDestroy()` → `messageResponse(..., true, 200)` (`BaseController.php:239-248`). **Never
   read a status back from a mutation response** and never apply an optimistic row update from it —
   refetch the row (or the list) after a successful call.

2. **Cross-tenant reads work by explicit design, not by accident.** `ContactMessage` uses
   `BelongsToCurrentTenant` (`ContactMessage.php:22`), and
   `CustomBaseRepository::applyTenantPredicate()` (`CustomBaseRepository.php:293-321`) resolves
   `TenantContextInterface::id()` — which is `null` on the admin guard — and then takes the
   `Auth::guard('admin-api')->check()` branch (`:308-315`), running the query through
   `CentralTenantService::withoutTenancy()` and dropping `ActiveScope`. So the admin list spans all
   tenants **and includes rows belonging to inactive tenants**. If context is missing *and* the
   caller is not an admin, the query fails closed with `whereRaw('1 = 0')` (`:320`) — an empty list,
   never a leak. Consequence for the UI: the "All tenants" header badge
   (`frontend-implementation-plan.md:449-451`) and the owning-tenant column are mandatory here.

3. **Every whitelisted filter is actually implemented — this feature is clean.** The controller
   whitelists `['search','status','userId','tenantId','assignedToId','dateRange']`
   (`ContactMessageController.php:51-54`) and `ContactMessageFilter` implements `search()`,
   `status()`, `userId()`, `tenantId()`, `assignedToId()` and `dateRange()`
   (`ContactMessageFilter.php:11-48`) — a 6-for-6 match. **This is the exception**: the
   whitelisted-but-unimplemented filter bug documented in `vendor-documents.md` (Constraint 4) does
   **not** occur here, and neither does the reverse. Two details worth encoding in the filter bar:
   `dateRange` must be a **two-element array** or it is silently ignored
   (`ContactMessageFilter.php:41-48` — `count($dates) === 2`), and `search` is an unanchored
   `LIKE %…%` across `name`, `phone`, `email`, `subject` only — **the message body is not
   searchable** (`:13-18`). Label the search box accordingly.
   Sorting is separately whitelisted and **narrower than the filters**: `indexSortableColumns()` is
   not overridden, so only `id`, `created_at`, `updated_at` are accepted
   (`BaseController.php:78-81`); anything else silently falls back to `created_at DESC` with an `id`
   tiebreaker (`BaseController.php:113-122`, `CustomBaseRepository.php:212-249`). Do not render
   sort affordances on `status`, `name` or `tenant_name`.

4. **List and detail share one Resource — the detail screen gains nothing over the row.**
   `resourceClass()` returns `ContactMessageResource` for `show`, and the collection wraps the same
   Resource (`ContactMessageController.php:41-49`, `ContactMessageCollection.php:22`). `showWith()`
   adds `replies` (`:61-64`) but the Resource never serializes it. If the list already has the row,
   the detail screen can render immediately from cached data and refetch in the background — there
   is no field it is waiting on.

5. **The report is a second, differently-shaped list — not a filtered view of the same endpoint.**
   `ContactMessageReportResource` **drops** `assigned_to_name`, `updated_by_name`, `user_name` and
   `tenant_name` (`ContactMessageReportResource.php:16-34`) even though the report controller does
   eager-load `['tenant','user','assignedTo','updatedBy']`
   (`ContactMessageReportController.php:60`) — the loads are paid for and thrown away. **The report
   table therefore cannot show a tenant name, only a raw `tenant_id`.** That collides with the
   plan's mandatory owning-tenant column (`frontend-implementation-plan.md:454`, `:1377`): resolve
   the id to a name **client-side** from the `<app-tenant-select>` dropdown cache
   (`frontend-implementation-plan.md:448`, cached per §6.7 `:626`) rather than shipping a column of
   bare integers. The main list does **not** have this problem — it serializes `tenant_name`
   (`ContactMessageResource.php:35`) and the controller eager-loads `tenant`
   (`ContactMessageController.php:56-59`), so the repo-wide "resource omits tenant / controller
   omits eager-load" gap flagged elsewhere is **half-present here: main list OK, report broken**.
   Two further report divergences: `per_page` defaults to **15** there
   (`ContactMessageReportController.php:61`) versus **10** on the main list
   (`BaseController.php:176`); and the report ignores `sortBy`/`sortDirection` entirely — it calls
   `getAll()` without them (`ContactMessageReportController.php:58-62`), so rows are always
   `created_at DESC, id DESC` (`BaseService.php:26-38` defaults, `CustomBaseRepository.php:244-249`).
   Render the report table as **non-sortable**.

6. **Replies exist in the database but have no admin endpoint, and `replies_count` never
   materializes.** The `contact_message_replies` table and the `ContactMessageReply` model are real
   (`2026_06_20_140000_create_contact_message_replies_table.php`, `ContactMessageReply.php`), and
   `showWith()` eager-loads `replies` (`ContactMessageController.php:63`). But the Resource exposes
   replies only as `whenCounted('replies', $this->replies_count)`
   (`ContactMessageResource.php:36`) — and `whenCounted` requires a `withCount`, which neither
   `indexWithCount()` nor `showWithCount()` supplies (both inherit the empty defaults,
   `BaseController.php:65-68`, `:134-137`). **`replies_count` is therefore absent from every admin
   response, and the reply bodies are never serialized at all.** Do not build a reply thread, a
   reply composer, or a "N replies" badge against this contract. The `feedback` field is the only
   admin-authored text this surface can write or read.

7. **`updated_by_type` is a fully-qualified PHP class name and must never be rendered raw.**
   `ContactMessageService::resolveUpdater()` writes `Modules\Admin\App\Models\Admin` or
   `Modules\TenantAdmin\App\Models\TenantAdmin` (`ContactMessageService.php:84-95`), stored in the
   `nullableMorphs('updated_by')` pair (migration `:36`). Map it through a small frontend dictionary
   to "Platform admin" / "Tenant admin" and pair it with `updated_by_name`. It is also the one
   signal that **a tenant admin may have moved this message** from the tenant surface — worth
   surfacing on the detail screen so a platform operator is not confused by a status they did not
   set.

8. **`throttle:5,1` on the export is a cooldown, not an error.** The middleware is on the export
   route only (`admin-api.php:32`) — 5 requests / minute. A 429 returns the framework's throttle
   body plus a `Retry-After` header (plan §4.1 note N4, `frontend-implementation-plan.md:331-338`;
   policy `frontend-implementation-plan.md:422`, `:594-595`). Disable the export button and show
   the remaining seconds from `Retry-After`; do **not** show a red failure toast.

9. **A zero-row export returns `400 JSON`, not an empty spreadsheet — and the client must sniff for
   it.** `ContactMessageService::export()` short-circuits with
   `['success' => false, 'message' => …no_contact_messages_found, 'data' => ['estimated_count' =>
   0]]` (`ContactMessageService.php:100-108`), which the controller converts to
   `errorResponse(..., 400)` (`ContactMessageReportController.php:78-85`). Because the request is
   issued with `responseType: 'blob'`, Angular will hand back a `Blob` containing JSON. **Read the
   response `Content-Type` (or parse the blob) before saving the file** — otherwise the operator
   downloads a file named `.xlsx` containing an error envelope. Same handling as `brands.md`
   Constraint 10.

10. **`status` is required on every status update — there is no "add feedback only" call.**
    `'status' => ['required', …]` (`UpdateContactStatusRequest.php:19`). The service merges the
    validated payload over the `updated_by` stamp and calls `$record->update($payload)`
    (`ContactMessageService.php:69-76`), so any field the operator omits is left untouched — but
    `status` can never be omitted. The status control must be pre-populated with the message's
    **current** status whenever the operator only intends to change `feedback` or the assignee.
    There is **no state-machine validation**: any of 1→4 can be set from any current status
    (`Rule::in(ContactMessageStatus::values())` is the only guard), including moving `CLOSED` back
    to `NEW`. Restricting transitions is a client-side courtesy only, and two operators on stale
    screens can silently overwrite each other.

11. **`assigned_to_id` validates against the platform `admins` table, contradicting the migration's
    own comment.** The rule is `exists:admins,id` (`UpdateContactStatusRequest.php:21`) and the
    relation is `belongsTo(Admin::class, 'assigned_to_id')` (`ContactMessage.php:77-80`), while the
    migration comments the column as "Assigned tenant staff (soft reference to tenant_admins…)"
    (`2024_08_13_095651_create_contact_messages_table.php:29-30`) and there is no FK constraint on
    it. **Follow the code**: the assignee picker on this surface must be fed from the **platform
    admins** list (`GET /admins`), not from tenant admins. A tenant-admin id passed here will 422
    unless it happens to collide with a platform admin id — a silent mis-assignment risk worth
    flagging to backend.

12. **Delete is a hard delete.** `handleDestroy()` → `BaseService::deleteOne()` →
    `CustomBaseRepository::deleteOne()` calls `$model->delete()` on a model with **no**
    `SoftDeletes` trait (`ContactMessage.php:20-23`, `CustomBaseRepository.php:142-151`); the table
    has no `deleted_at` column (migration `:14-43`). There is no restore endpoint. Gate the action
    behind a `ConfirmDialog` with explicit "permanent" wording
    (`frontend-implementation-plan.md:1378`).

13. **Gating is UX only.** All six controls sit behind `*appHasPermission` with generated keys
    (`contact-messages.show|update|destroy`, `reports.contact-messages.show|export` —
    `config/acl.php:10-19`, `:29-34`); the server re-checks via the constructors' `permission:`
    middleware (`ContactMessageController.php:31-33`,
    `ContactMessageReportController.php:31-32`). Treat the report keys as opaque three-segment
    strings (`frontend-implementation-plan.md:368-372`).

## Error Handling

| Status | Where it occurs                                       | Rendering                                                                                                                                    |
| ------ | ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `422`  | `update-status` validation                             | Map `errors` onto `status` / `feedback` / `assigned_to_id` via `setErrors` (`frontend-implementation-plan.md:421`); `assigned_to_id` failing `exists:admins,id` is the common case (Constraint 11) |
| `404`  | unknown id on show / update-status / destroy           | `handleNotFoundException()` maps `ModelNotFoundException` or a message containing "not found" to 404 carrying `contactmessage::app.contact-messages.not-found` (`BaseController.php:321-336`, `ContactMessageController.php:66-69`, `ContactMessageService.php:61-65`). Not-found state or toast — never a logout (`frontend-implementation-plan.md:420`) |
| `429`  | export only (`throttle:5,1`)                           | Cooldown UI driven by `Retry-After`; disable the button (Constraint 8) — **not** a failure toast                                              |
| `400`  | export with zero matching rows                         | Info toast from the envelope `message`; save nothing (Constraint 9)                                                                          |
| `403`  | permission denied at route middleware                  | Redirect to `/forbidden`; never ends the session (`frontend-implementation-plan.md:419`)                                                     |
| `500`  | list / report index failures                           | `handleIndex()` and the report index wrap everything in `internalServerErrorResponse()` (`BaseController.php:182-184`, `ContactMessageReportController.php:65-67`) — error state + retry                                        |

Never happens here: an async export `job_id` or `202` (sync export, plan §6.5 B); a returned entity
after a mutation (Constraint 1); a `403` for a cross-tenant row (the admin guard is global,
Constraint 2); a reply payload (Constraint 6).

## Screen States

| Screen              | States                                                                                                                                                                                                                                                                                       |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Message list        | loading · error + retry · ready: table (owning tenant from `tenant_name`, `subject`, sender `name`/`email`, status chip, `assigned_to_name`, `created_at`, row actions) · "All tenants" header badge · filter bar: `search` (name/phone/email/subject only), `tenantId` (`<app-tenant-select>`), `status`, `userId`, `assignedToId`, `dateRange` (two-element) · sortable on `id`/`created_at`/`updated_at` only · filtered-empty (→ clear filters) vs plain empty · out-of-range page recovery · `per_page` default 10 |
| Message detail      | loading (or instant from list cache — Constraint 4) · error + retry · not-found · ready: sender identity block, full `message` body (render as text, never `innerHTML`), status chip, `feedback` note, assignee, last-updated-by with the morph type resolved to a label (Constraint 7), IP address · "Update status" action gated on `contact-messages.update` · delete gated on `contact-messages.destroy` · **no reply thread** (Constraint 6) |
| Update-status modal | idle → submitting (disabled) → success (close, refetch row, toast from `updated-successfully`) → 422 (inline field errors) · status preselected to the current value (Constraint 10) · assignee picker fed from platform admins (Constraint 11) · optional transition-narrowing is advisory only |
| Delete confirm      | `ConfirmDialog` with permanent-deletion wording → submitting → success (remove row, refetch page, toast from `deleted-successfully`) → 404 (row already gone: refetch silently)                                                                                                              |
| Report list         | loading · error + retry · ready: **non-sortable** table, tenant name resolved client-side from the dropdown cache (Constraint 5) · same filter set as the main list · `per_page` default 15 · empty state                                                                                       |
| Export button       | `mode="sync"`: idle → downloading → saved (blob → object URL, revoked after save) · zero-rows `400` → info toast, no file · `429` → cooldown countdown, button disabled · **no polling, no job phases**                                                                                        |

## i18n and RTL

- All UI strings come from `public/i18n/{en,ar}.json`. Server copy already exists in
  `Modules/ContactMessage/lang/{en,ar}/app.php` under `contact-messages.*`
  (`contact-messages`, `contact-message`, `show`, `update`, `destroy`,
  `updated-successfully`, `deleted-successfully`, `not-found`, `status.*`) and `reports.*` /
  `export.*` — reuse those en/ar pairs rather than inventing copy.
- **`status_label` is genuinely localized here.** `ContactMessageStatus::label()` returns
  `__('contactmessage::app.contact-messages.status.{new,in_review,replied,closed}')`
  (`ContactMessageStatus.php:14-22`), resolved against `Accept-Language` set by the locale
  interceptor (`frontend-implementation-plan.md:408`). This is the **opposite** of
  `vendor-documents.md`'s English-only `label()` caveat. Even so, prefer the generated frontend
  enum + `status-chip` for chips so colour/label stay under frontend control
  (`frontend-implementation-plan.md:554`, `:1381`), and treat `status_label` as a fallback.
- `tenant_name` resolves through `astrotomic/laravel-translatable` — `Tenant::$translatedAttributes`
  includes `name` (`Modules/Tenant/App/Models/Tenant.php:48-51`) — so the tenant column follows the
  active locale automatically.
- The message body and the sender name are **user-generated content in an unknown language**: wrap
  them in an element with `dir="auto"` so an Arabic message renders correctly inside an English
  shell and vice versa. Email, phone and IP are LTR-by-nature — force `dir="ltr"` on those cells
  even in RTL layout.
- Export sheet headings are hardcoded English (`ContactMessageReportExport.php:18-38`) — do not
  promise a localized spreadsheet.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL and narrow-width (stacked-card
  table) presentation (`frontend-implementation-plan.md:1382`).

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (bound to the generated `ContactMessageStatus`),
`<app-tenant-select>` (`frontend-implementation-plan.md:448`, also used to resolve tenant names on
the report — Constraint 5), `entity-select` for the platform-admin assignee picker,
`confirm-dialog` for the hard delete, `not-found-state`, and
`<app-export-button mode="sync">` (`frontend-implementation-plan.md:599-600`). It does **not** use
`core/api/export-job.service.ts`, the import dialog, the presigned-upload flow, or any file uploader
— there are no uploads and no async jobs on this surface.

New shared concern introduced here: a **morph-type label pipe** mapping
`Modules\…\Admin` / `Modules\…\TenantAdmin` class strings to human labels (Constraint 7), reusable
by any other feature that surfaces a polymorphic actor.

## Verification

- `contact-messages-api.service.spec.ts` should assert: path and verb for all six calls against
  `admin-api.php:16-33` — in particular that `updateStatus` issues **`PATCH`** to
  `/contact-messages/{id}/update-status` (never `PUT`, never the bare resource path); that only
  `status`, `feedback`, `assigned_to_id` are ever sent in the body; that `status` is always present;
  that no request carries `X-Tenant-ID`; that `tenantId` is serialized as a query param and
  `dateRange` as a two-element array; that unsupported `sortBy` values are not sent; that
  `exportSync` issues a single `GET` with `responseType: 'blob'` and **no** polling; and that
  message-only `undefined` responses are treated as success for update-status and destroy.
- Export spec: a `400` JSON body inside a blob is detected via `Content-Type` and surfaced as a
  message instead of being saved; a `429` produces a cooldown state derived from `Retry-After` and
  not an error toast.
- List/detail component specs: the owning-tenant column is present and populated from `tenant_name`;
  the report table resolves `tenant_id` client-side and exposes no sort affordances; the status
  select is preselected to the row's current status; the assignee picker is sourced from platform
  admins; delete is behind a confirm dialog; every control is gated by a **generated** permission
  key; no reply UI exists.

## Known Limitations and Open Questions

- **The report Resource drops all four resolved names while still paying for the eager-loads**
  (Constraint 5). This is the clearest backend follow-up on this feature: adding `tenant_name` to
  `ContactMessageReportResource` would remove the need for client-side tenant resolution on that
  screen and satisfy the plan's owning-tenant rule directly.
- **`replies_count` is dead code** (`whenCounted` with no `withCount`) and the eager-loaded
  `replies` relation on `show` is loaded and discarded (Constraint 6) — a wasted query per detail
  request. If a reply thread is ever wanted in the admin UI, it needs new backend surface
  (serialization + at least a store endpoint); nothing can be built against the current contract.
- **`assigned_to_id` semantics are ambiguous** — validated against `admins`, related to `Admin`,
  but documented in the migration as tenant staff, with no FK to enforce either reading
  (Constraint 11). Confirm the intended assignee population with backend before shipping the picker.
- **No status state machine and no optimistic-concurrency token** (Constraint 10): a stale screen can
  reopen a closed message with no server-side objection and no conflict signal. Flag to backend if
  transition guarding or an `updated_at` precondition is desired.
- **`ContactMessageRepository::queryForExport()` bypasses `applyTenantPredicate()`** — it builds off
  `$this->model` directly (`ContactMessageRepository.php:23-47`) while `countForExport()` does apply
  it (`CustomBaseRepository.php:179-186`). On the admin guard both resolve to the same cross-tenant
  result (Stancl's scope is inert without initialized tenancy — see the comment at
  `CustomBaseRepository.php:317-319`), so there is **no client-visible difference today**; it is
  recorded here as a defence-in-depth inconsistency worth raising, not a frontend concern.
- **No bulk operations** — no bulk status change, bulk assign, or bulk delete exists. A triage queue
  over hundreds of messages will be one-row-at-a-time until backend adds them.
- **The export ignores the report's `per_page` and caps at a 1000-row chunk size**
  (`ContactMessageReportController.php:76` passes `1000` as `chunkSize`); that is a streaming chunk,
  not a row cap, but the filter set applied to the export is `request()->all()`
  (`ContactMessageReportController.php:76`), i.e. **unwhitelisted** — unknown keys are silently
  ignored by `eloquentfilter`, but it does mean the export honours exactly the same filters the
  report list does as long as the frontend sends the same query string. Always re-send the active
  filter set on the export request; it is not inferred server-side.
