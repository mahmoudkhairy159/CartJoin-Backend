# Tech Stack

> Reference for `/speckit.plan` Technical Context. Mirror of `composer.json` +
> runtime configuration as of 2026-07-07. Verify versions in `composer.json`
> before planning — this file can lag package bumps.

## Language & Framework

- **PHP** ^8.2 (`declare(strict_types=1);` in all PHP files)
- **Laravel** ^12.0 (modular monolith via `nwidart/laravel-modules` ^12.0)
- **Laravel Octane** ^2.13 — keep code stateless; no static/container singletons
  holding request state

## Architecture & Data

- **Database**: single shared MySQL database (SQLite in-memory for tests via
  `phpunit.xml`). Multitenancy is single-DB, tenant-scoped by `tenant_id`.
  `stancl/tenancy` + `BelongsToTenant` global scope is **planned, not yet live**
  (constitution Principle I).
- **Repositories**: `prettus/l5-repository` ^2.10 — extend
  `Prettus\Repository\Eloquent\BaseRepository`.
- **Filtering**: `tucker-eric/eloquentfilter` ^3.5 — `Filterable` trait +
  `modelFilter()` + `Filters/<Entity>Filter.php`.
- **Slugs**: `cviebrock/eloquent-sluggable` ^12.0 (per-tenant uniqueness).
- **Translations**: `astrotomic/laravel-translatable` v11.16 +
  `mcamara/laravel-localization` ^2.3 (`lang/{en,ar}`, RTL-aware).
- **Money**: `DECIMAL(10,2)` + bcmath — never floats.
- **Soft deletes**: NOT global. Nullable timestamp columns (e.g.
  `deleted_by_user_at`) are the preferred actor-removal pattern.

## Authentication & Authorization

- **JWT**: `php-open-source-saver/jwt-auth` ^2.8. **Four guards** in
  `config/auth.php`: `admin-api`, `tenant-api`, `vendor-api`, `user-api`.
  Default guard: `user-api`. No `web` guard.
- **Social auth**: `laravel/socialite` ^5.21 + `socialiteproviders/apple` ^5.7.
- **RBAC**: custom, NOT `spatie/laravel-permission`. Three parallel ACL configs
  per module: `config/acl.php` (admin), `config/tenant_acl.php` (tenant),
  `config/vendor_acl.php` (vendor surface). Middleware: `permission:<key>`,
  `tenantPermission:<key>`, vendor equivalents. Permission keys:
  `{resource-key}.{action}` (kebab-case).
- **Vendor Admin** (`vendor-api`): authenticates `VendorAdmin` model. Every
  vendor request is dual-scoped (`vendor_id` + `tenant_id`, approved
  `tenant_vendors`, `X-Tenant-ID` header).

## Commerce Integrations

- **Payments**: `stripe/stripe-php` ^17.4 installed; gateway abstraction planned
  behind `PaymentGatewayInterface` in Core/Order modules.
- **Shipping**: `CarrierInterface` / `ShippingEstimatorInterface` — live binding
  in Cart via Shipping module.
- **Excel I/O**: `maatwebsite/excel` ^3.1 — bulk import/export as queued jobs.
- **Search**: planned `laravel/scout` + Meilisearch/OpenSearch, tenant-scoped.

## Infrastructure & Operations

- **Cache / Queue / Session**: Redis recommended (`QUEUE_CONNECTION=redis`).
  Named queues: `critical`, `default`, `exports`, `imports`, `maintenance`.
- **Storage**: `league/flysystem-aws-s3-v3` ^3.29.
- **Backups**: `spatie/laravel-backup`.
- **Realtime / push**: `pusher/pusher-php-server` ^7.2,
  `laravel-notification-channels/fcm` ^5.1, `kreait/laravel-firebase` ^6.0.

## Development Tooling

- **Code style**: `laravel/pint` ^1.13 (`./vendor/bin/pint`).
- **Testing**: PHPUnit ^11.5.3 (NOT Pest). Runner: `php artisan test` /
  `composer test`. Root suites: `tests/Unit`, `tests/Feature`. Per-module
  suites registered explicitly in `phpunit.xml` (e.g. `Modules/Pricing/tests`).
- **Local dev**: `composer dev` (server + queue + `pail` + Vite via concurrently).
  `laravel/sail` ^1.41 for Docker.
- **Frontend**: Vite (`vite.config.js`, `vite-module-loader.js`). API-first project.

## API Conventions

- Surface prefixes: `api/admin/v1`, `api/tenant/v1`, `api/user/v1`,
  `api/vendor/v1`.
- Route names: `<surface>-api.<entity>.<action>`.
- Response envelope: `App\Traits\ApiResponseTrait` →
  `{data, success, statusCode, message}`.
- Validation: Form Requests override `failedValidation()` →
  `{errors, message, statusCode: 422}`.

## Module Landscape (`modules_statuses.json`)

**53 modules** enabled. Foundation modules with full logic: `Admin`, `Area`,
`Auth`, `Core`, `Currency`, `Notification`, `Tax`, `Tenant`, `TenantAdmin`,
`User`, `Vendor`, `VendorAdmin`, `BaseModule`, plus support modules and an
expanding set of commerce modules (see `documentation/README.md` status matrix
and `specs/SPEC-KIT-BACKLOG.md` for AUDIT vs IMPLEMENT classification).
