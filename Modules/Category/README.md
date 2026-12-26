# Category lists and navigation

Storefront and Vendor callers use `category/categories` with `search` and `parentId` to list active categories in the resolved store. Admin and Tenant dropdowns also support `isActive` and `excludeSubtreeId`. Only Admin can supply the store ID.

`GET /api/{guard}/v1/category/categories/tree` returns one hierarchy level. Use `parent_id` for children or omit it for roots. Zero retains the root selection. Admin requires an existing `tenant_id`. Tenant staff can read inactive categories in their own store. Storefront and Vendor callers can only use visible parents. Missing or inaccessible parents return 404 even with invalid pagination.

Lists accept camelCase and snake_case keys. Use positive `page` and `per_page` values. Trees default to 20 rows, dropdowns to 10, with a 100-row cap. Invalid queries return 422 with field errors. See [tree tests](Tests/Feature/CategoryTreeTest.php).
