# Tenant-Vendors — Marketplace

## Scope

Platform-administrator management of the **tenant↔vendor marketplace association**: the join
record that lets a global `Vendor` sell through a specific `Tenant`'s storefront. This is not a
plain CRUD resource — it is a **status state machine** (`pending → approved → suspended`, with a
`rejected` terminal branch) plus a per-association commission override. There is no update or
delete endpoint; every mutation after `store` is one of five dedicated action endpoints, and an
illegal status edge is a `422`, not a silent no-op.

The admin guard is global (no `X-Tenant-ID`, no tenant workspace selection) — this surface lets a
platform admin onboard/approve/suspend/reject a vendor onto **any** tenant. A parallel
tenant-scoped surface exists at `Modules/Vendor/App/Http/Controllers/Tenant/TenantVendorController.php`
(tenant admins approving vendors onto **their own** tenant only) but that guard/surface is out of
scope for this doc.

Source: `Modules/Vendor/App/Http/Controllers/Admin/TenantVendorController.php`,
`Modules/Vendor/App/Services/TenantVendorService.php`,
`Modules/Vendor/App/Enums/TenantVendorStatus.php`,
`Modules/Vendor/App/Models/TenantVendor.php`.
Plan reference: `frontend-documentation/frontend-implementation-plan.md` §3.3, §5, and the
Marketplace endpoint table (§"Vendors ... Tenant-Vendors ... 8").

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Vendor/routes/admin-api.php:30-39` · Middleware:
`TenantVendorController.php:39-46`

| Operation           | Method | Path                              | Permission middleware            | Frontend method (suggested)   |
| -------------------- | ------ | ---------------------------------- | --------------------------------- | ------------------------------ |
| List associations    | `GET`  | `/tenant-vendors`                  | `tenant-vendors.show`             | `list(query)`                  |
| Show association     | `GET`  | `/tenant-vendors/{id}`             | `tenant-vendors.show`             | `show(id)`                     |
| Onboard vendor       | `POST` | `/tenant-vendors`                  | `tenant-vendors.create`           | `create(payload)`              |
| Approve              | `POST` | `/tenant-vendors/{id}/approve`     | `tenant-vendors.approve`          | `approve(id, notes?)`          |
| Suspend              | `POST` | `/tenant-vendors/{id}/suspend`     | `tenant-vendors.suspend`          | `suspend(id, notes?)`          |
| Reject               | `POST` | `/tenant-vendors/{id}/reject`      | `tenant-vendors.reject`           | `reject(id, notes?)`           |
| Reset to pending      | `POST` | `/tenant-vendors/{id}/pending`     | `tenant-vendors.pending`          | `markPending(id, notes?)`      |
| Update commission     | `POST` | `/tenant-vendors/{id}/commission`  | `tenant-vendors.commission-update` | `updateCommission(id, pct)`    |

- **There is no `PUT`/update or `DELETE` endpoint for this resource.** Every field mutation after
  creation happens through one of the five action endpoints above (`Modules/Vendor/routes/admin-api.php:30-39`
  declares exactly these 8 routes — no `update`/`destroy` route exists, and `config/acl.php`
  correspondingly defines no `tenant-vendors.update`/`.destroy` permission key).
- **`/pending` is a state-transition action, not a filtered list shortcut.** Despite the name
  overlap with a `status=pending` query filter, `POST /tenant-vendors/{id}/pending` calls
  `TenantVendorController::markPending()` (`TenantVendorController.php:155-161`), which drives the
  state machine back to `pending` — legal only from `suspended`. This corrects
  `frontend-implementation-plan.md`'s endpoint list, which could be misread as an index shortcut;
  it is a `POST` action route with its own permission key (`tenant-vendors.pending`), never a `GET`.
- **No export/import.** `Modules/Vendor/routes/admin-api.php` registers no `/tenant-vendors/export`
  or `/tenant-vendors/import` routes (contrast with the sibling `Vendors` resource in the same
  file, which has both). `TenantVendorRepository::getTenantVendorsCountForExport()`
  (`TenantVendorRepository.php:113-122`) exists in the repository but is dead code from this
  surface's perspective — no controller action or route calls it. Confirms plan.md's endpoint
  count of 8 (no export/import) is correct.
- **No transition-history endpoint.** Every transition is recorded as an immutable row in
  `tenant_vendor_transitions` (`TenantVendorRepository::recordTransition()`,
  `TenantVendorRepository.php:45-63`), but no route exposes that table to the admin API. The audit
  trail is DB-only; a "history" tab on the detail screen is not buildable from this contract today
  (see Known Limitations).
- Sorting: no `TenantVendorController::indexSortableColumns()` override exists, so the
  `BaseController` default applies — `id`, `created_at`, `updated_at` only
  (`BaseController.php:77-80`).

## State Machine

The entire lifecycle is owned by `TenantVendorStatus::canTransitionTo()`
(`Modules/Vendor/App/Enums/TenantVendorStatus.php:68-86`) — the single source of truth, called by
`TenantVendorService::transition()` before any write. Persisted as a `tinyInteger` on
`tenant_vendors.status` (migration `2026_06_20_040400_create_tenant_vendors_table.php:17`):
`1 = pending`, `2 = approved`, `3 = suspended`, `4 = rejected`.

```
        approve            suspend
 ┌──────────────────►  APPROVED ───────────────► SUSPENDED
 │                        ▲                          │
 │                        │          approve          │
PENDING                   └──────────────────────────┘
 │                                                     │
 │                                              pending (reset)
 │                                                     │
 └──────► REJECTED (terminal)                          ▼
                                                    PENDING
```

| From        | Action / Endpoint | To          | Guard / Permission            | 422 condition (illegal edge)                                                          |
| ----------- | ------------------ | ----------- | ------------------------------ | --------------------------------------------------------------------------------------- |
| `pending`   | `POST /{id}/approve` | `approved`  | `tenant-vendors.approve`      | n/a — legal edge                                                                        |
| `pending`   | `POST /{id}/reject`  | `rejected`  | `tenant-vendors.reject`       | n/a — legal edge                                                                        |
| `approved`  | `POST /{id}/suspend` | `suspended` | `tenant-vendors.suspend`      | n/a — legal edge                                                                        |
| `suspended` | `POST /{id}/approve` | `approved`  | `tenant-vendors.approve`      | n/a — legal edge (re-approval after suspension)                                        |
| `suspended` | `POST /{id}/pending` | `pending`   | `tenant-vendors.pending`      | n/a — legal edge (reset)                                                               |
| `approved`  | `POST /{id}/pending` | —           | `tenant-vendors.pending`      | **422** — `approved → pending` is not in `APPROVED`'s `allowedTargets()` (only `[SUSPENDED]`) |
| `rejected`  | any action          | —           | (respective key)              | **422** — `REJECTED->allowedTargets()` returns `[]`; `rejected` is a terminal state    |
| `pending`   | `POST /{id}/suspend` | —           | `tenant-vendors.suspend`      | **422** — `PENDING->allowedTargets()` is `[APPROVED, REJECTED]` only                    |
| `approved`  | `POST /{id}/reject`  | —           | `tenant-vendors.reject`       | **422** — not in `APPROVED`'s allowed targets                                          |
| any status  | `POST /{id}/<same-status action>` | — | (respective key)      | **422** — self-transitions are always illegal; `canTransitionTo()` never includes the current state itself |

Exhaustive legal edge set, straight from `allowedTargets()` (`TenantVendorStatus.php:78-86`):

- `PENDING` → `[APPROVED, REJECTED]`
- `APPROVED` → `[SUSPENDED]`
- `SUSPENDED` → `[APPROVED, PENDING]`
- `REJECTED` → `[]` (terminal — no admin action can move a rejected association anywhere)

Every combination not listed above (e.g. `rejected → approved`, `approved → rejected`,
`pending → suspended`, any status → itself) is illegal and returns `422`.

### What triggers the 422 and its exact shape

`TenantVendorController::handleTransition()` (`TenantVendorController.php:118-129`) wraps every
action:

```php
try {
    $action();
    return $this->messageResponse($successMessage, true, 200);
} catch (InvalidTenantVendorTransitionException $e) {
    return $this->errorResponse([], $e->getMessage(), 422);
} catch (\Exception $e) {
    return $this->handleNotFoundException($e);
}
```

`TenantVendorService::transition()` (`TenantVendorService.php:99-170`) throws
`InvalidTenantVendorTransitionException` (`Modules/Vendor/App/Exceptions/InvalidTenantVendorTransitionException.php`)
when `$current->canTransitionTo($status)` is false, **before** any write happens — the row is
locked (`SELECT ... FOR UPDATE`) but never mutated on the illegal path. `ApiResponseTrait::errorResponse()`
(`app/Traits/ApiResponseTrait.php:37-47`) produces:

```jsonc
{
  "message": "vendor::app.admin.tenant_vendors.invalid-transition",  // localized string
  "success": false,
  "statusCode": 422
  // "errors" key is OMITTED — errorResponse() only adds it when non-empty, and the
  // controller passes [] here. Do not expect a field-level `errors` object for this 422.
}
```

This is **structurally different** from a validation 422 (`{errors, message, statusCode}` from
`BaseFormRequest::failedValidation()`). An invalid-transition 422 has **no `errors` key at all** —
distinguish the two by checking whether `errors` is present, not by status code alone. Verified in
`Modules/Vendor/Tests/Feature/TenantVendorStateMachineTest.php:147-162`
(`test_approved_cannot_transition_to_pending_and_returns_422`), which asserts `success: false`,
`statusCode: 422`, and that the row's status is unchanged after the rejected attempt (`.fresh()`
re-read).

### Concurrency (DATA-001)

The read-validate-write is atomic: `TenantVendorRepository::lockForUpdateById()`
(`TenantVendorRepository.php:34-37`) takes a row lock for the whole transaction. Two concurrent
transition requests on the same association serialize — the second blocks until the first commits,
then re-validates against the **now-current committed status**, so a race (e.g. simultaneous
approve + reject from `pending`) can never let both succeed; the loser deterministically gets a
422 against the already-committed new state. The frontend has no special handling to add for this
— it is entirely a backend guarantee — but a UI that lets an operator double-click approve/reject
should expect the second click may legitimately 422 if the first already landed.

### Provenance fields (DATA-003)

Every transition updates `approved_by_id` / `approved_by_type` / `approved_at` to the **latest**
actor (overwritten every time). Separately, `first_approved_by_id` / `first_approved_by_type` /
`first_approved_at` are written **once**, only on the first `pending → approved` transition
(`TenantVendorService.php:137-141`), and never touched again — so a later `suspend` → `approve`
cycle does not erase who originally approved the vendor. `approved_by_type` /
`first_approved_by_type` disambiguate platform-admin vs tenant-admin actors (`TenantVendorActorType`:
`1 = platform_admin`, `2 = tenant_admin`, `3 = system` — `TenantVendorActorType.php:15-17`), because
the two actor tables can share numeric IDs. On this admin surface, actor type always resolves to
`PLATFORM_ADMIN` (`TenantVendorService::resolveActorType()`, `TenantVendorService.php:179-185`,
matches on `Auth::getDefaultDriver() === 'tenant-api'` to pick `TENANT_ADMIN`, defaulting to
`PLATFORM_ADMIN` otherwise — the admin controller always sets the `admin-api` guard as default in
its constructor).

### Optional `notes` on every transition

`UpdateTenantVendorStatusRequest` (shared by approve/suspend/reject/pending,
`Modules/Vendor/App/Http/Requests/Admin/TenantVendor/UpdateTenantVendorStatusRequest.php`) accepts
only an optional `notes` field (`nullable|string|max:5000`) — **the target status is never read
from the body**; it is implied entirely by the route/action. When `notes` is omitted, the
association's existing `notes` value is preserved unchanged
(`$notes = $notesInput ?? $association->notes;`, `TenantVendorService.php:127`) — sending nothing
does not clear a previous note.

## Screens

Suggested sidebar group **Marketplace → Tenant-Vendors**, gated by `tenant-vendors.show`. No
sidebar entry for a standalone create-only or edit-only route since there is no update endpoint.

| Route                    | Screen                         | Route permission          | Notes                                                                 |
| ------------------------- | ------------------------------- | --------------------------- | ---------------------------------------------------------------------- |
| `/tenant-vendors`         | Association list                | `tenant-vendors.show`      | Filterable by `status`, `tenantId`, `vendorId`, `search`               |
| `/tenant-vendors/new`     | Onboard vendor onto tenant form | `tenant-vendors.create`    | Picks tenant + vendor; sets initial commission optionally              |
| `/tenant-vendors/:id`     | Detail                          | `tenant-vendors.show`      | Status badge, transition action buttons (each individually gated), commission editor |

There is no `/tenant-vendors/:id/edit` route — commission is edited inline/in a dialog on the
detail screen via the dedicated `/commission` endpoint, and status changes are buttons, not a form.

## Models

`TenantVendor` (association: `id`, `tenant_id`, `vendor_id`, `status`, `commission_percentage`,
`approved_by_id`, `approved_by_type`, `approved_at`, `first_approved_by_id`,
`first_approved_by_type`, `first_approved_at`, `notes`, `created_at`, `updated_at`, plus
conditionally-loaded `vendor` and `tenant` summaries), `TenantVendorStatus` (frontend mirror of the
4-case backed enum: `1 pending / 2 approved / 3 suspended / 4 rejected`), `TenantVendorActorType`
(`1 platform_admin / 2 tenant_admin / 3 system`), `TenantVendorCreatePayload`
(`tenant_id`, `vendor_id`, `commission_percentage?`, `notes?`), `TenantVendorTransitionPayload`
(`notes?` only — used for approve/suspend/reject/pending), `TenantVendorCommissionPayload`
(`commission_percentage`), `TenantVendorListQuery` (filters).

## Payload and Response Shapes

### Create (`POST /tenant-vendors`)

```jsonc
{
  "tenant_id": 12,
  "vendor_id": 47,
  "commission_percentage": 10.5,   // optional; nullable
  "notes": "Approved via marketplace application form"  // optional
}
```

New associations always start at `status = pending` regardless of what (if anything) is sent —
`TenantVendorService::createOne()` (`TenantVendorService.php:41-66`) hardcodes
`$data['status'] = $data['status'] ?? TenantVendorStatus::PENDING` and forces
`approved_by_id`/`approved_at` to `null`. `status` is not a create-request field
(`StoreTenantVendorRequest` has no `status` rule) — do not expose a status picker on the create
form.

### Transition actions (approve / suspend / reject / pending)

Body is optional and only ever `{ "notes": "..." }` — no other field is accepted or read. Success
response is message-only (no `data`):

```jsonc
{ "message": "vendor::app.admin.tenant_vendors.approved-successfully", "success": true, "statusCode": 200 }
```

### Commission update (`POST /tenant-vendors/{id}/commission`)

```jsonc
{ "commission_percentage": 12.5 }
```

`commission_percentage` is **required** here (unlike the optional field on create) —
`UpdateTenantVendorCommissionRequest` (`Modules/Vendor/App/Http/Requests/Admin/TenantVendor/UpdateTenantVendorCommissionRequest.php:14`).
This is the **per-tenant-vendor commission override**, distinct from the platform-wide `Commission`
module — it lives on the `tenant_vendors` row itself (`commission_percentage DECIMAL(5,2)`,
migration `2026_06_20_040400_create_tenant_vendors_table.php:18`), not a related `Commission`
record. `TenantVendorService::updateCommission()` (`TenantVendorService.php:214-227`) is a plain
read-modify-write in a transaction — it is **not** a state-machine transition (no status guard, no
transition-history row recorded) and carries its own dedicated 404 (association not found) and no
422-for-illegal-edge semantics; the only 422 on this endpoint is ordinary field validation
(range/decimal-places).

### List query and response

Query filters (`TenantVendorController::indexFilters()`, `TenantVendorController.php:64-67`, and
`TenantVendorFilter.php`): `search`, `status` (int `1`-`4`), `tenantId`, `vendorId`. Plus
`per_page` (snake_case). No `dateRange`/`createdBetween` filter is wired to the query whitelist
even though `TenantVendorFilter::dateRange()` exists — the filter class defines it but
`indexFilters()` never includes a `createdBetween`/`dateRange` key, so it is unreachable from this
controller (dead capability; do not build a date-range picker expecting it to work).

List/detail row shape (`TenantVendorResource`,
`Modules/Vendor/App/resources/Admin/TenantVendor/TenantVendorResource.php:11-46`):

```jsonc
{
  "id": 1,
  "tenant_id": 12,
  "vendor_id": 47,
  "status": 2,                         // raw int (1-4), NOT a string name — cast client-side
  "commission_percentage": "10.50",    // decimal cast — arrives as a STRING, not a number
  "approved_by_id": 3,
  "approved_by_type": 1,               // 1=platform_admin, 2=tenant_admin, 3=system
  "approved_at": "2026-08-10T12:00:00.000000Z",
  "first_approved_by_id": 3,
  "first_approved_by_type": 1,
  "first_approved_at": "2026-08-01T09:00:00.000000Z",
  "notes": "Approved via marketplace application form",
  "created_at": "2026-08-01T08:55:00.000000Z",
  "updated_at": "2026-08-10T12:00:00.000000Z",
  "vendor": {                          // only present when `vendor` relation was loaded
    "id": 47,
    "name": "Acme Supplies",           // translatable — resolved to current locale
    "slug": "acme-supplies",
    "logo_url": "https://.../logo.png"
  },
  "tenant": {                          // only present when `tenant` relation was loaded
    "id": 12,
    "name": "Downtown Marketplace"
  }
}
```

Both `index` and `show` eager-load `tenant` and `vendor.translations`
(`TenantVendorController::indexWith()`/`showWith()`, `TenantVendorController.php:69-80`) — the
comment on `indexWith()` is explicit that `vendor.translations` (not bare `vendor`) is loaded
specifically to avoid one translation query per row when rendering `vendor.name`. Both nested
objects are therefore always present on `index`/`show` responses from this controller (never
conditionally omitted in practice), but the frontend model should still treat them as optional
(`whenLoaded`) since the Resource itself is generic.

Collection wrapper (`TenantVendorCollection.php:11-24`): `{ data: [...], pagination: { total,
per_page, current_page, last_page, from, to } }` — same shape as other admin list endpoints.

## Validation Rules

| Endpoint       | Field                    | Rule                                                                                   |
| -------------- | ------------------------- | ---------------------------------------------------------------------------------------- |
| Create         | `tenant_id`               | required, `exists:tenants,id`, composite-unique with `vendor_id` on `(tenant_id, vendor_id)` (`StoreTenantVendorRequest.php:22-27`) |
| Create         | `vendor_id`                | required, `exists:vendors,id`                                                            |
| Create         | `commission_percentage`   | nullable, numeric, `min:0`, `max:100`, `decimal:0,2`                                     |
| Create         | `notes`                    | nullable, string, `max:5000`                                                             |
| Transitions    | `notes`                    | nullable, string, `max:5000` — no `status` field accepted (`UpdateTenantVendorStatusRequest.php`) |
| Commission     | `commission_percentage`   | **required**, numeric, `min:0`, `max:100`, `decimal:0,2` (`UpdateTenantVendorCommissionRequest.php:14`) |

A duplicate `(tenant_id, vendor_id)` onboard attempt is caught two ways: the `Rule::unique` in
`StoreTenantVendorRequest` (a clean field-level `422` with `errors.tenant_id`), and — as a
defense-in-depth fallback — a caught `QueryException` (SQLSTATE `23000`) in
`TenantVendorService::createOne()` (`TenantVendorService.php:59-65`) that the controller maps to a
generic `422` with the message `vendor::app.admin.tenant_vendors.duplicate-association` and **no
`errors` object** (`TenantVendorController.php:104-112` — this catch path uses
`errorResponse([], $e->getMessage(), 422)`, matching the same errors-less shape as an
invalid-transition 422). The frontend must handle both the field-level and the message-only forms
of a duplicate-onboard 422.

## Verified Contract Constraints

1. **No update/delete route exists.** Only 8 routes are registered
   (`Modules/Vendor/routes/admin-api.php:30-39`): `index`, `store`, `show`, `approve`, `suspend`,
   `reject`, `pending`, `commission`. There is no `tenant-vendors.update`/`.destroy` permission key
   in `config/acl.php`.
2. **`/pending` is a state-transition POST, not a `GET` filter shortcut** — see Endpoints and State
   Machine sections. Do not implement it as `list({status: 'pending'})`.
3. **An invalid-transition `422` has no `errors` key** — `errorResponse([], $message, 422)`
   (`TenantVendorController.php:125`). A validation `422` (from a FormRequest) always has one. Branch
   on the presence of `errors`, not on status code alone, to distinguish "illegal edge" from "bad
   input."
4. **The target status is never sent in the request body** for any transition action — it is
   implied entirely by which endpoint was called. Sending a `status` field to
   `/approve`/`/suspend`/`/reject`/`/pending` has no effect (`UpdateTenantVendorStatusRequest` has
   no `status` rule).
5. **Commission update is not part of the state machine.** `/commission` has no transition guard,
   works from any status, is not blocked by `rejected` being terminal, and does not append a
   `tenant_vendor_transitions` row. Treat it as an independent field-edit endpoint sharing only the
   `{id}` path segment.
6. **`commission_percentage` serializes as a string** in every response (`decimal:2` Eloquent
   cast) — parse it before arithmetic or display formatting; do not assume a JSON number.
7. **`status` serializes as a raw int** (`1`-`4`), never an enum name string — unlike the Admins
   export-job status enum (which is a name string), this resource's `status` needs the frontend's
   own `TenantVendorStatus` mapping to `1|2|3|4`. Do not conflate the two enum-serialization
   conventions used elsewhere in this codebase.
8. **`vendor`/`tenant` are relation objects, not bare IDs** — both `index` and `show` always eager
   -load them (`indexWith()`/`showWith()`, `TenantVendorController.php:69-80`), so the list and
   detail screens can render vendor name/logo and tenant name without a second request.
9. **No transition-history endpoint.** `tenant_vendor_transitions` rows are written
   (`TenantVendorRepository::recordTransition()`) but never read back through any admin route — a
   "history" UI cannot be built against this contract as it stands (see Known Limitations).
10. **No export/import** for this resource, despite the sibling `Vendors` resource in the same
    routes file having both — `TenantVendorRepository::getTenantVendorsCountForExport()` is present
    but unreachable (no route wires to it).
11. **Concurrent transitions serialize via row lock (DATA-001)** — a losing concurrent request gets
    a deterministic `422` against the already-committed state, never a lost update or a silently
    stale success. No client-side optimistic-locking header/etag exists or is needed.
12. **`notes` omitted preserves the existing value; it is never implicitly cleared.**
    (`TenantVendorService.php:127`).
13. **Six distinct permission keys gate this feature**: `tenant-vendors.show` (index+show),
    `tenant-vendors.create`, `tenant-vendors.approve`, `tenant-vendors.suspend`,
    `tenant-vendors.pending`, `tenant-vendors.reject`, `tenant-vendors.commission-update`
    (`config/acl.php:41-72`, verify exact key spelling — `commission-update`, not `commission` or
    `update-commission`). There is no generic `tenant-vendors.update`.
14. **`tenant_id` IS a legitimate request-body field** on the create endpoint (plan.md §5.1, point
    1) — this inverts the tenant/vendor-surface rule elsewhere in the app ("never send
    `tenant_id`"); the admin create form must include a tenant picker.
15. **No `X-Tenant-ID` header** — this admin surface is platform-global; a platform admin acts
    across all tenants from one screen.

## Error Handling

| Status | Where it occurs                                         | Rendering                                                                                                 |
| ------ | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| `422`  | illegal state transition                                   | No `errors` key — show `message` inline near the attempted action button; **do not** clear/disable other action buttons, since the underlying resource may still support a *different* transition |
| `422`  | create validation (`tenant_id`, `vendor_id`, `commission_percentage`, `notes`) | Field-level mapping via `errors`                                                                          |
| `422`  | duplicate `(tenant_id, vendor_id)` — either the `Rule::unique` path or the caught `QueryException` fallback | Field-level (`errors.tenant_id`) when the validator catches it; message-only when the DB constraint is the only thing that caught it — handle both |
| `422`  | commission validation                                       | Field-level mapping onto `commission_percentage`                                                            |
| `404`  | unknown `id` on show/any transition/commission update       | Not-found state or toast; never a logout                                                                     |
| `403`  | missing permission for the attempted action                 | Individual action buttons hidden via `*appHasPermission`; server re-checks per action, so a stale UI still gets a clean 403 |

Never happens here: a `403`/`404` ending the session (only `401` triggers renewal), a status change
applied optimistically before the server confirms (the detail screen must refetch/patch from the
response, and on `422` the badge must **not** move), or a transition action posting a `status`
field that the backend would honor.

## Screen States

| Screen                | States                                                                                                                                                                                                 |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Association list       | loading · error + retry · ready: table (tenant, vendor + logo, status badge, commission, `approved_at`, `created_at`) · filtered-empty (status/tenantId/vendorId/search active) · plain empty (→ onboard when permitted) |
| Onboard form            | ready: tenant picker, vendor picker, optional initial commission, optional notes · inline duplicate-pair 422 (both shapes) · unsaved-changes guard                                                    |
| Association detail      | loading · error + retry · not-found · ready: status badge + only the **legal next-state action buttons for the current status** rendered (e.g. `approved` shows only "Suspend"; `rejected` shows none) each independently permission-gated · commission editor (separate control, always visible when `tenant-vendors.commission-update` is granted, regardless of status) · 422 on an attempted transition renders inline without changing the badge |

Because the legal-edge set is small and fully known client-side (`PENDING→[APPROVED,REJECTED]`,
`APPROVED→[SUSPENDED]`, `SUSPENDED→[APPROVED,PENDING]`, `REJECTED→[]`), the detail screen can and
should pre-filter which action buttons even render, rather than showing all five and relying on the
server 422 as the only guard — the state table above is the exact lookup table to hardcode for that
purpose. The server 422 remains the authoritative backstop (e.g. against a stale client cache of the
association's status), not the sole detection mechanism.

## i18n and RTL

- All copy from `public/i18n/{en,ar}.json` under a `tenantVendors` tree; status badge labels map
  through a `tenantVendors.status.*` key set mirroring the enum's four names
  (`pending|approved|suspended|rejected`), independent of the backend's `label()` method
  (`TenantVendorStatus.php:91-99`) which is English-only and never sent over the wire.
  Success/notFound/duplicate/invalidTransition message keys observed in source:
  `vendor::app.admin.tenant_vendors.{approved,suspended,rejected,pending}-successfully`,
  `.not-found`, `.duplicate-association`, `.invalid-transition`, `.commission-updated-successfully`,
  `.created-successfully` — these are server-localized strings; do not attempt to re-translate them
  client-side, just render them.
- `commission_percentage` is a plain decimal string ("10.50") — format with the app's numeric
  locale formatter, not a currency formatter (it is a percentage, not money).
- Layout uses logical CSS properties; the vendor logo + name cell should follow the same
  identity-cell pattern as other list screens (image + name, RTL-mirrored).

## Shared Building Blocks

Reuses `data-table`, `filter-bar`, `entity-select` (for the tenant/vendor pickers on the onboard
form, likely backed by `GET /tenants/list-dropdown` and `GET /vendors/list-dropdown` — verify those
dropdown routes' exact shapes against `vendors.md`/`tenants.md` when built), and `not-found-state`
from the admins/roles baseline. This feature does **not** need the export-job/import-dialog
machinery (`core/api/export-job.service.ts`, `shared/components/{export-button,import-dialog}`) —
no export/import exists here. A new shared piece worth extracting: a small **status-transition
button group** component parametrized by the from→[to] edge table above, since the same
approve/suspend/reject/pending pattern (with client-side legal-edge pre-filtering) is a strong
candidate to recur for other approval-style resources in this codebase (e.g. Vendor Documents'
`/approve`/`/reject`, which is a simpler two-state analogue).

## Verification

- Backend contract pinned by `Modules/Vendor/Tests/Feature/TenantVendorStateMachineTest.php` — all
  five legal edges (`pending→approved`, `pending→rejected`, `approved→suspended`,
  `suspended→approved`, `suspended→pending`) assert `200` and the persisted status change; the one
  illegal edge exercised (`approved→pending`) asserts `422`, `success:false`, `statusCode:422`, and
  that the status is unchanged after `.fresh()`. `Modules/Vendor/Tests/Feature/TenantVendorStatusChangedEventTest.php`
  covers the `TenantVendorStatusChanged` event dispatch (frontend-irrelevant but confirms
  transitions are transactional).
- Suggested frontend test coverage mirroring the above: a `tenant-vendors-api.service.spec.ts`
  asserting exact paths/verbs for all 8 endpoints and that transition calls never send a `status`
  body field; a state-machine helper unit test asserting the exact edge table above (including that
  self-transitions and all four "any status → itself" cases are excluded); a detail-component spec
  asserting only the legal next-state buttons render per status and that a `422` response does not
  move the badge; an onboard-form spec covering both shapes of the duplicate-pair `422`.

## Known Limitations and Open Questions

- **No transition-history / audit-trail endpoint.** `tenant_vendor_transitions` is written on every
  transition (`TenantVendorRepository::recordTransition()`) but nothing in
  `Modules/Vendor/routes/admin-api.php` reads it back. A "history" section on the detail screen —
  which would be natural given how rich the provenance data is — cannot be implemented without a
  new backend route. Flag for backend follow-up rather than guessing a shape.
- **Commission update sits outside the state machine entirely.** It has no guard, works on a
  `rejected` (terminal) association, and is silent about whether that is intentional (e.g. pre
  -setting a commission before re-approval) or an oversight. Documented as observed, not endorsed.
- **`plan.md`'s endpoint description implies `/pending` might be list-filter-shaped** by naming
  parity with a `status` query value; verified against source it is a `POST` action
  (`markPending`), corrected in the Endpoints section above.
- **Dropdown/picker source for the onboard form's tenant and vendor selects is not confirmed** —
  this doc assumes `GET /tenants/list-dropdown` and `GET /vendors/list-dropdown` by analogy with
  the Admins/Roles pattern documented in `admins.md`; verify against `tenants.md`/`vendors.md`
  (or the actual route files) when building the onboard screen, since this doc's source-reading
  scope was limited to `Modules/Vendor`'s `TenantVendor*` files.
- **`TenantVendorFilter::dateRange()` is unreachable** — defined but not whitelisted by
  `TenantVendorController::indexFilters()`. Either the controller is missing a `createdBetween`
  filter key (matching the pattern used elsewhere, e.g. `admins.md`'s `AdminsFilter`) or the filter
  method is intentionally dead. Do not build a date-range picker against it without a backend
  change.
- **Tenant-scoped surface (`Http/Controllers/Tenant/TenantVendorController.php`) is out of scope**
  for this doc but shares the same `TenantVendorService`/enum/state machine — a future
  tenant-portal doc should cross-reference this state-machine section rather than re-deriving it.
