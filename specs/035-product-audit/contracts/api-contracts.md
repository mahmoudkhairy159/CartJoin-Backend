# API Contract Deltas: Product Module — Compliance Audit

## Vendor surface (`api/vendor/v1/product/products`)

| Route name | Before | After |
|---|---|---|
| All Vendor Product routes | Tenant resolved from nonexistent `VendorAdmin.tenant_id` — non-functional | Requires a valid `X-Tenant-ID` resolving to an `approved` `tenant_vendors` row; missing/invalid/non-approved → 404 |

## Tenant surface (`api/tenant/v1/product/products`)

| Route name | Before | After |
|---|---|---|
| `PUT .../{productId}/variants/{variantId}`, `DELETE .../{productId}/variants/{variantId}` | Succeeds for any `variantId` as long as `productId` is owned | 404 if `variantId` does not belong to `productId` |
| `DELETE .../{productId}/images/{imageId}` | Succeeds for any `imageId` as long as `productId` is owned | 404 if `imageId` does not belong to `productId` |

## User surface (`api/user/v1/product/products`)

| Route name | Before | After |
|---|---|---|
| `GET /`, `GET /{slug}` | Requires `auth:user-api`; unauthenticated requests get 401 | No authentication required; tenant resolved via domain/subdomain context; authenticated customers see identical results to today |

## Admin surface

No behavior change — `vendor.products.submit` ACL cleanup (REQ-035-006) affects only the Vendor surface's permission catalog, not Admin routes.
