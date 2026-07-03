# Implementation Plan: Product Catalog (003)

**Branch**: `master` | **Date**: 2026-07-03 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/003-product-catalog/spec.md`

## Summary

Build the full Product catalog module (`Modules/Product`) — simple & variable
products, variants with attribute combinations, multi-locale translations,
media gallery, attribute/attribute-group/attribute-value CRUD, publication
workflow (draft/active/inactive/archived/under_review), bulk import/export,
and four API surfaces (admin moderation, tenant CRUD, vendor dual-scoped
CRUD + submit-for-review, public storefront browse). The data layer
(models, migrations, filters) exists but is incomplete and out of sync with
the models; this plan rewrites those migrations to the canonical schema in
`documentation/modules/product.md`, converts all enum columns to
`unsignedTinyInteger` + int-backed PHP enum classes (per project
convention — see `ContactMessageStatus`), and fills in the entire
HTTP/Service/Repository layer following the Category module's pattern.

## Technical Context

**Language/Version**: PHP 8.2+, Laravel 12 (modular monolith via `nwidart/laravel-modules` ^12).

**Primary Dependencies**:
- `prettus/l5-repository` ^2.10 (repositories extend `Prettus\Repository\Eloquent\BaseRepository` via `Modules\BaseModule\App\Repositories\CustomBaseRepository`)
- `tucker-eric/eloquentfilter` ^3.5 (every listable model uses `modelFilter()` + an `App/Filters` class)
- `astrotomic/laravel-translatable` v11 (Product + AttributeGroup + Attribute translations)
- `maatwebsite/excel` ^3.1 (bulk import/export as queued jobs)
- `php-open-source-saver/jwt-auth` ^2.8 (guards: `admin-api`, `tenant-api`, `vendor-api`, `user-api`)
- `Modules\BaseModule` (`BaseController`, `BaseService`, `BaseServiceInterface`, `CustomBaseRepository`, `BaseFormRequest`, `BaseExportFile`)
- `App\Traits\{ApiResponseTrait, UploadFileTrait, HasActiveScope}`
- `Modules\Core\App\Traits\TracksUserActionsTrait`

**Storage**: MySQL (single shared DB, tenant-scoped by `tenant_id`; SQLite in tests).

**Testing**: PHPUnit ^11 (NOT Pest). Runner `php artisan test`.

**Target Platform**: API server (Laravel Octane-ready, stateless).

**Project Type**: web-service (modular monolith, API-first).

**Performance Goals**: storefront list p95 < 200ms with eager-loaded
translations + primary image; product import of 5000 rows completes in
background without timeout.

**Constraints**: tenant isolation absolute; prices resolved server-side only;
no `app/` business logic; every endpoint ships with a guard AND a permission
check.

**Scale/Scope**: 1 new module fully built (~120 files); touches no other
module's code except consuming `Brand`, `Vendor`, `Category` models read-only.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|---|---|---|
| **I. Tenant Isolation Non-Negotiable** | ✅ PASS | `tenant_id` stamped from authenticated guard in `ProductService::createOne` (mirrors `CategoryService`); cross-tenant reads return 404 via `requireTenantOwnership()`; per-tenant UNIQUE on `(tenant_id, sku)` and `(tenant_id, slug)`; vendor surface dual-scoped `vendor_id + tenant_id`. |
| **II. Module-First Architecture** | ✅ PASS | All code under `Modules/Product/`; layering `Controller → ServiceInterface → Service → Repository → Model`; service interfaces bound in `ProductServiceProvider::registerServices()`. |
| **III. Convention Over Invention** | ✅ PASS | Uses `ApiResponseTrait`, `BaseFormRequest` (failedValidation → 422), eloquentfilter, translatable, lowercase `resources/` dir, `BaseController` CRUD handlers. |
| **IV. Layered Guards and RBAC** | ✅ PASS | All four guards used; `config/acl.php` + `config/tenant_acl.php` + `config/vendor_acl.php` shipped; `permission:`/`tenantPermission:`/`vendorPermission:` middleware on every route group. |
| **V. Migration Discipline** | ✅ PASS | Migrations under `Modules/Product/Database/migrations/`; tenant tables FK `tenant_id→tenants cascadeOnDelete`; enums as `unsignedTinyInteger` (project convention); each has reversible `down()`. |
| **VI. API Surface Consistency** | ✅ PASS | Prefixes `api/admin/v1`, `api/tenant/v1`, `api/vendor/v1`, `api/user/v1`; route names `<surface>-api.<entity>.<action>`. |
| **VII. Observability and Testability** | ✅ PASS | Import/export run as queued jobs on `imports`/`exports` queues; PHPUnit feature tests cover publish workflow + tenant isolation; `ProductObserver` dispatches events on state transitions. |

**No violations. No complexity-tracking entries required.**

## Project Structure

### Documentation (this feature)

```text
specs/003-product-catalog/
├── spec.md              # the feature spec
├── plan.md              # this file
├── research.md          # Phase 0 decisions
├── data-model.md        # Phase 1 entity design
├── quickstart.md        # Phase 1 validation guide
├── contracts/
│   └── api-contracts.md # Phase 1 endpoint contracts
└── tasks.md             # Phase 2 task breakdown
```

### Source Code (repository root)

```text
Modules/Product/
├── App/
│   ├── Enums/                      # ProductType, ProductStatus, WeightUnit, AttributeType (int-backed)
│   ├── Models/                     # Product, ProductTranslation, ProductVariant, ProductImage,
│   │                               # AttributeGroup, Attribute, AttributeValue
│   ├── Filters/                    # ProductFilter (+storefront filters), ProductVariantFilter,
│   │                               # AttributeFilter, AttributeGroupFilter, ProductImageFilter
│   ├── Contracts/                  # ProductServiceInterface, ProductVariantServiceInterface,
│   │                               # ProductMediaServiceInterface, Attribute*ServiceInterface
│   ├── Services/                   # concrete services extending BaseService
│   ├── Repositories/               # extend CustomBaseRepository
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant,Vendor,User}/   # extend BaseController
│   │   └── Requests/{Admin,Tenant,Vendor}/<Entity>/  # extend BaseFormRequest
│   ├── resources/{Admin,Tenant,Vendor,User}/<Entity>/  # JsonResource + ResourceCollection
│   ├── Exports/ProductsExport.php  # extends BaseExportFile
│   ├── Imports/                    # ImportProductsJob (queued)
│   ├── Observers/ProductObserver.php
│   ├── Events/{ProductPublished,ProductUnpublished}.php
│   └── Providers/                  # ProductServiceProvider (+ Event/Route)
├── config/                         # acl.php, tenant_acl.php, vendor_acl.php
├── Database/migrations/            # rewritten + 2 new (variants, pivot)
├── lang/{en,ar}/app.php
├── routes/{admin,tenant,vendor,user}-api.php
└── tests/Feature/                  # PHPUnit feature tests
```

**Structure Decision**: Single-module build mirroring the Category module
(the closest catalog-style reference) and the BaseModule reusable layer.
No new top-level directories; the `Modules/ProductVariant` stub module is
intentionally untouched — variant logic lives in `Modules/Product` per
`documentation/modules/product.md`.

## Complexity Tracking

No constitution violations to justify. Table intentionally empty.
