# API Contract Deltas: VendorAdmin Module — Compliance Audit

## Vendor surface (`api/vendor/v1/...`)

| Route name | Before | After |
|---|---|---|
| All `vendor-api.*` routes in this module | No `X-Tenant-ID` validation | Requires an approved workspace, via the shared middleware (404 if missing/invalid) |
| `GET /vendor-roles`, `/vendor-roles/list-dropdown` | Returns every vendor's roles | Returns only the acting vendor's roles |
| `GET /vendor-roles/{id}` | Returns any vendor's role | 404 if the role doesn't belong to the acting vendor |
| `DELETE /vendor-staff/{id}` | Hard delete | Soft delete (`deleted_by_user_at` set), row preserved |

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| `DELETE /vendor-admins/{id}` | Hard delete | Soft delete |
| `POST /vendor-admins/{id}/restore-account` | Reactivates `is_active` only, `deleted_by_user_at` remains set | Also clears `deleted_by_user_at` |
| Any route guarded by `permission:<key>` | Permission-denied: HTTP 401, body `statusCode: 403` | HTTP 403, body `statusCode: 403` |
