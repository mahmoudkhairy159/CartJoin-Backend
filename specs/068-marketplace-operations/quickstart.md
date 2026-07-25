# Quickstart: Verifying the MarketplaceOperations Implementation

## REQ-068-001 — Auto-publish config respected

```bash
# Tenant with vendor_product_auto_publish = false
curl -X POST /api/vendor/v1/products -H "Authorization: Bearer <vendor-jwt>" -H "X-Tenant-Id: 1" -d '{...}'
curl /api/tenant/v1/marketplace/moderation-queue -H "Authorization: Bearer <tenant-1-admin-jwt>"
# Expect: a new pending queue item.

# Tenant with vendor_product_auto_publish = true
curl -X POST /api/vendor/v1/products -H "Authorization: Bearer <vendor-jwt>" -H "X-Tenant-Id: 2" -d '{...}'
curl /api/tenant/v1/marketplace/moderation-queue -H "Authorization: Bearer <tenant-2-admin-jwt>"
# Expect: no new queue item — product published immediately.
```

## REQ-068-003 — Dispute resolution recorded regardless of Refund's readiness

```bash
curl -X POST /api/tenant/v1/marketplace/disputes/{id}/resolve \
  -H "Authorization: Bearer <tenant-admin-jwt>" -d '{"resolution_type": "refund", "note": "Approved"}'
# Expect: 200; dispute status = resolved, resolution recorded immediately,
# even though the underlying RefundServiceInterface isn't bound yet
# (FeatureUnavailableException surfaces cleanly on the actual refund call, if attempted).
```

## REQ-068-004 — Optimistic locking

```bash
# Two concurrent approve requests against the same queue item
# Expect: exactly one succeeds; the other receives a conflict (409) response,
# never both silently applying.
```

## REQ-068-005 — Bulk vendor suspension

```bash
curl -X POST /api/admin/v1/marketplace/vendors/7/bulk-suspend -H "Authorization: Bearer <platform-admin-jwt>"
# Expect: every tenant_vendors row for vendor 7 transitions to suspended;
# response lists exactly which tenant_id rows were affected.
```

## Regression check

```bash
php artisan test Modules/MarketplaceOperations/tests/Feature/
```
