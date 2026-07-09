# API Contract Deltas: TenantAdmin Module — Compliance Audit

## Tenant surface (`api/tenant/v1/...`)

| Route name | Before | After |
|---|---|---|
| `GET /tenant-roles`, `/tenant-roles/list-dropdown` | Returns every tenant's roles | Returns only the acting tenant's roles |
| `GET /tenant-roles/{id}` | Returns any tenant's role | 404 if the role doesn't belong to the acting tenant |
| `POST /tenant-admins`, `PUT /tenant-admins/{id}` (role_id) | Accepts any role_id platform-wide | Rejects a role_id not owned by the acting tenant (422) |
| `POST /tenant-admins`, `PUT /tenant-admins/{id}` (email/phone/username) | Rejected if any tenant has a matching value | Only rejected if the *acting tenant* has a matching value |
| `POST /tenant-admins/import` | Can silently update another tenant's admin record if email/username/phone matches | Creates a new tenant-scoped record instead; never mutates another tenant's admin |

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| Any `admin-api.*` route guarded by `permission:<key>` | Permission-denied: HTTP 401, body `statusCode: 403` | HTTP 403, body `statusCode: 403` |
| All other admin-guard TenantAdmin/TenantRole routes | Unchanged | Unchanged |
