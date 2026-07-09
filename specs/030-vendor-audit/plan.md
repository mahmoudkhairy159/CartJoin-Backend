# Implementation Plan: Vendor Module — Compliance Audit

**Branch**: `030-vendor-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/030-vendor-audit/spec.md`

## Summary

Vendor's Admin/Tenant surfaces are correctly layered and scoped, and the `TenantVendor` approval state machine is clean. This plan closes the module's Critical gap — the vendor-portal surface never enforces the constitution's mandatory dual-scope rule (`vendor_id` AND approved `tenant_id` from `X-Tenant-ID`) — via a new resolution middleware, ships the two missing ACL config files, drops a dead schema column, fixes an N+1 on translatable vendor names, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. **New migration required**: drop the unused `vendors.name` column. No other schema change — `tenant_vendors` already has the composite `(tenant_id, vendor_id)` unique and `status` column needed for the approval check.

**Testing**: PHPUnit feature tests under `Modules/Vendor/tests/Feature`, registered in `phpunit.xml`; includes dual-scoping assertions (a vendor cannot act on a non-approved or wrong `X-Tenant-ID` workspace) and state-machine transition tests.

**Target Platform**: Existing Laravel API, primarily the `vendor-api` surface for the middleware fix.

**Project Type**: Web service module (`Modules/Vendor`).

**Performance Goals**: REQ-030-006 eliminates an N+1 on `vendor.name` display — no other performance target changes.

**Constraints**: Zero behavior regression for Admin/Tenant Vendor/TenantVendor CRUD and state-machine transitions; the new middleware must not break any vendor-portal request that already correctly supplies an approved `X-Tenant-ID` (none do today, since the header isn't checked — so this is a new-enforcement rollout, not a behavior change to a working path).

**Scale/Scope**: Single module, 7 requirements (2 Critical, 2 High, 2 Medium, 1 High-coverage), 1 new migration (drop column), 1 new middleware.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — Directly related to REQ-030-001/002: the vendor-portal's missing tenant dimension is exactly this principle's concern applied to the dual-scoped vendor case.
- **Principle II (Module-First Architecture)** — PASS; the new middleware and controller changes stay within the existing layering, no bypass introduced.
- **Principle III (Convention Over Invention)** — PASS. The middleware's request-merge caching pattern (per Clarifications) directly reuses `ResolvesTenantContext`'s existing shape; the new ACL config files follow the exact per-module-ownership convention already used by every other audited module.
- **Principle IV (Layered Guards and RBAC)** — This is the principle REQ-030-001 through 004 bring into compliance, and it is explicitly NON-NEGOTIABLE: "Vendor requests are dual-scoped: `vendor_id = auth.vendor_id AND tenant_id = current tenant workspace`... and the tenant-vendor link must be `approved`." **This plan does not proceed without REQ-030-001/002 as mandatory, non-optional tasks** — Governance states plans violating Principle IV are rejected, and leaving this gap open would mean the plan itself fails the gate.
- **Principle V (Migration Discipline)** — REQ-030-005's drop-column migration will have a correct `down()` (re-adding the column, nullable, since the original had no meaningful data).
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes, only a new middleware in the existing route group.
- **Principle VII (Observability and Testability)** — REQ-030-007 brings this into compliance; zero existing coverage today, and dual-scoping is exactly the kind of security-relevant logic that most needs a regression test.

No violations requiring Complexity Tracking justification — REQ-030-001/002 (Critical, NON-NEGOTIABLE Principle IV) and REQ-030-007 directly resolve the real gate concerns.

## Project Structure

### Documentation (this feature)

```text
specs/030-vendor-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Vendor/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_drop_name_from_vendors_table.php   # NEW — REQ-030-005
├── App/
│   ├── Http/
│   │   ├── Middleware/ResolveVendorTenantMiddleware.php       # NEW — REQ-030-001
│   │   └── Controllers/Vendor/{VendorController,VendorAddressController,VendorDocumentController,VendorPayoutAccountController}.php  # MODIFIED — dual-scope queries (REQ-030-002)
│   └── Repositories/{VendorAddressRepository,VendorPayoutAccountRepository}.php  # MODIFIED — add tenant_id to findOneByVendorId (REQ-030-002)
├── config/
│   ├── tenant_acl.php   # NEW — REQ-030-003
│   └── vendor_acl.php   # NEW — REQ-030-004
├── App/Http/Controllers/Admin/TenantVendorController.php, Tenant/{VendorAddressController,VendorPayoutAccountController}.php  # MODIFIED — eager-load 'vendor.translations' (REQ-030-006)
├── App/resources/Admin/TenantVendor/TenantVendorResource.php  # MODIFIED — same N+1 fix context
├── App/Providers/VendorServiceProvider.php  # MODIFIED — register the new middleware / route group
└── tests/Feature/  # NEW — VendorControllerTest, TenantVendorStateMachineTest, VendorPortalDualScopingTest
```

**Structure Decision**: One new middleware, one new migration (additive drop-column), two new config files. No structural change to the Service/Repository layering — the middleware handles resolution, and the affected repositories/controllers gain the second scoping dimension.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-030-001/002 resolve the one NON-NEGOTIABLE Principle IV gate concern; REQ-030-007 resolves the Principle VII concern.*
