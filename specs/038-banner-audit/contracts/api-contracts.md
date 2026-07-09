# API Contract Deltas: Banner Module — Compliance Audit

## Admin surface (`api/admin/v1/banner/banners`)

No route/request/response shape changes. `tenant_id` remains body-sourced (now documented as sanctioned).

## Tenant surface (`api/tenant/v1/banner/banners`)

No changes.

## User surface (`api/user/v1/banner/banners`)

| Route name | Before | After |
|---|---|---|
| `GET /banner/banners/by-placement/{placement}` | Vendor-guard fallback present but broken (dead code) | Vendor-guard fallback removed; behavior for `user-api`/`tenant-api` callers unchanged |

## Vendor surface (`api/vendor/v1/banner/...`)

No routes exist before or after this plan — `routes/vendor-api.php` remains an empty stub.

## Response shape

No response field changes on any surface.
