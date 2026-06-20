# Project

> Reference for `/speckit.plan` and `/speckit.specify`. Describes THIS project's
> structure, conventions, and current state.

## Identity

- **Name**: Laravel Multitenancy E-Commerce (Single DB)
- **Repo**: `mahmoudkhairy159/Laravel-Multitenancy-Ecommerce-Single-DB`
- **Type**: Modular monolith — a multitenant e-commerce **marketplace** SaaS
  platform where multiple independent businesses (tenants) operate storefronts on
  one shared database. Vendors are global organizations that can be approved onto
  multiple tenants.

## Current State (2026-06-20)

The platform **infrastructure** is built. The **commerce** features are not.

**Done:**
- Laravel 12 modular monolith with `nwidart/laravel-modules`.
- 6 active modules: `Admin`, `Area`, `Core`, `Notification`, `Tenant`, `User`.
- Three JWT guards (admin, tenant, user) with custom per-module RBAC.
- Manual `tenant_id` scoping in controllers/repositories (no global scope yet).
- Reusable patterns: ApiResponseTrait, FormRequest validation, prettus
  repositories, eloquentfilter, API resources, translatable models.
- Support infrastructure: notifications, support tickets, imports/exports, file
  uploads, queues, cache.

**Not done (the roadmap):**
- 14 phases of commerce modules: catalog → promotions → cart → orders → payments
  → shipping → storefront/search → reporting → reviews/returns → loyalty →
  price lists → multi-currency → platform ops → hardening.
- `stancl/tenancy` single-DB integration + `BelongsToTenant` global scope.
- Vendor Admin guard and dual-scoping.
- Any automated test coverage.

## Directory Layout (the parts that matter for planning)

```
Modules/<Module>/
  App/
    Http/
      Controllers/{Admin,Tenant,Api}/
      Middleware/
      Requests/{Admin,Tenant,Api}/
    Models/
    Services/            (+ Contracts/ for interfaces)
    Repositories/
    Resources/{Admin,Tenant,Api}/<Entity>/
    Filters/
    Observers/
    Providers/           (ServiceProvider binds interface→service)
    Traits/
    Enums/, DTOs/, Jobs/, Events/, Notifications/
  config/                (config.php, acl.php, tenant_acl.php)
  Database/migrations/
  Database/Seeders/
  routes/                (admin-api.php, tenant-api.php, api.php)
  lang/{en,ar}/
app/
  Traits/ApiResponseTrait.php     (the response envelope)
  Traits/SoftDeletableTrait.php
  Scopes/ActiveScope.php          (status-based; NOT tenant)
  Helpers/Global.php
config/auth.php                   (the three JWT guards)
bootstrap/app.php                 (middleware aliases: permission, tenantPermission)
specs/NNN-<slug>/spec.md          (the spec-kit specs, 001–016)
.specify/                         (spec-kit scaffold — scripts, templates, memory)
documentation/                    (architecture, roadmap, business requirements, diagrams)
```

## Conventions a New Module MUST Follow

1. Scaffold under `Modules/<Name>/` with the full sub-structure above.
2. Register the module in `modules_statuses.json` (enabled: true).
3. Bind every `*ServiceInterface` → `*Service` in the module ServiceProvider.
4. Add `config/acl.php` + `config/tenant_acl.php` for the module's permission keys.
5. Three route files (`admin-api.php`, `tenant-api.php`, `api.php`) wired in a
   `RouteServiceProvider` with the surface prefixes.
6. Migrations in `Database/migrations/` with `tenant_id` FK on tenant-owned tables.
7. API resources in the `resources/{Admin,Tenant,Api}/<Entity>/` structure.
8. Use `ApiResponseTrait` on every controller; Form Requests for validation.

## Spec-Kit Integration

- Specs live in `specs/NNN-<slug>/spec.md` (16 exist, mapping to roadmap phases).
- The active feature is tracked in `.specify/feature.json` →
  currently `specs/001-platform-multitenancy`.
- Workflow: `/speckit.constitution` (done) → `/speckit.plan` → `/speckit.tasks`
  → `/speckit.implement` → `/speckit.converge`, per feature.

## Known Gaps Plans Must Address

- **No global tenant scope** — the manual scoping is fragile as modules grow.
  Feature 001 exists precisely to install `stancl/tenancy` and the
  `BelongsToTenant` trait.
- **No vendor guard** — every vendor-related spec (002 auth, 004 marketplace)
  must account for the guard not existing yet.
- **No tests** — feature specs that claim success criteria like "a tenant admin
  can..." need the plan to include test scaffolding.
- **Directory casing inconsistency** — `Notification/database/migrations`
  (lowercase) vs others `Database/migrations`. New modules use capital `Database/`.
