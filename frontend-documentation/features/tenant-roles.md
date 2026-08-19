# Tenant Roles & Permissions — Tenancy

## Scope

Platform admin's oversight of **tenant-level** roles for the `admin-api` guard: the roles that
govern what a Tenant Admin (a tenant's own staff account, see `tenant-admins.md`) can do inside
its tenant. This is **not** the tenant-api self-service surface — a Tenant Owner/Admin manages
their own roles through `Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantRoleController.php`
under `/api/tenant/v1/tenant-roles`, a separate feature outside this doc's scope. The Platform
Admin surface documented here is **cross-tenant by design**: one screen set can read and write
every tenant's role catalog, gated only by `tenant-roles.*` permission keys — never by tenant
membership.

A tenant role is a named, English/Arabic-translatable grant that either carries **every** tenant
permission or a **custom** subset of them (`permission_type`: ALL | CUSTOM) — structurally the
same shape as the platform Roles feature (`roles.md`), which this feature almost exactly mirrors.
The load-bearing difference: a tenant role also carries a **required `tenant_id`** at creation —
it belongs to exactly one tenant, not the platform.

Screens cover list, create, edit, and detail, reusing the CRUD blueprint and shared building
blocks (`data-table`, `filter-bar`, `translatable-input`, `permission-matrix`) introduced by
`roles.md`.

Users: platform operators holding `tenant-roles.*` permissions.

Spec: `specs/028-tenant-admin-audit` (GAP-001 — "Tenant Owner/Admin cannot manage roles" — added
the tenant-facing surface and the tenant-scoping fixes referenced throughout this doc; no
dedicated spec-kit slug exists yet for the Platform-Admin oversight surface itself). Source:
`Modules/TenantAdmin/App/Http/Controllers/Admin/{TenantRoleController,PermissionsController}.php`,
`Modules/TenantAdmin/App/Http/Requests/Admin/TenantRole/`,
`Modules/TenantAdmin/App/resources/Admin/TenantRole/`, `Modules/TenantAdmin/App/Services/{TenantRoleService,TenantRolePrivilegePolicy}.php`,
`Modules/TenantAdmin/App/Repositories/{TenantRoleRepository,TenantPermissionRepository}.php`,
`Modules/TenantAdmin/App/Filters/TenantRoleFilter.php`,
`Modules/TenantAdmin/App/Models/{TenantRole,TenantRoleTranslation}.php`,
`Modules/TenantAdmin/App/Enums/TenantRolePermissionType.php`,
`Modules/TenantAdmin/config/tenant_acl.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/TenantAdmin/routes/admin-api.php:27-39` · Middleware: `TenantRoleController.php:32-35`,
`PermissionsController.php:30`

| Operation                    | Method   | Path                 | Permission middleware  | Frontend method                     |
| ----------------------------- | -------- | -------------------- | ----------------------- | ------------------------------------ |
| Tenant permission catalogue   | `GET`    | `/tenant-permissions` | auth only               | `TenantPermissionsApiService.catalogue()` |
| List tenant roles             | `GET`    | `/tenant-roles`       | `tenant-roles.show`     | `TenantRolesApiService.list(query)`  |
| Tenant role list (unpaged)    | `GET`    | `/tenant-roles/all`   | `tenant-roles.show`     | `TenantRolesApiService.listAll(search?)` |
| Show tenant role              | `GET`    | `/tenant-roles/{id}`  | `tenant-roles.show`     | `TenantRolesApiService.show(id)`     |
| Create tenant role            | `POST`   | `/tenant-roles`       | `tenant-roles.create`   | `TenantRolesApiService.create(payload)` |
| Update tenant role            | `PUT`    | `/tenant-roles/{id}`  | `tenant-roles.update`   | `TenantRolesApiService.update(id, payload)` |
| Delete tenant role            | `DELETE` | `/tenant-roles/{id}`  | `tenant-roles.destroy`  | `TenantRolesApiService.destroy(id)`  |

- **There is no `/tenant-roles/list-dropdown` route.** Unlike platform Roles (`/roles/list-dropdown`,
  auth-only) and unlike Tenant Branches (`/tenant-branches/list-dropdown`), the only unpaged
  endpoint on this surface is `/tenant-roles/all`, and it **is** gated by `tenant-roles.show`
  (`TenantRoleController.php:32`) — not auth-only. An operator picking a role for a Tenant Admin
  form must hold `tenant-roles.show`; there is no permission-light picker route here.
- **`/tenant-roles/all` is NOT tenant-scoped.** `TenantRoleController::getAllWithoutPagination()`
  reads only `request()->only(['search'])` (`TenantRoleController.php:91`) — no `tenantId` filter
  is applied, unlike the paginated `index()`. Calling it returns every tenant's roles mixed
  together with no owning-tenant filter available. **Do not use this endpoint to populate a
  tenant-scoped role picker** (e.g. the role field on a Tenant Admin create form) — use
  `GET /tenant-roles?tenantId=<id>&per_page=<n>` instead, which does respect `tenantId`
  (see Endpoints constraint below). This is a real gap relative to the platform Roles /
  Tenant Admins pattern, not a documentation simplification.
- **`GET /tenant-roles` supports `?tenantId=`, inherited, not hand-rolled.**
  `TenantRoleController` does not override `BaseController::indexFilters()`, so it inherits the
  default filter whitelist — `search, status, blocked, tenantId, verified, createdBetween,
  createdBy, updatedBy, deletedBy` (`BaseController.php:42-53`) — but `TenantRoleFilter` only
  implements `search()` and `tenantId()` (`TenantRoleFilter.php`); every other inherited filter
  key is silently ignored by EloquentFilter (no matching method). Only `search` and `tenantId`
  are functional on this list.
- **No export endpoint** — mirrors platform Roles (FR-044 equivalent); no roles screen offers
  export.
- Tenant roles never send multipart.

## Screens

Sidebar group **Tenancy → Tenant Roles** (co-located with Tenant Admins, Tenant Branches, Tenant
Settings under the Tenancy nav group per `frontend-implementation-plan.md` §Nav). All routes
lazy-loaded; guard failure redirects to `/forbidden` and never ends the session.

| Route                    | Screen      | Route permission        | Other guards          |
| ------------------------- | ----------- | ------------------------ | ---------------------- |
| `/tenant-roles`           | Role list   | `tenant-roles.show`      | —                      |
| `/tenant-roles/new`       | Create form | `tenant-roles.create`    | `unsavedChangesGuard`  |
| `/tenant-roles/:id`       | Detail      | `tenant-roles.show`      | —                      |
| `/tenant-roles/:id/edit`  | Edit form   | `tenant-roles.update`    | `unsavedChangesGuard`  |

Unlike platform Roles, the create form's catalogue call (`GET /tenant-permissions`) is auth-only,
but the role picker used elsewhere (Tenant Admin forms) is **not** — see the Endpoints
constraints above. The list screen must expose a tenant filter (`<app-tenant-select>` fed by
`GET /tenants/list-dropdown`, per plan.md §5.2) since this is a cross-tenant list with no default
scope; every row must also show its owning tenant, since two rows from different tenants would
otherwise be indistinguishable (plan.md §5.2).

## Models

`TenantRole` (list row), `TenantRoleDetail` (+ `translations[]`), `TenantRoleTranslation`,
`TenantRolePayload` / `TenantRoleTranslationPayload` (writes — the create payload additionally
carries `tenant_id`), `TenantRoleListQuery` (list params, including `tenantId`), and the
catalogue models `TenantPermissionCatalogue` / `TenantPermissionCatalogueGroup` (`domain/models/`).
`permission_type` reads as a **separate** generated int enum, `TenantRolePermissionType` (`1` =
ALL, `2` = CUSTOM) — see Verified Contract Constraints #1 for why this must not be conflated with
the platform `RolePermissionType`. Tenant permission keys come from a generated
`TenantPermissionKey` union, distinct from the platform `PermissionKey` union, and are likewise
treated as opaque strings outside the catalogue boundary.

## Payload and Response Shapes

**Create** (`POST /tenant-roles` — JSON):

```jsonc
{
  "en": { "name": "Branch Manager", "description": "Manages a single branch" },
  "ar": { "name": "مدير الفرع",     "description": null },
  "permission_type": "custom",                      // STRING on write, matches platform Roles
  "permissions": ["tenant-admins.show", "tenant-admins.update"],
  "tenant_id": 7                                     // REQUIRED — see Constraint #2
}
```

**Update** (`PUT /tenant-roles/{id}` — JSON): identical shape, **minus `tenant_id`** —
`UpdateTenantRoleRequest` has no `tenant_id` rule, so a role's owning tenant cannot be
reassigned after creation. Sending it is not validated and has no effect through this contract
(the Service's `updateOne()` does not consume it).

Built by `TenantRolesApiService.toTenantRolePayload()`, mirroring `RolesApiService.toRolePayload()`:
translations trimmed, blank descriptions become `null`, permission keys de-duplicated,
`permissions` omitted (not sent as `[]`) when `permission_type` is `all`.

**List row** (`GET /tenant-roles` → `Paginated<TenantRole>`, per `BaseTenantRoleResource`):

```jsonc
{ "id": 12, "name": "Branch Manager", "description": "…",
  "permission_type": 2,                 // INT on read
  "permissions": ["…"],                 // null for an ALL role
  "admins_count": 3 }                   // tenant_admins_count, aliased
```

> **The list row does NOT include `tenant_id`.** `BaseTenantRoleResource::toArray()`
> (`BaseTenantRoleResource.php:16-24`) exposes only `id, name, description, permission_type,
> permissions, admins_count` — no `tenant_id`, no nested `tenant` object, unlike
> `TenantAdminResource`, which does expose both `tenant_id` and (when loaded) the relation. **If
> the list needs to render an "owning tenant" column** (required per plan.md §5.2's cross-tenant
> UI rule), the frontend cannot get it from this resource — it must either request the detail
> resource per row (also lacking `tenant_id` — see below) or the backend must add the field. This
> is a real gap, not a simplification; flagged in Known Limitations.

**Detail** (`GET /tenant-roles/{id}` → `TenantRoleDetail`, per `TenantRoleResource`): the above
plus `created_at`, `updated_at`, and `translations[]`. **Also has no `tenant_id`**
(`TenantRoleResource.php:16-30`) — the detail resource does not expose it either, and does not
eager-load the `tenant` relation (compare `TenantRoleController::showWithCount()` which loads
only `tenantAdmins`, not `tenant`). The detail screen therefore cannot render which tenant a role
belongs to from this response.

**Catalogue** (`GET /tenant-permissions`) — an **object keyed by resource slug**, same shape as
the platform catalogue:

```jsonc
{ "roles": { "name": "Roles", "sort": 11,
             "permissions": [
               { "key": "roles.show", "name": "Show" },
               { "key": "tenant-roles.show", "name": "Show" },
               { "key": "tenant-roles.create", "name": "Create" },
               { "key": "tenant-roles.update", "name": "Update" },
               { "key": "tenant-roles.destroy", "name": "Destroy" }
             ] },
  "tenant-admins": { "name": "Tenant Admins", "sort": 12,
             "permissions": [
               { "key": "tenant-admins.show", "name": "Show" },
               { "key": "tenant-admins.create", "name": "Create" },
               { "key": "tenant-admins.update", "name": "Update" },
               { "key": "tenant-admins.destroy", "name": "Destroy" },
               { "key": "tenant-admins.export", "name": "Export" },
               { "key": "tenant-admins.import", "name": "Import" }
             ] } }
```

This is the **entire** catalogue as of `Modules/TenantAdmin/config/tenant_acl.php` — only two
resource groups exist (`roles`, `tenant-admins`); other modules may merge additional groups into
`core()->getTenantACL()` at boot but none currently do. **`roles.show` is a dead catalogue entry**
— see Verified Contract Constraints #5. `TenantPermissionsApiService` parses this identically to
`PermissionsApiService`: sorted by `sort`, cached for the session with `shareReplay`, cache
cleared on failure.

## Validation Rules

Mirrors `StoreTenantRoleRequest` / `UpdateTenantRoleRequest`
(`Modules/TenantAdmin/App/Http/Requests/Admin/TenantRole/`).

| Field                 | Backend rule                                                                                     | Client enforcement |
| ---------------------- | -------------------------------------------------------------------------------------------------- | ------------------- |
| `en.name`/`ar.name`    | required, string, max 255, **unique per locale across ALL tenants** (`tenant_role_translations` scoped only by `locale`, not `tenant_id` — see Constraint #3) | `required` + `maxLength(255)` per locale |
| `en.description`/`ar.description` | nullable, string, `min:3` when present, max 5000 (note: **min 3**, not 6 as on platform Roles) | conditional min/max; blank normalizes to `null` |
| `permission_type`     | required, `in:all,custom`                                                                           | radio bound to the int enum; converted to string on submit |
| `permissions`          | array, `required_if:permission_type,custom` — **NOT validated against the tenant ACL catalogue on this surface** (see Constraint #4) | `applyPermissionRequirement()` sets `required` on submit when Custom and empty |
| `tenant_id`            | **create only**: required, integer, `exists:tenants,id` (`StoreTenantRoleRequest.php:41`); **absent** on update | required select (`<app-tenant-select>`) on create; not rendered/sent on edit |

## Verified Contract Constraints

1. **`permission_type` uses a distinct generated enum from platform Roles**
   (`TenantRolePermissionType`, `TenantRolePermissionTypeCast`), not a shared/reused
   `RolePermissionType`. The int values happen to match (`1`=ALL, `2`=CUSTOM) and the write-time
   string literals happen to match (`'all'`/`'custom'`), so **the C2 contract shape from
   `frontend-implementation-plan.md` §4.2 applies identically** — dual representation, int on
   read, string on write — but the generated TypeScript types must NOT be aliased to each other:
   a future divergence (e.g. a third tenant-only permission type) would silently break if the two
   enums were treated as one type. Confirmed via `Modules/TenantAdmin/App/Enums/TenantRolePermissionType.php`
   and `Modules/TenantAdmin/App/Casts/TenantRolePermissionTypeCast.php`, both independent of the
   Admin module's equivalents.
2. **The permission key namespace differs from platform Roles and even from itself.** Tenant ACL
   keys are `tenant-roles.*` and `tenant-admins.*` (kebab-case, matching the platform convention),
   but the catalogue's `roles` group also contains a legacy `roles.show` key with no `tenant-`
   prefix (`config/tenant_acl.php:9-12`) — see Constraint #5. Do not assume every key in the
   tenant catalogue carries a `tenant-` prefix; they are opaque strings from the generated
   `TenantPermissionKey` union regardless.
3. **`tenant_id` is required on create, immutable after.** `StoreTenantRoleRequest.php:41`
   requires it; `UpdateTenantRoleRequest` has no `tenant_id` rule at all. This is the Admin
   surface's REQ-028-001 fix (comment in `StoreTenantRoleRequest.php:38-40`): "roles are now
   tenant-scoped... the field is required so no role can ever be left without an owner again."
   Per plan.md §5.1 rule 1, `tenant_id` **is** a legitimate request-body field on this cross-tenant
   admin surface (unlike the tenant/vendor self-service surfaces, where it must never be sent).
4. **Name uniqueness is NOT tenant-scoped — likely unintended.**
   `StoreTenantRoleRequest`/`UpdateTenantRoleRequest` apply
   `Rule::unique('tenant_role_translations', 'name')->where('locale', $locale)` with **no
   `tenant_id` predicate** (`StoreTenantRoleRequest.php:25-27`), and the migration's only unique
   index is `UNIQUE(tenant_role_id, locale)` (`2025_10_19_104900_create_tenant_role_translations_table.php:22`)
   — nothing enforces per-tenant name scoping at the DB level either. **In practice, two different
   tenants cannot both have a role named "Manager" in the same locale** — the second tenant's
   create/update will 422 on `en.name`/`ar.name` even though the roles are unrelated. Render the
   422 message as-is (it will read as a plain "already taken" collision); do not attempt to
   explain a tenant-scoping guarantee the backend does not provide. Flagged in Known Limitations
   as a likely backend bug, not papered over client-side.
5. **`ValidTenantPermissionKeysRule` is NOT applied on this (Admin) surface.** The rule exists
   (`Modules/TenantAdmin/App/Rules/ValidTenantPermissionKeysRule.php`) and rejects unknown
   permission keys against the tenant ACL catalogue, but it is wired into
   `Requests/Tenant/TenantRole/{Store,Update}TenantRoleRequest.php` only — **not** into the
   `Requests/Admin/TenantRole/` counterparts read for this doc. A Platform Admin can therefore
   submit a `permissions` array containing keys that do not exist in `tenant_acl.php` and the
   backend will accept and persist them (only `array` + `required_if` are checked). The
   permission-matrix component should still restrict selection to known catalogue keys client-side
   (as `roles.md` Constraint #5 already does for the platform surface, preserving unknown
   already-selected keys), because it is the only backstop here.
6. **The privilege grant-ceiling policy never fires on this surface.**
   `TenantRoleService::createOne()`/`updateOne()` accept an optional `?TenantAdmin $actingAdmin`
   that feeds `TenantRolePrivilegePolicy::assertCanGrantRolePayload()` (mirrors platform Roles'
   `AdminPrivilegeDeniedException`). `TenantRoleController` (Admin/`admin-api`) calls
   `createOne($request->validated())` / `updateOne($request->validated(), $id)` with **no second
   argument** (`TenantRoleController.php:103-116`), so `$actingAdmin` is always `null`, and the
   policy returns immediately for a `null` actor (`TenantRolePrivilegePolicy.php:29-31`). **A
   Platform Admin can always grant `all` or any catalogue permission on any tenant's role — a
   403 for a privilege-ceiling refusal cannot happen from this surface.** (It does happen on the
   `tenant-api` self-service surface, where `Tenant/TenantRoleController::actor()` passes the real
   authenticated `TenantAdmin` — out of scope here, but do not port that 403 handling into this
   feature's error states.)
7. **A delete-in-use refusal degrades to a generic 500 on this surface — a real gap versus
   platform Roles' clean 400.** `TenantRoleService::deleteOne()` throws
   `TenantRoleInUseException` (`TenantRoleService.php:126`) when the role still has assigned
   tenant admins. The `tenant-api` controller catches this type explicitly and maps it to
   `messageResponse($e->getMessage(), false, 400)` (`Tenant/TenantRoleController.php:191-192`).
   The **Admin** controller has no such catch — `handleDestroy()` (inherited from
   `BaseController.php:239-248`) only catches the generic `Exception` and routes it through
   `handleNotFoundException()`, which pattern-matches the message for the substring "not found"
   (`BaseController.php:326-327`); the in-use message does not contain that substring, so it falls
   through to `internalServerErrorResponse()` → **HTTP 500** with a generic
   "something went wrong" body, discarding the actual assigned-admin count. **Do not build a
   400-with-count delete-refusal UI for this surface** the way `roles.md` Constraint #6 documents
   for platform Roles — render the 500 through the generic error-state path instead, and treat
   this as a backend defect to flag (see Known Limitations), not a contract to design around.
8. **Cross-tenant ownership is not re-checked on update/delete from this surface.**
   `TenantRoleService::updateOne()`/`deleteOne()` accept an optional `?int $tenantId` for a
   defense-in-depth ownership check (`requireTenantOwnership()`,
   `TenantRoleService.php:157-168`), used by the `tenant-api` controller. The **Admin** controller
   never passes it (`TenantRoleController.php:113-121`), so `$tenantId` is always `null` and the
   check is skipped entirely — consistent with the Platform Admin being cross-tenant by design
   (plan.md §5), but it means there is no server-side defense-in-depth here beyond the permission
   middleware: any operator holding `tenant-roles.update`/`.destroy` can mutate any tenant's role
   by id with no ownership re-validation.
9. **422 keys are dotted** (`en.name`, `ar.description`), same as platform Roles — nested
   per-locale `FormGroup`s resolve `form.get('en.name')` natively.
10. **Writes are message-only.** Create/update/delete return an envelope with no `data`; an
    `undefined` unwrap result **is** success. Toast local i18n copy and navigate; never read a
    returned id.
11. **`search` matches the translated name only** (`whereHas('translations', ... 'name', 'LIKE',
    ...)`, `TenantRoleFilter.php:11-16`) — no other field is searched. An empty search is dropped
    from the query string.
12. **`?tenantId=` IS sent on this surface** — unlike the platform Roles feature (which never
    sends `tenant_id`/`X-Tenant-ID` at all, per `roles.md` Constraint #12), tenant roles are a
    cross-tenant admin resource and `tenantId` is the list's tenant filter (plan.md §5.1 rule 2).
    `X-Tenant-ID` header is still never sent — that header belongs to the vendor/guest-storefront
    surfaces only (plan.md §4.4).
13. **Gating is UX only.** Every mutating control is behind `*appHasPermission` with generated
    `tenant-roles.*` keys; the server re-checks and the UI must still render a refusal correctly.

## Error Handling

| Status | Where it occurs                                             | Rendering                                                                                                   |
| ------ | ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| `422`  | create/update validation, including the cross-tenant name collision (Constraint #4) | Field-level via dotted-key mapping; unmapped keys become the inline summary |
| `404`  | unknown id on show/update/delete (the service throws a not-found `Exception`, which the base controller's `handleNotFoundException` correctly detects via message substring) | Not-found state (detail/form); never a logout |
| `500`  | delete refusal for a role still assigned to tenant admins (Constraint #7 — **not** a 400 as on platform Roles) | Generic error-state rendering (retry / toast), because the specific in-use message and count never reach the client on this surface; **this is a documented backend gap**, not an intended contract |

Never happens here: a 403 for a privilege-ceiling refusal (Constraint #6 — structurally
impossible from this surface), a 400 delete-in-use response (Constraint #7 — the surface returns
500 instead), or a session-ending redirect from a 404/422/500 on any tenant-roles screen (only
401 triggers renewal).

## Screen States

| Screen           | States                                                                                                                                                                                                                                                                                                             |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Tenant role list  | loading · error + retry · ready: table rows (**no owning-tenant column populated from this list response** — see Payload Shapes; a `?tenantId=` filter is the practical scoping mechanism instead) · filtered-empty (search or tenant filter active → "clear filters") · plain empty (→ "create" only when permitted) · out-of-range page recovery |
| Tenant role form  | loading (catalogue, then role on edit) · error + retry · not-found (bad id) · ready: form with `tenant_id` select shown **only on create** and disabled/absent on edit · inline summary + per-locale/per-field errors, including the cross-tenant name-collision 422 · unsaved-changes confirm on navigate away |
| Tenant role detail | loading · error + retry · not-found · ready: summary (`name`, `description`, permission type, `admins_count`) + permission list ("grants everything" for ALL; labelled keys for custom) — **no owning-tenant field to render**, per Payload Shapes                                                              |

Double-submit protection mirrors `roles.md`: submit disabled while busy; `begin()` refuses a
second start while busy or under a 429 cooldown.

## i18n and RTL

- Every user-visible string from `public/i18n/{en,ar}.json` under a `tenantRoles`/`tenancy` tree
  distinct from the platform `roles` tree, including permission-type chip labels — the generated
  `TenantRolePermissionType` labels are English fallbacks only.
- Catalogue group/permission labels arrive already localized (`tenantadmin::app.tenant.*` lang
  keys resolved server-side via `Accept-Language`) and render verbatim.
- The translatable input renders one tab per locale with `dir` per panel, same as platform Roles.
- Logical CSS properties throughout; verified in light/dark, LTR/RTL, and stacked-card layout
  under 768 px.

## Shared Building Blocks

Reuses every block introduced by `roles.md` as-is: `data-table`, `filter-bar`,
`translatable-input`, `permission-matrix`, `not-found-state`, `shared/utils/list-query.ts`. The
`permission-matrix` component **needs no tenant-specific variant** to render the catalogue itself
— the `GET /tenant-permissions` response has the identical keyed-object shape as `GET
/permissions` — but because the tenant catalogue is materially smaller (two groups: `roles`,
`tenant-admins`, vs. the platform's full module set) and `ValidTenantPermissionKeysRule` is not
enforced server-side on this surface (Constraint #5), the matrix's client-side "restrict to known
keys" behavior carries more of the correctness burden here than on the platform surface. Also
reused: `entity-select`/`<app-tenant-select>` (fed by `GET /tenants/list-dropdown`, per plan.md
§5.2) for the create form's required `tenant_id` field and for the list's tenant filter — this is
a new consumer of that shared control, not introduced by this feature.

## Verification

- `tenant-roles-api.service.spec.ts` (to be written, mirroring `roles-api.service.spec.ts`) should
  assert: path/verb per endpoint against the route file; `permission_type` string-on-write vs
  int-on-read; an All payload omits `permissions`; `tenant_id` is sent on create and never on
  update; `listAll()` (`/tenant-roles/all`) sends **no** `tenantId` param even when a tenant filter
  is active in the list UI (Endpoints constraint) — a regression here would silently reintroduce a
  cross-tenant leak; a 500 (not 400) on delete-in-use is surfaced through the generic error path
  and never parsed for a count.
- `tenant-permissions-api.service.spec.ts` should mirror `permissions-api.service.spec.ts`
  (keyed-object parsing, session caching, cache clearing after error).
- Component specs should mirror `role-*.component.spec.ts` from `roles.md`, plus: the list's
  tenant filter round-trips through the URL; the create form's `tenant_id` field disappears on
  edit; the cross-tenant name-collision 422 renders as an ordinary field error with no special
  "different tenant" messaging (the backend gives no signal to distinguish it — Constraint #4).
- No admin-api feature tests for `/tenant-roles` or `/tenant-permissions` exist in
  `Modules/TenantAdmin/Tests/Feature/` as of this audit (only `TenantRoleControllerTest.php`,
  which exercises `/api/tenant/v1/tenant-roles`, the self-service surface) — the 500-on-delete-
  in-use and unscoped-uniqueness behaviors documented here are read directly from source, not
  confirmed by an executed test on this surface.

## Known Limitations and Open Questions

- **GAP-A — delete-in-use returns 500, not 400.** Constraint #7. The Admin surface should either
  gain its own catch for `TenantRoleInUseException` (mirroring the `tenant-api` controller and
  platform Roles' `RoleController`) or the base `handleNotFoundException` path should be widened.
  Recommended backend fix, not a frontend workaround.
- **GAP-B — list and detail resources omit `tenant_id`.** Neither `BaseTenantRoleResource` nor
  `TenantRoleResource` expose `tenant_id` or a `tenant` relation, so a cross-tenant list cannot
  render its required "owning tenant" column (plan.md §5.2) without a backend Resource change.
- **GAP-C — `/tenant-roles/all` ignores `tenantId`.** Cannot be used as a tenant-scoped role
  picker (e.g. for a Tenant Admin form) as-is; the frontend must fall back to the paginated
  `GET /tenant-roles?tenantId=…` for that purpose. Flagged for a possible backend fix to add
  `tenantId` support to `getAllWithoutPagination()`.
- **GAP-D — name uniqueness is not tenant-scoped.** Constraint #4. Two tenants cannot share a role
  name in the same locale; this is very likely an unintended consequence of copying the platform
  Roles uniqueness rule without adding a `tenant_id` predicate, since the whole point of the
  028 audit was making roles tenant-scoped.
- **GAP-E — permission-key validation is inconsistent between guards.** Constraint #5.
  `ValidTenantPermissionKeysRule` protects the `tenant-api` surface but not this one; a Platform
  Admin write can inject catalogue-unknown keys that a Tenant Admin write cannot.
- **`roles.show` is a dead permission key.** Constraint #2/#5's catalogue includes
  `roles.show` inside the `roles` group alongside `tenant-roles.show`, but no
  `permission:roles.show` / `tenantPermission:roles.show` middleware reference exists anywhere in
  `Modules/TenantAdmin`. Likely a leftover from an earlier naming scheme; do not gate any control
  on it, and do not be surprised if the matrix renders a permission that nothing in the module
  actually checks.
- **No admins-count-vs-in-use UX signal.** Because GAP-A masks the assigned-admin count on delete
  refusal, this surface cannot offer the same "N administrators are assigned" messaging that
  platform Roles' Constraint #6 documents — until the backend gap is fixed, the best available UX
  is a generic "couldn't delete this role" retry state.
- **Privilege-ceiling policy is architecturally unreachable here, not merely untested** —
  Constraint #6. If a future change ever threads an acting admin through this controller, every
  assumption in this doc about "no 403 from this surface" would need re-verification.
