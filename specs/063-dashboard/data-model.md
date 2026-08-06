# Data Model: Dashboard

## DashboardWidgetSnapshot

| Field | Type | Notes |
|---|---|---|
| id | bigint | Primary key |
| tenant_id | nullable FK | Null for platform snapshots |
| actor_id | bigint | Authenticated actor |
| vendor_id | nullable bigint | Vendor workspace discriminator |
| guard | string | Admin, tenant, or vendor guard |
| widget_key | string | Registry key |
| period | string | `today`, `7d`, or `30d` |
| currency_id | nullable bigint | Future currency discriminator |
| payload | JSON | Precomputed response data |
| generated_at | timestamp | Freshness marker |
| expires_at | nullable timestamp | Optional snapshot expiry |

Unique scope: guard + actor + tenant + vendor + widget + period + currency. The initial request path does not write snapshots.
