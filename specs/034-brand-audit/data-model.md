# Phase 1 Data Model: Brand Module — Compliance Audit

## Schema Change

None. Slug uniqueness is enforced at the validation layer (see research.md); no migration required.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Brand | `brands` | `tenant_id`, `image`, `website_url`, `sort_order`, `is_active` | Yes |
| BrandTranslation | `brand_translations` | `brand_id`, `locale`, `name`, `slug`, `description` | Indirectly (via `brand_id`) |

## New Code-Level Components (not schema)

| Class | Purpose |
|---|---|
| `Modules/Brand/App/Http/Middleware/ResolveVendorTenantMiddleware.php` | Reads `X-Tenant-ID`, validates `tenant_vendors` row for `(auth.vendor_id, tenant_id)` with `status=approved`; 404 if absent; merges resolved `tenant_id` into the request |
| `Modules/Brand/App/resources/BaseBrandResource.php` | Shared fields (id, tenant_id, image/logo URL, website_url, translations, sort_order, is_active) reused by all four surfaces |
| Custom slug-uniqueness validation rule (Admin/Tenant Store/Update requests) | Queries `brands` joined to `brand_translations` to confirm no other brand in the same tenant+locale has the submitted slug |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Vendor/BrandController.php` | `Auth::guard('vendor-api')->user()?->tenant_id` (always null) | Reads middleware-resolved `tenant_id` from the request |
| `Vendor/BrandController::show()` | Catches all exceptions and returns 404 | Only returns 404 for genuinely missing/cross-tenant records; other errors propagate/log |
| `Admin/Brand/{Store,Update}BrandRequest.php`, `Tenant/Brand/{Store,Update}BrandRequest.php` | No slug-uniqueness rule | Custom rule rejecting a duplicate `(tenant_id, locale, slug)` |
| `{Admin,Tenant,Vendor,User}/Brand/BrandResource.php` | Four independent full field definitions | Extend/compose `BaseBrandResource` |

## State Transitions

None new.
