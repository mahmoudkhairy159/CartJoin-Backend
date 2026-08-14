# [TENANCY] Storefront vendor and address reads ignore tenant approval

**Module:** Vendor
**Category:** tenancy
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Resolution:** Added tenant-aware, approval-scoped storefront query paths instead of the generic global reads:
- `VendorRepository::listApprovedForTenant()` / `findApprovedForTenant()` / `findApprovedBySlugForTenant()` require `is_active = 1` AND an `approved` `tenant_vendors` row for the resolved tenant.
- `VendorAddressRepository::listPublicByVendorForTenant()` / `findOnePublicForTenant()` require the same vendor approval (`whereHas('vendor', ...)`) plus the tenant-agnostic-or-current-tenant address predicate.
- `Modules/Vendor/App/Http/Controllers/User/VendorController.php` and `VendorAddressController.php` now resolve the tenant via `TenantContextInterface::id()` (never the request body) and return the uniform 404 when unresolvable, mirroring `Product`'s storefront controller pattern.
- Added a new `resources/User/VendorAddress/VendorAddressResource(+Collection).php` that drops `tenant_id` and `phone`, exposing only public location fields.

Depends on and is applied together with [TENANCY-002](TENANCY-002-tenant-address-query-admits-another-tenants-address.md)'s corrected global-address predicate.

**Location(s):**
- `Modules/Vendor/App/Http/Controllers/User/VendorController.php:38-77`
- `Modules/Vendor/App/Http/Controllers/User/VendorAddressController.php:38-71`

**Related code:**
- `Modules/Vendor/App/Repositories/VendorRepository.php:26-28`
- `Modules/Vendor/App/resources/Admin/VendorAddress/VendorAddressResource.php:11-35`
- `Modules/Vendor/Database/migrations/2026_06_20_303000_create_vendor_addresses_table.php:14-33`

**Related documentation:**
- `documentation/business-rules.md:24-35`
- `documentation/modules/vendor.md:39-53`

**Related specs:**
- `specs/030-vendor-audit/spec.md`
- `specs/077-stancl-tenancy-adoption/spec.md`

## Description

Authenticated storefront users are resolved within a tenant context, but vendor reads do not join or filter the `tenant_vendors` relationship. The list returns every globally active vendor, ID/slug detail can return inactive or unapproved vendors, and address list/detail use global vendor/ID reads. The address response reuses the admin resource and exposes tenant identifiers plus full location and phone data.

## Evidence

- Vendor index filters only `isActive = 1`; it never requires an approved row for the current tenant.
- Vendor show uses the generic ID lookup, and slug lookup queries only `vendors.slug`.
- Vendor has no active global scope, so detail endpoints do not gain an implicit active filter.
- Address index calls `listByVendorId()` and detail calls generic `findOneById()` with no tenant predicate.
- Vendor addresses can carry a tenant-specific `tenant_id`, and the user controller serializes them through the admin resource.
- The business rule requires tenant marketplace visibility only while the vendor relationship is approved.

## Expected behavior

Every storefront vendor and address read is constrained to the resolved tenant and an approved `tenant_vendors` relationship; inactive, pending, suspended, rejected, missing, and wrong-tenant records all resolve as unavailable without exposing tenant-specific address metadata.

## Actual behavior

Any authenticated customer can enumerate global active vendors, fetch arbitrary vendor details, and read arbitrary vendor-address IDs regardless of the active tenant's relationship.

## Why it matters

This breaks the marketplace boundary and leaks another tenant's vendor participation and tenant-specific warehouse, legal, office, or returns contact data.

## Root cause

The user surface delegates to global Vendor and VendorAddress service methods instead of tenant-aware storefront queries that enforce both vendor activity and approved marketplace membership.

## Reproduction / Failure scenario

1. Create tenant A and tenant B; approve vendor V only for tenant B.
2. Create an address for V with `tenant_id = B`.
3. Authenticate a customer in tenant A.
4. Call the vendor list/detail or `/vendor-addresses?vendor_id=V`; V and B's address are returned.
5. Fetch the address directly by ID; the unscoped detail read also succeeds.

## Suggested direction

Introduce dedicated storefront repository methods accepting the resolved tenant ID, requiring active vendor plus approved relationship, and scoping addresses to global (`tenant_id IS NULL`) or the current tenant only. Use a user-specific address resource that omits internal tenant IDs and non-public contact fields.

## Tests required

- Approved current-tenant vendors are visible; pending, suspended, rejected, and unrelated vendors return 404 or are absent.
- Inactive vendor detail and slug reads are unavailable.
- Tenant A cannot list or show tenant B's vendor-specific address.
- Global public addresses remain visible only for a vendor approved on the current tenant.
- Storefront resources do not expose internal tenant identifiers.

## Affected modules

- Storefront — relies on tenant-correct marketplace vendor visibility.
- Product/Search/RecommendationEngine — documented visibility also depends on approved vendor membership.

## Dependencies / Related findings

- [TENANCY-002](TENANCY-002-tenant-address-query-admits-another-tenants-address.md)

## Recommendation

Treat the storefront vendor/address endpoints as unsafe until every query carries the tenant and approval predicates.

## Acceptance criteria

- All user vendor/address reads derive tenant identity from `TenantContextInterface`.
- Queries require vendor activity and approved tenant membership.
- Cross-tenant and non-approved records are indistinguishable from missing records.
- Storefront-specific resources expose only explicitly public fields.

