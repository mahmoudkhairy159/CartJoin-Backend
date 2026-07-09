# API Contract Deltas: Brand Module — Compliance Audit

## Vendor surface (`api/vendor/v1/brands`)

| Route name | Before | After |
|---|---|---|
| `GET /brands`, `GET /brands/{id}` | Tenant resolved from nonexistent `VendorAdmin.tenant_id` — always empty list / always 404 | Requires a valid `X-Tenant-ID` resolving to an `approved` `tenant_vendors` row; on success, returns that tenant's active brands; missing/invalid/non-approved header → 404 |

## Admin surface (`api/admin/v1/brands`)

| Route name | Before | After |
|---|---|---|
| `POST /brands`, `PUT /brands/{id}` | No slug-uniqueness check beyond `(brand_id, locale)` | Rejects a translated slug that duplicates another brand's slug in the same tenant + locale (422) |

## Tenant surface (`api/tenant/v1/brands`)

| Route name | Before | After |
|---|---|---|
| `POST /brands`, `PUT /brands/{id}` | Same as Admin | Same as Admin, scoped to the authenticated tenant |

## User surface (`api/user/v1/brands`)

No behavior change.

## Response shape

No response field changes on any surface — `BaseBrandResource` extraction is a pure internal refactor.
