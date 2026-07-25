# Quickstart: Verifying the Storefront Implementation

## REQ-073-002 — Maintenance mode

```bash
curl -X PUT /api/tenant/v1/storefront/settings -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"maintenance_mode": true, "maintenance_message": "Back soon!"}'
curl /api/user/v1/storefront/home
# Expect: 503, body contains "Back soon!".

curl /api/tenant/v1/storefront/settings -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: 200 — Tenant Admin's own API still works during maintenance.
```

## REQ-073-004 — Product detail composition

```bash
curl /api/user/v1/storefront/products/red-running-shoes
# Expect: one response containing product/variants/stock, rating_summary,
# related_products, and seo — no tenant_id anywhere in the payload.
```

## REQ-073-006 — Cache invalidation on vendor suspension

```bash
curl /api/user/v1/storefront/products/vendor-7-product  # populates cache
# Suspend vendor 7 via MarketplaceOperations
curl -X POST /api/admin/v1/marketplace/vendors/7/bulk-suspend -H "Authorization: Bearer <platform-admin-jwt>"
curl /api/user/v1/storefront/products/vendor-7-product
# Expect: not-found or excluded, not the stale cached version.
```

## Regression check

```bash
php artisan test Modules/Storefront/tests/Feature/
```
