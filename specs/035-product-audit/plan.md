# Implementation Plan: Product Module — Compliance Audit

**Branch**: `035-product-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/035-product-audit/spec.md`

## Summary

Product's Admin/Tenant CRUD and variant-generation logic are substantial and mostly well-layered. This plan closes three severity-Critical/High gaps — the Vendor surface's nonexistent-attribute tenant bug (mirroring Vendor/Brand), a genuine cross-tenant IDOR on variant/image mutation, and a storefront surface that wrongly blocks guest browsing — plus enum-helper consistency, dead ACL cleanup, a missing Resource Collection class, and baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. No schema change — all fixes are query/validation/controller-layer.

**Testing**: PHPUnit feature tests under `Modules/Product/tests/Feature`, registered in `phpunit.xml`; includes IDOR-regression tests for variant/image mutation, Vendor dual-scoping, and guest-browsing tests.

**Target Platform**: Existing Laravel API, all four surfaces.

**Performance Goals**: No new performance target.

**Constraints**: Zero behavior regression for Admin/Tenant CRUD and variant generation; the storefront guest-access change must preserve identical results for already-authenticated customers.

**Scale/Scope**: Single module, 8 requirements (2 Critical, 2 High, 1 Medium, 2 Low-cleanup, 1 High-coverage).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-035-002/003 (variant/image IDOR) are direct violations of this principle; NON-NEGOTIABLE severity in practice even though not the vendor-dual-scope case specifically — a mismatched parent/child pair can cross tenant boundaries. **Mandatory, non-optional tasks.**
- **Principle II (Module-First Architecture)** — PASS; fixes stay within existing layering.
- **Principle III (Convention Over Invention)** — REQ-035-005 (enum helpers), REQ-035-007 (Resource Collection) bring the module into line with established conventions; REQ-035-001's middleware reuses the `030`/`034` precedent directly.
- **Principle IV (Layered Guards and RBAC)** — REQ-035-001 (Vendor dual-scoping) and REQ-035-006 (dead ACL key) bring this into compliance; REQ-035-001 is NON-NEGOTIABLE. **This plan does not proceed without REQ-035-001/002/003 as mandatory tasks.**
- **Principle V (Migration Discipline)** — No new migration required.
- **Principle VI (API Surface Consistency)** — PASS; REQ-035-004 changes middleware/guard behavior on existing routes, not route names/prefixes.
- **Principle VII (Observability and Testability)** — REQ-035-008 brings this into compliance.

No violations requiring Complexity Tracking justification — REQ-035-001/002/003 (Critical/High, NON-NEGOTIABLE Principle I/IV) are the gate concerns, directly resolved.

## Project Structure

### Documentation (this feature)

```text
specs/035-product-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Product/
├── App/
│   ├── Http/
│   │   ├── Middleware/ResolveVendorTenantMiddleware.php  # NEW — REQ-035-001 (module-local, per Clarifications precedent from 034)
│   │   ├── Controllers/Vendor/ProductController.php  # MODIFIED — use middleware-resolved tenant_id (REQ-035-001)
│   │   ├── Controllers/Tenant/ProductVariantController.php  # MODIFIED — pass productId into service ownership check (REQ-035-002)
│   │   ├── Controllers/Tenant/ProductImageController.php  # MODIFIED — same for images (REQ-035-003)
│   │   └── Controllers/User/ProductController.php  # MODIFIED — remove auth:user-api requirement, resolve tenant via domain/subdomain context (REQ-035-004)
│   ├── Services/ProductVariantService.php  # MODIFIED — updateVariant/deleteVariant verify productId ownership (REQ-035-002)
│   ├── Services/ProductImageService.php (or equivalent)  # MODIFIED — verify productId ownership (REQ-035-003)
│   ├── Enums/*.php  # MODIFIED — add standard helper set (REQ-035-005)
│   └── resources/**/AttributeValue/AttributeValueCollection.php  # NEW — REQ-035-007
├── config/vendor_acl.php  # MODIFIED — wire or remove vendor.products.submit (REQ-035-006)
├── App/Providers/ProductServiceProvider.php  # MODIFIED — register the new middleware
└── tests/Feature/  # NEW — ProductControllerTest, ProductVariantOwnershipTest, ProductImageOwnershipTest, ProductVendorDualScopingTest, ProductStorefrontGuestAccessTest
```

**Structure Decision**: One new middleware, no new migration. Fixes are concentrated in Service-layer ownership checks (REQ-035-002/003) and controller/middleware guard changes (REQ-035-001/004).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-035-001/002/003 resolve the NON-NEGOTIABLE Principle I/IV gate concerns.*
