# Quickstart: Verifying the Dashboard Implementation

## REQ-063-001/002 — Available vs. unavailable widgets

```bash
curl "/api/tenant/v1/dashboard/widgets/low_stock_count?period=today" -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: a real number, reproducible via a direct Inventory query.

curl "/api/tenant/v1/dashboard/widgets/revenue?period=today" -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: {"widget_key": "revenue", "available": false, "reason": "not_yet_implemented"} — not a 404, not a fabricated number.
```

## REQ-063-003 — Caching

```bash
php artisan tinker
>>> DB::enableQueryLog();
>>> app(\Modules\Dashboard\App\Contracts\DashboardServiceInterface::class)->getWidget('tenant-api', $actorId, $tenantId, null, 'low_stock_count', 'today');
>>> app(\Modules\Dashboard\App\Contracts\DashboardServiceInterface::class)->getWidget('tenant-api', $actorId, $tenantId, null, 'low_stock_count', 'today'); // second call within TTL
>>> count(DB::getQueryLog()); // expect the second call added zero new queries
```

## REQ-063-004 — Vendor dual scoping

```bash
curl "/api/vendor/v1/dashboard/widgets/pending_approval_status" -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
curl "/api/vendor/v1/dashboard/widgets/pending_approval_status" -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 2"
# Expect: independently correct numbers per workspace, not the same global total.
```

## Regression check

```bash
php artisan test Modules/Dashboard/tests/Feature/
```
