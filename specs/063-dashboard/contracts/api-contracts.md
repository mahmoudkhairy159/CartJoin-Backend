# API Contract: Dashboard Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /dashboard/widgets/{key}` | `tenantPermission:dashboard.show` | `?period=today\|7d\|30d` |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /dashboard/widgets/{key}` | `vendorPermission:dashboard.show` | Own vendor + active tenant workspace only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /dashboard/widgets/{key}` | `permission:dashboard.show` | Per-tenant view (not yet the cross-tenant aggregate — `dashboard.platform-view` gated but has no real data source built in this pass) |

## User surface — REMOVED

No User-facing Dashboard capability exists per the doc's own Actors table.
The existing stray `User/DashboardController` stub and its `apiResource`
route are removed, not built out.

## Response shape

```json
// Available widget
{ "widget_key": "low_stock_count", "period": "today", "value": 12, "cached_at": "..." }

// Unavailable widget (Order/Payment/Reports-dependent, not yet built)
{ "widget_key": "revenue", "available": false, "reason": "not_yet_implemented" }
```

Every widget response uses one of these two stable shapes — never a
missing key, never a fabricated value for an unavailable widget.
