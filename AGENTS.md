# AGENTS.md

This file orients any AI coding agent working in this repository. It is the
single entry point — read it first. (`CLAUDE.md` mirrors this file for Claude
Code; keep the two in sync when either changes.)

## What this project is

A **multitenant e-commerce marketplace platform**: a Laravel 12 modular monolith
(`nwidart/laravel-modules`) on a single shared database. Independent businesses
(tenants) run isolated storefronts; vendors are global organizations approved
onto one or more tenants and sell through them.

## How we work: Spec-Driven Development (spec-kit)

This repo follows [GitHub Spec Kit](https://github.com/github/spec-kit). Do NOT
write feature code directly — follow the spec workflow below.

### Mandatory Spec-Kit Pipeline (read before touching any module)

Every module — whether it already has business logic or not — goes through the
same fixed pipeline before a human writes or approves code:

```
/speckit.constitution (verify/amend only if a real gap is found) → /speckit.specify → /speckit.clarify → /speckit.plan → /speckit.tasks → /speckit.taskstoissues
```

**`/speckit.implement` and `/speckit.converge` are never run automatically by the
agent as part of routine module work. An agent may run either command only when
the user explicitly requests it, deliberately, for a named module.** This is a
hard rule, not a suggestion.

- For a module that **already has code**, the spec's job is to audit it against
  `documentation/` (architecture, business-rules, api-reference, the relevant
  `documentation/modules/<name>.md`, `ai-context.md`, `multitenancy.md`) and
  against `.specify/memory/constitution.md`, then spec out the refactor to close
  any gap — not to re-describe the feature from scratch.
- For a module with **no real code yet**, the spec is written from
  `documentation/` plus the nearest already-audited/implemented sibling module as
  the pattern reference (name 1–2 concrete siblings to imitate, e.g. "Order should
  mirror Cart's service/repository split and Shipping's polymorphic linkage
  pattern").
- `documentation/README.md`'s Module Status Matrix is the index into all
  per-module docs and must be treated as a starting point only — always verify
  current status against the actual `Modules/<Name>/` folder, since the matrix can
  lag reality.
- `specs/SPEC-KIT-BACKLOG.md` is the live tracker of which module is in which
  pipeline stage — always check it before starting or resuming this work.

Spec artifacts:

1. **Specs** live in `specs/NNN-<slug>/spec.md`. `specs/SPEC-KIT-BACKLOG.md`
   tracks which module is in which pipeline stage across the full rollout.
2. The **active feature** is tracked in `.specify/feature.json`.
3. Slash commands live in `.claude/commands/speckit.*.md` (Claude) and
   `.opencode/command/speckit.*.md` (opencode).

### Memory layer (READ THESE BEFORE PLANNING)

Every `/speckit.*` command reads `.specify/memory/`. You must too:

- [`constitution.md`](.specify/memory/constitution.md) — the 7 non-negotiable
  principles; it **supersedes any other doc, including this one**, when they
  conflict. Plans violating Principles I, II, or IV are INVALID. Re-read it
  before planning tenant-isolation or RBAC work.
- [`tech-stack.md`](.specify/memory/tech-stack.md) — Laravel 12, JWT guards,
  prettus repositories, eloquentfilter, etc.
- [`project.md`](.specify/memory/project.md) — directory layout, module
  conventions, known gaps.
- [`product.md`](.specify/memory/product.md) — actors, core invariants, roadmap.

`.specify/memory/{tech-stack,project,product}.md` are planning references for
spec-kit commands. For ground truth on what's built, still verify against
`Modules/` and `documentation/README.md`'s module status matrix — those can lag
too.

## Critical constraints (do not violate)

- **Tenant isolation is absolute.** `tenant_id` comes from resolved context,
  never the request body. Wrong-tenant requests return **404, not 403**.
  Uniques (slug, SKU, coupon) are per-tenant, not global.
- **There is NO global tenant scope yet.** Scoping is manual today. Feature 001
  exists to install `stancl/tenancy` + `BelongsToTenant`. Until then, every
  tenant query must be explicitly `where('tenant_id', ...)`. Write new modules so
  they can adopt a global scope later without a rewrite — don't scatter ad hoc
  tenant filtering, centralize it in the Repository.
- **Follow existing module conventions.** New code goes in `Modules/<Name>/` with
  `Controller → ServiceInterface → Service → Repository → Model` layering. Use
  `ApiResponseTrait`, Form Requests, API Resources, eloquentfilter.
- **No `app/` business logic.** Shared traits and framework helpers only.
- **Four JWT guards:** `admin-api`, `tenant-api`, `vendor-api`, `user-api`. RBAC
  is custom (config-driven `acl.php` / `tenant_acl.php` / `vendor_acl.php` per
  module), NOT spatie. Vendor-facing requests are dual-scoped (`vendor_id` +
  `tenant_id`).

## Commands

```bash
composer install  # Don't run unless I told you
php artisan key:generate # Don't run unless I told you
php artisan module:migrate-fresh-ordered
php artisan migrate --seed
php artisan optimize

# Tests (PHPUnit — NOT Pest) Don't run the tests unless I told you otherwise never run tests without confirmation from me
php artisan test                                  # full suite
composer test                                     # config:clear + artisan test
php artisan test --filter=test_method_name        # single test
php artisan test Modules/Shipping/tests/Feature/XyzTest.php   # single file
vendor/bin/phpunit --filter=test_method_name

# Code style
./vendor/bin/pint             # fix
./vendor/bin/pint --test      # check only

# Local dev (server + queue + pail logs + vite, via concurrently)
composer dev

# Modules (nwidart/laravel-modules)
php artisan module:list
php artisan module:make-migration <name> <Module>
php artisan module:make-seeder <name> <Module>

# Spec-kit
bash .specify/scripts/bash/setup-plan.sh --json   # active feature paths
specify version                                    # CLI + template version
specify check                                      # tool availability
```

Test env (from `phpunit.xml`): SQLite in-memory, sync queue, array
cache/session/mail. `phpunit.xml` registers `tests/Unit`, `tests/Feature`, and
per-module test suites explicitly (e.g. `Modules/Pricing/tests`) — a **new
module's test directory must be added to `phpunit.xml`** to be picked up by
`php artisan test`, it is not auto-discovered.

## Architecture

### Module layout (repeat for every `Modules/<Name>/`)

```
Modules/<Name>/
  App/
    Http/
      Controllers/{Admin,Tenant,Api}/(Vendor/)   # per-surface controllers
      Requests/{Admin,Tenant,Api}/<Entity>/       # Store{X}Request, Update{X}Request
      Resources/ (casing varies: some modules use lowercase resources/) /{Admin,Tenant,Api}/<Entity>/
      Middleware/
    Models/
    Enums/                 # PHP 8.1+ backed enums
    Contracts/             # {X}Interface, {X}RepositoryInterface
    Services/              # implements Contracts, holds business logic + DB::transaction
    Repositories/           # extends Prettus\Repository\Eloquent\BaseRepository
    Filters/                # tucker-eric/eloquentfilter ModelFilter classes
    Observers/, Casts/, Traits/, DTOs/, Jobs/, Events/, Notifications/
    Providers/
      <Name>ServiceProvider.php   # binds every Interface -> implementation
      RouteServiceProvider.php    # registers the 3 route groups below
      EventServiceProvider.php
  Database/migrations/, Database/Seeders/, Database/Factories/
  config/ (config.php, acl.php, tenant_acl.php, vendor_acl.php if vendor-facing)
  routes/ (admin-api.php, tenant-api.php, api.php)
  lang/{en,ar}/
  tests/{Feature,Unit}/
```

Request flow is always `Controller → Service (Interface) → Repository (Interface)
→ Model`. Controllers never touch a Repository or Model directly. Every Service
and Repository is bound to its interface in the module's
`ServiceProvider::register()`.

Note: directory casing is inconsistent across older modules (`Resources/` vs
`resources/`, `Database/` vs `database/`). Check the specific module before
assuming a path; new modules use the capitalized forms.

### Auth: four JWT guards, custom RBAC

- Guards (`config/auth.php`, driver `jwt` via `php-open-source-saver/jwt-auth`):
  `admin-api` (Platform Admin), `tenant-api` (Tenant Admin), `vendor-api` (Vendor
  Admin), `user-api` (Customer, the default guard).
- RBAC is **custom**, not spatie/laravel-permission and not Laravel Policies/Gates
  for admin resources. Each module ships `config/acl.php` (admin permission keys),
  `config/tenant_acl.php` (tenant keys), and `config/vendor_acl.php` if it exposes
  a vendor surface — merged into `config('acl')` etc. in the module's
  `ServiceProvider::registerConfig()`.
- Middleware: `auth:<guard>` for authentication, `permission:<key>` /
  `tenantPermission:<key>` for authorization — one permission per middleware
  entry, checked against `Admin::hasPermission()` / equivalent. Permission keys
  are `{resource-key}.{action}` (kebab-case resource, actions: `show`, `create`,
  `update`, `destroy`, `export`, or custom).
- Vendor requests are **dual-scoped**: `vendor_id = auth.vendor_id AND tenant_id =
  current tenant workspace`, and the tenant-vendor link must be `approved` in
  `tenant_vendors`. A vendor admin selects the active tenant workspace via
  `X-Tenant-ID`.

### Tenant isolation (the platform's central invariant)

- `tenant_id` MUST come from resolved context (authenticated claim,
  domain/subdomain, or validated `X-Tenant-ID` header) — **never** from the
  request body.
- A cross-tenant resource request returns **404, not 403** (prevents
  tenant-existence enumeration).
- Slugs, SKUs, coupon codes, etc. are unique **per tenant**, not globally.
- There is **no global tenant scope yet** — no `BelongsToTenant`
  trait/`stancl/tenancy` integration. Every tenant-owned query must be manually
  filtered by `tenant_id` today. Write new modules so they can adopt a global
  scope later without a rewrite (i.e. don't scatter ad hoc tenant filtering logic
  — centralize it in the Repository).

### Conventions used everywhere

- **Response envelope**: every controller uses `App\Traits\ApiResponseTrait`
  (`successResponse`/`errorResponse`/`messageResponse`) → `{data, success,
  statusCode, message}`.
- **Form Requests**: `Store{Entity}Request` / `Update{Entity}Request` in
  `Requests/{Surface}/{Entity}/`, and each **must override `failedValidation()`**
  to throw `HttpResponseException` returning `{errors, message, statusCode: 422}`
  — this is a mandatory project convention, not Laravel's default behavior.
- **API Resources**: `{Entity}Resource` (detail) + `Base{Entity}Resource` (reused
  for nested/list) + `{Entity}Collection`, under
  `resources/{Admin,Tenant,Api}/<Entity>/`.
- **Filtering**: `tucker-eric/eloquentfilter` — model uses `Filterable` trait +
  `modelFilter()`, filter class in `Filters/<Entity>Filter.php`. Standard
  repository/service method signature: `list(array $filters = [], array $with =
  [], array $selected = ['*'], array $withCount = [], int $perPage = 15)`.
- **Enums**: PHP 8.1+ integer-backed enums in `Enums/`, always with the standard
  helper set (`getValues`, `getNames`, `toArray`, `isValidValue`,
  `isValidName`, `label()`). Persist every enum/closed-set field as a
  `tinyInteger`; the first valid enum value is `1` and `0` is never an enum
  value. Do not use database-native `enum` columns.
- **Booleans**: Persist every Boolean as a `tinyInteger` restricted to `0`
  (false) or `1` (true). Model-level Boolean casts are allowed, but migration
  columns must not use database Boolean declarations.
- **Translations**: `astrotomic/laravel-translatable` for model content,
  `mcamara/laravel-localization` for locale middleware (`lang/{en,ar}`,
  RTL-aware).
- **Routing**: URL prefixes `api/admin/v1/...`, `api/tenant/v1/...`,
  `api/user/v1/...`; route names `<surface>-api.<entity>.<action>` (e.g.
  `tenant-api.users.store`).
- **Migrations**: `Modules/<Module>/Database/migrations/`, tenant-owned tables
  declare `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`.
  Soft deletes are **not** the default — the preferred "soft removal" pattern for
  actor records is a nullable `deleted_by_user_at` timestamp (see `User`); use
  real soft deletes only when genuinely required. Every migration needs a working
  `down()`.
- **Money**: `DECIMAL(10,2)` + bcmath, never floats.
- **Long-running work** (exports, imports, webhook retries, search reindex) goes
  through a queued Job, never synchronously in a request. Named queues:
  `critical`, `default`, `exports`, `imports`, `maintenance`.
- **Strict types**: `declare(strict_types=1);` in all PHP files.
- Root `app/` holds **no business logic** — only shared traits (`ApiResponseTrait`,
  `SoftDeletableTrait`), `Scopes/ActiveScope.php` (status-based, not tenant-based),
  and `Helpers/Global.php`.

### Current module state

Foundation/infra modules are built and stable: `Admin`, `Area`, `Auth`, `Core`,
`Currency`, `Notification`, `Tax`, `Tenant`, `TenantAdmin`, `User`, `Vendor`,
`VendorAdmin`, plus support modules (`SupportTicket`, `ContactMessage`, `Faqs`).
Commerce modules are in active build-out per
`documentation/ecommerce-roadmap.md`'s 14-phase plan (catalog → cart/orders →
payments → shipping → storefront/search → reporting → reviews/returns → loyalty →
pricing → multi-currency → platform ops). `modules_statuses.json` lists all
scaffolded modules; a module being present there does not mean its business logic
is complete — check the module itself and `documentation/README.md`'s status
matrix for what's actually implemented.

## Documentation reference

**Always consult `documentation/` before speccing, planning, auditing, or
implementing any module.** `.specify/memory/constitution.md` overrides docs on
engineering rules; `documentation/` is the source of truth for business
requirements, module behavior, API contracts, workflows, and schema.

Start at `documentation/README.md` (module status matrix and doc index). Verify
live implementation against `Modules/` — the matrix can lag reality.

### Top-level

| File | Purpose |
|---|---|
| `documentation/README.md` | Doc index, module status matrix, quick-reference links |
| `documentation/project-overview.md` | Platform summary, actors, architecture decisions, phases |
| `documentation/architecture.md` | System architecture, layers, module structure, caching |
| `documentation/multitenancy.md` | Tenant isolation, `BelongsToTenant`, data rules, security checklist |
| `documentation/database.md` | Active/planned schema, indexes, migration order |
| `documentation/business-rules.md` | Complete business rules across all domains |
| `documentation/api-reference.md` | Full API surface: Admin, Tenant, User, Vendor, webhooks |
| `documentation/feature-development-guide.md` | Step-by-step guide for adding commerce modules |
| `documentation/dependency-map.md` | Module dependency graph and import rules |
| `documentation/ecommerce-roadmap.md` | 15-phase (0–14) implementation roadmap with checklists |
| `documentation/ai-context.md` | AI assistant context: patterns, guards, enums, guardrails |
| `documentation/AUDIT-REPORT.md` | Documentation-vs-code audit: drift, spec scores, open questions |

### `documentation/modules/` — per-module specs

| File | Module |
|---|---|
| `documentation/modules/_MODULE-TEMPLATE.md` | Template for new module docs |
| `documentation/modules/admin.md` | Admin |
| `documentation/modules/area.md` | Area |
| `documentation/modules/audit-log.md` | AuditLog |
| `documentation/modules/auth.md` | Auth |
| `documentation/modules/banner.md` | Banner |
| `documentation/modules/base-module.md` | BaseModule |
| `documentation/modules/branch.md` | Branch (implemented inside Tenant) |
| `documentation/modules/brand.md` | Brand |
| `documentation/modules/cart.md` | Cart |
| `documentation/modules/category.md` | Category |
| `documentation/modules/cms.md` | Cms |
| `documentation/modules/commission.md` | Commission |
| `documentation/modules/contact-message.md` | ContactMessage |
| `documentation/modules/core.md` | Core |
| `documentation/modules/coupon.md` | Coupon |
| `documentation/modules/currency.md` | Currency |
| `documentation/modules/dashboard.md` | Dashboard |
| `documentation/modules/faqs.md` | Faqs |
| `documentation/modules/flash-sale.md` | FlashSale |
| `documentation/modules/gift-card.md` | GiftCard |
| `documentation/modules/inventory.md` | Inventory |
| `documentation/modules/loyalty.md` | Loyalty |
| `documentation/modules/marketplace-operations.md` | MarketplaceOperations |
| `documentation/modules/media-upload.md` | MediaUpload |
| `documentation/modules/notification.md` | Notification |
| `documentation/modules/order.md` | Order |
| `documentation/modules/payment.md` | Payment |
| `documentation/modules/price-list.md` | PriceList |
| `documentation/modules/pricing.md` | Pricing |
| `documentation/modules/product.md` | Product |
| `documentation/modules/promotion.md` | Promotion |
| `documentation/modules/recommendation-engine.md` | RecommendationEngine |
| `documentation/modules/refund.md` | Refund |
| `documentation/modules/reports.md` | Reports |
| `documentation/modules/return.md` | OrderReturn |
| `documentation/modules/review.md` | Review |
| `documentation/modules/search.md` | Search |
| `documentation/modules/seo.md` | Seo |
| `documentation/modules/settings.md` | Settings |
| `documentation/modules/settlement-payout.md` | SettlementPayout |
| `documentation/modules/shipping.md` | Shipping |
| `documentation/modules/shipping-provider.md` | ShippingProvider |
| `documentation/modules/storefront.md` | Storefront |
| `documentation/modules/subscription.md` | Subscription (planned) |
| `documentation/modules/support-ticket.md` | SupportTicket |
| `documentation/modules/tax.md` | Tax |
| `documentation/modules/tenant.md` | Tenant / TenantAdmin |
| `documentation/modules/user.md` | User |
| `documentation/modules/vendor.md` | Vendor |
| `documentation/modules/vendor-admin.md` | VendorAdmin |
| `documentation/modules/wallet.md` | Wallet |
| `documentation/modules/webhook.md` | Webhook |
| `documentation/modules/wishlist.md` | Wishlist |

### `documentation/planning/` — pre-build architecture plans

| File | Covers |
|---|---|
| `documentation/planning/00-index.md` | Master planning index |
| `documentation/planning/01-business-domain-analysis.md` | Actors, business model, module decisions |
| `documentation/planning/02-module-structure.md` | Module responsibilities, dependency map |
| `documentation/planning/03-database-schema.md` | Tables, fields, indexes, tenant isolation |
| `documentation/planning/04-auth-authorization.md` | Guards, RBAC, policies, middleware, ACL keys |
| `documentation/planning/05-product-catalog.md` | Product types, categories, variants, pricing |
| `documentation/planning/06-cart-checkout-order.md` | Checkout flow, order state machine, inventory reservation |
| `documentation/planning/07-payment-shipping.md` | Gateways, webhooks, refunds, shipping calculation |
| `documentation/planning/08-promotions-coupons.md` | Coupon rules, flash sales, banner placements |
| `documentation/planning/09-api-code-structure.md` | Routes, service/repository/DTO patterns |
| `documentation/planning/10-events-jobs-queues.md` | Domain events, listeners, scheduled jobs, queues |
| `documentation/planning/11-reporting-notifications.md` | Reports, notifications, import/export |
| `documentation/planning/12-implementation-roadmap.md` | Phases, task lists, risks, timeline |
| `documentation/planning/13-gap-analysis.md` | Gap analysis vs target architecture |
| `documentation/planning/14-reviews-returns.md` | Reviews and returns/RMA |
| `documentation/planning/15-tax-strategy.md` | Tax strategy and calculation |
| `documentation/planning/16-gift-cards-loyalty.md` | Gift cards and loyalty programs |
| `documentation/planning/17-seo-storefront-cms.md` | SEO, storefront, CMS |
| `documentation/planning/18-advanced-product-features.md` | Advanced catalog features |
| `documentation/planning/19-customer-retention-search.md` | Search, recommendations, retention |
| `documentation/planning/20-multi-currency-internationalization.md` | Multi-currency and i18n |
| `documentation/planning/21-platform-operations.md` | Platform ops, marketplace operations |

### `documentation/business-requirements/` — per-actor BRS

| File | Actor |
|---|---|
| `documentation/business-requirements/README.md` | Index of business requirement specs |
| `documentation/business-requirements/platform-admin.md` | Platform Admin |
| `documentation/business-requirements/tenant-owner.md` | Tenant Owner |
| `documentation/business-requirements/tenant-admin.md` | Tenant Admin |
| `documentation/business-requirements/vendor-admin.md` | Vendor Admin |
| `documentation/business-requirements/customer.md` | Customer (buyer) |
| `documentation/business-requirements/guest-user.md` | Guest user |
| `documentation/business-requirements/content-manager.md` | Content Manager |
| `documentation/business-requirements/marketing-manager.md` | Marketing Manager |
| `documentation/business-requirements/finance-admin.md` | Finance Admin |
| `documentation/business-requirements/operations-admin.md` | Operations Admin |
| `documentation/business-requirements/support-agent.md` | Support Agent |
| `documentation/business-requirements/warehouse-manager.md` | Warehouse Manager |

### `documentation/workflows/`

| File | Flow |
|---|---|
| `documentation/workflows/authentication.md` | Authentication |
| `documentation/workflows/customer-management.md` | User (buyer) management |
| `documentation/workflows/user-management.md` | User account management |
| `documentation/workflows/tenant-management.md` | Tenant management |
| `documentation/workflows/product-catalog.md` | Product catalog |
| `documentation/workflows/order-checkout.md` | Order and checkout |
| `documentation/workflows/payment-flow.md` | Payment flow |
| `documentation/workflows/notification-flow.md` | Notification flow |

### `documentation/diagrams/`

| File | Diagram |
|---|---|
| `documentation/diagrams/architecture.md` | System architecture |
| `documentation/diagrams/database-erd.md` | Database ERD |
| `documentation/diagrams/module-dependencies.md` | Module dependencies |
| `documentation/diagrams/request-flow.md` | Request flow |
| `documentation/diagrams/tenant-flow.md` | Tenant resolution flow |

### `documentation/postman/` — API collections and environments

| File | Purpose |
|---|---|
| `documentation/postman/Admin APIs.postman_collection.json` | Admin guard (`/api/admin/v1/`) |
| `documentation/postman/Tenant APIs.postman_collection.json` | Tenant guard (`/api/tenant/v1/`) |
| `documentation/postman/User APIs.postman_collection.json` | User guard (`/api/user/v1/`) |
| `documentation/postman/Vendor APIs.postman_collection.json` | Vendor guard (`/api/vendor/v1/`) |
| `documentation/postman/environments/Local.postman_environment.json` | Local environment |
| `documentation/postman/environments/Dev.postman_environment.json` | Dev environment |
| `documentation/postman/environments/Staging.postman_environment.json` | Staging environment |
| `documentation/postman/environments/Production.postman_environment.json` | Production environment |
| `documentation/postman/_build_admin.cjs` | Regenerate Admin collection from routes |
| `documentation/postman/_build_tenant.cjs` | Regenerate Tenant collection from routes |
| `documentation/postman/_build_user.cjs` | Regenerate User collection from routes |
| `documentation/postman/_build_vendor.cjs` | Regenerate Vendor collection from routes |
| `documentation/postman/_verify_routes.cjs` | Verify Postman routes against live route list |
| `documentation/postman/.gitignore` | Postman folder gitignore |

## Active feature

Currently: `specs/061-wallet` (Wallet IMPLEMENT — Phase 10 store-credit module;
business requirements, specification, design artifacts, and implementation task
graph regenerated 2026-08-06 against the live scaffold and current
Order/Payment/Refund/GiftCard/Loyalty integrations).

See `specs/SPEC-KIT-BACKLOG.md` for the full repo-wide spec-kit rollout tracker —
every module's bucket (audit/implement), dependency tier, spec slug, and pipeline
stage.

<!-- SPECKIT START -->
For additional context about technologies to be used, project structure,
shell commands, and other important information, read the current plan:
`specs/062-core-vendor-surface/plan.md` (with `research.md`, `data-model.md`,
`contracts/`, `quickstart.md`, and `tasks.md`).
<!-- SPECKIT END -->
