# Currency selectors

Admin, Tenant and Vendor dashboards use `GET /api/{guard}/v1/currencies/list-dropdown`. The query accepts `search` and positive integers for `page` and `per_page` (alias `perPage`). Page size defaults to 10 and is capped at 100. Only Admin can filter by `isActive`. Tenant and Vendor selectors always list active currencies.

Authentication and permissions are checked before filter validation. Invalid query values return 422 with field errors. See [currency selector tests](Tests/Feature/CurrencyReferenceQueryTest.php).
