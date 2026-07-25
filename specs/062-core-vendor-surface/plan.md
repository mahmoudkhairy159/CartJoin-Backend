# Implementation Plan: Core Module — Vendor Surface

**Branch**: `062-core-vendor-surface` | **Date**: 2026-07-22 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/062-core-vendor-surface/spec.md`

## Summary

Core's vendor surface is an empty stub today. This plan adds a read-only vendor surface (colors, tags, storefront config) and a presigned-upload endpoint to `Modules/Core/`, gated behind the `vendor-api` guard and a new `config/vendor_acl.php`. Per the three resolved clarifications, this is a deliberately **thin addition**: vendor controllers delegate to the already-bound service interfaces built in `022-core-audit` (`ColorServiceInterface`, `TagServiceInterface`, `CoreConfigServiceInterface`, `PresignedUploadServiceInterface`), require only `vendor-api` auth + `vendorPermission` (no tenant-resolution infra — deferred to a separate platform spec), and reuse the existing generic S3 key shape (no change to the shared upload service). No new entities, no migrations, no new services, no changes to existing surfaces.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `php-open-source-saver/jwt-auth` (the `vendor-api` guard), `tucker-eric/eloquentfilter`, `prettus/laravel-repository` — all already in use by Core and the existing vendor modules; no new dependency introduced.

**Storage**: MySQL/MariaDB via existing Core migrations (`colors`, `tags`, `core_configs`) — **no schema change**. Presigned uploads target S3 via the existing `PresignedUploadService` (generic key shape, unchanged).

**Testing**: PHPUnit feature tests (`php artisan test`), hitting the real vendor endpoints through the `vendor-api` guard + `vendorPermission` middleware, per Constitution Principle VII.

**Target Platform**: Existing Laravel API (`api/vendor/v1/...` surface).

**Project Type**: Web service module (`Modules/Core`).

**Performance Goals**: No change — the new endpoints reuse existing service/repository query paths; performance is identical to the admin/tenant read endpoints that already serve the same data.

**Constraints**: Zero behavior regression on the existing admin/tenant/user surfaces; vendor reads return platform-wide reference data (Color/Tag/CoreConfig are not tenant-scoped — correct as-is); the deferred items (vendor-scoped S3 keys, tenant-resolution middleware) are explicitly out of scope per Clarifications Q1/Q2.

**Scale/Scope**: Single module, 6 requirements (REQ-062-001..006), no new entities, no migrations. ~4 new controller files, 1 new ACL config, 4 new vendor resources, route file population, 1 middleware-free route group.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS. Core's reference entities (`Color`, `Tag`, `CoreConfig`) are intentionally platform-wide, not tenant-scoped; vendor reads return the same platform-wide set every surface sees. No `tenant_id` is taken from the request body. The vendor-scoped-S3-key concern is recorded as a deferred follow-up (Q2) and does not violate isolation for this feature's deliverables (uploads are validated by model allowlist, and key namespacing is a hardening follow-up, not an isolation breach in the temp-upload path).
- **Principle II (Module-First Architecture)** — PASS. All new code lives in `Modules/Core/`. Vendor controllers delegate to existing `ServiceInterface`s bound in `CoreServiceProvider` — they never touch a Repository or Model directly. The pattern mirrors `Modules/Product/App/Http/Controllers/Vendor/ProductController`.
- **Principle III (Convention Over Invention)** — PASS. Reuses `BaseController`, `ApiResponseTrait`, `BaseService::getAll()`, surface-scoped API Resources (`resources/Vendor/<Entity>/`), the grouped `vendor_acl.php` form, and the `vendorPermission:<key>` middleware convention — all established by Product/Brand/Shipping.
- **Principle IV (Layered Guards and RBAC)** — PASS, and this plan is what brings Core into compliance: it ships `config/vendor_acl.php` and gates every vendor route with `auth:vendor-api` + `vendorPermission:<key>`. (Note: full vendor dual-scoping `vendor_id + tenant_id` is deferred per Q1 — Core's platform-wide reads don't need it, and the platform-wide `ResolveVendorTenantMiddleware` is tracked as a separate spec.)
- **Principle V (Migration Discipline)** — N/A, no migrations in this plan.
- **Principle VI (API Surface Consistency)** — PASS. New routes use the `api/vendor/v1/...` prefix and `vendor-api.<entity>.<action>` naming, matching the four-surface convention.
- **Principle VII (Observability and Testability)** — PASS. New feature tests cover the vendor endpoints through guard + permission middleware.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/062-core-vendor-surface/
├── plan.md              # This file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output (no new entities — documents reused interfaces + the vendor ACL delta)
├── quickstart.md        # Phase 1 output
├── contracts/           # Phase 1 output (route + permission contract deltas)
│   └── api-contracts.md
└── tasks.md             # Phase 2 output (/speckit.tasks — not created here)
```

### Source Code (repository root)

```text
Modules/Core/
├── App/
│   ├── Http/Controllers/Vendor/
│   │   ├── ColorController.php                 # NEW — index/show, delegates to ColorServiceInterface
│   │   ├── TagController.php                   # NEW — index, delegates to TagServiceInterface
│   │   ├── CoreConfigController.php            # NEW — index (general+contacts), delegates to CoreConfigServiceInterface
│   │   └── PresignedUploadController.php       # NEW — generate (single+batch), delegates to PresignedUploadServiceInterface
│   └── resources/Vendor/
│       ├── Color/{ColorResource,ColorCollection}.php        # NEW — mirror Admin Color resources
│       └── Tag/{TagResource,TagCollection}.php               # NEW — mirror Admin Tag resources
├── config/
│   └── vendor_acl.php                          # NEW — vendor permission catalog (grouped form)
├── routes/vendor-api.php                       # MODIFIED — populate the empty stub with the 4 route groups
└── lang/{en,ar}/app.php                        # MODIFIED — add vendor ACL name translation keys
Modules/Core/App/Providers/CoreServiceProvider.php  # MODIFIED — merge vendor_acl.php into the 'vendor-acl' config key
Modules/Core/tests/Feature/                     # NEW — vendor endpoint coverage
```

**Structure Decision**: No structural change to the module's directory layout — this plan adds files into the existing `Http/Controllers/Vendor/`, `resources/Vendor/`, `config/`, `routes/`, and `tests/Feature/` locations, following the exact organization already used by Product/Brand for their vendor surfaces. Vendor controllers extend `BaseModule\App\Http\Controllers\BaseController` and delegate to the service interfaces bound during `022-core-audit`.

## Complexity Tracking

*No Constitution Check violations — table not needed.*
