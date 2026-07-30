# API Contracts: Settings Module — Implementation Spec

> **As implemented, 2026-07-30.** Route names follow `<surface>-api.<entity>.<action>`.

## Admin surface (`api/admin/v1/...`)

| Route | Route name | Guard/Permission | Description |
|---|---|---|---|
| `GET /settings/platform` | `admin-api.platform-settings.index` | `admin-api`, `permission:settings.platform.show` | List all platform settings (encrypted values masked) |
| `PUT /settings/platform` | `admin-api.platform-settings.update` | `admin-api`, `permission:settings.platform.manage` | Update one or more platform settings (typed-validated; unknown key → 422) |
| `GET /settings/tenants/{id}` | `admin-api.tenant-settings.show` | `admin-api`, `permission:settings.tenant.show` | View any tenant's settings (404 if none) |
| `PUT /settings/tenants/{id}` | `admin-api.tenant-settings.update` | `admin-api`, `permission:settings.tenant.manage` | Override any tenant's settings, including tenant-admin-only keys |
| `GET /settings/tenants/{id}/export` | `admin-api.tenant-settings.export` | `admin-api`, `permission:settings.tenant.export` | Portable snapshot of a tenant's settings (REQ-032-009) |
| `POST /settings/tenants/{id}/import` | `admin-api.tenant-settings.import` | `admin-api`, `permission:settings.tenant.import` | Apply a snapshot, or clone another tenant via `source_tenant_id` |
| `GET /settings/feature-flags` | `admin-api.feature-flags.index` | `admin-api`, `permission:settings.feature-flags.show` | List feature flags (platform + per-tenant overrides) |
| `PUT /settings/feature-flags/{key}` | `admin-api.feature-flags.update` | `admin-api`, `permission:settings.feature-flags.manage` | Flip a flag platform-wide, or for a specific tenant via a `tenant_id` body field |

The `tenant_id` body field on the flag route is Admin-only and is not a Principle I violation: the rule forbids deriving the **acting** tenant from the body, and a platform admin has no tenant of their own.

## Tenant surface (`api/tenant/v1/...`)

| Route | Route name | Guard/Permission | Description |
|---|---|---|---|
| `GET /settings` | `tenant-api.settings.show` | `tenant-api`, `tenantPermission:settings.show` | Own tenant's settings, auto-scoped from the JWT |
| `PUT /settings` | `tenant-api.settings.update` | `tenant-api`, `tenantPermission:settings.manage` | Update own tenant's `tenant_writable` keys only |
| `GET /settings/export` | `tenant-api.settings.export` | `tenant-api`, `tenantPermission:settings.export` | Portable snapshot of own settings |

No `{id}` segment exists on this surface: the acting tenant comes from the guard, and a `tenant_id` in the body is stripped. A registered but non-writable key returns 422 (explicit refusal), not a silent drop.

There is deliberately **no import route and no `settings.import` ACL key** here: an import writes keys the `tenant_writable` whitelist forbids a tenant admin from setting individually, so allowing it would be a bypass. Export is safe and is offered.

### Import payload

```jsonc
// either an inline snapshot…
{ "version": 1, "settings": { "timezone": "Africa/Cairo", "return_window_days": 30 } }
// …or a clone of another tenant (mutually exclusive with "settings")
{ "source_tenant_id": 42 }
```

Booleans are accepted as `true`/`false` or `1`/`0` and always stored as `1`/`0`; the export emits real JSON booleans, so an export response replays verbatim as an import body.

## Vendor surface (`api/vendor/v1/...`)

| Route | Route name | Guard/Permission | Description |
|---|---|---|---|
| `GET /settings/tenant-context` | `vendor-api.settings.tenant-context` | `vendor-api`, `vendorPermission:settings.show`, `ResolveVendorTenantMiddleware` (group-level) | Read-only commercial terms for the active, approved tenant workspace |

Read-only is enforced three ways: no write route, no `settings.manage` key in `config/vendor_acl.php`, and a test asserting no non-GET route exists under `api/vendor/v1/settings`.

Response payload: `commission_percentage`, `status`/`status_label`, `approved_at` (from `tenant_vendors`), `payout_accounts[]` (from `vendor_payout_accounts`, scoped to the same workspace), and `tenant_terms` (currency, timezone, marketplace mode, vendor auto-publish, return window — from `tenant_settings`). Admin-internal `notes` is excluded. There is no `payout_schedule` — that column does not exist; see spec.md REQ-032-004's scope correction.

## User surface

None. `routes/user-api.php` is intentionally empty — the scaffold's customer-guard `apiResource('settings')` was removed. Customers read public configuration through Core.

## Response Envelope

All responses use the existing `{data, success, statusCode, message}` shape via `ApiResponseTrait`. Validation failures use `BaseFormRequest::failedValidation()`'s `{errors, message, statusCode: 422}` shape — note this has **no** `success` key.
