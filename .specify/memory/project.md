# Project

> Reference for `/speckit.plan` and `/speckit.specify`. Describes THIS project's
> structure, conventions, and current state. **Ground truth for what's built:**
> `Modules/`, `documentation/README.md` (module status matrix), and
> `specs/SPEC-KIT-BACKLOG.md`.

## Identity

- **Name**: Laravel Multitenancy E-Commerce (Single DB)
- **Repo**: `mahmoudkhairy159/Laravel-Multitenancy-Ecommerce-Single-DB`
- **Type**: Modular monolith — a multitenant e-commerce **marketplace** SaaS
  platform where multiple independent businesses (tenants) operate storefronts on
  one shared database. Vendors are global organizations approved onto multiple
  tenants.

## Current State (2026-07-07)

**53 modules** scaffolded under `Modules/` (`modules_statuses.json`). Roughly
**half have real business logic** (routes, controllers, services, repositories);
the rest are stubs awaiting implementation specs.

### Implemented (AUDIT bucket — review/refactor against `documentation/`)

Foundation & infra: `BaseModule`, `Auth`, `Admin`, `User`, `Tenant`,
`TenantAdmin`, `Vendor`, `VendorAdmin`, `Core`, `Area`, `Currency`, `Tax`,
`Notification`.

Support & content: `Faqs`, `ContactMessage`, `SupportTicket`.

Catalog & commerce (in active build-out): `Brand`, `Category`, `Product`,
`Pricing`, `FlashSale`, `Banner`, `Inventory`, `Cart`, `Wishlist`,
`ShippingProvider`, `Shipping`.

### Scaffolded / not implemented (IMPLEMENT bucket)

`Settings`, `MarketplaceOperations`, `Search`, `RecommendationEngine`,
`Coupon`, `Promotion`, `Cms`, `Order`, `Payment`, `Refund`, `Commission`,
`SettlementPayout`, `Wallet`, `Review`, `OrderReturn`, `Dashboard`, `Reports`,
`AuditLog`, `MediaUpload`, `ImportExport`, `Webhook`, `Seo`, `Storefront`,
`GiftCard`, `Loyalty`, `PriceList`.

> **Address** has no `Modules/Address` folder — address logic lives in
> `Modules/User` (`UserAddress` model). No standalone Address module.

### Platform capabilities today

- Laravel 12 + `nwidart/laravel-modules` ^12.0.
- **Four JWT guards**: `admin-api`, `tenant-api`, `vendor-api`, `user-api`
  (`php-open-source-saver/jwt-auth`). Vendor Admin is **live** with dual-scoping
  (`vendor_id` + `tenant_id`, approved `tenant_vendors` link, `X-Tenant-ID` header).
- Custom per-module RBAC via `config/acl.php`, `config/tenant_acl.php`,
  `config/vendor_acl.php` — NOT spatie/laravel-permission.
- Manual `tenant_id` scoping in repositories (no global `BelongsToTenant` scope
  yet — `stancl/tenancy` integration is still planned).
- Established patterns: `ApiResponseTrait`, Form Requests with custom
  `failedValidation()`, prettus repositories, eloquentfilter, API resources,
  translatable models, PHP 8.1+ enums.
- PHPUnit tests exist in some commerce modules (e.g. `Modules/Pricing/tests`);
  register new module test dirs in `phpunit.xml`.
- Postman collections in `documentation/postman/` regenerated from live routes.

### Not done yet

- `stancl/tenancy` single-DB integration + `BelongsToTenant` global scope.
- Most commerce modules (orders, payments, coupons, storefront, search, etc.).
- Comprehensive automated test coverage across all modules.
- Full spec-kit rollout — see `specs/SPEC-KIT-BACKLOG.md` (specs `022`–`074`
  reserved; specs `017`–`021` cover recent commerce work).

## Directory Layout (the parts that matter for planning)

```
Modules/<Module>/
  App/
    Http/
      Controllers/{Admin,Tenant,Api}/(Vendor/)   # per-surface controllers
      Middleware/
      Requests/{Admin,Tenant,Api}/<Entity>/
    Models/
    Enums/
    Contracts/               # {X}Interface, {X}RepositoryInterface
    Services/                # implements Contracts; business logic + DB::transaction
    Repositories/            # extends Prettus\Repository\Eloquent\BaseRepository
    Filters/                 # eloquentfilter ModelFilter classes
    Resources/ or resources/ # API resources — casing varies by module age
    Observers/, Casts/, Traits/, DTOs/, Jobs/, Events/, Notifications/
    Providers/
      <Name>ServiceProvider.php   # binds every Interface → implementation
      RouteServiceProvider.php    # admin-api, tenant-api, api (+ vendor routes)
  config/                (config.php, acl.php, tenant_acl.php, vendor_acl.php)
  Database/migrations/, Database/Seeders/, Database/Factories/
  routes/                (admin-api.php, tenant-api.php, api.php)
  lang/{en,ar}/
  tests/{Feature,Unit}/  # must be registered in phpunit.xml
app/
  Traits/ApiResponseTrait.php, SoftDeletableTrait.php, ResolvesTenantContext.php
  Scopes/ActiveScope.php          (status-based; NOT tenant)
  Helpers/Global.php
config/auth.php                   (four JWT guards)
bootstrap/app.php                 (middleware: permission, tenantPermission)
specs/NNN-<slug>/                 (spec-kit feature dirs; see SPEC-KIT-BACKLOG.md)
.specify/                         (spec-kit scaffold — scripts, templates, memory)
documentation/                    (full reference — see CLAUDE.md § Documentation)
```

## Conventions a New Module MUST Follow

1. Scaffold under `Modules/<Name>/` with the full sub-structure above.
2. Register the module in `modules_statuses.json` (`enabled: true`).
3. Bind every `*ServiceInterface` → `*Service` and `*RepositoryInterface` →
   `*Repository` in the module `ServiceProvider::register()`.
4. Ship `config/acl.php` + `config/tenant_acl.php`; add `config/vendor_acl.php`
   if the module exposes a vendor surface.
5. Route files wired in `RouteServiceProvider` with surface prefixes
   (`api/admin/v1`, `api/tenant/v1`, `api/user/v1`, `api/vendor/v1`).
6. Migrations in `Database/migrations/` with `tenant_id` FK on tenant-owned tables.
7. API resources: `{Entity}Resource`, `Base{Entity}Resource`, `{Entity}Collection`.
8. `ApiResponseTrait` on every controller; Form Requests for all input.
9. Controllers never touch Repository or Model directly — always via Service interface.
10. Wrong-tenant resource access returns **404**, not 403.

**Reference implementations** (newest spec-kit-built modules): `Pricing`,
`Wishlist`, `Cart`, `ShippingProvider`, `Shipping`.

## Spec-Kit Integration

- Specs live in `specs/NNN-<slug>/`. Recent: `017-pricing` … `021-shipping`;
  rollout backlog reserves `022`–`074` (see `specs/SPEC-KIT-BACKLOG.md`).
- Active feature: `.specify/feature.json` → currently `specs/022-core-audit`.
- **Agent pipeline** (per module, dependency order):
  `/speckit.constitution` → `/speckit.specify` → `/speckit.clarify` →
  `/speckit.plan` → `/speckit.tasks` → `/speckit.taskstoissues`.
- **`/speckit.implement` and `/speckit.converge` require an explicit user request
  for a named module** — never part of the agent's default loop.
- AUDIT specs review existing code against `documentation/` + constitution;
  IMPLEMENT specs describe greenfield work using docs + reference modules.

## Known Gaps Plans Must Address

- **No global tenant scope** — manual `tenant_id` filtering is fragile.
  Every plan touching tenant-owned data must centralize scoping in the Repository
  and note the future `BelongsToTenant` migration path.
- **Documentation can lag code** — always verify against `Modules/<Name>/`
  before assuming a module is scaffold-only.
- **Directory casing inconsistency** — older modules use `resources/` or
  `database/` (lowercase); new modules use `Resources/`, `Database/`.
- **phpunit.xml is explicit** — new module test suites are not auto-discovered.
