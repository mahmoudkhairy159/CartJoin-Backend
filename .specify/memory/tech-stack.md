# Tech Stack

> Reference for `/speckit.plan` Technical Context. Mirror of `composer.json` +
> runtime configuration as of 2026-06-20.

## Language & Framework

- **PHP** ^8.2
- **Laravel** ^12.0 (modular monolith via `nwidart/laravel-modules` ^12.0)
- **Laravel Octane** ^2.13 (high-performance serving — keep code stateless; no
  static/container singletons holding request state)

## Architecture & Data

- **Database**: single shared database, MySQL (SQLite in-memory for tests).
  Multitenancy is single-DB, tenant-scoped by `tenant_id`. Roadmap mandates
  migrating to `stancl/tenancy` single-DB mode with a global `BelongsToTenant`
  scope (NOT yet implemented — see constitution Principle I).
- **Repositories**: `prettus/l5-repository` ^2.10 — all repositories extend
  `Prettus\Repository\Eloquent\BaseRepository`.
- **Filtering**: `tucker-eric/eloquentfilter` ^3.5 — every listable model uses
  `modelFilter()` + an `App/Filters` class.
- **Slugs**: `cviebrock/eloquent-sluggable` ^12.0.
- **Translations**: `astrotomic/laravel-translatable` v11.16 + `mcamara/laravel-localization`
  ^2.3 (RTL-aware, `lang/{en,ar}` catalogs).
- **Soft deletes**: NOT global. Nullable timestamp columns (e.g.
  `deleted_by_user_at`) are the actor-removal pattern.

## Authentication & Authorization

- **JWT**: `php-open-source-saver/jwt-auth` ^2.8. Three guards:
  `admin-api`, `tenant-api`, `user-api` (see `config/auth.php`). Default is
  `user-api`. No `web` guard.
- **Social auth**: `laravel/socialite` ^5.21 + `socialiteproviders/apple` ^5.7.
- **RBAC**: custom, NOT `spatie/laravel-permission`. Two parallel role systems:
  `Modules\Admin\App\Models\Role` (platform) and
  `Modules\Tenant\App\Models\TenantRole` (tenant). Permissions are config-driven
  (`config/acl.php`, `config/tenant_acl.php` per module), enforced by
  `permission:` / `tenantPermission:` middleware aliases.
- **Vendor Admin guard** (`vendor`): planned, dual-scoped, not yet implemented.

## Commerce Integrations (present or planned)

- **Payments**: `stripe/stripe-php` ^17.4 installed; `CodGateway` + `StripeGateway`
  planned behind a `PaymentGatewayInterface`. Webhook-driven state, signed +
  idempotent.
- **Shipping**: `CarrierInterface` planned (DHL/FedEx via `ShippingProvider`).
- **Excel I/O**: `maatwebsite/excel` ^3.1 — all bulk import/export runs as queued jobs.
- **Search**: planned `laravel/scout` + Meilisearch/OpenSearch, tenant-scoped indexes.

## Infrastructure & Operations

- **Cache / Queue / Session**: Redis (roadmap sets `QUEUE_CONNECTION=redis`).
  Named queues: `critical`, `default`, `exports`, `imports`, `maintenance`.
- **Storage**: `league/flysystem-aws-s3-v3` ^3.29 (S3-compatible; planned CDN +
  signed URLs for private media).
- **Backups**: `spatie/laravel-backup`.
- **Realtime**: `pusher/pusher-php-server` ^7.2 + `laravel-notification-channels/fcm`
  ^5.1 + `kreait/laravel-firebase` ^6.0 (FCM push).
- **Firebase**: `kreait/laravel-firebase` ^6.0.

## Development Tooling

- **Code style**: `laravel/pint` ^1.13.
- **Testing**: PHPUnit ^11.5.3 (NOT Pest). Runner: `composer test`
  → `php artisan test`. Test dirs `tests/Unit`, `tests/Feature` currently empty.
- **Local dev**: `composer dev` runs server + queue + `pail` logs + Vite via
  `npx concurrently`. `laravel/sail` ^1.41 available for Docker.
- **Frontend asset pipeline**: Vite (`vite.config.js`, `vite-module-loader.js`).
  This is an **API-first** project; frontend is minimal.

## API Conventions

- Surface prefixes: `api/admin/v1`, `api/tenant/v1`, `api/user/v1`.
- Route names: `<surface>-api.<entity>.<action>`.
- Response envelope: `App\Traits\ApiResponseTrait` →
  `{data, success, statusCode, message}`.
- Validation: Form Requests throw `{errors, message, statusCode:422}` on failure.

## Active Modules (`modules_statuses.json`)

`Admin`, `Area`, `Core`, `Notification`, `Tenant`, `User` — all enabled.
Commerce modules (Category, Brand, Product, Cart, Order, Payment, etc.) are
**not yet created**; they are the roadmap's Phase 1+.
