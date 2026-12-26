# Storefront and discovery queries

The storefront resolves the current store before validating public catalogue
queries. A missing store or an unavailable product slug returns HTTP 404 even
when `currency_id` is malformed. An omitted currency or zero uses the base
currency. The Admin settings endpoint requires `tenant_id` or `tenantId`.
When supplied together both must identify the same store.

Products and facets support search, category, brand, vendor, stock and rating
filters. The shop uses the first 255 characters of a trimmed search term.
The Tenant discovery catalogue uses the first 100. Product lists also accept
attribute values, price bounds and sorting.
ID filters accept a single ID, comma-separated IDs or a flat list. The product
filter ignores stray ID tokens. Nested lists are invalid. Price bounds accept
up to 12 integer digits and two decimal places, matching catalogue conversion.

Offset lists require positive `page` and `per_page` values when supplied and
accept camelCase and snake_case filter names. Product pages default to 12 and
cap at 48. Discovery workspaces, the review queue, catalogue and registered
customer purchases default to 20 and cap at 100. Home editor category lookups
default to 100. Public directory browsing retains its own cursor contract.

The purchase overview uses the registered buyer's identity across stores.
Vendor discovery requires approval in the selected workspace. Check
`Tests/Feature/DiscoveryTest.php` and `Tests/Feature/StorefrontShopFiltersTest.php`
for permission, visibility and malformed query cases.
