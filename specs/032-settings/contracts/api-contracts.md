# API Contracts: Settings Module — Implementation Spec

## Admin surface (`api/admin/v1/...`)

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /settings/platform` | `admin-api`, `permission:settings.platform.show` | List all platform settings |
| `PUT /settings/platform` | `admin-api`, `permission:settings.platform.manage` | Update one or more platform settings (typed-validated) |
| `GET /settings/tenants/{id}` | `admin-api`, `permission:settings.tenant.show` | View any tenant's settings |
| `PUT /settings/tenants/{id}` | `admin-api`, `permission:settings.tenant.manage` | Override any tenant's settings |
| `GET /settings/feature-flags` | `admin-api`, `permission:settings.feature-flags.show` | List feature flags (platform + per-tenant overrides) |
| `PUT /settings/feature-flags/{key}` | `admin-api`, `permission:settings.feature-flags.manage` | Flip a flag (platform-wide or for a specific tenant) |

## Tenant surface (`api/tenant/v1/...`)

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /settings` | `tenant-api`, `tenantPermission:settings.show` | Own tenant's settings (auto-scoped) |
| `PUT /settings` | `tenant-api`, `tenantPermission:settings.manage` | Update own tenant's whitelisted settings keys |

## Vendor surface (`api/vendor/v1/...`)

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /settings/tenant-context` | `vendor-api`, `vendorPermission:settings.show`, dual-scope middleware | Read-only commission/payout terms for the active, approved tenant workspace |

## Response Envelope

All responses use the existing `{data, success, statusCode, message}` shape via `ApiResponseTrait`, matching every other module in the codebase — no new envelope introduced.
