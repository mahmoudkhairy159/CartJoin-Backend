# API Contract Deltas: Tenant Module — Compliance Audit

## Tenant surface (`api/tenant/v1/...`)

| Route name | Before | After |
|---|---|---|
| `GET /dealer-platform/tenants`, `GET /dealer-platform/tenants/{id}` | Registered, points at nonexistent methods, 500s on any request | Removed — 404 (undefined route), consistent with the route not existing |
| All other `tenant-api.tenants.*`/`tenant-api.tenant-branches.*` routes | Unchanged | Unchanged |

## Public/User surface (`api/user/v1/...`)

| Route name | Before | After |
|---|---|---|
| `GET /tenant-branches` | Returns branches from every tenant, no scoping | Requires a `tenant_id`/`code` query param; returns 422 if missing/invalid; returns only that tenant's active branches |
| `GET /tenant-branches/{id}` | Returns any branch by ID regardless of tenant | Requires the same query param; returns 404 if the branch doesn't belong to the specified tenant |

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| `PUT /tenants/{id}`, `PUT /tenant-branches/{id}` | Branch update throws unhandled exception (route-param bug) | Branch update succeeds normally, same response shape as before the bug |
| Branch CRUD permission keys | `tenants.*` | `tenant-branches.*` (optional, REQ-027-006) — existing role grants seeded forward |
