# SEO requests

Tenant metadata reads and updates check the entity belongs to the tenant before validating a query `locale`. Only `en` and `ar` select an override. A locale in the update body cannot select a translation. Metadata lists accept a text search and positive pagination.

Public redirects accept a relative path up to 8,192 bytes and an optional boolean `record_miss` or `recordMiss`. Responses are private and cannot be cached. An invalid sitemap version returns 404.

## Redirect consistency

One tenant lock protects redirect edits, import and chain collapse. A failed insert or later chain rewrite rolls back the graph before sitemap dispatch. Local previews never track a hit. Public resolution increments only the active rule for the selected store. [Redirect regression cases](Tests/Feature/RedirectChainCollapseTest.php) cover rejected inserts and chain rollback.
