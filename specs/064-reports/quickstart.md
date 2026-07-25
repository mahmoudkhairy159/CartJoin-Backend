# Quickstart: Verifying the Reports Implementation

## REQ-064-001/002 — Snapshot generation for real generators

```bash
php artisan tinker
>>> $svc = app(\Modules\Reports\App\Contracts\ReportServiceInterface::class);
>>> $svc->generateSnapshot('inventory_levels', $tenantId, 'daily', now()->toDateString(), now()->toDateString());
>>> $svc->generateSnapshot('coupon_performance', $tenantId, 'daily', now()->toDateString(), now()->toDateString());
# Expect: both succeed, producing data reproducible via direct Inventory/Coupon queries.

>>> $svc->generateSnapshot('revenue', $tenantId, 'daily', now()->toDateString(), now()->toDateString());
# Expect: a specific "unregistered report type" exception, not a crash.
```

## REQ-064-003 — Job resilience

```bash
php artisan tinker
>>> \Modules\Reports\App\Jobs\GenerateReportsSnapshotsJob::dispatchSync();
# Expect: snapshots generated for inventory_levels/coupon_performance across
# every tenant; a deliberately-broken tenant (e.g. missing currency FK)
# doesn't prevent other tenants' snapshots from generating.
```

## REQ-064-004 — Read/export endpoints

```bash
curl "/api/tenant/v1/reports/inventory_levels?period=daily" -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: the latest snapshot's data.

curl "/api/tenant/v1/reports/revenue?period=daily" -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: {"report_type": "revenue", "available": false, "reason": "not_yet_implemented"}.

curl -X POST /api/tenant/v1/reports/export/coupon_performance -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: 202, {"job_id": "..."}.
```

## REQ-064-005 — Vendor scoping

```bash
curl "/api/vendor/v1/reports/inventory_levels" -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: own-vendor-only data; a non-approved vendor/tenant pair returns 404.
```

## Regression check

```bash
php artisan test Modules/Reports/tests/Feature/
```
