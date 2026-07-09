# API Contract Deltas: Admin Module — Compliance Audit

No request-shape changes, no route/name changes. One response-shape correction (status code) and internal-only fixes elsewhere.

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| Any `admin-api.*` route guarded by `permission:<key>` | Permission-denied response: HTTP 401, body `{success:false, statusCode:403, message:...}` | Permission-denied response: HTTP 403, body `{success:false, statusCode:403, message:...}` — status and body now agree |
| `admin-api.admins.import` / `admin-api.admins.import.validate` | Import job runs on default queue; missing-password rows get literal `Password1!` | Import job runs on `imports` queue; missing-password rows get a randomly generated password — response shape (import summary payload) unchanged |
| `admin-api.roles.destroy` (id=super-admin) | Controller returns rejection message/400 via inline check | Same rejection message/status, now returned via `RoleService::deleteOne()` — no consumer-visible difference |
| All other `admin-api.admins.*` / `admin-api.roles.*` / `admin-api.permissions.*` routes | Unchanged | Unchanged |

## Tenant / User / Vendor surfaces

N/A — Admin module has no Tenant/User/Vendor route files (platform-only module); nothing to change here.
