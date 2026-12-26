# Price list read API

The routes below accept GET query parameters. The guard selects the workspace. Admin oversight requires both `price_lists.show` and `tenants.cross-tenant`. Tenant reads use the authenticated store. Vendor reads use the authenticated vendor and an approved store selected by `X-Tenant-ID`.

| Guard | Path under `/api/{guard}/v1` | Query options | Default page size |
| --- | --- | --- | --- |
| Admin, Tenant | `price-lists/{id}` | `include_items` defaults to true | N/A |
| Admin | `price-lists/{id}/items` | Pagination | 15 |
| Tenant | `price-lists/{id}/items` | Pagination and `include_revision` | 15 |
| Tenant | `price-lists/{id}/versions` | Pagination | 15 |
| Tenant | `price-lists/{id}/versions/options` | Pagination and optional `search` string up to 500 characters | 15 |
| Tenant | `price-lists/{id}/draft/items` | Pagination | 25 |
| Tenant | `price-lists/{id}/vendor-agreements` | Pagination | 25 |
| Vendor | `price-list-agreements` | Pagination | 25 |
| Tenant | `user-groups/{id}/members` | Pagination | 15 |

`page` and `per_page` must be positive integers. The server caps page size at 100. The aliases `perPage`, `includeItems` and `includeRevision` are accepted. When both forms appear, the snake_case field wins.

Boolean flags accept `1`/`0`, `true`/`false`, `yes`/`no` and `on`/`off`, ignoring case. Tenant item reads normally return the page directly. With `include_revision=true`, `data` contains `revision` and `page`. To look up version 42, use `search=42` or `search=%2342`.

Authentication and permission middleware runs first. Missing or inaccessible lists, groups and drafts yield 404 even if query values are invalid. Member contact details require `users.show`, independently of `user_groups.show`. Malformed supported fields on accessible resources yield 422 with `success`, `statusCode`, `message` and `errors`. See `Tests/Feature/PriceListManagementTest.php` and `Tests/Feature/PriceListVersionTest.php` for coverage.
