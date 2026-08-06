# Quickstart: Verifying the Seo Implementation

> **Note on tests**: the project's convention (AGENTS.md) is that the test
> suite is never run without the maintainer's explicit confirmation. The
> `php artisan test` commands below are written as the verification
> *recipe* — run them only when you choose to.

## REQ-072-001 — Redirect chain collapse and loop prevention

```bash
# 1. Create A -> B
curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"from_path": "/a", "to_path": "/b", "type": 301}'

# 2. Create B -> C. Expect: A is AUTOMATICALLY re-collapsed to point at /c (A -> C).
curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"from_path": "/b", "to_path": "/c", "type": 301}'

# 3. Attempt a loop: C -> A. Expect: 422 — this would create a loop (c -> a -> c).
curl -X POST /api/tenant/v1/seo/redirects -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"from_path": "/c", "to_path": "/a", "type": 301}'
```

Verify the collapse: `GET /api/tenant/v1/seo/redirects` — the `/a` row's
`to_path` should read `/c`, and no row's `to_path` should equal another
row's `from_path` (no two-hop chain exists).

## REQ-072-002 — Sitemap excludes noindex/suspended entities, keyed by `tenant.code`

```bash
# Flag a product noindex
curl -X PUT "/api/tenant/v1/seo/meta/product/42" \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"noindex": true}'

# Trigger a manual regeneration (same logic as the nightly job)
curl -X POST /api/tenant/v1/seo/sitemap/regenerate \
  -H "Authorization: Bearer <tenant-admin-jwt>"
```

Then, in tinker (no test-suite run required for this manual check):

```bash
php artisan tinker
>>> $tenant = Modules\Tenant\App\Models\Tenant::withoutActiveScope()->find($tenantId);
>>> $dir = storage_path("app/sitemaps/{$tenant->code}");
>>> // Expect: $dir contains sitemap-products.xml, and product 42 is NOT in it.
```

**Vendor-suspend check**: suspend a vendor on this tenant in
`tenant_vendors` (`status = 3` / `TenantVendorStatus::SUSPENDED`), re-run
the regeneration, and confirm the suspended vendor's products no longer
appear in `sitemap-products.xml` — while the same vendor's products still
appear on a second tenant where the pivot is `APPROVED`.

## REQ-072-003 — Public host-/header-resolved routes

```bash
# By subdomain (subdomain matches tenants.code)
curl https://acme.shop.test/sitemap.xml
curl https://acme.shop.test/robots.txt

# By header when the host is ambiguous (e.g. local / single-domain staging)
curl -H "X-Tenant-ID: 7" https://shop.test/sitemap-products.xml

# Expect: each returns THAT tenant's own sitemap/robots content; no auth required.
#         An unresolved tenant returns 404, never a global/default response.
```

## REQ-072-005 — Meta block is always complete (default fallback)

```bash
# A product with NO override still returns a complete SEO block.
curl /api/tenant/v1/seo/meta/product/42 \
  -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: title/description derived from the product itself;
#         offers.price == product's min active variant price;
#         json_ld present and schema.org-compliant.
```

## Regression check (when you choose to run the suite)

```bash
php artisan test Modules/Seo/Tests
# or the whole suite:
php artisan test
```
