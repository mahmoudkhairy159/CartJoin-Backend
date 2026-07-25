# API Contract: PriceList Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /user-groups` | `tenantPermission:user_groups.show/create` | — |
| `GET\|PUT\|DELETE /user-groups/{group}` | `tenantPermission:user_groups.show/update/destroy` | 404 if cross-tenant |
| `POST /user-groups/{group}/members` | `tenantPermission:user_groups.manage_members` | `{user_ids[]}` |
| `DELETE /user-groups/{group}/members/{user}` | `tenantPermission:user_groups.manage_members` | — |
| `GET /user-groups/{group}/members` | `tenantPermission:user_groups.show` | — |
| `GET\|POST /price-lists` | `tenantPermission:price_lists.show/create` | — |
| `GET\|PUT\|DELETE /price-lists/{list}` | `tenantPermission:price_lists.show/update/destroy` | — |
| `GET /price-lists/{list}/items` | `tenantPermission:price_lists.show` | — |
| `POST /price-lists/{list}/items` | `tenantPermission:price_lists.manage_items` | Bulk upsert, `{items: [{variant_id, price, min_quantity?}]}` |
| `DELETE /price-lists/{list}/items/{item}` | `tenantPermission:price_lists.manage_items` | — |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /user-groups` | `permission:user_groups.show` | Cross-tenant oversight |

## User/Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability exists per the Brief's own Actors table ("—");
the stray stub is removed. Vendor Admin is Phase 2 — `vendor-api.php`
stays empty.

## Response shape

`UserGroupResource` exposes `name`/`description`/`is_default`/
`member_count`. `PriceListResource` exposes `name`/`currency`/`is_active`/
`valid_from`/`valid_to` and nested `items[]` (each with `variant_id`/
`price`/`min_quantity`). No resolved-price response anywhere exposes which
list/group produced it (REQ-074-004).
