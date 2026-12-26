# Geography lists

The storefront, tenant and vendor endpoints under `/api/{guard}/v1/area` return active reference data. Tenant and Vendor callers must authenticate. Every list accepts positive integer `page` and `per_page` values. Page size is capped at 100. Query keys accept camelCase and snake_case.

| List | Filters |
| --- | --- |
| `countries` | `search`, `currencyId` |
| `states` | `search`, `countryId` |
| `cities` | `search`, `countryId`, `stateId` |

Filter IDs are positive integers. The `states/country/{country_id}`, `cities/country/{country_id}` and `cities/state/{state_id}` paths use the numeric route ID and pagination. Caller input cannot replace that parent. Only unfiltered first pages qualify for the reference cache.

Admin dropdowns support `isActive` and the relevant resource filters. Dropdowns and Admin parent lookups default to 10 rows. Invalid query values return 422. Nonnumeric record and parent paths return 404. See [geography HTTP tests](Tests/Feature/GeoReadSurfaceTest.php).
