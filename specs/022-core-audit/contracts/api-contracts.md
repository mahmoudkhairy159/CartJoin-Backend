# API Contract Deltas: Core Module — Compliance Audit

No request/response shape changes. This documents the middleware/permission deltas only — URL, method, route name, and payload shape are unchanged for every existing endpoint except the noted permission/auth additions.

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| `admin-api.presigned-upload.generate` | `auth:admin-api` only | `auth:admin-api` + `permission:uploads.generate` |
| `admin-api.colors.show` | Does not exist | New: `GET /colors/{id}` → `admin-api.colors.show`, `auth:admin-api` + `permission:colors.show` (reuses existing `colors.show` key) |

## Tenant surface (`api/tenant/v1/...`)

| Route name | Before | After |
|---|---|---|
| `tenant-api.presigned-upload.generate` | `auth:tenant-api` only | `auth:tenant-api` + `tenantPermission:uploads.generate` |

## User surface (`api/user/v1/...`)

| Route name | Before | After |
|---|---|---|
| `user-api.presigned-upload.generate` | `auth:user-api` guest-allowed | `auth:user-api` required (guest bypass removed) |

## Response envelope

Unchanged for all endpoints — `App\Traits\ApiResponseTrait` (`{data, success, statusCode, message}`). The new 403 case (permission denied on `uploads.generate`) uses the same `errorResponse()` shape already used by every other permission-gated Core endpoint (e.g. `colors.create`).
