# Tax reference lists

Authenticated buyers and Vendor staff read active taxes in their resolved store through `GET /api/{guard}/v1/taxes`. Query filters cannot change the store or include inactive rates. Admin and Tenant `taxes/list-dropdown` support `search`, `isActive` and `countryId`. Only Admin can choose `tenantId`.

Supply positive integer `page` and `per_page` values, using either camelCase or snake_case. Dropdowns default to 10 rows. Pages are capped at 100. Malformed query values return 422 with field errors after access checks. See [tax query tests](Tests/Feature/TaxReferenceQueryTest.php).
