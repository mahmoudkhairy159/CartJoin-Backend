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

The home page and layout preview fetch one bounded product list per distinct
category and one for featured products when requested. Repeated sections use
that response's results with their own limits, labels and positions. Paginated
shop lists still return the total record count.

The purchase overview uses the registered buyer's identity across stores.
Each page resolves verified primary domains together for its stores. Only
stores without a usable primary domain need a reviewed storefront URL lookup.
Vendor discovery requires approval in the selected workspace. Check
`Tests/Feature/DiscoveryTest.php` and `Tests/Feature/StorefrontShopFiltersTest.php`
for permission, visibility and malformed query cases.

## Publication and measurement writes

Discovery locks each store or offer before changing its revision. A decision
and its review receipt commit together. Withdrawing seller consent removes
that seller's cached listings in the same transaction. Reconciliation checks
approval and consent again before writing a public listing.

Shopping measurement records a view only after its journey sequence is
stored. A rejected write leaves the event key available for retry. A customer
withdrawal must persist before the endpoint confirms that collection is off.
See the failure cases in `DiscoveryTest` and `ShoppingMeasurementTest`.

The live design, its publication snapshot and the editor revision commit
together. Footer changes remain drafts. A failed draft or settings revision
write rolls back any accompanying live changes. Banner clicks update only
the matching store and journey's impression.

A back-in-stock notice and removal of the customer's watch share one
transaction. If removal fails, the watch remains available for retry and
the failed attempt leaves no duplicate notice. See `StockWatchTest` and
`StorefrontPublicationTest`.

## Published design assets

An image request on a configured central host may use the numeric store ID in the public design route without a custom header. The store must be active. A host, session or header that selects a different store produces 404. This rule also applies when legacy storefront initialization is disabled. Only logo, favicon and share image filenames in the design directory can be served. The response is immutable, so an upload uses a new filename. A missing file, unknown asset or mismatched store returns 404. See [asset request tests](Tests/Feature/StorefrontDesignAssetTest.php).
