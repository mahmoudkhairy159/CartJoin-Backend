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

## Pricing and audience boundaries

The tenant and admin routes accept decimal IDs. Price list services own transaction boundaries, revision checks, publication rules and audit decisions. Repositories own the scoped reads, row locks and writes. Draft mutations lock the list before its version. Vendor decisions lock the same list, version and proposal in that order. A cancelled model save rolls back the transaction, including any staged item changes.

A version must match both the list and its tenant, including during admin oversight. Lists linked to archived or mismatched groups return `review_required`. A mismatched group name is hidden. Automatic segment membership remains separate from manual eligibility for group prices. CSV runs are scoped by tenant, actor, list, kind and expiry for interactive requests. Workers lock the tenant’s run before moving it between states.

The Pricing module uses the catalog and version service contracts for active customer checks and preview thresholds. Price selection limits both variants and products to the header’s tenant. The selection rule, quantity breaks, precedence and checkout snapshots remain in the resolver and pricing stages.
