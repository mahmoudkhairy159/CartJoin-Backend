# AuditLog API Contract

## Admin

- `GET /api/admin/v1/audit-logs` — authenticated `admin-api`, permission
  `audit-logs.show`; filters: `search`, `tenant_id`, `event`, `subject_type`,
  `subject_id`, `causer_type`, `causer_id`, `date_range`, pagination.
- `GET /api/admin/v1/audit-logs/{id}` — same guard/permission; missing rows 404.
- `GET /api/admin/v1/audit-logs/export` — same guard and `audit-logs.export`;
  returns read-only JSON rows using the same filters.

## Tenant

- `GET /api/tenant/v1/audit-logs` — authenticated `tenant-api`, permission
  `audit-logs.show`; tenant is resolved from the authenticated principal.
- `GET /api/tenant/v1/audit-logs/{id}` — tenant-scoped show; foreign rows 404.
- `GET /api/tenant/v1/audit-logs/export` — tenant-scoped read-only JSON export.

No POST, PUT, PATCH, or DELETE route is part of this contract.
