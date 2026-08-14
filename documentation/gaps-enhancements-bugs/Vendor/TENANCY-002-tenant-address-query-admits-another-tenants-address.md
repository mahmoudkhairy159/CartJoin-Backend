# [TENANCY] Tenant address query admits another tenant's address

**Module:** Vendor
**Category:** tenancy
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Resolution:** `VendorAddressRepository::listByTenantId()` (consumed by both `listByTenantId`/`findOneByTenantId`, the Tenant admin surface) now nests the approved-vendor branch inside its own group requiring `whereNull('tenant_id')`, so an explicitly-scoped `tenant_id` for a different tenant can no longer satisfy the OR condition via vendor approval alone: `tenant_id = current OR (tenant_id IS NULL AND vendor approved for current tenant)`. The same corrected predicate underlies the new storefront methods added for [TENANCY-001](TENANCY-001-storefront-vendor-and-address-reads-ignore-tenant-approval.md).

**Location(s):**
- `Modules/Vendor/App/Repositories/VendorAddressRepository.php:140-161`
- `Modules/Vendor/App/Repositories/VendorAddressRepository.php:184-191`

**Related code:**
- `Modules/Vendor/App/Http/Controllers/Tenant/VendorAddressController.php:46-72`
- `Modules/Vendor/Database/migrations/2026_06_20_303000_create_vendor_addresses_table.php:14-18`

**Related documentation:**
- `documentation/modules/vendor.md:174-180`
- `documentation/business-rules.md:24-35`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

Tenant address reads use `address.tenant_id = current OR address.vendor_id IN (vendors approved for current tenant)`. The second branch does not require `address.tenant_id IS NULL`, so once a vendor is approved on multiple marketplaces, an address explicitly assigned to tenant B is returned to tenant A.

## Evidence

- `vendor_addresses.tenant_id` is nullable specifically to distinguish global from tenant-specific addresses.
- The first query branch correctly matches the current tenant.
- The `orWhereIn(vendor_id, approved vendors)` branch is independent of address tenant ownership.
- Both tenant list and detail reuse this same builder, so the leak affects enumeration and direct-ID reads.

## Expected behavior

Tenant T sees addresses explicitly owned by T plus tenant-agnostic addresses for vendors approved on T. An address with a different non-null tenant ID is never visible.

## Actual behavior

Approval of the address's vendor on T is sufficient to bypass a different non-null `vendor_addresses.tenant_id`.

## Why it matters

Tenant-specific legal, warehouse, office, returns, and phone data crosses marketplace boundaries, violating the absolute tenant-isolation invariant.

## Root cause

The intended global-address branch omitted its `tenant_id IS NULL` condition and conflated vendor marketplace membership with address ownership.

## Reproduction / Failure scenario

1. Approve vendor V for tenants A and B.
2. Create address X for V with `tenant_id = B`.
3. Authenticate a tenant-A administrator.
4. List tenant vendor addresses or request address X by ID.
5. The approved-vendor OR branch returns X to tenant A.

## Suggested direction

Group the visibility rule explicitly as `tenant_id = current OR (tenant_id IS NULL AND vendor has approved current-tenant relationship)`. Preserve 404 semantics on detail misses and retain the explicit predicate even after automatic scoping adoption.

## Tests required

- A vendor approved on A and B cannot make B-specific addresses visible on A.
- Current-tenant addresses remain visible.
- Global addresses are visible only when the vendor is approved on the current tenant.
- Tenant detail returns 404 for other-tenant IDs.

## Affected modules

- Tenant — consumes the leaking read surface.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-storefront-vendor-and-address-reads-ignore-tenant-approval.md)

## Recommendation

Patch and backstop this query before exposing tenant vendor-address endpoints.

## Acceptance criteria

- Every returned non-null address tenant ID equals the resolved tenant ID.
- Only null-tenant addresses use approved vendor membership as their visibility rule.
- List and detail share the corrected predicate and cross-tenant tests pass.

