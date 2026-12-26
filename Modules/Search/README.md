# Search query logs

Admin and tenant lists accept a text search, `zeroResultsOnly`, a two-date `dateRange` including the last day, and positive pagination. Snake case and camel case are supported. The page size defaults to 15 and is capped at 100.

Admins may select a tenant with `tenantId`. For tenant staff, the authenticated tenant determines scope. A different tenant selector returns 404 even if the other filters are malformed.

## Product search

The customer product search accepts a scalar display currency ID as `currency_id` or `currencyId`. Displayed prices and the `minPrice` and `maxPrice` filters use the same exchange rate. Enter prices as plain numbers with up to two decimal places. Page numbers start at 1 and the maximum page size is 100. Product visibility comes from the resolved store and its published catalog.
