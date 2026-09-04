# Vendor Roles & Permissions — Marketplace

## Scope

Platform admin's oversight of **vendor-organization** roles for the `admin-api` guard: the roles
that govern what a Vendor Admin (a vendor's own staff account, see `vendor-admins.md`) can do
inside the vendor portal. This is **not** the `vendor-api` self-service surface — a Vendor Owner/
Admin manages their own roles through
`Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorRoleController.php` under
`/api/vendor/v1/vendor-roles`, a separate feature outside this doc's scope. The Platform Admin
surface documented here is **cross-vendor by design**: one screen set can read and write every
vendor's role catalog, gated only by `vendor-roles.*` permission keys — never by vendor
membership.

A vendor is a **global organization** (not tenant-owned) that gets approved onto one or more
tenants via `tenant_vendors`. A vendor role therefore belongs to exactly one **vendor**, not a
tenant — the `owning entity` for this feature is `vendor_id`, analogous to but distinct from
`tenant_id` on `tenant-roles.md`.

**Structural note — VendorRole is now Astrotomic-translatable like TenantRole.** A
`vendor_role_translations` table stores per-locale `name` / `description`. Responses expose
localized `name` and `description` plus `translations[]` when loaded. Create/update payloads
send `en` / `ar` locale objects (required `*.name`, optional descriptions). List search filters
by translated name/description. Form UI reuses the Tenant Roles `translatable-input` pattern.

Users: platform operators holding `vendor-roles.*` permissions.

Spec: `specs/031-vendor-admin-audit` (REQ-031-002 — vendor-partitioned `vendor_roles`;
REQ-031-003 — vendor-portal isolation; GAP-002 — grant-ceiling policy + delete-in-use guard on the
`vendor-api` surface). No dedicated spec-kit slug exists yet for the Platform-Admin oversight
surface documented here. Source:
`Modules/VendorAdmin/App/Http/Controllers/Admin/{VendorRoleController,PermissionsController}.php`,
`Modules/VendorAdmin/App/Http/Requests/Admin/VendorRole/`,
`Modules/VendorAdmin/App/resources/Admin/VendorRole/{VendorRoleResource,VendorRoleCollection}.php`,
`Modules/VendorAdmin/App/Services/{VendorRoleService,VendorPermissionService,VendorAdminPrivilegePolicy}.php`,
`Modules/VendorAdmin/App/Repositories/{VendorRoleRepository,VendorPermissionRepository}.php`,
`Modules/VendorAdmin/App/Filters/VendorRoleFilter.php`,
`Modules/VendorAdmin/App/Models/VendorRole.php`,
`Modules/VendorAdmin/App/Enums/VendorRolePermissionType.php`,
`Modules/VendorAdmin/App/Casts/VendorRolePermissionTypeCast.php`,
`Modules/VendorAdmin/App/Support/VendorAclPermissionKeys.php`,
`Modules/VendorAdmin/config/{acl.php,vendor_acl.php}`,
`Modules/BaseModule/App/Http/Controllers/BaseController.php`,
`Modules/BaseModule/App/Services/BaseService.php`,
`Modules/BaseModule/App/Repositories/CustomBaseRepository.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/VendorAdmin/routes/admin-api.php:26-38` · Middleware: `VendorRoleController.php:31-35`,
`PermissionsController.php:30`

| Operation                    | Method   | Path                  | Permission middleware | Frontend method                       |
| ----------------------------- | -------- | ---------------------- | ---------------------- | --------------------------------------- |
| Vendor permission catalogue   | `GET`    | `/vendor-permissions`  | auth only               | `VendorPermissionsApiService.catalogue()` |
| List vendor roles             | `GET`    | `/vendor-roles`        | `vendor-roles.show`     | `VendorRolesApiService.list(query)`     |
| Vendor role list (unpaged)    | `GET`    | `/vendor-roles/all`    | `vendor-roles.show`     | `VendorRolesApiService.listAll(vendorId)` |
| Show vendor role              | `GET`    | `/vendor-roles/{id}`   | `vendor-roles.show`     | `VendorRolesApiService.show(id)`        |
| Create vendor role            | `POST`   | `/vendor-roles`        | `vendor-roles.create`   | `VendorRolesApiService.create(payload)` |
| Update vendor role            | `PUT`    | `/vendor-roles/{id}`   | `vendor-roles.update`   | `VendorRolesApiService.update(id, payload)` |
| Delete vendor role            | `DELETE` | `/vendor-roles/{id}`   | `vendor-roles.destroy`  | `VendorRolesApiService.destroy(id)`     |

7 endpoints total, matching `frontend-implementation-plan.md` §3.3/§10 Marketplace table
("Vendor Roles & Permissions | 7 | `/vendor-roles` (+ `/all`), CRUD, `/vendor-permissions`") —
confirmed against the route file, no drift.

- **`/vendor-roles/all` IS gated by `vendor-roles.show`** (`VendorRoleController.php:32`) — same
  pattern as `tenant-roles.md`'s `/tenant-roles/all`, and unlike platform Roles' auth-only
  `/roles/list-dropdown`/`/roles/list`. There is no permission-light picker route on this surface
  either; an operator populating a Vendor Admin form's role field must hold `vendor-roles.show`.
- **Neither list endpoint can filter by `vendorId` — a real, more severe gap than
  `tenant-roles.md`'s equivalent.** See Verified Contract Constraints #2 and #3 for the full
  mechanics; in short: `VendorRoleController` never overrides `BaseController::indexFilters()`
  (default whitelist: `search, status, blocked, tenantId, verified, createdBetween, createdBy,
  updatedBy, deletedBy` — `BaseController.php:42-53`), and none of those keys match a method on
  `VendorRoleFilter` (which only implements `vendorId()`, `permissionType()`, `dateRange()` —
  `VendorRoleFilter.php:16-33`). **`GET /vendor-roles` therefore applies no filter at all,
  regardless of query string** — it always returns every vendor's roles, unfiltered.
  `getAllWithoutPagination()` (`/all`) explicitly whitelists only `permissionType`
  (`VendorRoleController.php:91`) — `vendorId` is never forwarded there either. **There is no
  query-string way to scope either endpoint to one vendor on this surface**, even though the
  model, the filter class, and the response resource all support/expose `vendor_id`. Unlike
  `tenant-roles.md` (where the paginated list's `?tenantId=` at least works as a fallback for the
  broken `/all`), this feature has **no working server-side vendor filter anywhere**.
  The frontend therefore calls `/vendor-roles/all`, sends `vendorId` as an intentional no-op
  breadcrumb, then filters the returned collection by each row's `vendor_id` before rendering or
  building Vendor Admin role-picker options.
- **No export endpoint** — confirmed absent from both the route file and the Marketplace table in
  `frontend-implementation-plan.md` §10 (no `/vendor-roles/export` listed, unlike Vendor Admins'
  export/import pair one row above it in the same table).
- Vendor roles never send multipart.

## Screens

Sidebar group **Marketplace → Vendor Roles** (co-located with Vendors, Vendor Admins,
Tenant-Vendors, Vendor Documents, Vendor Payout Accounts, Vendor Addresses per
`frontend-implementation-plan.md` §3.3). All routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session.

| Route                     | Screen      | Route permission        | Other guards          |
| --------------------------- | ----------- | ------------------------ | ---------------------- |
| `/vendor-roles`             | Role list   | `vendor-roles.show`      | —                      |
| `/vendor-roles/new`         | Create form | `vendor-roles.create`    | `unsavedChangesGuard`  |
| `/vendor-roles/:id`         | Detail      | `vendor-roles.show`      | —                      |
| `/vendor-roles/:id/edit`    | Edit form   | `vendor-roles.update`    | `unsavedChangesGuard`  |

The list screen must expose a vendor filter (`<app-vendor-select>`, fed by an appropriate
`/vendors` dropdown source) and show an "owning vendor" column, per the cross-tenant-analogue UI
rule in plan.md §5.2 — but **as of this audit that filter cannot be wired to the server** (see
Endpoints constraint above): the vendor picker can only narrow the client-side rendering of a
result set that the backend already returns unfiltered, or the frontend must page through the
entire cross-vendor list and filter in memory. Document this as a known limitation on the list
screen, not a working filter.

List/detail/form screens show localized **name** and **description**, matching Tenant Roles.
The list's primary identifying columns are `id`, `name`, `description`, permission-type chip,
and `admins_count`. Search is wired to `?search=` (server + local fallback on `/all`).

The canonical list screen uses `/vendor-roles/all` and local vendor filtering/pagination to avoid
the paginated index relation bug and the missing server-side `vendorId` filter. Detail/edit still
use `GET /vendor-roles/{id}` like the tenant role feature; if the backend relation bug is present,
those screens render the normal error state with retry.

## Models

`VendorRoleListItem` / `VendorRole` (detail adds `translations[]`), `VendorRoleCreatePayload` /
`VendorRoleUpdatePayload` (locale-keyed `en`/`ar` plus permission fields; create additionally
carries `vendor_id`), `VendorRoleListQuery` (list params include `search` and `vendorId`), and the
catalogue models `VendorPermissionCatalogue` / `VendorPermissionCatalogueGroup`
(`domain/models/`).
`permission_type` reads as a **third, independently generated** int enum,
`VendorRolePermissionType` (`1` = ALL, `2` = CUSTOM) — see Verified Contract Constraints #4 for why
this is a sibling of, not the same type as, `RolePermissionType` and `TenantRolePermissionType`.
Vendor permission keys used inside a role's `permissions` array come from a generated
`VendorAclPermissionKey` union sourced from `config('vendor-acl')` (see Constraint #5 — a
**different config tree** from the `acl.php` keys that gate this controller's own middleware),
and are treated as opaque strings outside the catalogue boundary.

## Payload and Response Shapes

**Create** (`POST /vendor-roles` — JSON):

```jsonc
{
  "vendor_id": 14,                             // REQUIRED on create only
  "en": { "name": "Owner", "description": "Full access…" },
  "ar": { "name": "المالك", "description": "…" },
  "permission_type": "custom",                 // STRING on write
  "permissions": ["vendor-staff.show", "vendor-staff.update"]
}
```

`en.name` and `ar.name` are required; descriptions are optional (nullable, min 3 / max 5000 when
present). Name uniqueness is per vendor + locale.

**Update** (`PUT /vendor-roles/{id}` — JSON): identical shape, **minus `vendor_id`** —
a role's owning vendor cannot be reassigned after creation (same immutability pattern as
`tenant-roles.md`).

Built by `VendorRolesApiService.toCreatePayload()` / `toUpdatePayload()`: translations normalized,
permission keys de-duplicated, `permissions` omitted when `permission_type` is `all`.

**List row / Detail** (`GET /vendor-roles` → `Paginated<VendorRoleListItem>`;
`GET /vendor-roles/{id}` → `VendorRole`; translations loaded on index/show):

```jsonc
{ "id": 12,
  "vendor_id": 14,
  "name": "Owner",                      // current locale
  "description": "Full access…",        // current locale, nullable
  "permission_type": 2,                 // INT on read
  "permissions": ["…"],                 // null for an ALL role
  "admins_count": 3,
  "created_at": "…",
  "updated_at": "…",
  "translations": [                     // when eager-loaded
    { "locale": "en", "name": "Owner", "description": "Full access…" },
    { "locale": "ar", "name": "المالك", "description": "…" }
  ] }
```

> **Unlike `tenant-roles.md`'s `BaseTenantRoleResource`/`TenantRoleResource` (both of which omit
> `tenant_id`), `VendorRoleResource` DOES expose `vendor_id`** on every response — list, detail,
> and the `/all` collection. Nested vendor-admin resources also expose role `name` /
> `description` via `BaseVendorRoleResource`.

**Catalogue** (`GET /vendor-permissions`) — an object keyed by resource slug, same shape as the
platform and tenant catalogues:

```jsonc
{ "my-vendor": { "name": "…", "sort": 10,
                 "permissions": [
                   { "key": "my-vendor.show", "name": "…" },
                   { "key": "my-vendor.update", "name": "…" }
                 ] },
  "vendor-staff": { "name": "…", "sort": 11,
                 "permissions": [
                   { "key": "vendor-staff.show", "name": "…" },
                   { "key": "vendor-staff.create", "name": "…" },
                   { "key": "vendor-staff.update", "name": "…" },
                   { "key": "vendor-staff.destroy", "name": "…" },
                   { "key": "vendor-staff.export", "name": "…" },
                   { "key": "vendor-staff.import", "name": "…" }
                 ] },
  "vendor-roles": { "name": "…", "sort": 12,
                 "permissions": [
                   { "key": "vendor-roles.show", "name": "…" },
                   { "key": "vendor-roles.create", "name": "…" },
                   { "key": "vendor-roles.update", "name": "…" },
                   { "key": "vendor-roles.destroy", "name": "…" }
                 ] } }
```

This is the **entire** catalogue as of `Modules/VendorAdmin/config/vendor_acl.php:9-78` — three
resource groups (`my-vendor`, `vendor-staff`, `vendor-roles`); other modules may merge additional
groups into `core()->getVendorACL()` at boot but none currently do. Backed by
`VendorPermissionRepository::getAllPermissions()` → `core()->getVendorACL()`
(`VendorPermissionRepository.php:13-16`); served by
`PermissionsController::index()` (`Admin/PermissionsController.php:33-46`), which — unusually for
this codebase — catches its own exception and returns a **hand-rolled** `errorResponse([],
'…something-went-wrong', 500)` rather than delegating to `BaseController::internalServerErrorResponse()`
(this controller does not extend `BaseController`). `VendorPermissionsApiService` parses this
identically to `PermissionsApiService`/`TenantPermissionsApiService`: sorted by `sort`, cached for
the session with `shareReplay`, cache cleared on failure.

## Validation Rules

Mirrors `StoreVendorRoleRequest` / `UpdateVendorRoleRequest`
(`Modules/VendorAdmin/App/Http/Requests/Admin/VendorRole/`).

| Field              | Backend rule                                                                                   | Client enforcement |
| -------------------- | -------------------------------------------------------------------------------------------------- | ------------------- |
| `en.name` / `ar.name` | required, string, max 255; unique per vendor + locale | `Validators.required` + `maxLength(255)` on each locale group |
| `en.description` / `ar.description` | nullable; when present min 3 / max 5000 | optional description validator |
| `permission_type`   | required, `in:all,custom`      | radio bound to the int enum; converted to string on submit |
| `permissions`       | array, `required_if:permission_type,custom`; each element a known vendor ACL key | `applyPermissionRequirement()` sets `required` on submit when Custom and empty; matrix restricted to catalogue keys |
| `vendor_id`         | **create only**: required, integer, `exists:vendors,id`; **absent** on update | required select on create; not rendered/sent on edit |

Form uses `<app-translatable-input>` for EN/AR name + description, matching Tenant Roles.

## Verified Contract Constraints

1. **CRITICAL — `GET /vendor-roles` and `GET /vendor-roles/{id}` both 500 on this surface, as
   shipped.** `VendorRoleController` never overrides `indexWith()`/`showWith()`
   (grep confirms no override in the file), so both inherit `BaseController`'s default
   `['tenant']` (`BaseController.php:56-58,124-127`). `VendorRole` has **no `tenant()` relation** —
   only `vendor()` (`VendorRole.php:48-51`). Eager-loading a relation the model doesn't define
   throws `Illuminate\Database\Eloquent\RelationNotFoundException` at query-execution time
   (`Builder::getRelation()`, `vendor/laravel/framework/.../Builder.php:960-971`), with message
   `"Call to undefined relationship [tenant] on model [...VendorRole]."` — a message that contains
   neither "not found" (lowercase substring check in
   `BaseController::handleNotFoundException()`, `BaseController.php:326-327`) nor any other
   recognized token, so **both actions fall through to `internalServerErrorResponse()` → HTTP
   500** for every call, regardless of id or filters. Confirmed this is Admin-surface-specific: the
   `vendor-api` self-service `VendorRoleController` (`Vendor/VendorRoleController.php:79,114`)
   passes `[]` for `with` explicitly on both `index()`/`show()` and never hits this path — only the
   Admin oversight surface inherits the buggy default. **This is the single most severe defect in
   this feature** — build the frontend against the documented contract shape, but flag this as a
   release blocker (Known Limitations GAP-A), not a corner case.
2. **`GET /vendor-roles` (paginated) applies no server-side filter at all, regardless of query
   string.** `VendorRoleController` does not override `BaseController::indexFilters()`, so it
   inherits the default whitelist (`search, status, blocked, tenantId, verified, createdBetween,
   createdBy, updatedBy, deletedBy` — `BaseController.php:42-53`). `VendorRoleFilter` implements
   only `vendorId()`, `permissionType()`, `dateRange()` (`VendorRoleFilter.php:16-33`) — **none of
   which are in that whitelist**. Every filter key the frontend could send is therefore silently
   dropped before it ever reaches `EloquentFilter`. There is no `search` because there is no name
   field to search (Scope). Do not build a filter-bar for this list expecting any query param to
   narrow results — none currently do.
3. **`GET /vendor-roles/all` supports `?permissionType=` only, never `?vendorId=`.**
   `VendorRoleController::getAllWithoutPagination()` reads `request()->only(['permissionType'])`
   (`VendorRoleController.php:91`) — a hand-picked whitelist, unlike the paginated list's inherited
   one, but it still omits `vendorId` even though `VendorRoleFilter::vendorId()` exists and is
   actively used by the `vendor-api` surface (`Vendor/VendorRoleController.php:77-78,97`
   force-injects `vendorId` from auth context there). **Neither Admin-surface list endpoint can be
   scoped to one vendor via the query string** — worse than `tenant-roles.md`'s equivalent gap
   (GAP-C there), where the paginated list at least honored `?tenantId=` as a fallback. There is no
   working fallback here. Flagged in Known Limitations as GAP-B.
4. **`permission_type` uses a third, independent generated enum** — `VendorRolePermissionType`
   (`Modules/VendorAdmin/App/Enums/VendorRolePermissionType.php`), paired with its own
   `VendorRolePermissionTypeCast` (`Modules/VendorAdmin/App/Casts/VendorRolePermissionTypeCast.php`).
   The int values (`1`=ALL, `2`=CUSTOM) and write-time string literals (`'all'`/`'custom'`) match
   both `RolePermissionType` (platform) and `TenantRolePermissionType`, so the C2 contract shape
   from `frontend-implementation-plan.md` §4.2 applies identically here too — but there are now
   **three** separately generated TypeScript types for what looks like one concept. The codegen
   pipeline (plan.md §9.3) must keep `VendorRolePermissionType` distinct from the other two; do not
   alias or merge them even though today they are structurally identical — a future divergence in
   any one enum would silently break the others if collapsed into a shared type.
5. **Permission-key validation IS enforced on this (Admin) surface — the inverse of
   `tenant-roles.md` Constraint #5.** `StoreVendorRoleRequest`/`UpdateVendorRoleRequest` apply
   `Rule::in(VendorAclPermissionKeys::all())` to every `permissions.*` element
   (`StoreVendorRoleRequest.php:28`, `UpdateVendorRoleRequest.php:18`), where
   `VendorAclPermissionKeys::all()` flattens `config('vendor-acl')` — the same tree
   `GET /vendor-permissions` serves (`VendorAclPermissionKeys.php:18-31`). Unlike
   `ValidTenantPermissionKeysRule` (which the tenant-roles Admin surface does **not** apply — a
   documented gap there), this surface rejects an unknown permission key with a normal `422` on
   both create and update. Do not treat unknown-key tolerance as a universal cross-guard pattern —
   verify per feature.
6. **Two ACL namespaces share the literal string `vendor-roles.*` but mean different things — do
   not conflate them.** `config('acl')` (merged from `Modules/VendorAdmin/config/acl.php:41-62`)
   is the **Admin-guard** permission tree that gates this controller's own middleware
   (`permission:vendor-roles.show` etc. — what an Admin operator needs to use this screen).
   `config('vendor-acl')` (merged from `Modules/VendorAdmin/config/vendor_acl.php:56-77`) is the
   **vendor-portal catalogue** — what a `VendorRole`'s own `permissions` array may contain, i.e.
   what a vendor role can grant to vendor staff. Both trees happen to define a `vendor-roles` group
   with the same four key strings (`show`/`create`/`update`/`destroy`), but they are validated,
   served, and generated from entirely separate config files and separate generated TS unions
   (`PermissionKey` analogue vs. `VendorAclPermissionKey`). A permission check on this controller
   and a permission grant stored inside a role are never the same lookup.
7. **`vendor_id` is required on create, immutable after.** `StoreVendorRoleRequest.php:25`
   requires it (`required`, `integer`, `exists:vendors,id`); `UpdateVendorRoleRequest` has no
   `vendor_id` rule at all (`UpdateVendorRoleRequest.php:13-20`). Per plan.md §5.1 rule 1,
   `vendor_id` **is** a legitimate request-body field on this cross-vendor admin surface (unlike
   the vendor-portal self-service surface, where it is always forced from auth context and never
   accepted from the body — `Vendor/VendorRoleController.php` has no `vendor_id` in either
   FormRequest).
8. **The privilege grant-ceiling policy never fires on this surface — same architecture as
   `tenant-roles.md` Constraint #6.** `VendorRoleService::createOne()`/`updateOne()`/`deleteOne()`
   accept an optional `?VendorAdmin $actor` that feeds
   `VendorAdminPrivilegePolicy::assertCanGrantRolePayload()`
   (`VendorRoleService.php:53-60,94-101`). `VendorRoleController` (Admin/`admin-api`) calls
   `handleStore()`/`handleUpdate()`/`handleDestroy()`, which in turn call
   `createOne($request->validated())` / `updateOne($request->validated(), $id)` /
   `deleteOne($id)` with **no actor argument** (`BaseController::handleStore/handleUpdate/handleDestroy`,
   `BaseController.php:211-248`), so `$actor` is always `null` and every policy branch that
   requires an actor is skipped. **A Platform Admin can always grant `all` or any catalogue
   permission on any vendor's role — a 403 for a privilege-ceiling refusal cannot happen from this
   surface.** (It does happen on the `vendor-api` self-service surface, where
   `Vendor/VendorRoleController::actor()` passes the real authenticated `VendorAdmin` and maps
   `VendorAdminPrivilegeDeniedException` to `403` — `Vendor/VendorRoleController.php:135-136,148-149,161-162`
   — out of scope here; do not port that 403 handling into this feature's error states.)
9. **A delete-in-use refusal degrades to a generic 500 on this surface — same gap shape as
   `tenant-roles.md` Constraint #7, confirmed independently.** `VendorRoleService::deleteOne()`
   throws a **plain `Exception`** (not a dedicated exception class) when the role still has
   assigned vendor admins (`VendorRoleService.php:128-130`,
   message key `vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role`, English text
   "A role with staff assigned to it cannot be deleted." — `lang/en/app.php:107`). The `vendor-api`
   controller catches this exact message string and maps it to `422`
   (`Vendor/VendorRoleController.php:164-166`) — note: **422, not 400** as on platform Roles or the
   tenant-roles convention documented elsewhere. The **Admin** controller has no such catch —
   `handleDestroy()` (inherited from `BaseController.php:239-248`) only catches the generic
   `Exception` and routes it through `handleNotFoundException()`, whose substring check for "not
   found" does not match the in-use message, so it falls through to `internalServerErrorResponse()`
   → **HTTP 500** with a generic "something went wrong" body, discarding the assigned-admin
   context entirely (there isn't even a count in the message to discard, unlike platform Roles').
   **Do not build a structured delete-refusal UI for this surface** — render the 500 through the
   generic error-state path, and treat this as a backend defect to flag (Known Limitations GAP-C).
10. **Cross-vendor ownership is not re-checked on update/delete from this surface.**
    `VendorRoleService::updateOne()`/`deleteOne()` call `requireVendorOwnership()` only when
    `$actor !== null` (`VendorRoleService.php:94-95,121-123,147-152`). The Admin controller never
    passes an actor (Constraint #8), so this check never runs — consistent with the Platform Admin
    being cross-vendor by design (plan.md §5), but it means there is no server-side defense-in-depth
    here beyond the permission middleware: any operator holding `vendor-roles.update`/`.destroy`
    can mutate any vendor's role by id with no ownership re-validation.
11. **No 422 keys are dotted, because there is nothing nested.** Unlike `roles.md`/
    `tenant-roles.md` (`en.name`, `ar.description`), every validated field here
    (`permission_type`, `permissions`, `permissions.*`, `vendor_id`) is top-level or a flat array
    index — the form has no per-locale `FormGroup`s and `mapLaravelErrorsToForm` needs no
    locale-aware alias handling for this feature specifically.
12. **Writes are message-only.** Create/update/delete return an envelope with no `data`; an
    `undefined` unwrap result **is** success. Toast local i18n copy and navigate; never read a
    returned id.
13. **`?vendorId=` is sent only as a client-side breadcrumb, not as a trusted server filter — see
    Constraints #2/#3.** The backend currently drops it, so `VendorRolesApiService.listAll()`
    filters returned rows by `vendor_id` in memory. `X-Tenant-ID` is never sent — that header
    belongs to the vendor/guest-storefront surfaces only (plan.md §4.4), and this is an
    `admin-api` surface regardless.
14. **Gating is UX only.** Every mutating control is behind `*appHasPermission` with generated
    `vendor-roles.*` keys; the server re-checks and the UI must still render a refusal correctly.

## Error Handling

| Status | Where it occurs                                             | Rendering |
| ------ | ------------------------------------------------------------- | ----------- |
| `500`  | **every** `GET /vendor-roles` and `GET /vendor-roles/{id}` call (Constraint #1) | Error state with retry; this is the default/expected response today, not an edge case — treat the whole list/detail screen as broken pending a backend fix |
| `422`  | create/update validation, including an unknown permission key (Constraint #5) | Field-level (`permission_type`, `permissions`, `vendor_id` are all top-level keys — no dotted mapping needed); unmapped keys become the inline summary |
| `404`  | unknown id on update/delete (the service's `findOneById()` throws a not-found `Exception` whose message contains "not found", correctly detected by `handleNotFoundException`) | Not-found state (form); never a logout. **Note:** `show()`'s 404 path is masked by the Constraint #1 bug — a genuinely-missing id and an existing id both currently surface as 500 on `GET /vendor-roles/{id}`, because the `RelationNotFoundException` fires before the not-found check can be reached |
| `500`  | delete refusal for a role still assigned to vendor admins (Constraint #9 — 500, not the `vendor-api` surface's 422) | Generic error-state rendering (retry / toast); the specific in-use message never reaches the client on this surface — documented backend gap, not an intended contract |

Never happens here: a 403 for a privilege-ceiling refusal (Constraint #8 — structurally impossible
from this surface), a 422/400 delete-in-use response (Constraint #9 — the surface returns 500
instead), or a session-ending redirect from a 404/422/500 on any vendor-roles screen (only 401
triggers renewal).

## Screen States

| Screen             | States |
| -------------------- | -------- |
| Vendor role list    | loading · error + retry · choose-vendor prompt · ready: table rows from `/vendor-roles/all`, locally filtered by `vendor_id`, sorted/paginated in memory · plain empty (→ "create" only when permitted). **No trusted server-side vendor filter** — Constraint #2/#3 remains a backend gap |
| Vendor role form    | loading (catalogue, then role on edit) · error + retry · not-found (bad id on edit) · ready: form with `vendor_id` select shown **only on create** and disabled/absent on edit, permission-type radio, permission matrix — **no name/description field anywhere** (Scope) · inline summary + per-field errors (all top-level, no dotted keys) · unsaved-changes confirm on navigate away |
| Vendor role detail  | **Currently always the error state**, per Constraint #1. Once fixed: loading · error + retry · not-found · ready: summary (`vendor_id` as owning vendor, permission type, `admins_count`) + permission list ("grants everything" for ALL; labelled keys for custom) — no name/description to render |

Double-submit protection mirrors `roles.md`: submit disabled while busy; `begin()` refuses a
second start while busy or under a 429 cooldown.

## i18n and RTL

- Every user-visible string from `public/i18n/{en,ar}.json` under a `vendorRoles`/`marketplace`
  tree distinct from the platform `roles` and `tenantRoles` trees, including permission-type chip
  labels — the generated `VendorRolePermissionType` labels are English fallbacks only.
- Catalogue group/permission labels arrive already localized (`vendoradmin::app.admin.vendor_roles.*`
  and `vendoradmin::app.vendor.*` lang keys resolved server-side via `Accept-Language`) and render
  verbatim.
- No translatable-input block exists on this feature's form (Scope) — there is nothing to render
  per-locale.
- Logical CSS properties throughout; verified in light/dark, LTR/RTL, and stacked-card layout
  under 768 px.

## Shared Building Blocks

Reuses most blocks introduced by `roles.md`: `data-table`, `filter-bar` (though its query-string
wiring is inert here per Constraint #2 — keep the search/vendor inputs client-side-only until the
backend adds real filtering), `permission-matrix`, `not-found-state`,
`shared/utils/list-query.ts`. **Does NOT reuse `translatable-input`** — there is no per-locale data
on this feature (Scope). The `permission-matrix` component needs no vendor-specific variant to
render the catalogue itself — `GET /vendor-permissions` has the identical keyed-object shape as
`GET /permissions`/`GET /tenant-permissions` — and because `ValidTenantPermissionKeysRule`'s
vendor-surface analogue (`Rule::in(VendorAclPermissionKeys::all())`) **is** enforced server-side
here (Constraint #5), the matrix's client-side "restrict to known keys" behavior is a defense-in-
depth nicety rather than the only backstop, unlike on `tenant-roles.md`. Also reused:
`entity-select`/`<app-vendor-select>` for the create form's required `vendor_id` field and for the
list's (currently client-side-only) vendor filter — a new consumer of that shared control if no
prior feature has built a vendor picker yet.

## Verification

- `vendor-roles-api.service.spec.ts` asserts: path/verb per endpoint against the route file;
  `permission_type` string-on-write vs int-on-read; an All payload omits `permissions`; `vendor_id`
  is sent on create and stripped on update; no export helpers are callable; `listAll()` calls
  `/vendor-roles/all` and filters the response in memory by `vendor_id`.
- `vendor-permissions-api.service.spec.ts` should mirror
  `permissions-api.service.spec.ts`/`tenant-permissions-api.service.spec.ts` (keyed-object parsing,
  session caching, cache clearing after error).
- Component specs should mirror `role-*.component.spec.ts` from `roles.md`, minus every
  translatable-input assertion (not applicable here), plus: the list and detail screens render the
  error state for every `GET` call against a backend exhibiting the Constraint #1 bug (do not skip
  this scenario as "always failing" — it is the documented current reality and must have a
  deliberate, tested error UI rather than an unhandled console error); the create form's `vendor_id`
  field disappears on edit; a delete attempt on a role with assigned admins renders the generic
  500 error state, never a structured "N admins assigned" message.
- `Modules/VendorAdmin/Tests/Feature/VendorRoleControllerTest.php` exists but **exercises only the
  `vendor-api` (self-service) surface** (`/api/vendor/v1/vendor-roles`) — index isolation, dropdown
  isolation, 404-on-foreign-role, plus the `vendor_id` backfill migration correctness. It contains
  **no coverage of the `admin-api` surface documented here**, and per a note in the test file itself
  ("this test file is written but not executed... exists for a later human run") its assertions are
  not confirmed to currently pass either. The Constraint #1 `RelationNotFoundException` bug and the
  Constraint #2/#3 filter gaps are read directly from source (`BaseController.php`,
  `VendorRoleController.php`, `VendorRoleFilter.php`, `VendorRole.php`), not confirmed by an
  executed test against this surface.

## Known Limitations and Open Questions

- **GAP-A (CRITICAL) — `GET /vendor-roles` and `GET /vendor-roles/{id}` always 500.** Constraint
  #1. `VendorRoleController` must override `indexWith()`/`showWith()` to return `[]` (or a real
  `vendor` relation, if the frontend wants an eager-loaded vendor object instead of just the raw
  `vendor_id` scalar) instead of inheriting `BaseController`'s `['tenant']` default. This blocks
  the list and detail screens entirely until fixed — recommend flagging as a release blocker, not
  a nice-to-have.
- **GAP-B — no server-side vendor filter on either list endpoint.** Constraints #2/#3.
  `VendorRoleFilter::vendorId()` exists and is proven to work (the `vendor-api` surface uses it
  today), but neither `VendorRoleController::indexFilters()` (not overridden) nor
  `getAllWithoutPagination()`'s hand-picked whitelist forward it. The Admin surface cannot scope
  a role picker or a filtered list to one vendor via the query string at all — worse than
  `tenant-roles.md`'s equivalent GAP-C, which at least had a working paginated-list fallback.
  Recommended backend fix: add `vendorId` to both filter whitelists.
- **GAP-C — delete-in-use returns 500, not a structured error.** Constraint #9. The Admin surface
  should either gain its own catch for the in-use `Exception` message (mirroring the `vendor-api`
  controller's `422`, or platform Roles' `400`) or the base `handleNotFoundException` path should
  be widened. Recommended backend fix, not a frontend workaround. Note the inconsistency this
  reveals even within the codebase: platform Roles uses `400` for delete-in-use, the `vendor-api`
  vendor-roles surface uses `422` for the identical situation — there is no single project-wide
  convention for this status code to point future backend work at.
- **GAP-D — bilingual name/description now shipped.** Backend added `vendor_role_translations`
  (Astrotomic) with EN/AR labels; frontend mirrors Tenant Roles forms, list columns, search, and
  dropdown labels. Historical notes about "no name field" in older audits no longer apply.
- **Privilege-ceiling policy is architecturally unreachable here, not merely untested** —
  Constraint #8. If a future change ever threads an acting admin through this controller, every
  assumption in this doc about "no 403 from this surface" would need re-verification.
- **Three near-identical `permission_type` enums now exist project-wide** (`RolePermissionType`,
  `TenantRolePermissionType`, `VendorRolePermissionType`) — Constraint #4. The codegen pipeline
  (plan.md §9.3, D11) must be re-verified whenever any one of the three changes shape, to confirm
  it still emits three distinct TypeScript types rather than silently collapsing them.
