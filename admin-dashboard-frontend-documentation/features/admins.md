# Admins — Administration

## Scope

Platform-administrator management for the `admin-api` guard: the actors who hold the roles the
Roles feature defines. Screens cover list, create, edit, detail, the three active-status actions,
and the async export/import workflow. Users are platform operators holding `admins.*`
permissions. Administrators are platform-scoped: no request carries `X-Tenant-ID` and no payload
carries a tenant identifier.

Specs: `specs/002-administration-roles-admins/` (spec.md, plan.md, research.md,
contracts/admins-api.md). Source: `src/app/features/admins/` plus the shared export/import
machinery in `core/api/export-job.service.ts` and `shared/components/{export-button,import-dialog}`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Admin/routes/admin-api.php:41-58` · Middleware: `AdminController.php:35-43`

| Operation                | Method              | Path                                  | Permission middleware | Frontend method                            |
| ------------------------ | ------------------- | ------------------------------------- | --------------------- | ------------------------------------------ |
| List admins              | `GET`               | `/admins`                             | `admins.show`         | `list(query)`                              |
| Admin dropdown           | `GET`               | `/admins/list-dropdown`               | auth only             | `listDropdown(search?)`                    |
| Show admin               | `GET`               | `/admins/{id}`                        | `admins.show`         | `show(id)`                                 |
| Create admin             | `POST`              | `/admins`                             | `admins.create`       | `create(payload)`                          |
| Update admin             | `PUT` or `POST`+spoof | `/admins/{id}`                      | `admins.update`       | `update(id, payload)`                      |
| Delete admin             | `DELETE`            | `/admins/{id}`                        | `admins.destroy`      | `destroy(id)`                              |
| Deactivate               | `POST`              | `/admins/{id}/deactivate`             | `admins.deactivate`   | `deactivate(id)`                           |
| Reactivate               | `POST`              | `/admins/{id}/reactivate`             | `admins.reactivate`   | `reactivate(id)`                           |
| Toggle active status     | `POST`              | `/admins/{id}/toggle-status`          | **`admins.update`**   | `toggleStatus(id)`                         |
| Start export             | `POST`              | `/admins/export`                      | `admins.export`       | `startExport(filters)`                     |
| Export status            | `GET`               | `/admins/export/{job}/status`         | `admins.export`       | `exportStatus(jobId)`                      |
| Export download          | `GET`               | `/admins/export/{job}/download`       | `admins.export`       | `downloadExport(jobId)` (blob)             |
| Import                   | `POST`              | `/admins/import`                      | `admins.import`       | `startImport(payload)`                     |
| Import validation        | `POST`              | `/admins/import/validate`             | `admins.import`       | `startImportValidation(payload)`           |
| Import validation status | `GET`               | `/admins/import/validate/{job}/status` | `admins.import`      | `importValidationStatus(jobId)`            |

- **There is no `admins.toggle` permission key.** `toggle-status` is gated by `admins.update`
  (`AdminController.php:38`). Never invent a key.
- **`toggle-status` must never back the deactivate button.** It flips `1 ⇄ 0` — not idempotent —
  so a double-click on a deactivate control would reactivate the administrator (backend BUG-002).
  It backs a separate labelled switch only.
- `/admins/list-dropdown` has no screen consumer in this feature; implemented for blueprint
  completeness and covered by tests.

## Screens

Sidebar group **Administration → Admins**; group hidden when neither roles nor admins view is
permitted. All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the
session.

| Route              | Screen      | Route permission | Other guards          |
| ------------------ | ----------- | ---------------- | --------------------- |
| `/admins`          | Admin list  | `admins.show`    | —                     |
| `/admins/new`      | Create form | `admins.create`  | `unsavedChangesGuard` |
| `/admins/:id`      | Detail      | `admins.show`    | —                     |
| `/admins/:id/edit` | Edit form   | `admins.update`  | `unsavedChangesGuard` |

## Models

`Administrator` (detail: adds `birth_date`, `login_attempts`, `last_failed_login_at`,
`last_login_at`), `AdministratorListItem` (list row — a `Pick` that deliberately omits those four
fields, see D-1 below), `AdminCreatePayload` / `AdminUpdatePayload` / `ImportAdminsPayload`
(writes), `AdminListQuery` (filters), and the job models `ExportJobDispatch`,
`ExportJobStatusResponse`, `ImportDispatch`, `ImportPreviewDispatch`, `ExportJobStatus`,
`ExportJobPhase` (`domain/models/`). The list row embeds a full `Role` object, so no extra request
is needed to render the role column.

## Payload and Response Shapes

### Write transport — the multipart exception

| Scenario              | Request                                        | Body                | Why                                                                                                                                            |
| --------------------- | ---------------------------------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Create, no image      | `POST /admins`                                 | JSON                | Default transport                                                                                                                              |
| Create, with image    | `POST /admins`                                 | `multipart/form-data` (`image` appended) | Only multipart carries files                                                                                                    |
| Update, no image      | `PUT /admins/{id}`                             | JSON                | The route's declared verb                                                                                                                      |
| Update, with image    | `POST /admins/{id}` + `_method=PUT` in the form data | `multipart/form-data` | **PHP does not populate `$_FILES` for a `PUT` body**, so `request()->hasFile('image')` would be false and the avatar would be **silently dropped** while every other field saved — a success toast with missing data. Laravel's `_method` spoofing routes the POST to the PUT action with multipart parsing intact. |

`AdminsApiService.update()` picks the transport explicitly via
`CrudApiService.updateMultipart()` (`core/api/crud-api.service.ts:38`), which sets `_method=PUT`.
The transport difference is visible at the call site on purpose. Multipart casts values to
strings; the backend's `in:1,0` and `exists` rules accept `"1"`/`"3"`, so nothing else changes.

### Create payload (JSON form)

```jsonc
{
  "name": "Operations Lead",
  "username": "ops_lead",            // OMITTED entirely when blank — the server generates one
  "email": "ops@platform.com",
  "phone": "+201234567890",
  "birth_date": "1990-04-02",        // optional, null when blank
  "is_active": 1,                    // required, numeric 0|1
  "blocked": 0,                      // required, numeric 0|1
  "role_id": 3,
  "password": "Str0ng!Pass",
  "password_confirmation": "Str0ng!Pass"
}
```

`image` is appended as a `FormData` entry (field name exactly `image`) only when a file was
chosen. On update: **`username` is never sent** (stripped by `toUpdateRequestPayload`, and the
edit form does not render the field), and `password`/`password_confirmation` are **omitted
entirely** when both are blank so the password is left unchanged.

### List query and response

Query: `page`, `per_page` (snake_case, default 10) plus exactly the four filters the backend
`AdminsFilter` whitelists (camelCase): `search` (name/username/phone/email/role.name LIKE),
`isActive` (`1`|`0`), `roleId` (number), `blocked` (`1`|`0`). The mixed casing is real — do not
"tidy" it. `isActive`/`blocked` are numeric `1`/`0`, never `true`/`false` (they hit a bare
`where()`). **There is no sort parameter** (OPEN-1). Empty filters are omitted from the query
string; a `0` filter is preserved.

List row (`Paginated<AdministratorListItem>`): `id`, `email`, `username`, `phone`, `name`,
`is_active`, `blocked`, `image_url`, `created_at`, `updated_at`, nested `role`.

> **`last_login_at` is not in the list response.** `BaseAdminResource` omits `last_login_at`,
> `birth_date`, `login_attempts`, and `last_failed_login_at`; only `AdminResource` (detail)
> includes them. The list therefore shows `created_at` in that slot and last sign-in lives on the
> detail screen. Adding it to the list requires a backend Resource change — plan.md **D-1**.

### Export / import job payloads

Dispatch (`202`): `{ job_id, status: "QUEUED", estimated_count }` — `status` is the **enum NAME
string** (`"QUEUED" | "PROCESSING" | "COMPLETED" | "FAILED" | "EXPIRED"`), not the int backing.
The generated `AdminExportJobStatus` enum is int-backed and **cannot parse these**; the frontend
declares a string-literal union and rejects anything else (contract C4). Status responses add
`requested_at`, `completed_at`, and — per state — `expires_at` + `row_count` (COMPLETED), `error`
(FAILED), or `preview` (import validation COMPLETED). Import dispatch returns
`{ job_id, file_name, file_size }` with **no status route** — see Constraints.

## Validation Rules

Mirrors `StoreAdminRequest` / `UpdateAdminRequest`; client validators live in
`shared/validators/admin-auth.validators.ts` and run before any request.

| Field                   | Create                          | Update                           | Client check                                            |
| ----------------------- | ------------------------------- | -------------------------------- | ------------------------------------------------------- |
| `name`                  | required, 6–256                 | required, 6–256                  | `adminNameValidators()`                                 |
| `username`              | optional; omitted → server generates | **never sent**              | create only: optional, 6–256 when present               |
| `email`                 | required, valid, unique         | required, unique ignoring self   | `adminEmailValidators()`                                |
| `phone`                 | required, `^\+\d{10,15}$`, unique | required, unique ignoring self | `phoneE164Validator()`                                  |
| `birth_date`            | optional, date before today     | same                             | **none client-side** — the date input has no `min` and no validator; the backend rejects future dates with a 422 that maps onto the field (see Known Limitations) |
| `is_active`             | required, `1`\|`0` (numeric)    | required                         | required + select bound to `0`\|`1`                     |
| `blocked`               | required, `1`\|`0`              | required                         | required + select (exposed explicitly because the backend requires it — A-007) |
| `role_id`               | required, exists                | required                         | required; picker from `GET /roles/list-dropdown`        |
| `password`              | required, 8–256, ≥1 lower + upper + digit + special | optional pair; both omitted when blank | `adminPasswordValidators()` / conditional optional variant |
| `password_confirmation` | required, must match            | optional, must match             | cross-field validator, re-validated when either changes  |
| `image`                 | optional file; jpeg/png/jpg/svg; max `5000` **KB** = 5,120,000 bytes | same | `validateAdminAvatar()` before upload — Laravel's `max:` on files is kilobytes, not MiB |

Import file: extension `xlsx`/`xls`/`csv`, max `10240` KB = 10,485,760 bytes; `chunk_size`
optional integer 10–1000 (default 500); `override` sent as `1`/`0` (default true). All enforced
in the dialog before upload and re-checked in the service before dispatch.

## Verified Contract Constraints

1. **Update transport is conditional** — JSON `PUT` normally; `POST` + `_method=PUT` multipart
   only when an image is attached. See the transport table for the silent-drop failure this avoids.
2. **`username` is never sent on update** and is omitted (not `''`/`null`) on create when blank,
   so the server generates one. `UpdateAdminRequest` has no `username` rule; sending it would be
   silently discarded anyway.
3. **The list serializer omits sign-in fields** (D-1) — `last_login_at`, `birth_date`,
   `login_attempts`, `last_failed_login_at` exist only on detail.
4. **Filters are exactly `search`, `isActive`, `roleId`, `blocked`** — camelCase filters beside a
   snake_case `per_page`; booleans are numeric `1|0`; no sort parameter exists (OPEN-1).
5. **Status actions are three distinct endpoints** (`POST`, no body, message-only). `deactivate`
   and `reactivate` are idempotent with separate permissions (`admins.deactivate`,
   `admins.reactivate`); `toggle-status` is **not** idempotent, is gated by `admins.update`
   (there is no `admins.toggle` key), and must never back the deactivate button (BUG-002).
6. **"Changed" vs "already in that state" is not observable.** The backend signals it only in the
   response `message`, which `ApiClient.unwrap` discards; both are 200 with no `data`. After any
   status action the UI refetches and shows the resulting state. Do not parse message strings —
   it breaks under Arabic locale.
7. **Job status is the enum NAME string** — the int-backed generated enum cannot parse it (C4).
   The service parser accepts `"COMPLETED"` and rejects `3`.
8. **An export matching zero admins is a `400`** with `no_admins_found` and **no job** — surface
   the message, start no polling.
9. **The real import is fire-and-forget.** `POST /admins/import` returns a job id but there is no
   import status route (only `import/validate/{job}/status` exists; no pollable job row is
   created). The dialog confirms dispatch and tells the operator it continues in the background;
   polling would spin against a 404 forever.
10. **Polling contract:** 3 s interval, immediate first poll, stops on any terminal status
    (`COMPLETED`/`FAILED`/`EXPIRED`), caps at 40 polls (~2 min → timeout phase with manual
    re-check), tears down on destroy. Declared in `core/api/export-job.service.ts`.
11. **Expiry arrives two ways** — an explicit `"EXPIRED"` status, or a `success: false` error
    envelope for a completed job past `expires_at`. Both render the expired phase, which offers
    **re-run and never a download link**. A failed download (missing, unowned, unfinished,
    expired) also falls back to the expired treatment rather than retrying a dead link.
12. **Writes are message-only.** Create/update/delete/status actions return no `data`; an
    `undefined` result **is** success and no returned id may be read. Success toasts use local
    i18n copy; failure messages come from the server via `mapHttpError`.
13. **The role picker uses `GET /roles/list-dropdown`** (`per_page=100`, server-side `search`),
    not `GET /roles` — the dropdown route is auth-only, so an operator with `admins.create` but
    not `roles.show` can still pick a role.
14. **No `X-Tenant-ID`, no `tenant_id`** — platform-scoped.
15. **Gating is UX only.** Every control is behind `*appHasPermission` with generated keys; the
    server re-checks.

## Error Handling

| Status | Where it occurs                          | Rendering                                                                                     |
| ------ | ---------------------------------------- | --------------------------------------------------------------------------------------------- |
| `422`  | create/update validation                 | Field-level mapping (`name`, `username`, `email`, `phone`, `birth_date`, `is_active`, `blocked`, `role_id`, `password`); unique email/phone land on their own field; unmapped keys (e.g. `image`) become the inline summary |
| `403`  | privilege refusals — `cannot-assign-privileged-role`, `cannot-assign-role-beyond-grant`, `cannot-mutate-privileged-admin`, `cannot-mutate-more-privileged-admin`, `cannot-change-own-security-fields`, `cannot-disable-last-privileged-admin`, `cannot-delete-self`, `cannot-change-own-status` | Forms set `SKIP_FORBIDDEN_TOAST` and render the server's localized message inline without clearing input; list/detail actions toast it. **Never signs out** |
| `404`  | unknown id (show/update/delete), another operator's export job | Not-found state or toast; never a logout. Job ownership (`findOwnedExportJob`) presents as not-found, not permission |
| `400`  | role-side refusals (see roles.md); empty export (`no_admins_found`) | Message shown; for export, no polling starts |
| `429`  | throttled requests                        | Cooldown with retry affordance — forms via the submit cooldown, export/import via the cooldown message key |

Never happens here: a 403/404 ending the session (only 401 triggers renewal), the toggle switch
wired to `deactivate`, an optimistic row removal after a refused delete (the list only refetches
on confirmed success), or a download link offered for an expired job.

Self-modification rules (changing own role/active/blocked, deleting self) are **not replicated
client-side** — they depend on server-only grant state; the form submits and renders the refusal
(FR-005, A-008).

## Screen States

| Screen      | States                                                                                                                                                                                                                                                                                                                                          |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Admin list  | loading · error + retry · ready: table (identity cell = avatar/initials + name + username, email, phone, role, active chip, blocked chip, `created_at`, actions) · filtered-empty (any of the four filters active → clear filters) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: export + import + create, each independently gated |
| Admin form  | loading (edit) · error + retry · not-found (bad id) · ready: avatar picker with preflight validation, mode-aware fields (username create-only, password optional on edit), inline summary + field errors · unsaved-changes confirm (dirty form or a chosen avatar file)                                                                           |
| Admin detail | loading · error + retry · not-found · ready: Tagus member-profile composition — full-width identity card (border-bottom h5 header, `user-info` avatar/name/username, active + blocked chips, permission-gated actions and status toggle), then a 5/7 grid with a personal-information list card (email/phone/role/`birth_date`/`created_at`/`updated_at` — `tagus-dl` rows; status lives in the identity chips) and a sign-in history card rendered as an mp-activity-timeline (icon-led rows for `last_login_at`, `login_attempts`, `last_failed_login_at`) — the only place sign-in data appears (D-1). Audit actors (`created_by`/`updated_by`) are not rendered: the backend's `showWith()` eager-loads only `role`, so they never arrive |
| Export button | phases: `starting` → `polling` (status label) → `ready` (download) · `failed` (server message + retry; 429 → cooldown copy) · `expired` (message + re-run, no download) · `timeout` (manual re-check resumes polling)                                                                                                                           |
| Import dialog | file rejected locally before any request (extension/size) · validation job phases as above · preview rendered defensively as labelled key/value rows · import dispatch confirmation ("processing in the background") · dispatch failure surfaced                                                                                             |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`admins`, `export`, `filters`, `table`,
  `paginator`, `validation` trees); job status labels map through `export.status.*` keys.
- Phone numbers are strictly LTR; without isolation the bidi algorithm moves the leading `+` to
  the end in RTL, so both list and detail wrap them in `<bdi dir="ltr">`.
- `birth_date` is a date-only ISO string (UTC midnight); the detail pipe pins the `UTC` timezone
  so the calendar day never shifts for local time.
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (the data table becomes stacked cards under 768 px).

## Shared Building Blocks

Consumes the blocks introduced with roles.md (`data-table`, `filter-bar`, `entity-select`,
`not-found-state`) and adds the async-job machinery: `core/api/export-job.service.ts`
(start-and-poll state machine with the 3 s / 40-poll / terminal-stop / destroy-teardown contract),
`shared/components/export-button` (phase UI, blob download with object-URL cleanup), and
`shared/components/import-dialog` (file preflight, chunk/override options, dry-run validation
polling, defensive preview). The dialog receives its API through `MAT_DIALOG_DATA` so the shared
component never touches `HttpClient`.

## Verification

- `admins-api.service.spec.ts` — asserts path **and verb** for every method, including:
  `isActive`/`blocked` serialize as `1`/`0` and never `true`/`false` (a `0` filter survives);
  create omits a blank `username` and treats message-only `undefined` as success; create with an
  image posts `FormData`; update without an image is `PUT` JSON with **no `username` key** and
  omits both password fields when unchanged; update with an image is `POST` `FormData` carrying
  `_method=PUT`; the three status actions are distinct bodyless POSTs; export carries the current
  list filters; the status parser accepts enum **name strings** and rejects int-backed values;
  download is a raw blob; import posts are multipart; import validation status parses the
  defensive preview shape.
- `admin-list.component.spec.ts` — all list states; all four filters URL-derived with page reset
  on change; every mutating control (create, edit, delete, deactivate, reactivate, switch,
  export, import) gated by its own permission; the active-state switch routes **only** to
  `toggle-status`; `cannot-delete-self` and `cannot-disable-last-privileged-admin` toast without
  navigating or optimistically removing the row; guard wiring; empty vs filtered-empty
  distinction.
- `admin-form.component.spec.ts` — name/phone/password client validation; blank username omitted
  on create and `SKIP_FORBIDDEN_TOAST` set; username absent on edit and unchanged passwords
  omitted; 422 mapping onto `email`/`phone`; the three privilege 403s rendered inline without
  clearing input; invalid avatar rejected before any request; unsaved-changes reporting.
- `admin-detail.component.spec.ts` — view-only actors get no mutating controls; permitted actors
  see every action; 404 renders not-found without ending the session.
- `core/api/export-job.service.spec.ts` (fake timers) — 3 s cadence until `COMPLETED`; explicit
  `EXPIRED` mapped to the expired phase; polling stops on destroy; 40-poll cap emits timeout; no
  polling after the empty-export `400`.
- `export-button.component.spec.ts` — start→poll→ready flow; blob saved as
  `admins_export_{job_id}.xlsx` with the object URL revoked; the empty-export `400` message with
  no polling; 429 cooldown; `EXPIRED` with re-run and **never** a download; timeout re-check
  resumes polling; a failed download is treated as expired; polling stops on destroy.
- `import-dialog.component.spec.ts` — wrong-extension and oversized files rejected before any
  request; `chunk_size`/`override` sent as declared; dry-run polling with defensive preview
  rendering; terminal polling error → expired phase; the real import handled fire-and-forget with
  no status polling; polling stops on dialog destroy.

## Known Limitations and Open Questions

- **D-1 — last sign-in is detail-only.** The list serializer omits `last_login_at` (and
  `birth_date`, `login_attempts`, `last_failed_login_at`); the list shows `created_at` instead.
  Fixing it in the list requires a backend Resource change.
- **OPEN-1 — no server-side sorting.** The endpoint accepts no sort parameter; ordering is fixed
  (`created_at desc`) and no column is sortable.
- **OPEN-3 — import preview shape not pinned.** The preview payload is the job's
  `stats_snapshot`, whose keys no Resource defines. The dialog renders whatever arrives as
  labelled rows (keys are only cosmetically prettified, never interpreted). Tighten the type if
  the shape proves stable.
- **OPEN-4 — expired vs unowned jobs are indistinguishable.** The job-status endpoint returns
  `400` for both with no differentiating code or field, so the client treats **any** terminal
  polling error as expired-with-re-run. A distinguishing backend code is recommended.
- **"Changed" vs "already in that state" is not reported** for deactivate/reactivate/toggle —
  the signal exists only in the discarded response message (research R9); the UI refetches and
  shows the resulting state instead.
- **Birth-date-before-today has no client-side check.** FR-030 asks for a pre-submission check,
  but the form ships no validator and no `min` on the date input; a future date is caught only by
  the backend's 422, which then maps onto the field. Flagged as a deviation from the spec rather
  than papered over.
