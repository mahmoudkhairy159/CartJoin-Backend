# API Contract Deltas: Shipping Module — Compliance Audit

## Vendor surface (`api/vendor/v1/shipments`)

| Route | Before | After |
|---|---|---|
| `GET /shipments`, `GET /shipments/{id}`, `POST /shipments`, `POST /shipments/{id}/tracking`, `POST /shipments/{id}/events` | `tenant_id` resolved via a nonexistent `VendorAdmin.tenant_id` attribute (always `0`) — endpoints effectively non-functional for any real tenant | `tenant_id` resolved from the `X-Tenant-Id` header, matching Cart's/Wishlist's own pattern |
| Same routes | No check that the vendor's approval for the tenant is active | Additionally rejected with 404 if `tenant_vendors.status` for the (tenant, vendor) pair isn't `approved` |

## Repo-wide contract note

`App\Traits\ResolvesTenantContext::resolvedTenantId()`'s `vendor-api` branch
changes for **every** module using the trait (Brand, Product, Pricing,
Banner, Shipping) — their `tenant-api`/`user-api`/`admin-api` branches and
`resolvedVendorId()` are unchanged. No route or response-shape changes in
those other modules; only the previously-broken tenant-resolution value is
corrected.

## Response shape

No response field changes on any surface.
