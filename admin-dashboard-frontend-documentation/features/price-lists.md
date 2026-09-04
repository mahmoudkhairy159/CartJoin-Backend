# Price Lists & User Groups — Finance (read-only oversight)

Read-only cross-tenant view of tenant pricing configuration: two index+show resource pairs.
Every write lives on the tenant guard. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/PriceList/routes/admin-api.php` — four routes; permissions in the controller
constructors (both extend `BaseController`):

| Verb | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/price-lists`          | `price_lists.show` |
| GET | `/api/admin/v1/price-lists/{id}`     | `price_lists.show` |
| GET | `/api/admin/v1/user-groups`          | `user_groups.show` |
| GET | `/api/admin/v1/user-groups/{id}`     | `user_groups.show` |

ACL (`config/acl.php`): exactly **two keys — and they are snake_case resources**:
`price_lists.show`, `user_groups.show` (the plan's "not always `{resource}.{action}` kebab-case"
warning, concretely). No create/update/destroy keys exist; do not render write CTAs.

## Behaviour

- `per_page` default **10** (BaseController), sorting whitelist `id, created_at, updated_at`
  only — sortable headers are honest within those three columns.
- Unknown id → **404** (BaseController's not-found mapping works here, unlike Orders).
- Eager loads — price lists: index `tenant, currency` + `withCount('items')`; show adds
  `items[]`. User groups: index/show `tenant` + `withCount('users')`.
- Filters (camelCase): `PriceListFilter` — `search`, `tenantId`, `userGroupId`, `currencyId`,
  `isActive`, `dateRange`; `UserGroupFilter` — `search`, `tenantId`, `isDefault`, `dateRange`.

## Response shapes

**Price list** (admin reuses the Tenant-namespace resource): `id`, `tenant_id`, `user_group_id`,
`name`, `currency_id`, `currency_code` (whenLoaded), `is_active` (bool), `valid_from`,
`valid_to`, `items_count` (whenCounted), `created_at`, `updated_at`; show adds
`items[]: { id, price_list_id, variant_id, price, min_quantity }`.

> **⚠ `price` is emitted as the raw model attribute — NOT a normalized DECIMAL string.** It is a
> DB decimal, so MySQL returns it as a string in practice, but there is no `number_format` cast
> guaranteeing 2dp. Render as text; never do arithmetic client-side.

**User group**: `id`, `tenant_id`, `name`, `description`, `is_default` (bool),
`tenant: {id, name}` (whenLoaded), `member_count` (whenCounted), timestamps. No enums exist in
this module at all — `is_active`/`is_default` are plain booleans.

## Constraints

1. Permission keys are snake_case — `price_lists.show` / `user_groups.show` come from the
   generated union verbatim; never "fix" them to kebab-case.
2. Price lists reference `user_group_id` and `currency_id`; user groups reference nothing — model
   the navigation user-group → its price lists via `?userGroupId=`.
3. The owning-tenant column works properly: `tenant` is eager-loaded with `{id, name}` on both
   resources (no dropdown workaround needed).
4. No export, no dropdown endpoints on this surface.
5. `documentation/modules/price-list.md` drifts: it omits the `/v1` prefix, omits the
   `/price-lists` admin pair entirely, and lists ACL keys (`price_lists.create`,
   `user_groups.manage_members`, …) that do not exist in `config/acl.php`. The code above is
   authoritative.
