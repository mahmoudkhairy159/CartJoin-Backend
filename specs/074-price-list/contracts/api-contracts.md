# API Contract: PriceList Module — Implementation (Replanned 2026-08-07)

## Tenant surface (`api/tenant/v1`) — NEW

### User Groups

| Route | Guard / Permission | Description |
|---|---|---|
| `GET /user-groups` | `auth:tenant-api` + `tenantPermission:user_groups.show` | List own-tenant groups (paginated) |
| `POST /user-groups` | `tenantPermission:user_groups.create` | Create group; `tenant_id` stamped from auth |
| `GET /user-groups/{group}` | `tenantPermission:user_groups.show` | Show; cross-tenant → 404 |
| `PUT /user-groups/{group}` | `tenantPermission:user_groups.update` | Update; cross-tenant → 404 |
| `DELETE /user-groups/{group}` | `tenantPermission:user_groups.destroy` | Delete; cross-tenant → 404 |
| `GET /user-groups/{group}/members` | `tenantPermission:user_groups.show` | List members |
| `POST /user-groups/{group}/members` | `tenantPermission:user_groups.manage_members` | `{user_ids: []}` add (idempotent) |
| `DELETE /user-groups/{group}/members/{user}` | `tenantPermission:user_groups.manage_members` | Remove one member |

### Price Lists

| Route | Guard / Permission | Description |
|---|---|---|
| `GET /price-lists` | `tenantPermission:price_lists.show` | List own-tenant lists |
| `POST /price-lists` | `tenantPermission:price_lists.create` | Create; `tenant_id` from auth |
| `GET /price-lists/{list}` | `tenantPermission:price_lists.show` | Show; cross-tenant → 404 |
| `PUT /price-lists/{list}` | `tenantPermission:price_lists.update` | Update; cross-tenant → 404 |
| `DELETE /price-lists/{list}` | `tenantPermission:price_lists.destroy` | Delete; cross-tenant → 404 |
| `GET /price-lists/{list}/items` | `tenantPermission:price_lists.show` | List items |
| `POST /price-lists/{list}/items` | `tenantPermission:price_lists.manage_items` | Bulk upsert `{items:[{variant_id,price,min_quantity?}]}` |
| `DELETE /price-lists/{list}/items/{item}` | `tenantPermission:price_lists.manage_items` | Delete one item |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard / Permission | Description |
|---|---|---|
| `GET /user-groups` | `auth:admin-api` + `permission:user_groups.show` | Cross-tenant oversight (filterable by `tenantId`) |

## User / Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability (per the Brief's Actors table "—"); the stray
stub is removed in Phase 1. Vendor Admin is Phase 2 — `vendor-api.php` stays
empty.

## Response Shape

- `UserGroupResource` (Tenant/Admin): `id`, `tenant_id`, `name`, `description`,
  `is_default`, `created_at`, `updated_at`, `member_count` (when counted).
- `PriceListResource`: `id`, `tenant_id`, `user_group_id`, `name`,
  `currency_id`, `currency_code` (loaded), `is_active`, `valid_from`,
  `valid_to`, timestamps, `items` (nested when loaded), `items_count` (when
  counted).
- `PriceListItemResource`: `id`, `price_list_id`, `variant_id`, `price`,
  `min_quantity`.
- **Resolved-price responses** (from `Modules\Pricing`'s
  `PriceQuoteResource`): only monetary fields. No `price_list_id`,
  `user_group_id`, or list/group name anywhere (REQ-074-005).
