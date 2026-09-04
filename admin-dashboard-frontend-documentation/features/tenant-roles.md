# Tenant Roles

Platform-admin management of the roles assigned to tenant staff. Implemented by feature
`005-tenant-administration` against `Modules/TenantAdmin/routes/admin-api.php`.

## Routes and permissions

| UI route | API operation | Platform permission |
|---|---|---|
| `/tenant-roles` | `GET /tenant-roles` | `tenant-roles.show` |
| role picker | `GET /tenant-roles/all?tenantId={id}` | `tenant-roles.show` |
| `/tenant-roles/new` | `POST /tenant-roles` | `tenant-roles.create` |
| `/tenant-roles/:id` | `GET /tenant-roles/{id}` | `tenant-roles.show` |
| `/tenant-roles/:id/edit` | `PUT /tenant-roles/{id}` | `tenant-roles.update` |
| delete action | `DELETE /tenant-roles/{id}` | `tenant-roles.destroy` |

The permission catalogue is `GET /tenant-permissions` and is authentication-gated, not
`tenant-roles.show`-gated. Tenant permission keys are opaque `TenantPermissionKey` strings and
must never be imported from or assigned to the platform `PermissionKey` catalogue.

Tenant Roles has no sidebar item. The permission-gated Roles tab inside tenant detail mounts the
canonical list with the parent tenant fixed; `/tenant-roles` CRUD routes remain available for
deep links and redirects. The scoped entry hides tenant selection, locks create to the current
tenant, and preserves `tenantId` through list/detail/edit/back navigation.

The role-entity endpoints are different: the backend explicitly gates both `GET /tenant-roles`
and `GET /tenant-roles/all` with `tenant-roles.show`. The tenant-admin role selector uses the
unpaginated `/all` endpoint once per tenant and filters the returned options locally.
This verified contract contradicts feature scenario C-009's claim that the selector works without
it; F005-OPEN-19 tracks the backend/product decision.

## Contract decisions

- `permission_type` is `1 | 2` on reads and `all | custom` on writes. An `all` write omits
  `permissions`; a custom write requires at least one untouched catalogue key.
- `BaseTenantRoleResource` contains id, name, description, permission_type, and a conditionally
  present `admins_count`; it no longer contains permissions. List surfaces use an em dash when
  the optional count was not loaded, and deletion confirmation omits the count rather than
  inventing zero. Permissions remain detail-only.
- The intended `/all` transport is the normal API envelope with a bare role array in `data`, not
  a paginator. The frontend therefore types it as `Observable<TenantRoleListItem[] | undefined>`
  and does not run paginated normalization.
- Create requires `tenant_id`. Update neither displays nor sends it (C-006).
- Role responses expose neither `tenant_id` nor a tenant relation (C-007). Consequently the list
  does not request anything until the operator chooses a tenant; the selected tenant scopes and
  names the whole page. The detail intentionally has no owning-tenant field.
- Names are globally unique per locale rather than tenant-scoped (C-004). The form maps the
  backend 422 to `en.name` or `ar.name` and does not claim a different client-side rule.
- Sorting is supported only for `id`, `created_at`, and `updated_at` (R-201). Other headers are
  not sortable.
- There is no role export route or export control (FR-018).
- Deletion always confirms; it includes the administrator count only when the list resource
  supplied one.

## UI and states

The list, form, and detail use Tagus card/table/form/tab primitives through the shared
`entity-card`, `data-table`, `filter-bar`, `entity-select`, `translatable-input`,
`permission-matrix`, `status-chip`, and confirmation components. Each screen has loading, error,
not-found where applicable, empty, filtered-empty, and ready states. Forms use OnPush, map 422
errors, focus invalid fields, and participate in `unsavedChangesGuard`.

All visible copy lives below `tenantRoles` in both locale catalogues. Layout styles use logical
properties and the Tagus dark-theme tokens; the list inherits the shared table's stacked-card
layout below 768 px.

## Verification

`tenant-roles-api.service.spec.ts` asserts the `/all` GET path, `tenantId`/optional search params,
and bare `data` collection. List, detail, form, and service tests separately preserve the base
versus detail field boundary and optional count behavior.

## Open backend follow-ups

- OPEN-10: scope translated role-name uniqueness to the owning tenant.
- OPEN-11: emit the owning tenant in role resources; the controller already loads it.
- OPEN-16: consider generating a tenant-permission union if a later client must reason about keys.
- OPEN-19: decide whether admin creators should receive a separately authorized, tenant-scoped
  role-entity picker endpoint or must also hold `tenant-roles.show`.
- ~~OPEN-20~~ **resolved.** `getAllWithoutPagination()` now whitelists `search` **and** `tenantId`
  and serializes `BaseTenantRoleResource::collection($data)`. `GET /tenant-roles/all?tenantId=` is
  the tenant-scoped role picker, and the previous behaviour — returning every tenant's roles,
  unpaginated, to any caller holding `tenant-roles.show` — is fixed.
