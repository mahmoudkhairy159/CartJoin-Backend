# SEO requests

Tenant metadata reads and updates check the entity belongs to the tenant before validating a query `locale`. Only `en` and `ar` select an override. A locale in the update body cannot select a translation. Metadata lists accept a text search and positive pagination.

Public redirects accept a relative path up to 8,192 bytes and an optional boolean `record_miss` or `recordMiss`. Responses are private and cannot be cached. An invalid sitemap version returns 404.
