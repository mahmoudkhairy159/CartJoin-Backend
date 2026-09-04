# Tenant Administrators

Platform-admin management of tenant staff accounts. Implemented by feature
`005-tenant-administration` against the in-repository TenantAdmin backend module.

## Routes, lifecycle, and permissions

| UI/API operation                | Method/path                                | Platform permission     |
|---|---|---|
| list                            | `GET /tenant-admins`                       | `tenant-admins.show`    |
| tenant tab                      | `GET /tenant-admins/tenant/{tenantId}`     | `tenant-admins.show`    |
| detail                          | `GET /tenant-admins/{id}`                  | `tenant-admins.show`    |
| create                          | `POST /tenant-admins`                      | `tenant-admins.create`  |
| update                          | `PUT /tenant-admins/{id}`                  | `tenant-admins.update`  |
| delete                          | `DELETE /tenant-admins/{id}`               | `tenant-admins.destroy` |
| deactivate or activate (toggle) | `POST /tenant-admins/{id}/deactivate`      | `tenant-admins.destroy` |
| restore self-deleted account    | `POST /tenant-admins/{id}/restore-account` | `tenant-admins.update`  |

The misleadingly named deactivate endpoint calls `toggleIsActive()`. Every lifecycle write
confirms first, retains displayed state on refusal, and refreshes only after success. List and
detail actions are mutually exclusive: a self-deleted account offers Restore, an active account
offers Deactivate, and an inactive account offers Activate. Activate has separate, non-destructive
copy and styling but must remain gated by `tenant-admins.destroy`, because that is the permission
the endpoint currently enforces. The permission is semantically wrong for activation and remains
an open backend issue.

## List versus detail contract

The frontend list row contains the base identity/status fields, a `BaseTenantRoleResource`, and an
embedded base tenant summary. Detail-only username, phone, birth date, verification data, and
sign-in history are absent from the list model. The readable columns remain id, avatar/name,
email, role, owning tenant, active, blocked, and actions. The tenant column uses the embedded
tenant name directly; it does not issue a lookup request.

The detail renders the full record: phone in `<bdi dir="ltr">`, username, embedded tenant, role,
verification states, address, sign-in timestamps/attempts, and audit timestamps. The header also
identifies tenant owners, and the audit card shows `created_by` and `updated_by` actor name, type,
and id. A 404 is a not-found state and never ends the session.

## Form contract

- Both create and update send `tenant_id` and `role_id`. The role selector loads
  `GET /tenant-roles/all?tenantId={id}` once per tenant, derives loading/available/empty/error from
  that one response, and searches its cached collection locally. There is no second availability
  probe. Changing tenant always clears the selected role (C-002/R-207). The backend gates that
  endpoint with `tenant-roles.show`; the form preserves the translated unavailable state on 403.
- Email, phone, and username uniqueness is per tenant and server-owned (C-003). 422 responses map
  to the corresponding control; no uniqueness request or validator is reproduced in the client.
- Password is required with the shared policy on create. It is optional on edit, omitted when
  blank, and receives the full policy when supplied.
- Birth date must be strictly before today.
- Avatar images use the backend's `max:15000` KB ceiling: exactly 15,360,000 bytes.
- The address is one optional nested object. Once any address field is supplied,
  `address.address` becomes required.
- Tenant-admin addresses no longer expose or accept a separate `label`; the form, payload, and
  detail page omit it.
- Boolean writes are numeric `0 | 1`; money parsing is not involved.

## Filters, sorting, and deferred bulk scope

Search plus tenant, role, active, blocked, and self-deleted filters round-trip through the URL and
reset paging. The role filter is omitted until a tenant is fixed by the tenant-detail context or
selected in the tenant filter. This is the filter bar's simplest supported honest state and
prevents the former one-request-per-tenant fan-out. Changing or clearing the tenant also clears
`roleId`. Sorting is restricted to `id`, `created_at`, and `updated_at` (R-201).

Export/import is intentionally absent (D-004). Although dispatch endpoints exist, the backend has
no matching status, validation-status, or download routes. The permission constant, service
surface, and UI therefore expose no bulk path capable of calling `/tenant-admins/export`,
`/tenant-admins/import`, or `/tenant-admins/import/validate`.

## Tenant detail integration and design verification

The tenant detail adds a permission-gated Admins tab after Branches. The lazy tab mounts the same
canonical `TenantAdminListComponent` used by `/tenant-admins`, fixed to the parent tenant. It calls
the literal-first per-tenant endpoint and preserves the global columns, filters, sorting, paging,
states, row actions, and create CTA while omitting only the redundant tenant selector/column.
Create opens with `tenantId` plus `lockTenant=1`; detail/edit/back navigation preserves context.

Screens port Tagus data-table, advanced-form, profile-card, chip, tab, dark-theme, and RTL
patterns through existing shared components. Logical CSS and the shared table's below-768 px card
mode cover RTL and narrow layouts; both locale files carry identical keys. Manual live-browser
pixel verification remains subject to the repository rule that a dev server is run only when the
user explicitly requests it.

## Verification and follow-ups

- Tenant-admin services and action factory have contract coverage for list/detail resources and
  the shared activate/deactivate toggle behavior.
- The configured live API responds on the documented admins/roles/permissions paths with 401 at
  the authentication boundary. Authenticated payload exercise still needs an authorized seeded
  account or existing session; neither is stored in repository state.
- OPEN-9: the current mirror's untracked `BaseTenantAdminResource` and `indexSelected()` still
  disagree with the refreshed list contract: the resource contains username/phone and omits
  `deleted_by_user_at`, while the controller selects neither the owner/lifecycle/timestamp fields
  needed by the row model nor those contact fields. Reconcile the resource and selected columns.
- OPEN-12: add export status/download plus import validation/status retrieval routes before bulk
  UI returns to scope.
- OPEN-15: revisit sorting in features 003 and 004 separately; this feature does not alter them.
- OPEN-19: reconcile C-009 with the role-list middleware, either through a dedicated picker
  endpoint or an explicit requirement for `tenant-roles.show`.
- ~~OPEN-20~~ **resolved.** `getAllWithoutPagination()` now whitelists `search` **and** `tenantId`
  and serializes `BaseTenantRoleResource`, so `GET /tenant-roles/all?tenantId=` is tenant-scoped.
- ~~OPEN-21~~ **resolved.** `showWith()` now eager-loads `role.translations`, `tenant.translations`,
  `profile`, `address`, `createdBy` and `updatedBy`, so every field `TenantAdminResource` declares
  is actually emitted. Translations are nested to avoid an N+1 on the translated role/tenant name.
