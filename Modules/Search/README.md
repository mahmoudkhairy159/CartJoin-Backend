# Search query logs

Admin and tenant lists accept a text search, `zeroResultsOnly`, a two-date `dateRange` including the last day, and positive pagination. Snake case and camel case are supported. The page size defaults to 15 and is capped at 100.

Admins may select a tenant with `tenantId`. For tenant staff, the authenticated tenant determines scope. A different tenant selector returns 404 even if the other filters are malformed.
