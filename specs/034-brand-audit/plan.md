# Implementation Plan: Brand Module — Compliance Audit

**Branch**: `034-brand-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/034-brand-audit/spec.md`

## Summary

Brand's Admin/Tenant/User surfaces are correctly layered and scoped. This plan closes the module's Critical gap — the Vendor surface resolves tenant scope from a `VendorAdmin.tenant_id` attribute that doesn't exist, making it non-functional — via a new `ResolveVendorTenantMiddleware` (mirroring the `030-vendor-audit` design), adds a missing per-tenant slug-uniqueness constraint, consolidates the four `BrandResource` classes behind a shared base, fixes error-masking in the Vendor controller, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable`, `cviebrock/eloquent-sluggable` — no new dependency.

**Storage**: MySQL/MariaDB. No schema change — per Category's precedent (specs/033-category-audit), slug uniqueness is enforced at the FormRequest validation layer via a custom rule querying `brands` (for `tenant_id`) joined against `brand_translations` (for `slug`/`locale`), not a database-level constraint.

**Testing**: PHPUnit feature tests under `Modules/Brand/tests/Feature`, registered in `phpunit.xml`; includes dual-scoping assertions for the new Vendor middleware and slug-uniqueness rejection tests.

**Target Platform**: Existing Laravel API, primarily the `vendor-api` surface for the middleware fix and the translation migration for slug uniqueness.

**Performance Goals**: No new performance target; the middleware adds one indexed lookup per vendor request, consistent with the `030-vendor-audit` precedent.

**Constraints**: Zero behavior regression for Admin/Tenant/User Brand CRUD; the Vendor fix is a new-enforcement rollout (the surface is currently non-functional, so there's no working behavior to preserve there).

**Scale/Scope**: Single module, 5 requirements (1 Critical, 1 High, 1 Medium, 2 Low).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-034-002 (slug uniqueness) directly addresses "unique business identifiers MUST be unique per tenant."
- **Principle II (Module-First Architecture)** — PASS; the new middleware and controller changes stay within existing layering.
- **Principle III (Convention Over Invention)** — REQ-034-003 (BaseBrandResource) brings the module into the documented resource pattern; the middleware design directly reuses `030-vendor-audit`'s precedent rather than inventing a new mechanism.
- **Principle IV (Layered Guards and RBAC)** — REQ-034-001 brings this into compliance; it is NON-NEGOTIABLE. **This plan does not proceed without REQ-034-001 as a mandatory task** — Governance states plans violating Principle IV are rejected.
- **Principle V (Migration Discipline)** — No new migration; REQ-034-002 is enforced at the validation layer, matching Category's precedent, so there is no schema-change risk to existing data.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-034-005 brings this into compliance.

No violations requiring Complexity Tracking justification — REQ-034-001 (Critical, NON-NEGOTIABLE Principle IV) is the one gate concern, directly resolved.

## Project Structure

### Documentation (this feature)

```text
specs/034-brand-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Brand/
├── App/
│   ├── Http/
│   │   ├── Middleware/ResolveVendorTenantMiddleware.php  # NEW — REQ-034-001 (module-local, per Clarifications)
│   │   ├── Controllers/Vendor/BrandController.php  # MODIFIED — use middleware-resolved tenant_id (REQ-034-001), stop masking errors in show() (REQ-034-004)
│   │   └── Requests/{Admin,Tenant}/Brand/{Store,Update}BrandRequest.php  # MODIFIED — per-tenant slug-uniqueness rule (REQ-034-002)
│   ├── Providers/BrandServiceProvider.php  # MODIFIED — register the new middleware on the vendor-api route group
│   └── resources/
│       ├── BaseBrandResource.php  # NEW — REQ-034-003
│       └── {Admin,Tenant,Vendor,User}/Brand/BrandResource.php  # MODIFIED — extend/compose BaseBrandResource
└── tests/Feature/  # NEW — BrandControllerTest, BrandSlugUniquenessTest, BrandVendorDualScopingTest
```

**Structure Decision**: One new middleware (module-local, per Clarifications — not yet extracted to shared code), no new migration (validation-layer fix), one new shared resource class. No structural change to the Service/Repository layering.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-034-001 resolves the one NON-NEGOTIABLE Principle IV gate concern.*
