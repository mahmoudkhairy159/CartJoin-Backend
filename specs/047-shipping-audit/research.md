# Research: Shipping Module Audit

No `NEEDS CLARIFICATION` markers remain — the one architectural ambiguity
(fix the shared trait vs. patch locally) was resolved in `/speckit.clarify`.
This file documents the remaining implementation-pattern decisions.

## Decision: Trait fix implementation

**Decision**: In `App\Traits\ResolvesTenantContext::resolvedTenantId()`,
change the `vendor-api` iteration to resolve tenant id from the request's
`X-Tenant-Id` header (falling back to a `tenant_id` query parameter, mirroring
Cart's and Wishlist's own `resolveTenantId()` controller methods) instead of
`Auth::guard('vendor-api')->user()->tenant_id`. The `tenant-api` and
`user-api` branches are unchanged (`TenantAdmin`/`User` genuinely do carry a
real `tenant_id` column each).

**Rationale**: `VendorAdmin` has no `tenant_id` column — confirmed via its
migration and `$fillable` — because a Vendor Admin can belong to multiple
tenants and selects the active one per-request via the header, per the
constitution's own description of the Vendor guard. This is exactly the
mechanism Cart's and Wishlist's controllers already implement correctly
(their own `resolveTenantId()` methods) — reusing it in the shared trait
means every module (Brand, Product, Pricing, Banner, Shipping) gets the fix
in one place instead of five separate near-duplicate implementations.

**Alternatives considered**:
- *Add a `tenant_id` column to `vendor_admins`* — rejected: contradicts the
  documented multi-tenant vendor model (a Vendor Admin's tenant context is
  request-scoped, not a fixed attribute of the account).
- *Have the trait accept the current `Request` via a method parameter,
  changing the trait's public interface* — rejected: the trait's methods are
  currently zero-argument by design (`Auth`/`Request` facades are already
  used internally); changing the signature would force every consumer
  (Brand, Product, Pricing, Banner, Shipping) to update every call site,
  which is a much larger diff for no behavioral benefit — the header is
  reachable via the `Request` facade inside the trait itself, no signature
  change needed.

## Decision: `approved`-link check implementation

**Decision**: Extend `ShipmentService::ensureVendorOwnsOrderItems()` (or add
a sibling `ensureVendorApproved()` called alongside it in every `*ForVendor`
method) to additionally check
`DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 'approved')->exists()`,
throwing the same `ModelNotFoundException` (→ 404) used for the ownership check.

**Rationale**: Matches the existing code's own established pattern — a
lightweight `DB::table` existence check, not a cross-module Eloquent import
— and reuses the exact 404-not-403 error-shape precedent already used by
every other Vendor-scoped method in this same class. Reuses the `approved`
value/column already established by `Vendor`'s (030) and `VendorAdmin`'s
(031) own specs, so no new schema decision is introduced here.

**Alternatives considered**: Checking approval status inside the
`Vendor/ShipmentController` instead of the service — rejected: the
constitution's layering rule keeps business rules in the Service, not the
Controller, and every other tenant-isolation check in this class already
lives in `ShipmentService`.

## Decision: Test coverage scope

**Decision**: `VendorShipmentControllerTest.php` covering the full Vendor
surface (401/404/200/201 matrix, with the fix verified via a real
`X-Tenant-Id`-header-driven request rather than mocking the guard),
`VendorApprovalTest.php` (REQ-047-002's approved-check, both approved and
revoked cases). After the shared trait change, re-run
`Modules/Brand/tests`, `Modules/Product/tests`, `Modules/Pricing/tests`,
`Modules/Banner/tests` (if they exist) as a regression check — since none of
those four specs' own task lists have applied this fix yet, this is the
first point in the rollout the trait actually changes behavior.

**Rationale**: This is the first spec to actually change
`ResolvesTenantContext`, so it carries the regression-testing responsibility
for every existing consumer, not just Shipping.

**Alternatives considered**: None — running the other modules' suites is the
minimum verification needed for a shared-file change of this blast radius.
