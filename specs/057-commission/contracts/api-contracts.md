# API Contract: Commission Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /commission-rules` | `tenantPermission:commission-rules.show` | List tenant's rules |
| `POST /commission-rules` | `tenantPermission:commission-rules.create` | `{vendor_id?, category_id?, type, value, priority}` |
| `GET\|PUT\|DELETE /commission-rules/{rule}` | `tenantPermission:commission-rules.{show,update,destroy}` | 404 if cross-tenant |
| `GET /commissions/preview` | `tenantPermission:commission-rules.show` | `?vendor_id=&category_id=&amount=` — preview effective rate + resolution source |
| `GET /commissions` | `tenantPermission:commissions.show` | List `order_item_commissions` for the tenant |
| `POST /commission-adjustments` | `tenantPermission:commission-adjustments.create` | `{vendor_id, amount, reason}` — manual adjustment |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /commissions` | `vendorPermission:commissions.show` | Own vendor's `order_item_commissions`, current tenant workspace only |
| `GET /commissions/rate` | `vendorPermission:commissions.show` | Own effective rate (no rule-management access) |
| `GET /commission-adjustments` | `vendorPermission:commissions.show` | Own vendor's adjustment ledger |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /commission-rules` | `permission:commission-rules.show` | Cross-tenant read-only oversight |
| `GET /commissions` | `permission:commissions.show` | Cross-tenant read-only oversight |
| `GET\|PUT /commission-settings` | `permission:commission-settings.manage` | Platform-level default rate (`commission.default_percentage`) |

## User surface — REMOVED

No User-facing Commission capability exists per the doc's own Actors table
(Platform Admin / Tenant Admin / Vendor Admin only); the existing stray
`User/CommissionController` stub and its route file are removed, not built
out.

## Response shape

`CommissionRuleResource` exposes `type`/`value`/`priority`/`status` (as
enum labels) and scope (`vendor_id`/`category_id`, nullable).
`OrderItemCommissionResource` exposes the immutable snapshot fields plus the
resolution-trace metadata from `resolveRate()`. `CommissionAdjustmentResource`
exposes `amount`/`reason`/`actor` (polymorphic, resolved to a display name).
