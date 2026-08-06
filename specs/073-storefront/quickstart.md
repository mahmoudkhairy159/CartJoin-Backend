# Quickstart: Verifying the Storefront Implementation

All examples assume a tenant with `id=1` exists and `is_active=1`. Guest
requests pass `X-Tenant-ID: 1`.

## REQ-073-003 — Maintenance mode

```bash
# Tenant admin enables maintenance mode
curl -X PUT /api/tenant/v1/storefront/settings \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"maintenance_mode": true, "maintenance_message": "Back soon!"}'

# Guest hits a public storefront route → 503 with the message
curl -H "X-Tenant-ID: 1" /api/user/v1/storefront/home
# Expect: HTTP 503, body.message contains "Back soon!".

# The Tenant Admin's own API stays open during maintenance
curl -H "Authorization: Bearer <tenant-admin-jwt>" /api/tenant/v1/storefront/settings
# Expect: HTTP 200.
```

## REQ-073-002 — Home composition (with home_config)

```bash
# Tenant admin configures a home layout
curl -X PUT /api/tenant/v1/storefront/home-config \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"home_config": {"sections": [
        {"type": "banner_placement", "placement": "homepage_hero"},
        {"type": "featured_category", "category_id": 12, "limit": 8},
        {"type": "featured_products", "label": "Trending", "limit": 10}
  ]}}'

# Guest fetches the composed home page in one round trip
curl -H "X-Tenant-ID: 1" /api/user/v1/storefront/home
# Expect: one response with banners, resolved sections (real products only),
#         content blocks, and public branding — no tenant_id anywhere.
```

## REQ-073-004 — Product detail composition

```bash
curl -H "X-Tenant-ID: 1" /api/user/v1/storefront/products/red-running-shoes
# Expect: one response containing product/variants/stock_status,
#         rating_summary, related_products, seo, banners — no tenant_id.
```

## REQ-073-006 — Cache invalidation on vendor suspension

```bash
# Populate the cache
curl -H "X-Tenant-ID: 1" /api/user/v1/storefront/products/vendor-7-product   # 200, cached

# Suspend vendor 7's tenancy via admin (fires TenantVendorStatusChanged)
curl -X POST /api/admin/v1/.../tenant-vendors/7/suspend \
  -H "Authorization: Bearer <platform-admin-jwt>"

# The next request reflects the suspension — not the stale cached page.
# The cache flush is scoped to tenant 1 only; tenant 2's cache is untouched.
curl -H "X-Tenant-ID: 1" /api/user/v1/storefront/products/vendor-7-product   # 404
```

## REQ-073-007 — Default-page provisioning

```bash
# Create a new tenant (via the Tenant admin API)
curl -X POST /api/admin/v1/.../tenants -H "Authorization: Bearer <platform-admin-jwt>" \
  -d '{"code": "acme", "type": 1}'

# The four default pages + main-menu now exist as drafts for that tenant
curl -H "X-Tenant-ID: <new-tenant-id>" /api/user/v1/cms/pages
# Expect: about / terms / privacy / contact (draft status → not yet public).
# Provisioning failure does NOT roll back tenant creation (check the logs).
```

## Regression check

```bash
# Full Storefront suite (after adding it to phpunit.xml)
php artisan test --testsuite=Storefront

# The additive Vendor event test
php artisan test Modules/Vendor/Tests/Feature/TenantVendorStatusChangedEventTest.php

# Whole-suite sanity (no regression in siblings)
php artisan test
```
