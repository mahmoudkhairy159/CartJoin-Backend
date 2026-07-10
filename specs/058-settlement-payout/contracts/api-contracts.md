# API Contract: SettlementPayout Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /settlements` | `tenantPermission:settlements.show` | List tenant's settlements |
| `POST /settlements/generate` | `tenantPermission:settlements.generate` | `{vendor_id, period_start, period_end}` |
| `GET /settlements/{settlement}` | `tenantPermission:settlements.show` | 404 if cross-tenant |
| `POST /settlements/{settlement}/approve` | `tenantPermission:settlements.approve` | Gated on verified payout account |
| `POST /settlements/{settlement}/dispute` | `tenantPermission:settlements.approve` | `{reason}` |
| `GET /payouts` | `tenantPermission:payouts.show` | List tenant's payouts |
| `POST /payouts/{payout}/execute` | `tenantPermission:payouts.execute` | `{provider_reference}` — manual/external recording |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /settlements` | `vendorPermission:settlements.show` | Own vendor's settlements, current tenant workspace only |
| `GET /payouts` | `vendorPermission:payouts.show` | Own vendor's payouts |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /payouts/reconciliation` | `permission:payouts.reconcile` | Cross-tenant failed/disputed view |

## User surface — REMOVED

No User-facing SettlementPayout capability exists per the doc's own Actors
table; the existing stray `User/SettlementPayoutController` stub and its
route file are removed, not built out.

## Response shape

`SettlementResource` exposes `status`/`period_start`/`period_end`/
`gross_amount`/`commission_amount`/`net_amount` and nested `lines[]`.
`PayoutResource` exposes `status`/`amount`/`currency`/`provider_reference`/
`paid_at`.
