# Reference data and queue operations

Tenant and storefront `colors` lists accept `search`, `title` and `code`. Their `tags` lists accept `search` and always return active tags. Admin color and tag dropdowns support the same filters and Admin can filter tags by `isActive`. Supply positive `page` and `per_page` values, with `perPage` accepted as an alias. The default is 10 rows and the cap is 100.

`GET /api/admin/v1/queue-operations` requires `queue-operations.show`. The optional `queue` name can contain up to 128 ASCII letters, digits, dots, underscores, colons or hyphens. Use the `status` wire name (`queued`, `running`, `retrying`, `handled` or `failed`). The response remains private and uncached. Malformed filters return 422 with field errors.

[Reference query tests](Tests/Feature/CoreReferenceQueryTest.php) cover filtering and the numeric detail routes used by the reference lists.

## API index and import files

`GET /` uses `Accept-Language` to render the API overview in English or Arabic. The response includes its own styling and icon. [API index tests](Tests/Feature/ApiWelcomeTest.php) cover language selection, text direction and the four API prefixes.

The [import template service](App/Services/ImportTemplateService.php) lists the five supported workbooks. Keep `public/import-templates` aligned with those Admin and Tenant paths and verify downloads with [import template tests](Tests/Feature/ImportTemplateTest.php).
