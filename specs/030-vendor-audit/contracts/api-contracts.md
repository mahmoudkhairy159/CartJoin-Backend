# API Contract Deltas: Vendor Module — Compliance Audit

## Vendor surface (`api/vendor/v1/...`)

| Route name | Before | After |
|---|---|---|
| All `vendor-api.*` routes | No `X-Tenant-ID` validation; scoped by `vendor_id` only | Requires a valid `X-Tenant-ID` resolving to an `approved` `tenant_vendors` row; missing/invalid/non-approved → 404 |
| `vendor-api.vendor-addresses.*`, `vendor-api.vendor-documents.*`, `vendor-api.vendor-payout-accounts.*` | Any row with the caller's `vendor_id`, regardless of tenant | Only rows matching both `vendor_id` and the resolved `tenant_id` |

## Tenant surface (`api/tenant/v1/...`)

| Route name | Before | After |
|---|---|---|
| `tenant-api.tenant-vendors.*` list/show responses | `vendor.name` triggers a per-record translation query | Eager-loaded, no N+1 |

## Admin surface (`api/admin/v1/...`)

No behavior change — Admin surface was already correctly scoped and is unaffected by these fixes.
