# Roles — Administration

## Scope

Roles management for the `admin-api` guard: the platform operator's control over what each
administrator can do. A role is a named, English/Arabic-translatable grant that either carries
**every** platform permission or a **custom** subset of them. Screens cover list, create, edit, and
detail, plus the permission-catalogue picker that drives the custom subset. This feature is also
the CRUD blueprint every later list/form feature clones — its shared building blocks
(`data-table`, `filter-bar`, `translatable-input`, `permission-matrix`, `entity-select`) live in
`shared/components/` and are documented here because roles is their first consumer.

Users: platform operators holding the `roles.*` permissions. Roles are platform-scoped; no request
carries `X-Tenant-ID` and no payload carries a tenant identifier.

Specs: `specs/002-administration-roles-admins/` (spec.md, plan.md, research.md,
contracts/roles-api.md). Source: `src/app/features/roles/`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Admin/routes/admin-api.php:29-37` · Middleware: `RoleController.php:38-42`

| Operation              | Method   | Path                    | Permission middleware | Frontend method                      |
| ---------------------- | -------- | ----------------------- | --------------------- | ------------------------------------ |
| Permission catalogue   | `GET`    | `/permissions`          | auth only             | `PermissionsApiService.catalogue()`  |
| List roles             | `GET`    | `/roles`                | `roles.show`          | `RolesApiService.list(query)`        |
| Role dropdown          | `GET`    | `/roles/list-dropdown`  | auth only             | `RolesApiService.listDropdown(search)` |
| Role list (unpaged)    | `GET`    | `/roles/list`           | auth only             | `RolesApiService.listAll()`          |
| Show role              | `GET`    | `/roles/{id}`           | `roles.show`          | `RolesApiService.show(id)`           |
| Create role            | `POST`   | `/roles`                | `roles.create`        | `RolesApiService.create(payload)`    |
| Update role            | `PUT`    | `/roles/{id}`           | `roles.update`        | `RolesApiService.update(id, payload)` |
| Delete role            | `DELETE` | `/roles/{id}`           | `roles.destroy`       | `RolesApiService.destroy(id)`        |

- **Update is `PUT`, not `POST`.** The base `CrudApiService.update()` was corrected to `PUT` in
  this feature (`core/api/crud-api.service.ts:34`) because the old POST matched no Admin-module
  route and would 405. Service tests assert the verb.
- **`list-dropdown` and `list` sit outside the permission middleware** — `RoleController` applies
  `roles.show` only to `index`/`show`. An actor holding `admins.create` but not `roles.show` can
  still populate the admin form's role picker; do not gate the picker on `roles.show`.
- **Roles have no export endpoint** — no roles screen offers an export control (FR-044). `listAll()`
  has no screen consumer; it exists for blueprint completeness and is covered by tests only.
- Roles never send multipart.

## Screens

Sidebar group **Administration → Roles** (`layout/navigation/nav.config.ts`); the group renders
only when at least one child (roles or admins) is permitted. All routes lazy-loaded under
`app.routes.ts`; guard failure redirects to `/forbidden` and never ends the session.

| Route             | Screen      | Route permission | Other guards                          |
| ----------------- | ----------- | ---------------- | ------------------------------------- |
| `/roles`          | Role list   | `roles.show`     | —                                     |
| `/roles/new`      | Create form | `roles.create`   | `unsavedChangesGuard`                 |
| `/roles/:id`      | Detail      | `roles.show`     | —                                     |
| `/roles/:id/edit` | Edit form   | `roles.update`   | `unsavedChangesGuard`                 |

Note the split: create requires `roles.create` (not `roles.show`), so an operator can be able to
create but not list. The create form's catalogue call (`GET /permissions`) is auth-only, which is
what makes that split workable.

## Models

`Role` (list row), `RoleDetail` (+ `translations[]`, optional audit actors), `RoleTranslation`,
`RolePayload` / `RoleTranslationPayload` (writes), `RoleListQuery` (list params), and the catalogue
models `PermissionCatalogue` / `PermissionCatalogueGroup` / `PermissionGroupView`
(`domain/models/`). `permission_type` reads as the generated int enum `RolePermissionType`
(`1` = ALL, `2` = CUSTOM); permission keys come from generated `PermissionKey` and are treated as
opaque strings everywhere except the catalogue boundary.

## Payload and Response Shapes

**Write** (`POST /roles`, `PUT /roles/{id}` — JSON):

```jsonc
{
  "en": { "name": "Catalog Manager", "description": "Manages the catalog" },
  "ar": { "name": "مدير الكتالوج",   "description": null },
  "permission_type": "custom",                        // STRING on write
  "permissions": ["catalog.products.show", "brands.show"]
}
```

Built by `RolesApiService.toRolePayload()` from the form's raw value: translations are trimmed,
blank descriptions become `null`, and permission keys are de-duplicated.

**List row** (`GET /roles` → `Paginated<Role>`):

```jsonc
{ "id": 2, "name": "Catalog Manager", "description": "…",
  "permission_type": 2,                 // INT on read
  "permissions": ["…"],                 // null for an ALL role
  "admins_count": 2 }
```

**Detail** (`GET /roles/{id}` → `RoleDetail`): the above plus `translations[]` (one per locale).
`created_by`/`updated_by` exist on the model but the backend's `showWith()` eager-loads nothing,
so they are absent in practice and not rendered.

**Catalogue** (`GET /permissions`) — an **object keyed by resource slug**, not an array:

```jsonc
{ "roles": { "name": "Roles", "sort": 10,
             "permissions": [{ "key": "roles.show", "name": "Show" }] },
  "admins": { … } }
```

`PermissionsApiService` sorts groups by `sort`, keeps the slug, renders `name` verbatim
(already localized server-side via the request's `Accept-Language`), and falls back to the raw
`key`/slug when a label is blank. Cached for the session with `shareReplay`; a failed fetch
clears the cache so a later call retries.

## Validation Rules

Mirrors `StoreRoleRequest` / `UpdateRoleRequest`; the client enforces the same rules before
submission so the server 422 is a backstop, not the primary UI.

| Field                | Backend rule                                                        | Client enforcement |
| -------------------- | ------------------------------------------------------------------- | ------------------ |
| `en.name`/`ar.name`  | required, string, max 255, unique per locale (`role_translations` scoped by locale; update ignores the current role) | `required` + `maxLength(255)` on each nested control |
| `en.description`/`ar.description` | nullable, string, `min:6` **only when present**, max 5000 | `optionalDescriptionValidator` — conditional min/max; blank normalizes to `null` |
| `permission_type`    | required, `in:all,custom` (string literals)                          | radio bound to the int enum; converted to the string on submit |
| `permissions`        | at least one key when `custom`; nulled server-side when `all`        | `applyPermissionRequirement()` sets `required` on submit when Custom and empty; the key is **omitted entirely** for All |

## Verified Contract Constraints

C-list carried over from the feature contracts (`contracts/roles-api.md`, research R6/R7/R11/R14):

1. **`permission_type` is dual-representation.** Int (`1`/`2`) on read, string (`'all'`/`'custom'`)
   on write. Sending the int fails `in:all,custom`; expecting the string on read is wrong. The
   form control holds the int; `toRolePayload()` converts.
2. **`permissions` is omitted for an All role**, not sent as `[]`. The backend nulls it anyway;
   sending `[]` would read as "custom with zero permissions". The detail screen renders "grants
   everything" rather than an empty permission list.
3. **Update is `PUT /roles/{id}`** — see Endpoints.
4. **`GET /permissions` returns a keyed object, already localized.** Do not re-translate labels and
   do not iterate it as an array. Grouping comes from the payload's own structure — never from
   splitting a permission key on `.`.
5. **Permission keys are opaque.** Never parsed, never constructed, never hand-written; keys used
   for gating come from generated `permission-keys.ts`. Unknown keys (backend added a permission
   before `npm run gen:types` re-ran) still render — as the raw key — and stay selectable; the
   matrix shows them under a dedicated "unknown" panel so a role is never silently corrupted.
6. **Role delete refusals are HTTP 400, not 403/422.** Super-admin role (`id === 1`) and
   role-in-use both return `messageResponse(msg, false, 400)`. The body has `message` but no
   `errors`, so the frontend toasts `error.message` verbatim — it is already localized and the
   in-use message already contains the assigned-administrator count.
7. **The delete control is hidden for role id 1** (`Role::SUPER_ADMIN_ID`), on both list and
   detail. Pre-emptive UX only; the 400 remains the enforcement point.
8. **422 keys are dotted** (`en.name`, `ar.description`). The form uses nested per-locale
   `FormGroup`s so `form.get('en.name')` resolves natively and `mapLaravelErrorsToForm` needs no
   alias table.
9. **Writes are message-only.** Create/update/delete return an envelope with no `data`, so
   `ApiClient.unwrap` resolves `undefined` — that **is** success. Toast local i18n copy and
   navigate; never read a returned id.
10. **No sort parameter exists** on `GET /roles`; the backend orders `created_at desc` and a sort
    param would be silently ignored. No column is sortable (OPEN-1).
11. **`search` matches the translated name** (`whereTranslationLike`) and lives in the page
    address; an empty search is dropped from the query string entirely.
12. **No `X-Tenant-ID`, no `tenant_id`** — platform-scoped resource.
13. **Gating is UX only.** Every mutating control is behind `*appHasPermission` with generated
    keys, but the server re-checks and the UI must still render a refusal correctly (it does —
    see Error Handling).

## Error Handling

| Status | Where it occurs                | Rendering                                                                                        |
| ------ | ------------------------------ | ------------------------------------------------------------------------------------------------ |
| `422`  | create/update validation       | Field-level via dotted-key mapping (`en.name` lands on that locale's input); unmapped keys become the inline summary |
| `403`  | privilege refusal (`AdminPrivilegeDeniedException`: cannot grant `all`, cannot grant beyond own grant) | Form sets `SKIP_FORBIDDEN_TOAST` and renders the server's message inline via the submit summary; **never signs out** |
| `400`  | delete refusal (super-admin, in-use) | `toast.error(error.message)` verbatim (count included); stays on screen; **not** a permission error |
| `404`  | unknown id on show/update/delete | Not-found state (detail/form) — never a logout |

Never happens here: a 403 or 404 ending the session (only 401 triggers renewal), a delete refusal
rendered as a generic validation banner, or a logged-out redirect from any roles screen. List
load failures show the error state with retry and keep the URL-derived filters intact.

## Screen States

| Screen      | States                                                                                                                                                                                                                                                                                             |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Role list   | loading (status text, previous content not shown as current) · error + retry · ready: table rows · **filtered-empty** (search active → "clear filters") · **plain empty** (→ "create" only when the operator holds `roles.create`) · out-of-range page recovery (navigates once to `last_page`, or drops `page` when total is 0) |
| Role form   | loading (catalogue, then role on edit) · error + retry · **not-found** (bad id, or role deleted elsewhere) · ready: form with inline summary + per-locale/per-field errors · unsaved-changes confirm on navigate away (dirty form)                                    |
| Role detail | loading · error + retry · **not-found** · ready: summary (`name`, `description`, permission type, `admins_count`) + permission list ("grants everything" for ALL; labelled keys for custom, unknown keys shown raw)                                                  |

Double-submit protection: the submit button is disabled while `busy()`; `begin()` refuses to start
when already busy or when a 429 cooldown is running.

## i18n and RTL

- Every user-visible string comes from `public/i18n/{en,ar}.json` (`roles`, `filters`, `table`,
  `paginator`, `validation` trees), including the permission-type chip labels — the generated
  `RolePermissionType` labels are English fallbacks and are deliberately not used.
- Catalogue group/permission labels arrive **already localized** from the backend and are
  rendered verbatim in either UI language.
- The translatable input renders one tab per locale with `dir` per panel (`en` ltr, `ar` rtl), so
  Arabic name/description fields are typed right-to-left regardless of the UI direction.
- Layout uses logical CSS properties (`border-block-end`, `padding-inline-start`, …), so all
  screens mirror correctly under RTL; verified in light/dark and at narrow widths (stacked cards).

## Shared Building Blocks

First introduced by this feature and consumed by every later CRUD screen:
`data-table` (server-paged `MatTable`, stacked cards under 768 px), `filter-bar` (300 ms-debounced
search + select filters, emits a query object), `translatable-input` (per-locale nested controls
with dotted-path error display), `permission-matrix` (grouped checkboxes over the catalogue,
group select-all with indeterminate state, preserves unknown selected keys), `entity-select`
(autocomplete over a `/list-dropdown` source, `per_page=100`, search forwarded server-side),
`not-found-state` (inline 404, distinct from the routed 404 page), and `shared/utils/list-query.ts`
(URL ↔ query parsing). Each ships its own component spec.

## Verification

- `roles-api.service.spec.ts` — asserts path **and verb** for every method against the route file
  (including the `PUT` correction), that a create payload carries `permission_type: 'custom'` as a
  **string** while a parsed read row carries `2` as an **int**, that an All payload **omits**
  `permissions`, that an empty search is dropped from the query string, and that message-only
  `undefined` results are treated as success.
- `permissions-api.service.spec.ts` — keyed-object parsing, `sort` ordering, session caching, and
  cache clearing after an error so retry works.
- `role-list.component.spec.ts` — all list states (loading, empty, filtered-empty, error + retry),
  URL-derived search with page reset, permission gating of every mutating control (and of the
  empty-state create action), `permissionGuard` wiring per child route, direct-navigation denial
  → forbidden without ending the session, and no duplicate rows.
- `role-form.component.spec.ts` — required/length validation, a 422 body mapping onto `en.name`
  specifically, "at least one permission" for Custom, matrix hidden and permissions not required
  for All, `SKIP_FORBIDDEN_TOAST` set with the 403 rendered inline without clearing input, and
  unsaved-changes reporting.
- `role-detail.component.spec.ts` — view-only actors get no mutating controls, permitted actors
  see edit/delete, and a 404 renders not-found without navigating, erroring, or ending the session.

## Known Limitations and Open Questions

- **OPEN-1 — no server-side sorting.** Neither list endpoint accepts a sort parameter; columns
  are not sortable. If the backend later adds one, `applySorting` passes the value straight into
  `orderBy()` and needs a column whitelist server-side.
- **`GET /roles/list` (`listAll`) has no screen consumer** — blueprint completeness only; covered
  by the service spec.
- **Role privilege rules are not replicated client-side.** Whether an actor may grant `all` or
  keys beyond their own grant depends on server state; the UI always submits and renders the
  server's refusal (FR-005).
