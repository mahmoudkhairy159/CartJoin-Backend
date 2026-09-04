# Vendor Documents — Marketplace

## Implementation status

Implemented as a **vendor-scoped tab on the Vendor detail page**
(`src/app/features/vendor-documents/`). Upload and edit both run in
`VendorDocumentDialogComponent`; approve, reject and delete stay row actions.

**The write path is always multipart on create.** `path` is a `required|file` rule
(`mimes:pdf,jpg,jpeg,png,webp`, `max:15000` → 15,360,000 bytes), so unlike a vendor logo there is
no JSON branch. On update every rule is `sometimes`: attaching no replacement leaves the stored
file in place, and the request stays a plain JSON `PUT`. When a replacement *is* attached the
service sends `POST` + `_method=PUT`, because PHP does not populate `$_FILES` for a real `PUT`
body and the file would otherwise be dropped silently.

`status` is accepted on both write requests, but the dialog gates that control on
`vendor-documents.approve`: an operator who may upload but not review cannot self-approve through
the create form. Omitted on create, so the column default (`PENDING`) wins.

A `422` on `path` has no matching control — the file input is not a form control — so it is
aliased onto `type` and also surfaces in the dialog summary.

## Scope

Platform-admin management of vendor compliance/verification documents (trade license, tax
certificate, bank statement, identity document, other) — full CRUD plus an `/approve` and
`/reject` status action. Documents belong to a `Vendor` only; there is **no tenant dimension** on
this resource (no `tenant_id` column, no `X-Tenant-ID` header, no `tenant_vendors` coupling) even
though vendors themselves are approved per-tenant elsewhere (see `tenant-vendors.md`). The admin
guard is global, so a lookup here is not vendor-scoped and never depends on which tenant workspace
is active.

Users: platform operators holding `vendor-documents.*` permissions. Referenced in the
implementation plan at §3.3 (Marketplace) and §10 ("Vendor Documents — 7 [endpoints] — CRUD,
`/approve`, `/reject` (multipart `path`)" — `frontend-implementation-plan.md:909`).

Source: `Modules/Vendor/App/Http/Controllers/Admin/VendorDocumentController.php`,
`Modules/Vendor/App/Http/Requests/Admin/VendorDocument/`,
`Modules/Vendor/App/resources/Admin/VendorDocument/`, `Modules/Vendor/App/Services/VendorDocumentService.php`,
`Modules/Vendor/App/Repositories/VendorDocumentRepository.php`,
`Modules/Vendor/App/Models/VendorDocument.php`, `Modules/Vendor/App/Enums/{VendorDocumentType,VendorDocumentStatus}.php`,
`Modules/Vendor/App/Filters/VendorDocumentFilter.php`, `Modules/Vendor/config/acl.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Vendor/routes/admin-api.php:51-59` · Middleware: `VendorDocumentController.php:36-42`

| Operation      | Method | Path                          | Permission middleware      | Frontend method       |
| -------------- | ------ | ------------------------------ | --------------------------- | ---------------------- |
| List documents | `GET`  | `/vendor-documents`            | `vendor-documents.show`     | `list(query)`           |
| Show document  | `GET`  | `/vendor-documents/{id}`       | `vendor-documents.show`     | `show(id)`              |
| Create document| `POST` | `/vendor-documents`            | `vendor-documents.create`   | `create(payload)`       |
| Update document| `PUT`  | `/vendor-documents/{id}`       | `vendor-documents.update`   | `update(id, payload)`   |
| Delete document| `DELETE` | `/vendor-documents/{id}`     | `vendor-documents.destroy`  | `destroy(id)`           |
| Approve        | `POST` | `/vendor-documents/{id}/approve` | `vendor-documents.approve` | `approve(id)`         |
| Reject         | `POST` | `/vendor-documents/{id}/reject`  | `vendor-documents.reject`  | `reject(id)`           |

- **`update` is declared `PUT`, with no `POST` alternative in the route file** (unlike `admins`,
  which adds a `POST` + `_method=PUT` fallback for multipart). See Constraint 1 below for how the
  frontend must still send multipart on a `PUT`-only route when replacing the file.
- Approve/reject take no path/query parameters beyond `{id}` but **do require a JSON body** — see
  Constraint 2, this is the one surprising part of the contract.
- No list-dropdown, no export, no import for this resource.

## Screens

Sidebar group **Marketplace → Vendor Documents**; group/entry hidden when `vendor-documents.show`
is not permitted. Routes lazy-loaded; guard failure redirects to `/forbidden`, never ends the
session (same convention as `admins.md`/`roles.md`).

| Route                       | Screen      | Route permission          | Other guards           |
| ---------------------------- | ----------- | -------------------------- | ----------------------- |
| `/vendor-documents`          | List        | `vendor-documents.show`    | —                        |
| `/vendor-documents/new`      | Create form | `vendor-documents.create`  | `unsavedChangesGuard`    |
| `/vendor-documents/:id`      | Detail      | `vendor-documents.show`    | —                        |
| `/vendor-documents/:id/edit` | Edit form   | `vendor-documents.update`  | `unsavedChangesGuard`    |

The detail screen is the natural home for the approve/reject actions and the document preview
(image/PDF), gated independently by `vendor-documents.approve` / `vendor-documents.reject`.

## Models

`VendorDocument` (list + detail share one shape — the Resource does not differentiate, see
Constraint 5), `VendorDocumentCreatePayload` / `VendorDocumentUpdatePayload` (writes),
`VendorDocumentListQuery` (filters). `type` reads as the generated int enum `VendorDocumentType`
(1 trade_license / 2 tax_certificate / 3 bank_statement / 4 identity_document / 5 other); `status`
reads as `VendorDocumentStatus` (1 pending / 2 approved / 3 rejected). Both are always present
(`status` defaults to `pending` at the DB level — `2026_06_20_040700_create_vendor_documents_table.php:22`).

## Payload and Response Shapes

### Write transport — always multipart-capable, no JSON/multipart branch

Unlike `admins` (which branches transport based on whether a file is attached), every
create/update here is a file-bearing form: `path` is **required** on create and **optional** on
update. The frontend always POSTs/PUTs `multipart/form-data` for this resource rather than
switching between JSON and multipart, because the only two writable fields besides `path`
(`vendor_id`, `type`, `status`) are cheap to also serialize as form fields — there is no
JSON-only code path documented or exercised for this resource.

```jsonc
// POST /vendor-documents  (multipart/form-data)
{
  "vendor_id": 42,
  "type": 1,                 // VendorDocumentType int
  "path": <File>,            // required, appended as a file part
  "status": 1                // optional; server defaults to pending (1) when omitted
}
```

```jsonc
// PUT /vendor-documents/{id}  (multipart/form-data — see Constraint 1)
{
  "vendor_id": 42,           // optional — only supplied fields are persisted
  "type": 2,
  "path": <File>,            // optional; old file is deleted only after the new row commits
  "status": 2
}
```

### List query and response

Query: `page`, `per_page` (default 10) plus the filters the backend `VendorDocumentFilter`
whitelist actually implements: `vendorId` (exact `vendor_id` match), `type` (exact `type` match),
`status` (exact `status` match). See Constraint 4 for the `search` filter, which the controller
whitelists but the filter class does not implement.

List/detail row (`GET /vendor-documents` → `Paginated<VendorDocument>`, `VendorDocumentResource`):

```jsonc
{
  "id": 7,
  "vendor_id": 42,
  "type": 1,
  "status": 1,
  "path": "vendor-documents/abc123.pdf",   // raw storage key — do not render directly
  "url": "https://…s3…?X-Amz-Signature=…", // temporary signed URL, see Constraint 6
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z",
  "vendor": { "id": 42, "name": "Acme Trading", "slug": "acme-trading" } // only when eager-loaded
}
```

`vendor` is present on both list and show — the controller eager-loads `vendor.translations` in
both `indexWith()` and `showWith()` (`VendorDocumentController.php:65-74`), so the vendor name
column never needs a second request.

## Validation Rules

Mirrors `StoreVendorDocumentRequest` / `UpdateVendorDocumentRequest`
(`Modules/Vendor/App/Http/Requests/Admin/VendorDocument/`).

| Field       | Create                                          | Update                                          | Notes |
| ----------- | ------------------------------------------------ | ------------------------------------------------ | ----- |
| `vendor_id` | required, `exists:vendors,id`                     | optional (`sometimes`), `exists:vendors,id`       | picker sourced from an existing vendor list/dropdown endpoint |
| `type`      | required, integer, `Rule::in(VendorDocumentType::getValues())` (1–5) | optional, same rule | select bound to the int enum |
| `path`      | required, `file`, `mimes:pdf,jpg,jpeg,png,webp`, `max:15000` KB (≈ 15,360,000 bytes ≈ **15 MB**) | optional, same rule | see Constraint 7 — this is **not** the presigned-upload 5 MB limit |
| `status`    | optional (`nullable`), integer, `Rule::in(VendorDocumentStatus::getValues())` (1–3) | optional, same rule | create form may pre-set a status other than pending; not exposed by default in the plan's scope, keep hidden unless a concrete use case needs it |

Approve/reject body (`UpdateVendorDocumentStatusRequest`): `status` required, integer,
`Rule::in([VendorDocumentStatus::APPROVED->value, VendorDocumentStatus::REJECTED->value])` — i.e.
only `2` or `3` pass, **regardless of which endpoint is called** (see Constraint 2).

## Verified Contract Constraints

1. **The update route is `PUT`-only with no `POST` + `_method` spoof fallback**
   (`admin-api.php:55`). Because `path` is a file field, the frontend must still send
   `multipart/form-data` on that `PUT` request. PHP does populate `$_FILES` correctly for
   multipart `PUT` requests submitted this way as long as the client's HTTP layer performs a true
   multipart `PUT` (not a `POST`+spoof); confirm the Angular `HttpClient`/`FormData` transport used
   for this route actually issues `PUT` with a multipart body rather than assuming the `admins`
   POST-spoof pattern is required here — it is not declared in the route file and would 405.
2. **Approve/reject validate a `status` body field that the controller never applies.**
   `UpdateVendorDocumentStatusRequest` requires `status` ∈ `{2 (approved), 3 (rejected)}`
   (`UpdateVendorDocumentStatusRequest.php:20-23`), but
   `VendorDocumentController::approve()`/`reject()` call
   `$this->vendorDocumentService->approve($id)` / `reject($id)` with **no arguments derived from
   the request body** (`VendorDocumentController.php:121-149`); the service hardcodes the target
   status per method (`VendorDocumentService.php:185-198`, `setStatus()`). **The endpoint you call
   determines the outcome, not the `status` value you send** — but a request with a missing or
   out-of-range `status` still 422s. The frontend must always send a `status` field matching the
   endpoint semantics (`{"status": 2}` to `/approve`, `{"status": 3}` to `/reject`) purely to pass
   validation; do not attempt to reuse a single "set status" call with a variable body against
   both endpoints, and do not read the response for a status echo — there is none (message-only,
   see Constraint 3).
3. **Writes are message-only**, same convention as `admins`/`roles`: create/update/delete/
   approve/reject return an envelope with no `data`
   (`handleStore`/`handleUpdate`/`handleDestroy` in `BaseController.php:211-248`; approve/reject
   call `messageResponse()` directly, `VendorDocumentController.php:126-145`). Treat `undefined` as
   success; never read a returned id or status.
4. **`search` is accepted by the controller's filter whitelist but is a no-op.**
   `indexFilters()` returns `request()->only(['search', 'vendorId', 'type', 'status'])`
   (`VendorDocumentController.php:60-63`), but `VendorDocumentFilter` only implements `vendorId()`,
   `type()`, `status()`, and `dateRange()` (`VendorDocumentFilter.php`) — there is **no `search()`
   method**. `tucker-eric/eloquentfilter` silently ignores a filter key with no matching method, so
   a `search` query param is accepted, produces no 422, and **filters nothing**. Do not build a
   free-text search box against this endpoint; it will appear to work (no error) while silently
   returning the full unfiltered list. `dateRange` is implemented server-side (`whereBetween` on
   `created_at`, expects a two-element array) but is not whitelisted by the controller at all —
   sending it does nothing either, because it is dropped before reaching `filter()`.
5. **List and detail share one Resource shape.** `VendorDocumentResource` is reused for both index
   and show (`VendorDocumentController.php:50-53`) with no `Base…Resource`/`…Resource` split
   pattern the way `admins`/`roles` use one; there is no field present on show and absent on list.
6. **`url` is a temporary signed S3 URL, not a stable link.** `VendorDocument::getUrlAttribute()`
   calls `getFileUrl()` with the trait default of `expirationDays = 6`
   (`VendorDocument.php:45-48`, `UploadFileTrait.php:49-65`). Do not cache or persist this URL
   client-side beyond the current screen session; re-fetch the entity (or re-request show) to get
   a fresh link once it may have expired. A failed URL generation resolves to `null` rather than
   throwing (`UploadFileTrait.php:60-64`) — render a "preview unavailable" state, not an error, in
   that case.
7. **File upload is direct multipart, not the presigned-upload flow (§6.6).** `VendorDocumentService`
   uploads via `$this->uploadFile(request()->file('path'), VendorDocument::FILES_DIRECTORY)`
   (`VendorDocumentService.php:51-56`, `:115-121`) — a direct `Storage::disk('s3')->put()`
   (`UploadFileTrait.php:15-22`), the same style as the `admins` avatar field. It does **not** call
   `resolveUploadedOrPresignedFile()` and never touches `POST /v1/presigned-upload` or
   `PresignedUploadConstants`. The plan's §6.6 5 MB / 10-file / 10-minute-expiry limits **do not
   apply here** — this module declares its own limit: `max:15000` KB ≈ **15 MB** per file
   (`StoreVendorDocumentRequest.php:25`, `UpdateVendorDocumentRequest.php:23`), allowed mimes
   `pdf,jpg,jpeg,png,webp` (no `gif`/`svg+xml`/office formats, unlike the presigned-upload allowed
   set). Use the shared `image-upload`/file-uploader component in **direct multipart mode**, not
   its presigned variant, and enforce the 15 MB / 5-mime whitelist client-side before submit.
8. **Uploads are transactional with orphan cleanup (DATA-002).** Create rolls back and deletes the
   just-uploaded S3 object if the DB transaction throws (`VendorDocumentService.php:45-74`).
   Update uploads the replacement first, commits the row, and only then deletes the old file via
   `DB::afterCommit()` (`:102-143`) — if the transaction fails after a new file was uploaded, the
   new file is deleted and the old one is left untouched. Delete removes the DB row first, then the
   S3 object via `DB::afterCommit()` (`:155-178`). None of this is client-visible directly, but it
   means a failed save never leaves the visible document pointing at a missing file, and the
   frontend should not attempt any client-side rollback/cleanup of its own.
9. **`vendor_id` is validated against `exists:vendors,id` only — no vendor-status or
   tenant-approval check.** Any vendor id that exists can receive a document from this admin
   surface regardless of that vendor's approval state with any tenant; this is intentionally
   decoupled from `tenant-vendors` state (Scope).
10. **No `X-Tenant-ID`, no `tenant_id` anywhere in the model, request, or response.** Confirmed via
    the migration (`2026_06_20_040700_create_vendor_documents_table.php`, no `tenant_id` column)
    and `CustomBaseRepository::applyTenantPredicate()`, which no-ops for any model that does not
    use the `BelongsToCurrentTenant` trait (`VendorDocument` does not) — platform-scoped, like
    `admins`/`roles`.
11. **Gating is UX only.** Every mutating/preview control sits behind `*appHasPermission` with
    generated keys (`vendor-documents.show|create|update|destroy|approve|reject`
    (`Modules/Vendor/config/acl.php:76-105`)); the server re-checks via the constructor's
    per-action `permission:` middleware (`VendorDocumentController.php:36-42`).

## Error Handling

| Status | Where it occurs                                    | Rendering                                                                                     |
| ------ | ---------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `422`  | create/update validation; approve/reject `status` out of range or missing | Field-level mapping (`vendor_id`, `type`, `path`, `status`); on approve/reject, since the body has one field, map the error onto a hidden control or surface as an inline summary — see Constraint 2 |
| `404`  | unknown id on show/update/delete/approve/reject      | `handleNotFoundException` maps `ModelNotFoundException` or a "not found" message to 404 (`BaseController.php:321-336`) — not-found state or toast, never a logout |
| `403`  | permission denied at the route middleware            | Standard forbidden handling — redirect to `/forbidden`, never ends the session                  |
| `413`/upload rejection | file exceeds 15 MB or wrong mime               | Preflight-reject client-side before the request; if it reaches the server, surface the 422 `path` message |

Never happens here: a domain-specific approve/reject 400 (no "already approved"/"already rejected"
state machine — see Known Limitations); tenant-side refusals (no tenant coupling); a returned id
or status after any mutating call (message-only, Constraint 3).

## Screen States

| Screen                | States                                                                                                                                                                                                                     |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Document list          | loading · error + retry · ready: table (vendor name, type chip, status chip, `created_at`, actions) · filtered by `vendorId`/`type`/`status` only — no free-text search control (Constraint 4) · plain empty (→ create when permitted) · out-of-range page recovery |
| Document form          | loading (edit) · error + retry · not-found (bad id) · ready: vendor picker, type select, status select (create-only, optional), file input with local mime/size preflight · unsaved-changes confirm                        |
| Document detail        | loading · error + retry · not-found · ready: identity/type/status summary, embedded preview (PDF viewer for `mimes` pdf, image `<img>` for jpg/jpeg/png/webp) built from the current `url`, approve/reject buttons gated independently and hidden once status is no longer `pending` (client-side courtesy only — see Known Limitations) |
| Approve/reject action  | idle → submitting (disabled button, no body editing exposed to the operator — the fixed `status` value is sent programmatically) → success (refetch, toast) → failure (inline/toast per Error Handling)                  |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json`; server copy already exists for this feature in
  `Modules/Vendor/lang/{en,ar}/app.php` under `admin.vendor_documents.*`
  (`show`, `create`, `update`, `destroy`, `approve`, `reject`, `created-successfully`,
  `updated-successfully`, `deleted-successfully`, `approved-successfully`,
  `rejected-successfully`, `not-found`) — reuse these keys' English/Arabic pairs for consistent
  copy rather than inventing new strings.
- Type/status enum labels: the backend enums' `label()` methods return **English-only** strings
  (`VendorDocumentType.php:68-77`, `VendorDocumentStatus.php:66-73`) — same caveat as `roles.md`'s
  `RolePermissionType`: do not render these server-side labels directly in the Arabic UI; map the
  int values through the frontend's own i18n dictionary.
- The PDF/image preview has no bidi concerns, but the surrounding metadata (vendor name via
  `translatable`) should render per the active locale like any other translated entity name
  elsewhere in the app.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL, and narrow-width (stacked-card
  table) presentation consistent with `admins.md`/`roles.md`.

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select` (for the vendor picker, sourced from an
existing vendor dropdown/list endpoint), `not-found-state` (introduced by `roles.md`). Uses the
shared file-uploader component (`shared/components/image-upload` per §6.6's directory listing) in
its **direct multipart** mode — the same code path the `admins` avatar field uses — not the
presigned-upload mode, per Constraint 7. Needs a **document-viewer** concern not yet exercised by
`admins`/`roles`: render a `pdf` mime as an embedded PDF viewer (or a "view/download" link if no
in-app PDF viewer exists yet) and `jpg/jpeg/png/webp` as an `<img>` thumbnail with a
click-to-enlarge affordance, sourced from the response's `url` field (Constraint 6) and refreshed
on re-fetch rather than cached.

## Verification

- `vendor-documents-api.service.spec.ts` (recommended, not yet observed in the repo) should assert:
  path and verb for every method against `admin-api.php:51-59`; create/update always serialize as
  `FormData` regardless of whether a file changed; update issues a true multipart `PUT` (no
  `_method` spoof, per Constraint 1); approve/reject POST a fixed `{status: 2}` / `{status: 3}`
  body respectively; `search` is never sent as a filter (or, if sent, is documented as a no-op);
  message-only `undefined` responses are treated as success for all six mutating calls.
- Form/detail component specs should cover: 15 MB / mime preflight rejection before any request;
  the vendor picker's `exists:vendors,id` 422 mapping onto `vendor_id`; approve/reject buttons
  hidden once `status !== pending` (courtesy UX, not enforced by the API); preview graceful
  degradation when `url` is `null` (Constraint 6).

## Known Limitations and Open Questions

- **No status state-machine enforcement server-side.** Unlike `tenant-vendors` (which validates
  transitions and can 400/422 on an invalid one), approving an already-approved or already-rejected
  document is not rejected by `VendorDocumentService::setStatus()` — it just re-writes the same or
  a different status value with no guard (`VendorDocumentService.php:240-251`). The UI's
  hide-once-non-pending behavior is a courtesy only; a stale screen (e.g. two admins reviewing the
  same document) can still resubmit and silently flip an already-decided document. Flag to backend
  if idempotent-transition guarding is desired later.
- **`search` filter is dead code end-to-end** (Constraint 4) — either the controller's whitelist or
  the filter class needs a fix before a search box can be built against this endpoint; document as
  a backend follow-up rather than working around it client-side.
- **No export/import, no dropdown endpoint** for this resource, unlike `admins`. If bulk review
  tooling is needed later, it does not exist yet on this contract.
- **`status` is writable on create** (`nullable` in `StoreVendorDocumentRequest`) — the plan does
  not call for exposing this in the create form (documents should start `pending` by default), and
  this doc recommends keeping it hidden unless a concrete operational need (e.g. an admin
  self-uploading a pre-approved reference document) is confirmed with product.
- **Approve/reject's validated-but-unused `status` body (Constraint 2)** is the most surprising
  part of this contract; a future backend refactor that starts reading `$request->validated()` in
  those actions instead of hardcoding the target status would be a silent behavior change (still
  passes the same 422 contract) — no compensating control exists client-side, this is flagged here
  for future contract-change awareness only.
