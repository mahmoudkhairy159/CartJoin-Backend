# Phase 0 Research: Vendor Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: `ResolveVendorTenantMiddleware` reads `X-Tenant-ID`, validates an approved `tenant_vendors` row, caches via request-merge

- **Rationale**: This directly mirrors `app/Traits/ResolvesTenantContext.php`'s existing shape (already proven for `tenant-api`/`user-api`), extended with the one extra check vendor-scoping requires: `tenant_vendors.status = approved` for the `(vendor_id, tenant_id)` pair. Running this once in middleware avoids every controller/service duplicating the query, and matches Clarifications' explicit choice to resolve-once-and-cache.
- **Alternatives considered**: Per-controller/per-service re-validation (rejected per Clarifications — duplicate queries, no additional safety since the relationship can't change mid-request).

## Decision: Vendor-portal controllers and repositories gain a `tenant_id` scoping dimension alongside `vendor_id`

- **Rationale**: `VendorAddressRepository::findOneByVendorId`/`VendorPayoutAccountRepository`'s equivalent already have the vendor half of the scoping — adding `tenant_id` (resolved by the new middleware) is a mechanical extension of an existing, correct pattern, not a new one.
- **Alternatives considered**: Scope only at the middleware level, leaving repository methods vendor-only (rejected — defense-in-depth: a future new call site that skips the middleware, or a service method called from a console command/job, should still be safe; the constitution's own repository-centralization guidance supports pushing the filter down).

## Decision: New `Modules/Vendor/config/tenant_acl.php` and `Modules/Vendor/config/vendor_acl.php`

- Per Clarifications: each module owns the ACL config for the permission keys its own controllers gate on — `Modules/Vendor`'s Tenant-surface (`tenant-vendors.*`) and Vendor-surface (`vendor-documents.*`, `vendor-payout-accounts.*`) keys belong in `Modules/Vendor`, not folded into `Modules/VendorAdmin`'s config (which owns a different concern — vendor staff/role permissions).
- **Alternatives considered**: Add the missing keys to `VendorAdmin`'s existing `vendor_acl.php` (rejected per Clarifications — ownership-boundary blur).

## Decision: Drop `vendors.name` via a new migration

- **Rationale**: Confirmed dead — never in `$fillable`, never written by `VendorService`, not in the documented schema. A simple `dropColumn` migration with a `down()` that re-adds it nullable (since no meaningful data to restore) is the standard, low-risk fix.
- **Alternatives considered**: Leave it and just document it as unused (rejected — dead schema columns are exactly the kind of drift that should be cleaned up when found, and it's a trivial, safe migration).

## Decision: Eager-load `'vendor.translations'` wherever `'vendor'` is currently loaded for name display

- **Rationale**: Direct, mechanical fix — the query builder call sites are already known (`TenantVendorController.php:71,76`, `Tenant/VendorAddressController.php:53`, `Tenant/VendorPayoutAccountController.php:63`); adding one more eager-load key requires no new pattern.
- **Alternatives considered**: None.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`Vendor` entity's global (no `tenant_id`) design** — confirmed correct and intentional, matches `documentation/multitenancy.md`'s "Vendor Multi-Tenancy Special Case."
- **`TenantVendor` state machine** — confirmed already correct and compliant; no changes in this plan.
- **The "vendor approving its own application" design-debt note** — confirmed currently non-exploitable (no vendor-facing approval endpoint exists); not remediated in this plan, flagged for awareness only.
- **`VendorDocumentService::updateOne/deleteOne`'s bare-`$id` pattern** — confirmed safe today (Admin-only call sites); not remediated, flagged for awareness only.
