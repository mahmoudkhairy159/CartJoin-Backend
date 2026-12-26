# Brand directory

`GET /api/user/v1/brands` lists active brands in the current storefront. Use `name_initial` for a single Unicode letter and `sort=name` for alphabetical order. The default is `sort_order`. Search uses the first 100 characters after trimming. Vendor staff use `GET /api/vendor/v1/brands` in an approved workspace. Vendor search retains its 150-character display limit.

Use positive `page` and `per_page` values. Page size is capped at 100. Both snake_case and camelCase are accepted. The Admin `brands/list-dropdown` endpoint supports `search`, `isActive` and `tenantId` and defaults to 10 rows. Invalid filters return 422 after access checks. See [storefront tests](Tests/Feature/BrandControllerTest.php) and [workspace tests](Tests/Feature/BrandVendorDualScopingTest.php).
