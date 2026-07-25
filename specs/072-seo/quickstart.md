# Quickstart: Verifying the Seo Implementation

## REQ-072-001 — Redirect chain collapse and loop prevention

```bash
curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"from_path": "/a", "to_path": "/b", "type": 301}'
curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"from_path": "/b", "to_path": "/c", "type": 301}'
# Expect: the first redirect (A) is automatically updated/collapsed to point directly to /c.

curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"from_path": "/c", "to_path": "/a", "type": 301}'
# Expect: 422 — this would create a loop (c -> a -> c).
```

## REQ-072-002 — Sitemap excludes noindex/suspended entities

```bash
curl -X PUT "/api/tenant/v1/seo/meta/product/42" -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"noindex": true}'
php artisan tinker
>>> \Modules\Seo\App\Jobs\GenerateSitemapJob::dispatchSync($tenantId);
>>> // Expect: product 42 does not appear in the generated sitemap.
```

## REQ-072-003 — Public domain-resolved routes

```bash
curl https://tenant-a.example.com/sitemap.xml
curl https://tenant-b.example.com/sitemap.xml
# Expect: each returns that tenant's own sitemap, no auth required.
```

## Regression check

```bash
php artisan test Modules/Seo/tests/Feature/
```
