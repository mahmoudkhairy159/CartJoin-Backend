# API Contract: AuditLog Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /audit-logs` | `tenantPermission:audit_logs.view` | `?entity_type=&entity_id=&actor_type=&from=&to=` — own tenant only |
| `GET /audit-logs/{id}` | `tenantPermission:audit_logs.view` | 404 if cross-tenant |
| `GET /audit-logs/export` | `tenantPermission:audit_logs.export` | xlsx |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /audit-logs` | `permission:audit_logs.view` | Cross-tenant, including platform-wide (`tenant_id = NULL`) rows |
| `GET /audit-logs/{id}` | `permission:audit_logs.view` | — |
| `GET /audit-logs/export` | `permission:audit_logs.export` | xlsx |

No `store`/`update`/`destroy` route exists on either surface — logs are
immutable, per the doc's own rule.

## User/Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability exists (the doc's own "Guards" header never
lists `user-api`); the stray stub is removed. `vendor-api.php` stays
empty — Vendor Admin visibility is explicitly Phase 2.

## Response shape

`AuditLogResource` exposes `event` (label), `auditable_type`/`auditable_id`,
`actor` (resolved display name), `old_values`/`new_values` (post-redaction),
`ip_address`, `created_at`.
