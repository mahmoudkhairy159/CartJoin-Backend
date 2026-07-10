# Implementation Plan: Shipping Module — Compliance Audit

**Branch**: `047-shipping-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/047-shipping-audit/spec.md`

## Summary

Shipping is a mature, fully-implemented module (Feature 021) with correct
zone/method/rate resolution and a clean Cart cross-module contract. Its
Vendor surface, however, confirms the rollout's recurring
`App\Traits\ResolvesTenantContext::resolvedTenantId()` bug (already flagged,
never fixed, in 030/034/035/036/038) — for the `vendor-api` guard it reads a
`VendorAdmin.tenant_id` column that doesn't exist, resolving every Vendor
Shipping request to tenant `0`. Per this spec's clarification, the fix is
made in the shared trait itself, closing the gap for every consuming module
in one change. Additionally, no Vendor shipment action checks
`tenant_vendors.status = approved`, and 3 Provider files are missing
`declare(strict_types=1);`.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — all fixes are logic-layer changes against `App\Traits\ResolvesTenantContext` (shared, outside any module) and `Modules\Shipping\App\Services\ShipmentService`.

**Testing**: PHPUnit feature tests under `Modules/Shipping/tests/Feature`, to be registered in `phpunit.xml` (confirmed absent via `grep -n "Shipping" phpunit.xml` — no match). Since the trait fix (REQ-047-001) is repo-wide, this plan also runs the existing test suites of every other module consuming the trait (Brand, Product, Pricing, Banner) as a regression check.

**Target Platform**: Existing Laravel API, all four Shipping guards (Admin/Tenant/Vendor/User).

**Performance Goals**: None targeted by this plan.

**Constraints**: Zero behavior regression to the already-correct zone resolution, rate calculation, and Tenant/Admin/User shipment flows; zero behavior change to Admin/Tenant/User guard callers of `ResolvesTenantContext` (only the `vendor-api` branch of `resolvedTenantId()` changes).

**Scale/Scope**: One shared-trait fix (repo-wide blast radius, reviewed here), one Shipping-local service fix (`approved` check), 3 one-line strict-types additions. 0 new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-047-001 directly closes a High-severity gap (the Vendor shipment surface currently operates against tenant `0`, not the real resolved tenant); this plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle (I) are rejected.
- **Principle II (Module-First Architecture)** — PASS; no layering change. `ShipmentService::ensureVendorOwnsOrderItems()`'s raw `DB::table` join (not a cross-module Eloquent import) is unchanged; REQ-047-002 adds one more raw-table check in the same style.
- **Principle III (Convention Over Invention)** — REQ-047-001's trait fix reuses the exact `X-Tenant-Id`-header-resolution pattern already correct in `Cart`'s and `Wishlist`'s own controllers (per Clarifications), rather than inventing a new resolution mechanism.
- **Principle IV (Layered Guards and RBAC)** — REQ-047-002 directly closes a gap in "every vendor-facing request MUST be dual-scoped... with the tenant–vendor link approved in tenant_vendors" — currently only the vendor_id/tenant_id half is enforced, not the approved half.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — Both fixes get feature-test coverage; this plan adds the first tests for the module, plus regression runs of Brand/Product/Pricing/Banner's existing suites (if any) after the shared trait change.

No violations requiring Complexity Tracking justification — REQ-047-001 (High, Principle I) and REQ-047-002 (High, Principle IV) are mandatory, non-optional tasks per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/047-shipping-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
app/Traits/ResolvesTenantContext.php   # MODIFIED — resolvedTenantId() reads X-Tenant-Id header for vendor-api guard (REQ-047-001), repo-wide fix

Modules/Shipping/App/
├── Services/
│   └── ShipmentService.php            # MODIFIED — approved-link check added to all *ForVendor methods (REQ-047-002)
├── Providers/
│   ├── ShippingServiceProvider.php    # MODIFIED — add declare(strict_types=1); (REQ-047-003)
│   ├── RouteServiceProvider.php       # MODIFIED — add declare(strict_types=1); (REQ-047-003)
│   └── EventServiceProvider.php       # MODIFIED — add declare(strict_types=1); (REQ-047-003)
└── tests/Feature/   # NEW — VendorShipmentControllerTest, VendorApprovalTest
```

**Structure Decision**: One repo-wide shared-trait fix (outside any module,
reviewed and tested here since Shipping is the module exposing it), one
Shipping-local service fix, 3 one-line strict-types additions. No new
migrations or config files. New PHPUnit feature tests under a new
`tests/Feature/` directory (must be added to `phpunit.xml`'s testsuites —
confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-047-001 and REQ-047-002 resolve the two NON-NEGOTIABLE Principle I/IV gate concerns.*
