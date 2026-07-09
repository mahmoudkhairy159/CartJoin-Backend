# Vendor Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 030
> **Module**: `Modules/Vendor/`

## Overview

`Vendor` owns the global `Vendor` organization entity (correctly no `tenant_id`, matching the marketplace's "vendor belongs to many tenants" design), the `tenant_vendors` many-to-many approval pivot with a clean status state machine, and three sub-resources (address, document, payout account). Confirmed via full code read: Admin and Tenant surfaces are correctly layered and scoped. However, this audit found the rollout's **second Critical dual-scoping gap**: every vendor-portal (`vendor-api`) endpoint resolves only `vendor_id` from the JWT and never validates the second required dimension — `tenant_id` from `X-Tenant-ID` AND `tenant_vendors.status = approved` — despite this being a NON-NEGOTIABLE constitution requirement (Principle IV) and the module's own documentation candidly listing it as "not yet implemented." A vendor admin can act on any tenant workspace their vendor happens to have a row for, regardless of approval status.

## Problem / Current State

- **Entities**: `Vendor` (global, `vendors` + `vendor_translations`, no `tenant_id`), `TenantVendor` (`tenant_vendors` pivot, `status` state machine: pending→approved/rejected, approved→suspended, suspended→approved/pending), `VendorAddress`, `VendorDocument`, `VendorPayoutAccount`.
- **The dual-scoping rule is entirely unenforced on the vendor-portal surface**: no `X-Tenant-ID` header is read anywhere in `Modules/Vendor` (repo-wide grep confirms zero references), and **no `ResolveVendorTenantMiddleware` exists anywhere in the codebase**. Every vendor-portal controller (`Vendor/{VendorController,VendorAddressController,VendorDocumentController,VendorPayoutAccountController}.php`) resolves only `Auth::guard('vendor-api')->user()?->vendor_id` and stops — no tenant dimension, no `tenant_vendors.status = approved` check. `VendorPayoutAccountController` does store `tenant_id` on payout accounts but never validates it against an approved relationship — a vendor with a payout-account row for a `pending`/`suspended`/`rejected` tenant relationship can still read/write it.
- **Missing ACL config**: `Modules/Vendor/config/` ships only `acl.php` — no `tenant_acl.php`, no `vendor_acl.php`, despite the module exposing both Tenant and Vendor surfaces gated by `tenantPermission:`/`vendorPermission:` keys (`tenant-vendors.*`, `vendor-payout-accounts.*`, `vendor-documents.*`) that appear in **no** ACL registry anywhere (checked `Modules/VendorAdmin/config/vendor_acl.php` too — it only defines `my-vendor.*`/`vendor-staff.*`/`vendor-roles.*`), contradicting the constitution's requirement that every permission key ship in a registry config.
- **Schema drift**: `vendors.name` column exists in the migration but is never in `Vendor`'s `$fillable`, never written by the Service, and isn't documented in `documentation/modules/vendor.md`'s schema table (translatable name correctly lives only in `vendor_translations`) — dead, unwritten column.
- **N+1 on translatable `vendor.name`**: Admin/Tenant list/show responses eager-load `'vendor'` but never `'vendor.translations'`, causing a per-record query on every `->name` access.
- **Zero test coverage**; module absent from `phpunit.xml`.
- **Layering, envelope, Form Requests, API Resources, filters, enums, route naming, migrations' `down()`, tenant_id/vendor_id-never-from-body, unique constraints, state machine, DECIMAL money field, queued import** — all confirmed compliant on the Admin/Tenant surfaces.

## Outcome

Vendor-portal endpoints enforce the full dual-scope (`vendor_id` from JWT AND `tenant_id` from `X-Tenant-ID`, validated against an `approved` `tenant_vendors` row) via a new resolution middleware; `tenant_acl.php`/`vendor_acl.php` ship with every permission key the module actually gates on; the dead `name` column is dropped; the N+1 is closed; baseline test coverage is established — zero behavior regression for the already-correct Admin/Tenant surfaces.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Vendor + TenantVendor CRUD, drive state machine, import/export | Cross-tenant, cross-vendor (platform-wide) |
| Tenant Admin | `tenant-api` | View/approve/suspend vendors for own tenant, manage tenant-scoped vendor addresses/payout accounts | Own tenant only (correct today) |
| Vendor Admin | `vendor-api` | Manage own vendor's profile, addresses, documents, payout accounts | Should be dual-scoped: own vendor AND selected, approved tenant workspace |

## User Stories

- As a **Vendor Admin**, I want **every action I take in the portal to be scoped to both my vendor and the tenant workspace I've selected via `X-Tenant-ID`, and only if that relationship is approved**, so that I can't accidentally (or maliciously) act against a tenant I'm not approved to work with.
- As a **maintainer**, I want **every permission key the module gates on to appear in a real ACL config file**, so that tenant/vendor role editors can actually grant them.
- As a **maintainer**, I want **the dead `vendors.name` column removed**, so that the schema matches the documented, actually-used design.
- As a **maintainer**, I want **vendor.name lookups to not N+1**, so that vendor list/show endpoints scale.

## Functional Requirements

### Vendor-Portal Dual-Scoping (Critical)

**REQ-030-001**: A new middleware must resolve the active tenant workspace from `X-Tenant-ID` for every `vendor-api` request, validating that a `tenant_vendors` row exists for `(vendor_id, tenant_id)` with `status = approved`, rejecting the request (404, not 403, per the anti-enumeration rule) if no such approved relationship exists.
- Acceptance: A vendor admin request with a missing, invalid, or non-approved `X-Tenant-ID` is rejected with 404 before reaching the controller; a request with a valid, approved tenant workspace succeeds.

**REQ-030-002**: Every vendor-portal controller (`VendorController`, `VendorAddressController`, `VendorDocumentController`, `VendorPayoutAccountController`) must scope its queries by both `vendor_id` (from JWT) and `tenant_id` (from the resolved workspace), not `vendor_id` alone.
- Acceptance: A vendor's address/document/payout-account belonging to Tenant A is invisible/inaccessible when the active workspace (`X-Tenant-ID`) is Tenant B, even though both rows share the same `vendor_id`.

### ACL Configuration Completeness

**REQ-030-003**: `Modules/Vendor/config/tenant_acl.php` must be created, registering every `tenantPermission:` key the module's Tenant-surface controllers gate on (`tenant-vendors.*`, tenant-scoped `vendor-addresses.*`/`vendor-payout-accounts.*`).
- Acceptance: Every tenant-guard permission key used in a `middleware()` call within `Modules/Vendor` appears in `tenant_acl.php`.

**REQ-030-004**: `Modules/Vendor/config/vendor_acl.php` must be created (or the missing keys added to `Modules/VendorAdmin/config/vendor_acl.php`, decided in Clarifications), registering `vendor-documents.*` and `vendor-payout-accounts.*` keys currently gated on by the vendor-portal controllers but absent from any registry.
- Acceptance: Every `vendorPermission:` key used in `Modules/Vendor`'s vendor-portal controllers appears in a real ACL config file.

### Schema and Performance Cleanup

**REQ-030-005**: The unused `vendors.name` column must be dropped via a new migration.
- Acceptance: `vendors` table no longer has a `name` column; `Vendor` model behavior (translatable name via `vendor_translations`) is unchanged.

**REQ-030-006**: Admin/Tenant list/show queries that access `vendor.name` must eager-load `'vendor.translations'`, not just `'vendor'`.
- Acceptance: Listing/showing tenant-vendor, vendor-payout-account, or vendor-address records that display `vendor.name` issues no additional per-record translation query.

### Test Coverage

**REQ-030-007**: The Vendor module must have a `Modules/Vendor/tests/Feature` suite registered in `phpunit.xml`, covering: Vendor CRUD (admin), TenantVendor state-machine transitions (valid and invalid), vendor-portal dual-scoping (verifying REQ-030-001/002 — a vendor cannot act on a non-approved or wrong tenant workspace), and address/document/payout-account CRUD across surfaces.
- Acceptance: `php artisan test Modules/Vendor` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor-portal endpoints never validate `X-Tenant-ID` + `tenant_vendors.status=approved` — dual-scoping rule entirely unenforced | Constitution Principle IV (NON-NEGOTIABLE) | Critical |
| No `ResolveVendorTenantMiddleware` exists anywhere in the codebase | Constitution Principle IV | Critical |
| `Modules/Vendor/config/` ships no `tenant_acl.php`/`vendor_acl.php`, despite gating on keys from both | Constitution Principle IV | High |
| Permission keys `vendor-documents.*`/`vendor-payout-accounts.*` appear in no registry anywhere | Constitution Principle IV | High |
| `vendors.name` column exists but is dead (never fillable, never written) | Schema/documentation drift | Medium |
| N+1 on `vendor.name` (translatable) across Admin/Tenant list/show responses | Performance convention | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |
| No explicit code-level guard preventing a vendor from approving its own tenant application (currently moot — no vendor-facing approval endpoint exists) | Business rule (`documentation/business-requirements/vendor-admin.md`), design debt only | Low |
| `VendorDocumentService::updateOne/deleteOne` accept a bare `$id` with no vendor scoping (safe today — Admin-only call sites) | Defense-in-depth, no active exploit path | Low |

## Success Criteria

- No vendor-portal request can act on a tenant workspace without an approved `tenant_vendors` relationship for that exact `(vendor_id, tenant_id)` pair.
- Every permission key the module gates on (tenant or vendor surface) appears in a real ACL config file.
- `vendors` table has no unused `name` column.
- Vendor-name display in list/show responses issues no N+1 queries.
- `php artisan test Modules/Vendor` exists and passes.
- No behavior change to any already-working Admin/Tenant Vendor/TenantVendor CRUD, state-machine transition, or address/document/payout-account management.

## Tenant Isolation Rules

- `Vendor` itself is correctly global (no `tenant_id`) — a vendor organization can be approved onto multiple tenants, matching the documented "Vendor Multi-Tenancy Special Case."
- The dual-scope rule (`vendor_id = auth.vendor_id AND tenant_id = X-Tenant-ID`, `tenant_vendors.status = approved`) is the constitution's mandated enforcement for the vendor-portal surface — currently completely missing, closed by REQ-030-001/002.
- Cross-tenant/unapproved-tenant access from the vendor portal must return 404, never 403, per the existing anti-enumeration pattern already correctly used on the Tenant surface.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Vendor (`vendors`) | Global vendor organization | No (correct — spans tenants) |
| TenantVendor (`tenant_vendors`) | Approval pivot, one row per (vendor, tenant) pair | Dual (tenant + vendor) |
| VendorAddress, VendorDocument, VendorPayoutAccount | Vendor sub-resources, some tenant-linked (payout account) | Dual where tenant-linked |

## Reference Modules

- `Modules/Tenant` (specs/027-tenant-audit) — its `ResolvesTenantContext` guard-based resolution pattern is the closest existing precedent for building `ResolveVendorTenantMiddleware`, extended to also validate approval status.
- `Modules/TenantAdmin` (specs/028-tenant-admin-audit) — its ACL-config-completeness fix (adding missing permission-key registrations) is the direct precedent for REQ-030-003/004.

## Documentation Sources

- `documentation/modules/vendor.md` (candidly documents the dual-scoping gap as "Roadmap — not yet implemented," corroborating this audit's finding)
- `documentation/business-requirements/vendor-admin.md`, `documentation/multitenancy.md` (Vendor Multi-Tenancy Special Case, dual-scope rule)
- `documentation/api-reference.md`
- `.specify/memory/constitution.md` Principle IV

## Edge Cases

- What should happen to a vendor-portal request when `X-Tenant-ID` is present but the vendor has never had any relationship (no `tenant_vendors` row at all) with that tenant? → Same as any other invalid workspace: 404, not a different error shape (no relationship and a non-approved relationship are indistinguishable from the caller's perspective, per anti-enumeration).
- Should `ResolveVendorTenantMiddleware` cache the approval check per-request, or re-validate on every call within a request? → Resolved in Clarifications.
- Where should the missing `vendor_acl.php` keys live — a new file in `Modules/Vendor/config/`, or added to the existing `Modules/VendorAdmin/config/vendor_acl.php`? → Resolved in Clarifications.

## Assumptions

- REQ-030-005's migration is a simple additive `dropColumn` migration; no data migration needed since the column was never written to.
- The new middleware sets a request-scoped "active tenant workspace" value (mirroring `ResolvesTenantContext`'s pattern for other guards) rather than requiring every controller to re-resolve it independently.

## Dependencies

- **Requires**: Admin (025), Auth (026), Tenant (027), TenantAdmin (028), User (029) — all audited earlier this tier; Vendor's dual-scope fix depends on Tenant's `tenant_vendors`-adjacent data being stable.
- **Enables**: VendorAdmin (031, next in this tier) — the sibling actor-account module for vendor staff; its own audit should check whether it has the same dual-scoping gap, since `VendorAdmin` is the account type that authenticates against `vendor-api` in the first place.

## Out of Scope

- No redesign of the `TenantVendor` state machine — confirmed already correct and compliant.
- No change to the Admin/Tenant surfaces' already-correct tenant/vendor scoping.
- No change to `VendorDocumentService`'s Admin-only update/delete methods beyond noting the low-severity defense-in-depth gap (no active exploit path, not remediated in this plan).

## Clarifications

### Session 2026-07-07

- Q: Should the new `ResolveVendorTenantMiddleware`'s approval check be cached for the duration of a request, or re-validated independently by each controller/service call that needs it? → A: Resolve and cache it once per request in the middleware, exposing the validated `tenant_id` via the same request-merge pattern `ResolvesTenantContext` already uses for other guards (e.g. `request()->merge(['tenant_id' => $resolvedTenantId])` or an equivalent request attribute). Rationale: Convention Over Invention — this exactly mirrors the existing, already-proven pattern for `tenant-api`; re-validating per call would mean extra duplicate queries with no additional safety benefit, since the middleware runs before any controller code and the relationship can't change mid-request.
- Q: Should the missing vendor-permission-key registrations (`vendor-documents.*`, `vendor-payout-accounts.*`) live in a new `Modules/Vendor/config/vendor_acl.php`, or be added to the existing `Modules/VendorAdmin/config/vendor_acl.php`? → A: New `Modules/Vendor/config/vendor_acl.php`, owned by the module that actually defines and gates on those keys (`Modules/Vendor`), not `Modules/VendorAdmin` (which owns vendor *staff/role* permissions, a different concern — `my-vendor.*`/`vendor-staff.*`/`vendor-roles.*`). Rationale: matches the project convention that each module ships the ACL config for the permission keys its own controllers gate on (as `Modules/Admin`, `Modules/Tenant`, `Modules/TenantAdmin` all do for their own keys) — mixing another module's resource permissions into `VendorAdmin`'s config would blur ownership boundaries.

## Notes

- Two design decisions above (per-request caching mechanism, ACL config file ownership) were resolved using direct precedent already established elsewhere in this codebase. All other requirements are directly determined by comparing code to the constitution's Principle IV, which is explicit and non-negotiable on this exact rule.
