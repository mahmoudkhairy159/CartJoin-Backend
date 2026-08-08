# Stancl/Tenancy — Single-Database Migration Plan

> **Status:** Planning only. Do not install/configure or change application code until this document is approved and an explicit implement request is made.  
> **Scope:** Adopt `stancl/tenancy` for single shared-database tenancy on the existing Laravel modular-monolith marketplace.  
> **Date:** 2026-08-07 · **Last reviewed:** 2026-08-08 (source-verified pass against installed `vendor/stancl/tenancy` v3.10.1 — see Sections 2.2, 3.5, 6.1, 9.2, 12.4, 13.1)
> **Package docs:** [Tenancy for Laravel](https://tenancyforlaravel.com/) · [Installation](https://tenancyforlaravel.com/docs/v3/installation) · [Single-database tenancy](https://tenancyforlaravel.com/docs/v3/single-database-tenancy) · [Configuration](https://tenancyforlaravel.com/docs/v3/configuration) · [Tenant identification](https://tenancyforlaravel.com/docs/v3/tenant-identification) · [Early identification](https://tenancyforlaravel.com/docs/v3/early-identification) · [Manual initialization](https://tenancyforlaravel.com/docs/v3/manual-initialization)

---

## 1. Executive summary

This project already implements **manual single-database multitenancy**: shared MySQL/SQLite schema, `tenant_id` on primary commerce tables, four JWT guards, vendor workspace via `X-Tenant-ID` + `tenant_vendors`, and repository-level filtering. There is **no Eloquent global tenant scope** today.

`stancl/tenancy` is **already present** in Composer (`composer.json` `"stancl/tenancy": "*"`, locked **v3.10.1**) and auto-discovered. The application layer is **not integrated** (no published `config/tenancy.php`, Tenant is a plain Eloquent model, no `InitializeTenancy*` middleware, no `BelongsToTenant`) — but the package is **not inert**. `Stancl\Tenancy\TenancyServiceProvider::register()` calls `mergeConfigFrom(assets/config.php)`, so the package's **multi-database defaults are the live config today**, and its `boot()` already registers a public route. See Section 3.5 — this is a surface that Phase 1 *reduces*, not a green field.

### Recommendation

**Adopt stancl/tenancy as a standardization layer — not a rewrite, and never multi-database.**

| Adopt from the package | Keep as custom app logic |
|---|---|
| Tenant contract + lifecycle events | Four JWT guards + config ACL |
| Identification middleware plumbing (adapted) | `ResolveVendorTenantMiddleware` + `tenant_vendors` dual-scope |
| `BelongsToTenant` / `BelongsToPrimaryModel` (fail-closed wrapper) | Repository layering (`Controller → Service → Repository`) |
| `QueueTenancyBootstrapper` (later phase) | Platform-admin explicit cross-tenant services |
| Optional Cache / Filesystem / Redis bootstrappers (later) | `ActiveScope` (status, not tenancy) |
| `HasScopedValidationRules` helpers | Manual filters until each module is migrated |

| Do not adopt |
|---|
| `DatabaseTenancyBootstrapper` / DB switching |
| `CreateDatabase`, `MigrateDatabase`, `SeedDatabase`, `DeleteDatabase` |
| Package `tenants` / `domains` migrations |
| UUID `id_generator` (preserve bigint `tenants.id`) |
| `HasDomains` as a Phase-1 requirement |
| Blind `BelongsToTenant` on Vendor, VendorAdmin, or nullable hybrid tables |
| Treating “tenancy not initialized” as open platform access |

**Safest first implementation milestone:** Phases 0–3 (baseline tests + run the official installer as a controlled scaffolding step + remove/neutralize its multi-database defaults before any migration command + Tenant contract adapter + `TenantContext` + init middleware behind a flag with **zero behavior change**) → Phase 4 pilot module **Faqs**.

**Confirmed product decisions for this plan:**

- Deliver planning in this file only (implement later).
- Pilot module: **Faqs**.
- Users remain **single-tenant** via `users.tenant_id` (no user↔tenant pivot).

---

## 2. Package version and compatibility

| Component | Declared | Locked |
|---|---|---|
| PHP | `^8.2` | platform `^8.2` |
| Laravel | `^12.0` | **v12.58.0** |
| nwidart/laravel-modules | `^12.0` | **v12.0.5** |
| php-open-source-saver/jwt-auth | `^2.8` | **2.9.2** |
| **stancl/tenancy** | `*` (unbounded) | **v3.10.1** |
| stancl/jobpipeline (transitive) | — | v1.9.0 |
| stancl/virtualcolumn (transitive) | — | v1.5.0 |

Locked package requires `illuminate/support: ^10\|^11\|^12\|^13` and `php: ^8.0` — compatible with this stack.

**Decision:** Pin Composer to `"stancl/tenancy": "^3.10"` on implement (stop unbounded `*`). Do **not** jump to Tenancy v4 without a separate spike.

### 2.1 Official installation workflow and repository-specific interpretation

The official v3 installation sequence is:

```bash
composer require stancl/tenancy
php artisan tenancy:install
```

It then requires registering `App\Providers\TenancyServiceProvider::class` in `bootstrap/providers.php`. The installer publishes `config/tenancy.php`, `routes/tenant.php`, `app/Providers/TenancyServiceProvider.php`, two central migrations (`tenants` and `domains`), and `database/migrations/tenant/`.

This repository already satisfies the package-install step: `stancl/tenancy` is present in `composer.json` and locked at v3.10.1. During implementation, replace the unbounded constraint without performing an unnecessary package upgrade:

```bash
composer require "stancl/tenancy:^3.10" --no-update
composer update --lock
```

`--no-update` edits `composer.json` **without** refreshing `composer.lock`'s `content-hash`. Left that way, every subsequent `composer install` (including CI and deploy) emits *"The lock file is not up to date with the latest changes in composer.json"* and, on `--no-dev`/CI-strict setups, fails. `composer update --lock` rewrites only the hash and metadata — it resolves no new versions and leaves v3.10.1 pinned in place. Verify with `composer validate --no-check-publish` before committing.

Run `composer update stancl/tenancy --with-all-dependencies` only if the lock file no longer resolves to an approved v3.10.x release. Do not run `composer install` merely to publish tenancy scaffolding.

`php artisan tenancy:install` **must still be run** to follow the supported publishing workflow, but it is a scaffolding command—not an instruction to accept the generated multi-database architecture. Immediately after it runs, reconcile every generated file as specified in Section 5 **before** running `php artisan migrate`, `module:migrate-fresh-ordered`, or any other migration command.

Laravel 12 exceeds the documented Laravel 9 minimum. This project uses the same shared connection for central and tenant-owned rows, so `tenancy.database.central_connection` must resolve to the existing `DB_CONNECTION`. Do not add a second `central` connection unless a separately approved infrastructure change introduces a genuinely different central database.

**Official single-DB requirements** ([docs](https://tenancyforlaravel.com/docs/v3/single-database-tenancy)):

1. Disable `DatabaseTenancyBootstrapper`.
2. Disable database creation/migration/seed jobs on `TenantCreated`.
3. Scope primary models with `BelongsToTenant`; secondary via parents or `BelongsToPrimaryModel`.
4. Manually scope `unique` / `exists` validation and all `DB::` / raw SQL.
5. Other bootstrappers (cache, filesystem, queue, redis) may still be used independently.

**Critical package behavior to override:** When there is **no current tenant**, `BelongsToTenant` does **not** scope queries (intended for central admin panels). This project must **fail closed** on tenant/vendor/user/storefront surfaces — missing context → **404**, not unscoped data.

### 2.2 Verified package-source behavior (v3.10.1, read from `vendor/`)

Every row below was confirmed by reading the installed source, not inferred from documentation. These are the behaviors the adapter layer has to work with or work around.

| Source | Verified behavior | Consequence for this plan |
|---|---|---|
| `Database/TenantScope::apply()` | `if (! tenancy()->initialized) return;` then `where($model->qualifyColumn('tenant_id'), tenant()->getTenantKey())` | Column is qualified, so joins are safe. Unscoped-when-uninitialized is confirmed — fail-closed must live in middleware, not the scope |
| `TenantScope::extend()` | Adds a **Builder macro** `withoutTenancy()` | `withoutTenancy()` only exists on models that use `BelongsToTenant`. It is not a global helper; admin services must call it per-model |
| `Concerns/BelongsToTenant::$tenantIdColumn` | `public static` on the **trait**, read by the scope, the `tenant()` relation, and `HasScopedValidationRules` | One column name for the whole app. Confirms hybrid `T?` tables can never use the trait, and that `tenant_id` must stay the universal name |
| `BelongsToTenant::bootBelongsToTenant()` | On `creating`, if the attribute is empty **and** tenancy is initialized, it sets `tenant_id` **and calls `setRelation('tenant', tenant())`** | Two effects: (a) a second write authority alongside services — harmless because it defers to an already-set attribute, but it silently produces `NULL` on admin/central creates (→ SQL NOT NULL error, not a controlled 4xx); (b) **the `tenant` relation is pre-loaded on every created model**, so any `{Entity}Resource` using `whenLoaded('tenant')` starts emitting a full Tenant payload (including the `image_url` append) on `store` responses only. Add both to the per-module migration checklist |
| `Tenancy::initialize($tenant)` | Accepts `Tenant\|int\|string`; for a scalar it calls `$this->find()` and throws `TenantCouldNotBeIdentifiedById` on miss | Always pass a **resolved model instance**, never an id — see Section 6.1 |
| `Tenancy::find($id)` | `$this->model()->where(getTenantKeyName(), $id)->first()` — a plain Eloquent query, so **all global scopes on the Tenant model apply** | Collides with this project's `ActiveScope`. Highest-severity finding in this review; Section 6.1 |
| `Tenancy::initialize()` early return | Returns without firing events if already initialized with the same tenant key | Re-initializing after mutating tenant state will not re-run bootstrappers. Only matters once Cache/Filesystem bootstrappers are enabled |
| `Tenancy::central()` | `end()` → `$callback()` → `initialize($previous)` with **no `try`/`finally`** | A throwing callback leaves the worker/request in central context permanently. Wrap it; do not call it directly |
| `Tenancy::runForMultiple($tenants, …)` | `null` / falsy `$tenants` means `$this->model()->cursor()` — **every tenant**; also no `try`/`finally` | Forbid the null form outright. Fan-out must pass an explicit, filtered tenant collection |
| `Concerns/TenantRun::run()` | Same missing `try`/`finally` | Confirms the plan's decision to implement `run()` by hand |
| `Contracts/Tenant` | Exactly five methods: `getTenantKeyName()`, `getTenantKey()`, `getInternal()`, `setInternal()`, `run()` | No `ArrayAccess`, no `data` column requirement. Section 6 is correct; concrete implementation now given there |
| `Concerns/HasInternalKeys` | Maps to `tenancy_{$key}` **Eloquent attributes** | Confirms the plan's rejection — `tenants` has no such columns, so `getInternal()` would silently return `null` and `setInternal()` would create phantom attributes that break `save()` |
| `Concerns/HasScopedValidationRules` | `unique()`/`exists()` return `Rule` objects with `->where(BelongsToTenant::$tenantIdColumn, $this->getTenantKey())` | Requires a **Tenant instance**, i.e. `tenant()->unique(...)`. Unusable when tenancy is uninitialized — Form Requests on admin surfaces need the explicit `Rule::unique()->where()` form |
| `Middleware/IdentificationMiddleware::$onFail` | `public static` on the abstract class, **redeclared** on `InitializeTenancyByRequestData` | `IdentificationMiddleware::$onFail = …` does **not** configure `InitializeTenancyByRequestData`; `static::` resolves to the subclass property. Set `$onFail` on each concrete class you mount |
| `Middleware/InitializeTenancyByRequestData` | Defaults `$header = 'X-Tenant'`, `$queryParameter = 'tenant'`; skips only `OPTIONS` | Confirms Section 7.2's hardening is mandatory *if* the class is ever mounted. Preferred posture: never mount it, and assert its absence from the route list in a test |
| `Bootstrappers/QueueTenancyBootstrapper::__constructStatic()` | Called from the **vendor provider's `register()`** for every class listed in `config('tenancy.bootstrappers')`, before any tenancy is initialized | Listing the class in config is what activates the `JobProcessing` / `JobRetryRequested` / `JobProcessed` / `JobFailed` listeners. An application feature flag cannot gate this — the **config array itself** is the switch |
| `QueueTenancyBootstrapper::initializeTenancyForQueue()` | `tenancy()->initialize(tenancy()->find($tenantId))` — unguarded | Inherits the `ActiveScope` hazard on a surface with no authenticated guard. Section 12.4 |
| `QueueTenancyBootstrapper::getPayload()` | Returns `[]` when `config("queue.connections.$connection.central")` is truthy | Gives a concrete mechanism for central jobs — Section 12.4 |
| `QueueTenancyBootstrapper::setUpPayloadGenerator()` | `if (! $this->queue instanceof QueueFake)` | **`Queue::fake()` disables tenant payload stamping.** Queue-isolation tests must use `sync` or `database`, never `Queue::fake()`, or they will pass vacuously |
| `TenancyServiceProvider::boot()` | `if (config('tenancy.routes', true)) loadRoutesFrom(assets/routes.php)` | Registers `GET /tenancy/assets/{path?}` — live today, Section 3.5 |
| `assets/TenancyServiceProvider.stub.php` | `makeTenancyMiddlewareHighestPriority()` prepends all identification middleware **above** `Authenticate` | Directly contradicts this project's required order (auth → membership → init). The method must be deleted, not customized. Section 9.2 |
| `assets/TenancyServiceProvider.stub.php` | `mapRoutes()` groups `routes/tenant.php` with **no prefix and no middleware group** | Keeping an empty `routes/tenant.php` plus a live loader is a footgun; delete both the file and the method. Section 5.3 |
| `TenancyServiceProvider::boot()` publishes | A separate `impersonation-migrations` tag | Never publish it; `Features\UserImpersonation` stays off |

---

## 3. Current-state findings (evidence)

### 3.1 What exists today

| Concern | Finding | Evidence |
|---|---|---|
| Package installed | Yes, auto-discovered; **partially wired at boot** | `composer.json` L30, `composer.lock` v3.10.1, `bootstrap/cache/packages.php` L182 |
| Config published | No — so the package's **multi-DB defaults are live** via `mergeConfigFrom` | No `config/tenancy.php`; see Section 3.5 |
| Tenant model | Plain Eloquent + Translatable + ActiveScope | `Modules/Tenant/App/Models/Tenant.php` |
| Tenant PK | Bigint autoincrement | `Modules/Tenant/Database/migrations/2024_04_24_120538_create_tenants_table.php` |
| Domains table | None | No `HasDomains`; subdomain mapped to `tenants.code` in resolvers only |
| Global tenant scope | **None** | Isolation = manual `where('tenant_id')` |
| Status scope | `ActiveScope` — **guard-conditional**, not a constant filter | `app/Scopes/ActiveScope.php`: returns early (no filter) when `admin-api` **or** `tenant-api` is authenticated; otherwise `where('is_active', 1)`. Applied to `Tenant` via `HasActiveScope`. Not tenancy — but it collides with `tenancy()->find()`; Section 6.1 |
| Current-tenant helper | Trait only; no `tenancy()` / `currentTenant()` | `app/Traits/ResolvesTenantContext.php` |
| Vendor workspace | Header + approved pivot | `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php` |
| Spec Feature 001 | Referenced, folder missing | Constitution / AGENTS; no `specs/001-*` |
| Docs drift | `multitenancy.md` says package absent; roadmap still says install | Post-027 rewrite outdated vs Composer |

### 3.2 How each guard resolves tenant today

```
admin-api     → no tenant context (optional filters); cross-tenant by design
tenant-api    → Auth::guard('tenant-api')->user()->tenant_id
user-api      → user.tenant_id AND/OR X-Tenant-ID / subdomain (selection rules are inconsistent)
vendor-api    → JWT vendor_id + X-Tenant-ID validated against tenant_vendors.approved
storefront    → StorefrontTenantResolver / SeoTenantResolver (auth → subdomain=code → header)
Eloquent      → NO TenantScope
```

Key files:

- `app/Traits/ResolvesTenantContext.php`
- `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`
- `Modules/Cms/App/Support/StorefrontTenantResolver.php`
- `Modules/Seo/App/Support/SeoTenantResolver.php`
- `Modules/Cms/App/Traits/StampsTenantContext.php`
- `bootstrap/app.php` aliases: `permission`, `tenantPermission`, `vendorPermission`, `vendorWorkspace`
- Wallet / GiftCard / Loyalty: `TenantScopedRepository` concerns

### 3.3 Known defects to fix during migration (not package-caused)

1. Vendor route groups **missing** `ResolveVendorTenantMiddleware` on some modules (e.g. Category, Tax) — controllers may read `VendorAdmin->tenant_id` which **does not exist** → broken scoping.
2. Tenant-selection input drift: Wishlist allows query `tenant_id` and Cart has weaker validation paths. `X-Tenant-ID` is the canonical documented spelling; casing alone is not a security defect because HTTP header names are case-insensitive.
3. Duplicated storefront resolvers (Cms vs Seo vs per-controller).
4. Observers generally **do not** stamp `tenant_id` — services/controllers must remain the write authority until a deliberate observer phase.
5. Some FormRequests use global `unique:` / `exists:` without `tenant_id` (Tax, User, Wishlist variants, Faqs reorder, RecEng exclusions, etc.).

### 3.4 Infra defaults (config files; live `.env` may differ)

| Config | Default | Tenancy note |
|---|---|---|
| Queue | `database` | Queue bootstrapper still useful; Horizon absent |
| Cache | `database` | Cache tags bootstrapper needs Redis — **defer** |
| Redis client | `phpredis` | Required if Redis bootstrapper enabled later |
| Filesystem | `local` + `s3` | Path inventory required before Filesystem bootstrapper |
| Session | `database` | JWT-primary APIs; low priority |
| Octane | present (v2.17.3) | Must `end()` tenancy every request to avoid leakage |
| CI | No GitHub Actions workflows found | Isolation suite must be run manually / added later |

### 3.5 Live package surface today (before any implementation)

Because `config/tenancy.php` is unpublished, `mergeConfigFrom` makes the vendor `assets/config.php` defaults authoritative **right now**. Confirmed live effects:

| Live default | Effect today | Severity | Disposition |
|---|---|---|---|
| `tenancy.routes = true` | `GET /tenancy/assets/{path?}` (route name `stancl.tenancy.asset`) is a registered, unauthenticated route. `TenantAssetsController::__construct()` applies `InitializeTenancyByDomain`, which cannot resolve a tenant here and throws `TenantCouldNotBeIdentifiedByDomain` — an **unhandled 500** on a public path, outside the `api/*` JSON envelope | Medium (noise / information disclosure via stack trace in non-production `APP_DEBUG`; the controller's own `validatePath()` does correctly block traversal) | Close in Phase 1 by publishing config with `routes => false`. Add a route-list assertion to the Section 5.5 gate |
| `tenancy.bootstrappers = [Database, Cache, Filesystem, Queue]` | The vendor provider's `register()` iterates this array and calls `QueueTenancyBootstrapper::__constructStatic($app)`, which registers four queue event listeners on the global dispatcher. They are currently **inert** (no job payload carries `tenant_id`, and `tenancy()->initialized` is always `false`), but they are attached | Low today, **Critical as a Phase 1 assumption** | Phase 1 must publish a config whose `bootstrappers` array is **empty**. A `TENANCY_PACKAGE_ENABLED` flag in application code cannot gate provider-register-time wiring |
| `tenancy.id_generator = UUIDGenerator::class` | Binds `Contracts\UniqueIdentifierGenerator` in the container | Nil (only consumed by `GeneratesIds`, which is not used) | Set to `null` |
| `tenancy.tenant_model = Stancl\Tenancy\Database\Models\Tenant` | `tenancy()->model()` currently instantiates the **package's** Tenant model, which extends `VirtualColumn` and expects a string PK plus a `data` column | Nil today (never called) | Repoint to `Modules\Tenant\App\Models\Tenant` **in the same commit** that makes that model implement the contract — a window where the config points at a model that does not satisfy the contract is a boot-time landmine |
| `tenancy.features = []` | Nothing bootstrapped | Nil | Keep empty; never publish the `impersonation-migrations` tag |

**Correction to the Phase 1 framing:** publishing and hardening `config/tenancy.php` is not "zero behavior change" — it is a **net reduction** in live package surface (one public route removed, four queue listeners removed, one container binding removed). That is the desired direction, but the phase's exit criteria should assert the reduction rather than assert equivalence.

---

## 4. Target architecture

```
HTTP / Job / CLI
    → Surface middleware (auth + membership)
    → InitializeCurrentTenant (app)
    → TenantContext (app interface)
    → stancl tenancy()->initialize($tenant)
    → Fail-closed BelongsToTenant wrapper on primary models
    → Repositories still apply dual-scope (vendor) and raw-SQL tenant predicates
    → Platform admin uses CentralTenantService::forTenant() / withoutTenancy() + ACL + audit
```

### 4.1 Canonical context (app-owned)

Introduce an application abstraction so domain modules are not coupled to package globals:

- Interface: e.g. `App\Contracts\Tenancy\TenantContextInterface` (or under `Modules/Tenant` / `Modules/Core`)
- Methods: `id(): ?int`, `tenant(): ?Tenant`, `check(): bool`, `initialize(Tenant|int $tenant): void`, `end(): void`, `run(Tenant|int $tenant, callable $callback): mixed`
- Implementation delegates to stancl when flag enabled; during transition may bridge `ResolvesTenantContext`
- Legacy `resolvedTenantId()` temporarily **delegates** to TenantContext (single source of truth)

### 4.2 Component placement

| Component | Location |
|---|---|
| Package TenancyServiceProvider override / event wiring | `app/Providers/TenancyServiceProvider.php` |
| Config | `config/tenancy.php` |
| Feature flag | `TENANCY_PACKAGE_ENABLED`, optional per-surface flags |
| TenantContext | `app/Services/Tenancy/` or `Modules/Tenant/App/Services/Tenancy/` |
| Init + membership middleware | `app/Http/Middleware/` or `Modules/Tenant/App/Http/Middleware/` |
| Fail-closed BelongsToTenant wrapper | `app/Models/Concerns/BelongsToCurrentTenant.php` |
| Vendor workspace | Keep `Modules/Vendor/.../ResolveVendorTenantMiddleware` (call TenantContext after approval) |
| Queue job trait / middleware | `app/Jobs/Middleware/InitializeTenancyForJob.php` (if needed beyond package bootstrapper) |
| Test helpers | `tests/Support/Tenancy/` + module TestCase trait |
| CLI | `--tenant=` option helper trait for tenant-scoped commands |

Modules **opt in** by using the wrapper trait and mounting surface middleware — they should not import `Stancl\*` except in the thin infrastructure layer.

### 4.3 Fail-closed vs package default

Official package: unscoped when no tenant.  
**This project:**

| Surface | No tenant after middleware |
|---|---|
| tenant-api / vendor-api / user-api (tenant routes) / storefront | **404** |
| admin-api | Allowed; queries must use explicit filters / `forTenant` / `withoutTenancy` |
| Central scheduled sweeps | Explicit fan-out or `withoutTenancy` + `where('tenant_id', …)` — never accidental full table on scoped models |

Wrong-tenant resource access remains **404** (anti-enumeration), per constitution.

---

## 5. Controlled installation and package configuration

Follow the official installer, then immediately adapt its generated scaffolding to this existing single-database architecture. **Do not run any migration command between `tenancy:install` and completion of the reconciliation steps below.**

### 5.1 Pre-install checks

1. Confirm `config/tenancy.php`, `routes/tenant.php`, `app/Providers/TenancyServiceProvider.php`, `database/migrations/2019_09_15_000010_create_tenants_table.php`, and `database/migrations/2019_09_15_000020_create_domains_table.php` do not already exist. If any exists, inspect it and stop rather than overwriting it.
2. Record `git status --short`; preserve all unrelated user changes.
3. Confirm the existing module-owned tenants migration remains `Modules/Tenant/Database/migrations/2024_04_24_120538_create_tenants_table.php` and uses bigint auto-increment IDs.
4. Confirm `bootstrap/providers.php` does not already register `App\Providers\TenancyServiceProvider`.

### 5.2 Run the supported installer

```bash
composer require "stancl/tenancy:^3.10" --no-update
php artisan tenancy:install
```

Expected generated artifacts:

| Generated artifact | Required disposition before application boot/migrations |
|---|---|
| `config/tenancy.php` | Keep and rewrite to the target values in Section 5.4 |
| `app/Providers/TenancyServiceProvider.php` | Keep; remove all tenant-database lifecycle pipelines, remove `mapRoutes()` and `makeTenancyMiddlewareHighestPriority()`, retain only the tenancy bootstrap/revert listeners |
| `routes/tenant.php` | **Remove** (revised — see 5.3 item 4). The stub contains a `/` demo route behind `InitializeTenancyByDomain` + `PreventAccessFromCentralDomains`. Deleting the file *and* the provider's `mapRoutes()` is safer than retaining an empty file next to a live loader |
| `database/migrations/2019_09_15_000010_create_tenants_table.php` | Remove; it conflicts with the existing module-owned bigint `tenants` table and assumes string IDs plus a JSON `data` column |
| `database/migrations/2019_09_15_000020_create_domains_table.php` | Remove; domains are deferred and the generated FK type conflicts with bigint tenant IDs |
| `database/migrations/tenant/` | Remove if empty; never place migrations here for this shared-database project |

The installer prints a reminder to run `php artisan migrate`; **do not follow that reminder until the two generated central migrations have been removed and the provider/config have been hardened.** No `tenants:migrate`, `tenants:seed`, database-creation, or tenant-database migration command is valid for this project.

### 5.3 Register and harden the generated provider

Add the generated provider to `bootstrap/providers.php` after `AppServiceProvider`:

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\TenancyServiceProvider::class,
    App\Providers\CacheServiceProvider::class,
];
```

Before enabling the provider in any environment:

1. Set `Events\TenantCreated::class` listeners to an empty array; remove the generated `CreateDatabase`, `MigrateDatabase`, and optional `SeedDatabase` pipeline.
2. Set `Events\TenantDeleted::class` listeners to an empty array; remove `DeleteDatabase`.
3. Retain `Listeners\BootstrapTenancy` on `TenancyInitialized` and `Listeners\RevertToCentralContext` on `TenancyEnded`.
4. **Delete `mapRoutes()` and delete `routes/tenant.php`.** The stub's `mapRoutes()` groups that file with no prefix and no middleware group, mounting whatever it contains at the application root. Keeping an empty file plus a live loader is a standing footgun; removing both is strictly safer than the "intentionally empty file" originally proposed. Existing module route providers remain authoritative.
5. **Delete `makeTenancyMiddlewareHighestPriority()` entirely — do not customize it.** The stub prepends every `InitializeTenancy*` class to the front of the middleware priority list, i.e. **above `Illuminate\Auth\Middleware\Authenticate`**. That is the correct default for a domain-identified app and exactly backwards here: this project requires `auth:{guard}` → membership/workspace → initialize. Replace it with an explicit priority array in `bootstrap/app.php` (Section 9.2).
6. Set `InitializeTenancyByRequestData::$header = 'X-Tenant-ID'` and `::$queryParameter = null`; define an indistinguishable 404 `$onFail` handler before mounting any package identification middleware. **`$onFail` must be set on each concrete middleware class, not on `IdentificationMiddleware`** — the base class declares `public static $onFail` and `InitializeTenancyByRequestData` *redeclares* it, so `static::$onFail` resolves to the subclass property and a base-class assignment is silently ignored.
7. **Repoint `tenancy.tenant_model` in the same commit as the Tenant contract work (Phase 2), not in Phase 1.** Until `Modules\Tenant\App\Models\Tenant` implements `Stancl\Tenancy\Contracts\Tenant`, leaving the config pointed at the package's own model is the safer of two bad states — but neither is exercised while no code calls `tenancy()`. Sequence the two edits together and gate on the Phase 2 exit criteria.

### 5.4 Target `config/tenancy.php`

| Key | Target value |
|---|---|
| `tenant_model` | `Modules\Tenant\App\Models\Tenant` |
| `id_generator` | `null` (bigint autoincrement) |
| `domain_model` / domains | Unused in early phases |
| `central_domains` | Set from env for future subdomain helpers; not primary ID strategy |
| `database.central_connection` | `env('DB_CONNECTION')`; the existing shared connection, not a second tenant/central database |
| `database.template_tenant_connection` | `null`; unused because database switching is disabled |
| `bootstrappers` (whole array) | **`[]` in Phase 1.** Not "database entry removed" — *empty*. The vendor provider calls `__constructStatic()` on every listed class at register time, so presence in this array is itself the activation switch (Section 3.5) |
| Bootstrappers — Database | **Removed / disabled** |
| Bootstrappers — Queue | Enable in Phase 7 after job audit — but read Section 12.4 first; project-owned job middleware may be preferable |
| Bootstrappers — Cache | **Off** until Redis-tagged store is production default |
| Bootstrappers — Filesystem | **Off** until path inventory |
| Bootstrappers — Redis | **Off** until key-prefix plan |
| Features | None that assume multi-DB |
| `routes` | `false` until tenant asset routing is explicitly designed; module routes are unaffected |
| `migration_parameters` / `seeder_parameters` | Retain only as inert vendor-compatible config; never invoke tenant DB commands |
| `TenantCreated` listeners | **Empty** of Create/Migrate/Seed Database |
| `TenantDeleted` listeners | **No** DeleteDatabase |

### 5.5 Installation verification gate

Phase 1 cannot exit until all checks pass:

- `bootstrap/providers.php` registers `TenancyServiceProvider` exactly once.
- The only `tenants` table migration is the existing Tenant module migration.
- No `domains` migration or `database/migrations/tenant/` migration is executable.
- `DatabaseTenancyBootstrapper`, `CreateDatabase`, `MigrateDatabase`, `SeedDatabase`, and `DeleteDatabase` are absent from active configuration/listeners.
- `config('tenancy.tenant_model')` targets the existing module Tenant model and `id_generator` is `null`. *(Tenant-model repointing may land in Phase 2 per 5.3 item 7; if so, assert `id_generator === null` here and defer the model assertion to the Phase 2 gate.)*
- `config('tenancy.database.central_connection')` equals the existing shared `DB_CONNECTION` (`mysql` per `.env`).
- **`config('tenancy.bootstrappers') === []`** — asserted explicitly, because a non-empty array wires listeners at provider-register time regardless of any application feature flag.
- The application route list contains no generated `/` tenant demo route and **no `stancl.tenancy.asset` route** (`php artisan route:list --name=stancl` returns nothing) while `tenancy.routes=false`. This route *is present today* — its removal is a Phase 1 deliverable, not a no-op.
- `routes/tenant.php` does not exist, and `app/Providers/TenancyServiceProvider.php` contains neither `mapRoutes()` nor `makeTenancyMiddlewareHighestPriority()`.
- `composer validate --no-check-publish` passes (lock hash refreshed after the `--no-update` constraint edit).
- No database migration has been run as part of installing/publishing the package.

---

## 6. Tenant model integration

**Do not** replace or UUID-migrate `tenants`.

**Approach:** Keep `Modules\Tenant\App\Models\Tenant` and make it implement `Stancl\Tenancy\Contracts\Tenant` via **selective package concerns**. Prefer composition of concerns over extending `Stancl\Tenancy\Database\Models\Tenant` (avoids UUID / `data` JSON column / unexpected ForcedCentralConnection interactions with Translatable).

Preserve: table name, bigint PK, fillable, translations, ActiveScope, Filterable, factories, repositories, services, API resources, observers (`TenantObserver` code generation), relationships (`tenantAdmins`, `users`, `tenantBranches`, etc.).

| Concern | Use? |
|---|---|
| `GeneratesIds` | **No** (`id_generator` null) |
| `HasDataColumn` | **No** unless a later ADR requires JSON attrs |
| `HasDomains` | **Defer** (no domains table; optional later product phase) |
| `HasScopedValidationRules` | **Yes** (when validation migration starts) |
| `HasInternalKeys` | **No** — it maps internal keys to `tenancy_*` Eloquent attributes that this table does not contain. Implement `getInternal()` / `setInternal()` explicitly with a non-persisted internal map while database/domain features are disabled; add persistent columns only through a separately approved migration if a future feature needs them |
| `TenantRun` | **No** — implement `run()` explicitly with `try/finally` so the prior tenant/central context is restored even when the callback throws |
| Tenant key methods | Implement `getTenantKeyName(): string` as `getKeyName()` and `getTenantKey()` as `getKey()` |
| `InvalidatesResolverCache` | **No initially** — enable only if cached package resolvers are introduced |

### 6.1 `ActiveScope` × `tenancy()->find()` — highest-severity interaction

This is the most consequential finding of the review and was not covered by the original plan.

`Modules\Tenant\App\Models\Tenant` uses `HasActiveScope`, which registers `App\Scopes\ActiveScope` as a **global** scope. That scope is guard-conditional:

```php
// app/Scopes/ActiveScope.php
if (Auth::guard('admin-api')->check() || Auth::guard('tenant-api')->check()) {
    return; // no filter
}
$builder->where('is_active', 1);
```

`Stancl\Tenancy\Tenancy::find()` is a plain Eloquent query (`$this->model()->where($keyName, $id)->first()`), so **every global scope on the Tenant model applies to package tenant resolution**. Combined with `Tenancy::initialize()` throwing `TenantCouldNotBeIdentifiedById` when `find()` returns `null`, this produces three concrete defects:

| Context | `ActiveScope` behavior | Result for an **inactive** tenant |
|---|---|---|
| `tenant-api` (authenticated tenant admin) | scope skipped | `tenancy()->find()` **succeeds** → a deactivated tenant's admins can initialize tenancy and keep operating. **Fail-open on tenant suspension** — directly contradicts Section 7.3's "Auth + active tenant" |
| `admin-api` | scope skipped | Succeeds — correct and intended for platform admins |
| `vendor-api`, `user-api`, storefront/guest | `is_active = 1` enforced | Returns `null` → `TenantCouldNotBeIdentifiedById` thrown. Correct outcome, wrong mechanism: an uncaught package exception, not the project's 404 envelope |
| **Queue worker, Artisan, scheduler** | no guard authenticated → `is_active = 1` enforced | Returns `null` → **every queued job belonging to a deactivated tenant throws and lands in `failed_jobs`**. Deactivating one tenant silently poisons its backlog. See Section 12.4 |

Beyond resolution, the same scope sits on the `BelongsToTenant::tenant()` relation (`belongsTo(config('tenancy.tenant_model'))`), so `$order->tenant` returns `null` on public surfaces for an inactive tenant even though `orders.tenant_id` is a valid FK.

**Required design rules (binding on `TenantContext`):**

1. **Never pass a scalar to `tenancy()->initialize()`.** `TenantContext::initialize()` resolves the model itself and passes the instance, so `Tenancy::find()` is never reached on the request path.
2. **Resolve with the status scope explicitly disabled, then apply an explicit status policy:**

   ```php
   $tenant = Tenant::withoutActiveScope()->whereKey($tenantId)->first();

   if ($tenant === null || ! $this->statusPolicy->permits($surface, $tenant)) {
       throw new TenantNotResolvable(); // → uniform 404 envelope
   }

   tenancy()->initialize($tenant);
   ```

   `HasActiveScope::withoutActiveScope()` already exists on the model. The point is that tenant *activeness* becomes an explicit, surface-aware decision with one code path — never an implicit side effect of which guard happens to be authenticated.
3. **The status policy is a product decision, per surface.** Proposed default: `tenant-api` and `admin-api` may resolve an inactive tenant (so a suspended tenant's admins can still see billing/reactivation endpoints) **only** on a named allowlist of routes; every other surface, plus all queue and CLI work, requires `is_active = 1`. Confirm before Phase 3 — this is a behavior change relative to today, where `tenant-api` is unconditionally permitted.
4. **Never rely on `ActiveScope` for isolation or for suspension enforcement.** It is a presentation filter whose behavior varies by guard; suspension must be enforced by the policy in rule 3.

**Concrete contract implementation** (Phase 2; no schema change, no package concerns except `HasScopedValidationRules`):

```php
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Stancl\Tenancy\Database\Concerns\HasScopedValidationRules;

class Tenant extends Model implements TenantContract
{
    use Filterable, HasActiveScope, HasFactory, HasScopedValidationRules,
        TracksUserActionsTrait, Translatable, UploadFileTrait;

    /** Non-persisted: `tenants` has no `tenancy_*` columns and must not gain any. */
    protected array $internalKeys = [];

    public function getTenantKeyName(): string
    {
        return $this->getKeyName(); // 'id'
    }

    public function getTenantKey()
    {
        return $this->getKey(); // bigint
    }

    public function getInternal(string $key)
    {
        return $this->internalKeys[$key] ?? null;
    }

    public function setInternal(string $key, $value)
    {
        $this->internalKeys[$key] = $value;

        return $this;
    }

    /** Replaces the package's TenantRun trait, which lacks try/finally. */
    public function run(callable $callback)
    {
        $previous = tenancy()->tenant;

        tenancy()->initialize($this);

        try {
            return $callback($this);
        } finally {
            $previous ? tenancy()->initialize($previous) : tenancy()->end();
        }
    }
}
```

Phase 2 tests must assert: `getTenantKey()` returns an `int`; `run()` restores the previous tenant **when the callback throws**; `run()` ends tenancy when the previous context was central; and adding the contract changes no existing Tenant API response (the `internalKeys` property must not appear in `toArray()` — it is a plain `protected` property, not an attribute, so it will not, but assert it).

---

## 7. Tenant identification strategy

Primary strategy: **application-owned resolution followed by manual package initialization**. The resolver source varies by surface (authenticated claim, validated `X-Tenant-ID`, trusted provider mapping, or existing storefront subdomain code), but every successful path calls the same `TenantContext::initialize()` adapter. Do not mount a package identification middleware directly on all API routes: the stock request-data resolver resolves only the tenant key and cannot enforce tenant-admin, vendor, or customer membership.

### 7.1 Package identification method decision matrix

| Package method | Middleware | Decision for this migration | Reason / prerequisite |
|---|---|---|---|
| Domain | `InitializeTenancyByDomain` | **Deferred** | Requires `HasDomains` plus a `domains` table. Neither exists, and the generated string FK conflicts with bigint tenant IDs |
| Subdomain | `InitializeTenancyBySubdomain` | **Do not use in Phase 1–4** | Current storefront subdomain resolution maps to `tenants.code`, not package domain records; preserve it behind the unified application resolver |
| Domain or subdomain | `InitializeTenancyByDomainOrSubdomain` | **Deferred** | Same schema/`HasDomains` dependency; introduce only through a separate custom-domain feature and bigint-safe migration |
| Path | `InitializeTenancyByPath` | **Rejected for current APIs** | Would require `/{tenant}` route prefixes and break the established `api/{surface}/v1` contracts and Postman collections |
| Request data | `InitializeTenancyByRequestData` | **Supported input shape, not the primary membership middleware** | Its installed resolver calls `tenancy()->find($payload)` only; custom middleware must authenticate and validate membership before initialization |
| Manual | `tenancy()->initialize($tenant)` through `TenantContext` | **Selected** | Supports JWT claims, vendor workspaces, webhooks, queues, CLI, and current storefront rules without coupling domain modules to package globals |
| Custom resolver | Application `TenantResolverInterface` implementations | **Selected where needed** | Package explicitly permits custom resolvers; use them to encode actor membership and trusted-provider mappings |

### 7.2 Request-data hardening

Configure the package middleware statics defensively in the hardened `app/Providers/TenancyServiceProvider.php`, even though application middleware remains authoritative:

```php
use Stancl\Tenancy\Middleware\InitializeTenancyByRequestData;

InitializeTenancyByRequestData::$header = 'X-Tenant-ID';
InitializeTenancyByRequestData::$queryParameter = null;
```

Rules:

1. Accept tenant workspace selection only from `X-Tenant-ID` on header-driven routes; never fall back to the package's default `tenant` query parameter.
2. Require one positive base-10 integer compatible with the existing bigint tenant key. Reject arrays, signs, decimals, whitespace-padded values, and multiple conflicting header values.
3. Treat the header as a candidate identifier, not authorization. Resolve an active Tenant and then validate the authenticated actor's membership before initializing tenancy.
4. Ignore or reject body/query `tenant_id` as an authority. Existing endpoint-specific tenant filters for platform admins are separate, explicitly authorized inputs.
5. Configure `$onFail` for any package identification middleware that is deliberately mounted so missing, malformed, unknown, inactive, and unauthorized tenant selections converge on the project's indistinguishable 404 API envelope. Do not redirect API failures to a central domain.
6. Standardize documentation and clients on `X-Tenant-ID`; HTTP header names remain case-insensitive.

### 7.3 Surface resolution matrix

| Surface | Identify from | Membership / validation | Initialize stancl? |
|---|---|---|---|
| `tenant-api` | JWT `tenant_admins.tenant_id` | Auth + active tenant | Yes |
| `vendor-api` | `X-Tenant-ID` after `auth:vendor-api` | `tenant_vendors` status = approved for `(vendor_id, tenant_id)` | Yes (after vendor middleware) |
| `user-api` (authenticated) | JWT `users.tenant_id` | If header present, must equal claim or **404** | Yes |
| Storefront / guest public | Unified resolver: validated `X-Tenant-ID` → subdomain = `tenants.code` | Tenant exists + active | Yes |
| `admin-api` | None by default | ACL permission | **No** |
| Admin acting on one tenant | Explicit route/service `forTenant($id)` | Platform permission + audit | Manual init inside service only |
| Payment / webhook jobs | Trusted mapping on `payment_events` / provider refs | Quarantine null `tenant_id` | Manual init in job |
| Queued tenant jobs | Payload tenant id (QueueTenancyBootstrapper) | Fail if tenant missing/inactive when required | Yes + `end()` after |
| Scheduled global work | Iterate active tenants (preferred) or central unscoped with explicit predicates | — | Per-tenant `run()` |
| Artisan | `--tenant=` required for tenant commands | — | Manual |

**Header standard:** `X-Tenant-ID` (match `ResolveVendorTenantMiddleware`). Disable query-parameter tenant selection on mutating APIs.

**Never** accept `tenant_id` from JSON body as authority. Constitution Principle I.

### 7.4 Early-identification and constructor-DI policy

Official v3 documentation warns that route middleware can run after controller construction. This repository extensively constructor-injects Service interfaces, so replacing all constructor DI would violate established module layering and create unnecessary churn. Apply these rules instead:

1. **No tenant-sensitive constructor work:** controller, service, repository, policy, resource, and validator constructors may only assign dependencies. They must not query models, build and retain scoped Eloquent builders, read tenant cache/filesystem/config, call `tenant()`, or call `TenantContext::id()`.
2. **Resolve lazily after middleware:** all tenant-sensitive work begins inside controller actions, Form Request methods, service methods invoked by actions, or explicitly memoized methods first called after initialization.
3. **Audit repositories:** Prettus repository construction may instantiate a model, but no repository may execute or retain a query builder before `InitializeCurrentTenant`. Create builders inside repository methods after context initialization.
4. **Do not globally initialize auth-derived tenancy:** a global middleware runs before guard-specific route authentication and lacks vendor membership/route intent. Global request-data initialization could scope admin/central routes incorrectly or initialize an unapproved vendor workspace.
5. **Public storefront exception:** continue using the application storefront resolver. If future constructor-sensitive storefront dependencies require earlier context, introduce a dedicated early middleware only for a narrowly allowlisted storefront host/path set, followed by a route-intent guard; do not apply it globally.
6. **Route binding still requires priority:** `InitializeCurrentTenant` must execute before `SubstituteBindings`, Form Requests, permissions, and controller actions as specified in Section 9.2.

Phase 0 must inventory constructor bodies across `Modules/*/App/Http/Controllers`, Services, Repositories, policies, custom validators, and middleware. Any constructor with tenant-sensitive work is a blocking remediation before that module receives the global tenant scope.

---

## 8. Model classification matrix

### 8.1 Ownership legend

| Code | Meaning | Proposed stancl integration |
|---|---|---|
| ROOT | The tenant master row | Implement Tenant Contract |
| T | Direct primary, `tenant_id` NOT NULL | Fail-closed `BelongsToCurrentTenant` when module migrates |
| T? | Nullable `tenant_id` (platform OR tenant) | **Custom** scope — do **not** use package BelongsToTenant blindly |
| P→T | Secondary / child; no column; via parent | Prefer parent relations; selective `BelongsToPrimaryModel` |
| V | Vendor-global org (multi-tenant via pivot) | No BelongsToTenant; membership middleware |
| PIVOT | Link involving tenants/vendors | Membership / authz checks |
| G | Platform/global reference | Never tenant-scoped |
| FIN | Financial / audit immutability | T + forbid `tenant_id` mutation + hard tests |

### 8.2 Risk legend

| Risk | Meaning |
|---|---|
| Low | Clear NOT NULL primary; good BelongsToTenant fit |
| Med | Secondary / translation / pivot path |
| High | Dual-scope, nullable hybrid, global jobs, financial |
| Ambiguous | Needs product confirmation before backfill |

### 8.3 Complete table inventory (migration-derived)

Source: `modules_statuses.json` (50 modules) + all `Schema::create` under `Modules/*/Database/migrations` and root `database/migrations`. Notes reflect final column state after same-module alters.

| Module | Table | tenant_id | Ownership | Risk | BelongsToTenant? | Notes |
|---|---|---|---|---|---|---|
| Admin | admins | no | G | Low | No | Platform |
| Admin | roles | no | G | Low | No | |
| Admin | role_translations | no | P→T(G) | Low | No | Parent = roles |
| Admin | admin_o_t_ps | no | P→T(G) | Low | No | |
| Core | core_configs | no | G | Low | No | |
| Core | tags | no | G | Low | No | |
| Core | colors | no | G | Low | No | |
| Core | color_translations | no | P→T(G) | Low | No | |
| Core | working_hours | no | G | Med | No | Polymorphic workable |
| Core | working_hour_slots | no | P→T(G) | Low | No | |
| Core | upload_sessions | nullable | T? | High | No | Platform or tenant |
| Core | import_jobs | NOT NULL | T | Med | Yes | |
| Core | import_row_errors | NOT NULL | T | Med | Yes | |
| Core | export_jobs | NOT NULL | T | Med | Yes | |
| User | users | NOT NULL | T | Med | Yes | Single home tenant (confirmed) |
| User | o_t_ps | no | P→T | Med | No | Via user |
| User | fcm_tokens | no | P→T | Med | No | |
| User | user_auth_providers | no | P→T | Med | No | |
| User | user_addresses | NOT NULL | T | Low | Yes | |
| Tenant | tenants | n/a | ROOT | High | No | Stancl Tenant Contract |
| Tenant | tenant_translations | NOT NULL* | P→T / T | Med | Review | Tied to tenant root; treat carefully |
| Tenant | tenant_settings | NOT NULL | T | Low | Yes | |
| Tenant | tenant_branches | NOT NULL | T | Low | Yes | |
| Tenant | tenant_branch_translations | no | P→T | Med | No | |
| Tenant | branch_addresses | NOT NULL | T | Low | Yes | |
| Tenant | branch_vendor_access | NOT NULL | PIVOT | High | No | Dual vendor+tenant |
| Area | countries (+ translations) | no | G | Low | No | |
| Area | states (+ translations) | no | G | Low | No | |
| Area | cities (+ translations) | no | G | Low | No | |
| Notification | notification_topics | no | G | Low | No | |
| Notification | system_notifications (+ tr) | no | G | Med | No | |
| Notification | notification_subscriptions | no | G | Med | No | |
| Notification | system_notification_users | no | PIVOT | Med | No | |
| Notification | admin_fcm_tokens | no | G | Low | No | |
| Auth | — | — | — | — | — | No models/tables |
| AuditLog | audit_logs | nullable | T? | High | No | Platform actors may be null |
| Banner | banners | NOT NULL | T | Low | Yes | Pilot-adjacent |
| Banner | banner_translations | no | P→T | Med | No | |
| Brand | brands | NOT NULL | T | Low | Yes | |
| Brand | brand_translations | no | P→T | Med | No | |
| Cart | carts | NOT NULL | T | Med | Yes | Global ExpireCartsJob risk |
| Cart | cart_items | NOT NULL | T | Med | Yes | |
| Category | categories | NOT NULL | T | Med | Yes | Vendor MW gap |
| Category | category_translations | no | P→T | Med | No | |
| Commission | commission_rules | NOT NULL | T+FIN | High | Yes | |
| Commission | order_item_commissions | NOT NULL | T+FIN | High | Yes | |
| Commission | commission_adjustments | NOT NULL | T+FIN | High | Yes | |
| ContactMessage | contact_messages | NOT NULL | T | Low | Yes | |
| ContactMessage | contact_message_replies | no | P→T | Med | No | |
| Coupon | coupons | NOT NULL | T | Med | Yes | Raw DB pivot updates |
| Coupon | coupon_translations | no | P→T | Med | No | |
| Coupon | coupon_products | no | PIVOT | Med | No | Via coupon |
| Coupon | coupon_categories | no | PIVOT | Med | No | |
| Coupon | coupon_redemptions | NOT NULL | T | Med | Yes | |
| Dashboard | dashboard_widget_snapshots | nullable | T? | High | No | Multi-actor matrix |
| Faqs | faq_categories | NOT NULL | T | Low | Yes | **PILOT** |
| Faqs | faq_category_translations | no | P→T | Med | No | |
| Faqs | faqs | NOT NULL | T | Low | Yes | **PILOT** |
| Faqs | faq_translations | no | P→T | Med | No | |
| FlashSale | flash_sales | NOT NULL | T | High | Yes | Global activate/end jobs |
| FlashSale | flash_sale_translations | no | P→T | Med | No | |
| FlashSale | flash_sale_products | NOT NULL | T | Med | Yes | |
| GiftCard | gift_cards | NOT NULL | T+FIN | High | Yes | |
| GiftCard | gift_card_transactions | NOT NULL | T+FIN | High | Yes | |
| GiftCard | order_gift_card_redemptions | nullable | T? | Ambiguous | After backfill Yes | Prefer backfill → NOT NULL |
| GiftCard | gift_card_reservations | NOT NULL | T+FIN | High | Yes | |
| GiftCard | gift_card_policies | NOT NULL | T | Med | Yes | |
| GiftCard | cart_gift_card_applications | NOT NULL | T | Med | Yes | |
| Inventory | inventory_locations | NOT NULL | T | Med | Yes | |
| Inventory | inventory_location_translations | no | P→T | Med | No | |
| Inventory | inventory_balances | NOT NULL | T | High | Yes | |
| Inventory | inventory_reservations | NOT NULL | T | High | Yes | Global release job |
| Inventory | inventory_movements | NOT NULL | T | High | Yes | |
| Inventory | inventory_adjustments | NOT NULL | T | Med | Yes | |
| Inventory | inventory_adjustment_items | no | P→T | Med | No | |
| Loyalty | loyalty_programs (+ most child tables) | NOT NULL | T+FIN | High | Yes | See inventory for full list |
| Loyalty | loyalty_program_translations | no | P→T | Med | No | |
| Loyalty | loyalty_tiers | nullable | T? | Ambiguous | Review | Added nullable later |
| Order | orders | NOT NULL | T+FIN | High | Yes | |
| Order | order_items | NOT NULL | T+FIN | High | Yes | |
| Order | order_addresses | NOT NULL | T | Med | Yes | |
| Order | order_status_history | NOT NULL | T | Med | Yes | |
| Order | order_notes | NOT NULL | T | Med | Yes | |
| OrderReturn | return_requests | NOT NULL | T+FIN | High | Yes | |
| OrderReturn | return_items | no | P→T | Med | No | |
| OrderReturn | return_shipments | no | P→T | Med | No | |
| OrderReturn | return_status_history | NOT NULL | T | Med | Yes | |
| Payment | payment_gateways | NOT NULL | T | Med | Yes | |
| Payment | payment_intents | NOT NULL | T+FIN | High | Yes | |
| Payment | payments | NOT NULL | T+FIN | High | Yes | |
| Payment | payment_events | nullable | T? | High | No | Orphan quarantine |
| Pricing | product_prices | NOT NULL | T | Med | Yes | |
| PriceList | user_groups | NOT NULL | T | Med | Yes | |
| PriceList | user_group_members | no | PIVOT | Med | No | |
| PriceList | price_lists | NOT NULL | T | Med | Yes | |
| PriceList | price_list_items | no | P→T | Med | No | |
| Product | attribute_groups / attributes | NOT NULL | T | Med | Yes | |
| Product | products / product_variants | NOT NULL | T | High | Yes | |
| Product | *_translations / images / pivots | no | P→T / PIVOT | Med | No | |
| Promotion | promotions, rules, rewards, redemptions | NOT NULL | T | Med | Yes | |
| RecommendationEngine | relations, exclusions, rankings, metrics | NOT NULL | T | High | Yes | Heavy `DB::table` jobs |
| Refund | refunds, events, history | NOT NULL | T+FIN | High | Yes | |
| Refund | refund_items | no | P→T | Med | No | |
| Review | reviews, responses, questions, summaries | NOT NULL | T | Med | Yes | |
| Review | images, votes, answers | no | P→T | Med | No | |
| Search | search_query_logs | NOT NULL | T | Low | Yes | |
| Seo | seo_redirects, seo_meta_overrides | NOT NULL | T | Low | Yes | |
| Settings | platform_settings | no | G | Low | No | |
| Settings | feature_flags | nullable | T? | Critical | No | NULL = platform default |
| Shipping | zones, methods, rates, shipments, events | NOT NULL (primaries) | T | Med–High | Yes on primaries | Regions/translations P→T |
| ShippingProvider | shipping_providers | no | G | Low | No | Global catalog |
| ShippingProvider | tenant_shipping_providers, quotes, labels | NOT NULL | T | Med | Yes | |
| SettlementPayout | settlements, lines, payouts, events, settings | NOT NULL | T+FIN / PIVOT | High | Yes on money tables | Settings = pivot-ish |
| Storefront | storefront_settings | NOT NULL | T | Low | Yes | |
| SupportTicket | tickets, messages, attachments, links | nullable | T? | High | No | Platform vs tenant |
| Tax | taxes | NOT NULL | T | Med | Yes | Vendor MW gap; unique validation |
| Tax | tax_translations | no | P→T | Med | No | |
| Vendor | vendors | no | V | High | No | Global org |
| Vendor | vendor_translations / documents | no | V | Med | No | |
| Vendor | tenant_vendors | NOT NULL | PIVOT | High | No | Approval gate |
| Vendor | vendor_payout_accounts | NOT NULL | T / V | High | Custom | Dual semantics |
| Vendor | vendor_addresses | nullable | T? | Ambiguous | Custom | HQ vs tenant address |
| VendorAdmin | vendor_admins, roles, invites, profiles, otps, fcm, addresses | no | V | High | No | Vendor-scoped actors |
| Wallet | all wallet_* / order_wallet_* tables | NOT NULL | T+FIN | High | Yes | Optional-null jobs |
| Webhook | tenant_webhooks, deliveries, attempts | NOT NULL | T | High | Yes | Cross-tenant retry job |
| Wishlist | wishlists, wishlist_items | NOT NULL | T | Med | Yes | Header/query drift |
| Cms | cms_pages, navigation_menus, content_blocks | NOT NULL | T | Med | Yes | StampsTenantContext |
| Cms | translations / media / menu_items | no | P→T | Med | No | |
| Currency | currencies (+ translations) | no | G | Low | No | |
| BaseModule | — | — | — | — | — | No models/tables |
| TenantAdmin | tenant_admins, tenant_roles, tenant_admin_addresses | NOT NULL | T | Med | Yes | Roles: final NOT NULL |
| TenantAdmin | profiles, otps, fcm, role_translations | no | P→T | Med | No | |
| Reports | commerce_report_snapshots | nullable | T? | Med | Custom | |
| (root) | cache, cache_locks, jobs, job_batches, failed_jobs, sessions, notifications | no | G | Med | No | Framework |

\*Verify `tenant_translations.tenant_id` column vs FK-to-tenants-only naming during implement — treat as tenant-root related data, never package-scoped as “current tenant owns another tenant.”

### 8.4 Loyalty primary tables (all T / FIN unless noted)

`loyalty_programs`, `loyalty_program_versions`, `loyalty_tier_translations`, `loyalty_accounts`, `loyalty_transactions`, `loyalty_point_lots`, `loyalty_redemption_reservations`, `loyalty_reservation_allocations`, `order_loyalty_redemptions`, `order_loyalty_redemption_allocations`, `loyalty_tier_histories`, `loyalty_adjustment_requests`, `loyalty_exports`, `loyalty_risk_alerts`, `loyalty_audit_events`, `loyalty_notification_deliveries` — **tenant_id NOT NULL**, BelongsToTenant yes when module migrates. `loyalty_tiers` nullable — remediation before trait.

---

## 9. Route / guard / middleware matrix

### 9.1 Surface prefixes (module RouteServiceProviders)

| Method | Prefix | Typical file |
|---|---|---|
| Admin | `api/admin` | `routes/admin-api.php` |
| Tenant | `api/tenant` | `routes/tenant-api.php` |
| Vendor | `api/vendor` | `routes/vendor-api.php` |
| User | `api/user` | `routes/user-api.php` / `routes/api.php` |
| Web | (seo/sitemap etc.) | `routes/web.php` |

### 9.2 Middleware order (tenant/vendor/user/storefront)

Required execution order:

1. `SetApiLanguage` and `SetTimezone` from the `api` group.
2. `auth:{guard}` (omit only for genuinely public storefront routes).
3. Membership/workspace resolution (`ResolveVendorTenantMiddleware` for vendors; claim/header reconciliation for users; storefront resolver for guests).
4. **`InitializeCurrentTenant`** → application `TenantContext` → `tenancy()->initialize($tenant)`.
5. `Illuminate\Routing\Middleware\SubstituteBindings` and any tenant-keyed rate limiter.
6. Permission middleware: `permission` / `tenantPermission` / `vendorPermission`.
7. Form Request validation and controller execution.
8. Guaranteed tenancy teardown in response/exception termination handling.

The generated provider's `makeTenancyMiddlewareHighestPriority()` prepends the package identification middleware **above `Authenticate`**, which inverts steps 2–4 above. Delete it (Section 5.3 item 5) and declare priority explicitly in `bootstrap/app.php`.

`bootstrap/app.php` currently declares **no** `priority()` array, so Laravel 12's default ordering applies and `ResolveVendorTenantMiddleware` / `CheckPermission` run in route-array order. Introducing a custom priority array re-sorts **every listed class**, so it must be written as Laravel's default with the project classes inserted — not as a short list:

```php
$middleware->priority([
    \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Auth\Middleware\EnsureSessionIsNotExpired::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \Illuminate\Routing\Middleware\ThrottleRequests::class,
    \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
    \Illuminate\Auth\Middleware\Authenticate::class,          // step 2
    ResolveVendorTenantMiddleware::class,                     // step 3
    InitializeCurrentTenant::class,                           // step 4  ← inserted here
    \Illuminate\Routing\Middleware\SubstituteBindings::class, // step 5
    \Illuminate\Auth\Middleware\Authorize::class,
    CheckPermission::class,                                   // step 6
    TenantCheckPermission::class,
    VendorCheckPermission::class,
    \Illuminate\Auth\Middleware\AuthenticateSession::class,
]);
```

Verify the exact default array against the installed framework at implementation time (`Illuminate\Foundation\Http\Kernel::$middlewarePriority` in the locked v12.58.0) rather than copying this snippet blind — Laravel adjusts it between minor releases, and a stale copy silently drops classes out of the priority sort.

Two follow-ups this creates:

- Pinning `CheckPermission` / `TenantCheckPermission` / `VendorCheckPermission` into the priority list changes their ordering relative to any *other* unlisted middleware on existing routes. Phase 3 must run the full existing suite with the priority array added and the tenancy flag still off, as an isolated commit, so any ordering regression is attributable.
- If step 4 fails, return **404** before bindings or tenant-owned validation queries execute. Because `SubstituteBindings` now provably runs after `InitializeCurrentTenant`, route-model binding inherits `TenantScope` — which is what makes the "cross-tenant binding returns 404" test (Section 16.1 item 2) meaningful rather than incidental.

### 9.3 Per-guard matrix

| Guard | Identify MW | Auth | Membership | Tenancy init | Central domain | RMB | Missing tenant |
|---|---|---|---|---|---|---|---|
| admin-api | none | `auth:admin-api` | `permission:*` | **No** (default) | Yes | Unscoped / explicit | N/A — use admin services |
| tenant-api | claim | `auth:tenant-api` | `tenantPermission:*` + claim tenant | Yes | No for tenant data | Scoped → 404 cross-tenant | 401/404 fail closed |
| vendor-api | `X-Tenant-ID` | `auth:vendor-api` | approved `tenant_vendors` + `vendorPermission:*` | Yes after vendor MW | No | Dual-scoped | 404 |
| user-api | claim (+ optional header match) | `auth:user-api` (when required) | home tenant only | Yes | Partial storefront | Scoped | 404 |
| Public storefront | unified resolver | optional | active tenant | Yes | Depends on host | Scoped | 404 |
| Webhooks (HTTP) | provider signature + mapping | n/a or shared secret | trusted mapping | Manual in handler | Usually central URL | Via payment/event tenant | Quarantine |

### 9.4 Authz notes

- Authentication ≠ tenant authorization.
- Vendor: always `vendor_id` **and** current tenant workspace.
- Permission cache keys (if any) must include tenant (and vendor when relevant).
- Token reuse under another tenant: user claim mismatch / vendor unapproved → 404; do not silently re-scope.
- Impersonation: if introduced later, must initialize TenantContext explicitly and audit.

---

## 10. Many-to-many and dual-scope design

Do **not** invent a polymorphic tenant pivot as a universal pattern.

| Relationship | Storage | Isolation approach |
|---|---|---|
| Tenant ↔ Vendor | `tenant_vendors` | Membership middleware + status enum; not BelongsToTenant on Vendor |
| Vendor ↔ VendorAdmin | `vendor_admins.vendor_id` | Vendor scope from JWT |
| Tenant ↔ VendorAdmin | via vendor + pivot | `ResolveVendorTenantMiddleware` |
| Tenant ↔ User | `users.tenant_id` FK | Primary BelongsToTenant on User; **no M2M** |
| Branch ↔ Vendor | `branch_vendor_access` | Pivot checks + tenant_id on row |

Four questions every request must answer:

1. **Ownership** — Which tenant owns the row?
2. **Actor membership** — May this actor operate in current tenant?
3. **Vendor scope** — May this actor operate for this vendor in that tenant?
4. **Shared/global** — Is the row intentionally unscoped?

---

## 11. Query and validation strategy

### 11.1 Scope migration

| Existing mechanism | Action |
|---|---|
| Manual `where('tenant_id')` in repositories | Keep until BelongsToTenant proven per module; then remove redundancy carefully |
| `TenantScopedRepository` (Wallet/GiftCard/Loyalty) | Keep as dual-path; eventually wrap TenantContext |
| `ResolvesTenantContext` | Delegate to TenantContext |
| `ActiveScope` | Unrelated — keep |
| Two tenant scopes at once | **Forbidden** — one canonical context |

### 11.2 Bypass paths to audit (samples found)

- RecommendationEngine jobs: heavy `DB::table` (must keep captured `$tenantId` predicates)
- CouponRepository / CouponPriceResolver raw updates
- CommissionRuleService on `tenant_vendors`
- Cms slug validation traits
- PriceListResolver on `user_group_members`
- ReviewRepository purchase proof via `order_items`
- Inventory Vendor controllers counting variants
- Wallet liability snapshot aggregations

### 11.3 Validation

Prefer `$tenant->unique('table', 'column')` / `$tenant->exists(...)` via `HasScopedValidationRules` once TenantContext active.

Known offenders to fix when modules migrate: Tax code unique; User email/phone/username unique; Wishlist/Pricing/Inventory `exists:product_variants`; RecEng product exists; Faqs reorder exists; unscoped Admin Tax unique.

---

## 12. Queues, events, scheduler, CLI

### 12.1 Standard patterns

| Pattern | Rule |
|---|---|
| One-tenant job | Dispatch inside `TenantContext::run($tenant, ...)` so `QueueTenancyBootstrapper` writes `tenant_id` into the queue payload; retain an explicit tenant ID in the job DTO for authorization/audit; restore and clear context around handling; include tenant in unique/lock keys |
| Central platform job | Never initializes tenancy; only global tables |
| Fan-out job | Scheduler loads active tenant ids; dispatches one job per tenant (preferred over null-means-all) |
| Webhook job | Resolve tenant from trusted DB mapping; skip/quarantine null |
| Import/export | Always require tenant_id in constructor |
| afterCommit | Use when dispatching from DB transactions writing tenant data |

Prevent worker leakage: sequential-job tests with tenant A then B; Octane request teardown.

`QueueTenancyBootstrapper` does **not** infer tenancy from a job constructor property. Its payload hook copies the current package tenant only when the job is dispatched while tenancy is initialized, except on queue connections marked `central`. Therefore, every existing per-tenant dispatch site must be classified and either wrapped in `TenantContext::run()` or given explicit project-owned queue middleware before the bootstrapper is enabled. Central jobs must be dispatched without initialized tenancy and use a queue connection/configuration intentionally marked central where appropriate.

### 12.2 Complete job classification (50)

| Class | Module | tenantId ctor | Pattern |
|---|---|---|---|
| ImportAdminsJob | Admin | no | platform |
| PersistAuditLogJob | AuditLog | no | platform |
| PurgeAuditLogsJob | AuditLog | no | global-sweep |
| SendOtpCodeJob | Auth | no | platform |
| ExpireCartsJob | Cart | no | global-sweep → rewrite fan-out |
| ExportVendorStatementJob | Commission | yes | per-tenant |
| ActivateScheduledFlashSalesJob | FlashSale | no | global-sweep → rewrite |
| EndExpiredFlashSalesJob | FlashSale | no | global-sweep → rewrite |
| DeliverGiftCardJob | GiftCard | yes | per-tenant |
| ExpireGiftCardReservationsJob | GiftCard | optional | optional-all → prefer fan-out |
| ExpireGiftCardsJob | GiftCard | optional | optional-all |
| ExportGiftCardsJob | GiftCard | yes | per-tenant |
| ReconcileGiftCardsJob | GiftCard | yes | per-tenant (good) |
| ReleaseExpiredReservationsJob | Inventory | no | global-sweep → rewrite |
| ExpireLoyaltyPointsJob | Loyalty | optional | optional-all |
| ExpireLoyaltyReservationsJob | Loyalty | optional | optional-all |
| GenerateLoyaltyExportJob | Loyalty | yes | per-tenant |
| NotifyExpiringPointsJob | Loyalty | optional | optional-all |
| RecalculateLoyaltyTiersJob | Loyalty | optional | optional-all |
| ReconcileLoyaltyBalancesJob | Loyalty | optional | optional-all (often loops) |
| SendNotificationJob | Notification | no | platform |
| ProcessPaymentWebhookJob | Payment | no | webhook |
| RetryFailedPaymentWebhooksJob | Payment | no | webhook |
| ImportProductsJob | Product | yes | per-tenant |
| BestsellersJob | RecommendationEngine | yes | per-tenant |
| FrequentlyBoughtTogetherJob | RecommendationEngine | yes | per-tenant |
| RecordRecommendationImpressionJob | RecommendationEngine | yes | per-tenant |
| RelatedProductsJob | RecommendationEngine | yes | per-tenant |
| TrendingJob | RecommendationEngine | yes | per-tenant |
| CleanOldReportSnapshotsJob | Reports | no | global-sweep |
| ExportReportJob | Reports | optional | optional-all |
| GenerateReportsSnapshotsJob | Reports | no | fan-out inside (good) |
| SendReviewRequestJob | Review | no | per-tenant via order |
| LogSearchQueryJob | Search | yes | per-tenant |
| GenerateSitemapJob | Seo | optional | optional-all / fan-out (good) |
| DiscoverDueSettlementPeriodsJob | SettlementPayout | no | global-sweep fan-out |
| ExportSettlementStatementJob | SettlementPayout | yes | per-tenant |
| GenerateSettlementJob | SettlementPayout | yes | per-tenant |
| ImportTenantBranchesJob | Tenant | no | platform |
| ImportTenantsJob | Tenant | no | platform |
| ImportTenantAdminsJob | TenantAdmin | optional | optional-all |
| ImportUsersJob | User | optional | optional-all |
| ImportVendorsJob | Vendor | no | platform |
| ImportVendorAdminsJob | VendorAdmin | no | platform |
| ExpireWalletHoldsJob | Wallet | optional | optional-all |
| GenerateWalletExportJob | Wallet | yes | per-tenant |
| GenerateWalletLiabilitySnapshotJob | Wallet | optional | optional-all / loop |
| ReconcileWalletAccountsJob | Wallet | optional | optional-all / loop |
| DeliverWebhookJob | Webhook | no | webhook |
| RetryFailedWebhookDeliveriesJob | Webhook | no | webhook / global-sweep |

No tenancy queue middleware exists today (`DeliverWebhookJob` only uses `WithoutOverlapping`).

### 12.3 Schedulers registered in module ServiceProviders

FlashSale, Inventory, Cart, Loyalty, Wallet, GiftCard, Webhook, Seo, Reports, AuditLog, Payment retry — see providers. Prefer converting null/global schedules to **per-tenant dispatch**.

### 12.4 `QueueTenancyBootstrapper` — verified constraints and the central-connection mechanism

Three source-level facts change the Phase 7 decision.

**(a) It re-resolves tenants through `Tenancy::find()`, on a surface with no authenticated guard.**

```php
// Bootstrappers/QueueTenancyBootstrapper.php
protected static function initializeTenancyForQueue($tenantId)
{
    if (! $tenantId) { /* end tenancy */ return; }
    tenancy()->initialize(tenancy()->find($tenantId));
}
```

A queue worker authenticates no guard, so `ActiveScope` applies its `is_active = 1` filter (Section 6.1). Deactivating a tenant therefore makes **every already-queued job for that tenant** resolve to `null` → `TenantCouldNotBeIdentifiedById` → `failed_jobs`, including financial work (settlement generation, refund events, wallet reconciliation) that must not be silently dropped. There is no configuration hook to intercept this — the call is `static` and internal.

Two viable responses; pick one before Phase 7:

| Option | Mechanism | Trade-off |
|---|---|---|
| **A — project-owned job middleware (recommended)** | Do not list `QueueTenancyBootstrapper` at all. Every tenant-aware job carries an explicit `tenantId` in its DTO (already true for ~15 jobs) and declares `public function middleware(): array { return [new InitializeTenancyForJob]; }`, which resolves via `TenantContext` (status-policy aware, `try`/`finally`, uniform failure handling) | More code; must be added per job class, and a job that forgets it is silently central. Mitigate with a test that asserts every job whose constructor takes `$tenantId` declares the middleware |
| **B — package bootstrapper + status carve-out** | Enable the bootstrapper and accept `Tenancy::find()`, having first removed `HasActiveScope` from the Tenant model and replaced it with explicit `->active()` calls at the (few) read sites that need it | Less per-job code and automatic payload stamping, but it changes Tenant read behavior across every existing admin/tenant endpoint — a much wider blast radius than it first appears |

Option A also sidesteps fact (b) below. The original plan's Phase 7 assumed B without noting the cost; make this an explicit decision point.

**(b) Listing the class in config activates it, independent of any feature flag.** `__constructStatic()` is invoked from the *vendor* provider's `register()` for every entry in `config('tenancy.bootstrappers')`. So the four queue event listeners attach at boot even if tenancy is never initialized. `TENANCY_PACKAGE_ENABLED` in application code cannot gate this; only the config array can.

**(c) The `central` connection flag is the supported escape hatch for platform jobs.**

```php
// QueueTenancyBootstrapper::getPayload()
if ($this->config["queue.connections.$connection.central"]) {
    return [];
}
```

Concretely, if Option B is chosen: add a sibling connection to `config/queue.php` and dispatch platform jobs onto it.

```php
'connections' => [
    'database' => [ /* existing */ ],
    'central'  => [ /* identical to 'database' */ 'central' => true ],
],
```

Then `ImportAdminsJob`, `PersistAuditLogJob`, `SendOtpCodeJob`, `ImportTenantsJob`, `ImportVendorsJob`, `ImportVendorAdminsJob`, `SendNotificationJob` and the webhook retry sweeps get `->onConnection('central')`. Note this is a *connection*, not a *queue name* — it is orthogonal to the existing `critical` / `default` / `exports` / `imports` / `maintenance` queue names, which stay as they are.

**(d) `Queue::fake()` silently disables tenant payload stamping.** `setUpPayloadGenerator()` short-circuits on `QueueFake`, so a leakage test written with `Queue::fake()` asserts nothing about tenancy and will pass regardless. Section 16.1 items 9–10 must run against the `sync` or `database` connection.

**(e) `.env` currently sets `QUEUE_CONNECTION=database`** and `bootstrap/app.php` schedules `queue:work --sleep=3 --tries=3` every minute with `withoutOverlapping()`. That is a single long-lived worker process: tenant context leakage between consecutive jobs is a *live* risk profile, not a theoretical one, and makes the sequential A-then-B leakage test (item 10) the single highest-value test in Phase 7.

---

## 13. Cache, Redis, filesystem, sessions

| Bootstrapper | Phase | Enable? | Prerequisite |
|---|---|---|---|
| DatabaseTenancyBootstrapper | — | **Never** | Single shared DB |
| QueueTenancyBootstrapper | 7 | Yes | Job classification + fan-out rewrites |
| CacheTenancyBootstrapper | 7+ | Only with Redis tags | Move `CACHE_STORE` off `database` |
| FilesystemTenancyBootstrapper | 7+ | After inventory | Map `UploadFileTrait`, S3 disks, export temp paths |
| RedisTenancyBootstrapper | 7+ | Optional | Prefix plan; phpredis present |

Until bootstrappers enable: keep existing key conventions; ensure new keys include `tenant:{id}:` where hand-built.

Sessions: JWT-dominant; do not switch to domain/subdomain session tenancy in Phase 1–4. Do **not** mount `Stancl\Tenancy\Middleware\ScopeSessions` or `PreventAccessFromCentralDomains` — both assume domain identification, which is deferred (Section 7.1). `CheckTenantForMaintenanceMode` depends on the `MaintenanceMode` concern and a `data` column: also rejected.

### 13.1 Octane state leakage — concrete mitigation

`Stancl\Tenancy\Tenancy` is registered as a **container singleton** by the vendor provider and holds mutable `public $tenant` / `public $initialized`. Under Octane, workers persist the container between requests, so a request that fails to call `end()` leaves the next request on that worker initialized to the previous tenant — a cross-tenant read with no attacker involvement.

`config/octane.php` currently has an **empty `flush` array**. Required before any Octane deployment with tenancy enabled:

```php
'flush' => [
    Stancl\Tenancy\Tenancy::class,
],
```

Flushing alone is necessary but not sufficient — it resets the binding, but bootstrapper `revert()` side effects (cache prefixes, filesystem roots) only run via the `TenancyEnded` event. So also register a terminating step that calls `TenantContext::end()` unconditionally, including on the exception path, and add an Octane-mode test asserting that a request for tenant A followed by a request for tenant B on the same worker sees no A state.

> **CONFIRMED 2026-08-08 — Octane is in production today.** This section is therefore *not* contingency documentation; it is the rollout's **primary production risk**. The earlier guidance in this section ("treat Octane + tenancy as unsupported and keep the flag off in any Octane environment") was written against an assumed non-Octane deployment and is superseded: the flag cannot simply be left off, because production *is* the Octane environment. The same-worker A→B isolation test becomes a hard, non-waivable gate on production enablement rather than a nice-to-have. Tracked as REQ-077-017a/b/c and REQ-077-040a in `specs/077-stancl-tenancy-adoption/spec.md`.

---

## 14. Database / data integrity plan

### 14.1 Principles

- No destructive cleanup automation.
- No package tenant DB migrations.
- Prefer: inventory → dry-run backfill → apply chunked → verify → tighten constraints.
- Production: advisory locks / maintenance windows for unique index changes.

### 14.2 Priority remediation candidates

| Item | Action |
|---|---|
| `order_gift_card_redemptions.tenant_id` nullable | Backfill from order → NOT NULL |
| `loyalty_tiers.tenant_id` nullable | Confirm intent → backfill or keep T? |
| `payment_events.tenant_id` nullable | Keep quarantine semantics |
| `feature_flags` NULL = platform | Keep; never BelongsToTenant |
| Support tickets / audit logs nullable | Keep hybrid |
| Tax / User / slug uniques without tenant | Add `(tenant_id, …)` where product requires |
| Composite indexes `(tenant_id, …)` | Add for hot filters missing them |
| Cross-tenant FK inconsistencies | Report-only first |

### 14.3 Backfill command requirements

- `--dry-run`, `--report`, chunk size, resume cursor, checksum/count comparison, no delete.
- Rollback = restore from backup / reverse migration of constraint only (data backfill compensation documented).

### 14.4 Unique indexes (package guidance)

Primary models: `unique(['tenant_id', 'slug'])` (or code/sku). Secondary: unique among parent keys, not global slug alone.

---

## 15. Platform admin / central context

**Never** treat uninitialized tenancy as authorization.

Patterns:

- List/filter across tenants: `withoutTenancy()` / unscoped models that are intentionally central, with `permission:*` and optional `tenantId` filter.
- Act as one tenant: `CentralTenantService::forTenant($id, fn () => …)` initializes and ends context; writes audit log.
- Support / reconciliation: same, plus reason field where appropriate.
- Impersonation: out of scope unless already present; if added, must set TenantContext explicitly.

---

## 16. Testing strategy

### 16.1 Minimum isolation matrix

1. Tenant A cannot read/update/delete tenant B records  
2. Route-model binding returns 404 cross-tenant  
3. Tenant-scoped `unique` / `exists` validation  
4. Vendor belongs to vendor but not requested tenant → 404  
5. Vendor belongs to tenant but wrong vendor resource → 404  
6. User token + mismatched `X-Tenant-ID` → 404  
7. Missing tenant context on tenant routes → fail closed  
8. Admin explicit cross-tenant access works with permission  
9. Job restores and clears tenant context  
10. Sequential queue jobs for tenants A then B do not leak  
11. Cache/Redis/filesystem isolation (when enabled)  
12. Imports/exports remain tenant-scoped  
13. Raw-query paths contain tenant predicates  
14. `tenant_vendors` membership enforced  
15. Services stamp `tenant_id` only when valid  
16. Factories/seeders create correct relationships  
17. Commands require `--tenant` or are documented central  
18. Webhooks resolve from trusted mappings  
19. Financial modules cannot cross tenants  
20. Faqs pilot covers all four guards where routes exist  
21. `X-Tenant-ID` succeeds only for a valid positive bigint tenant key on routes that permit header selection
22. The `tenant` and `tenant_id` query parameters cannot initialize or switch tenancy
23. Unknown, inactive, malformed, missing, and unauthorized header selections return the same 404 envelope
24. A valid vendor header without an approved `(vendor_id, tenant_id)` pivot cannot initialize usable tenancy
25. Controller/service/repository constructors perform no tenant query, cache, filesystem, binding, or context read before route middleware
26. Route action dependencies and model bindings observe initialized tenant A/B contexts and never the prior central/request context
27. An **inactive** tenant cannot initialize tenancy on any surface outside the agreed allowlist — explicitly including `tenant-api`, where today's guard-conditional `ActiveScope` would otherwise permit it (Section 6.1)
28. `TenantContext::initialize()` is never reached with a scalar id, and `Tenancy::find()` appears nowhere on the request path (static assertion / architecture test)
29. `Tenant::run()` restores the previous tenant when the callback **throws**, and ends tenancy when the previous context was central
30. `tenancy()->runForMultiple(null, …)` is unreachable from application code (architecture test) — the null form iterates every tenant via `cursor()`
31. Queue-isolation tests run on `sync` or `database`, never `Queue::fake()`, which disables tenant payload stamping outright
32. A tenant deactivated **while jobs are queued** does not silently poison its backlog — the chosen Section 12.4 option is exercised end to end
33. `php artisan route:list` contains no `stancl.tenancy.*` route and no root `/` demo route
34. Creating a model that uses `BelongsToTenant` does not add an unintended `tenant` payload to that module's `store` response (`whenLoaded('tenant')` regression check)
35. Middleware priority: an integration test proves `InitializeCurrentTenant` runs after `auth:{guard}` and before `SubstituteBindings` on a representative route from each surface

### 16.2 Factories

Always create **≥2 tenants**, overlapping names/codes where unique is per-tenant, and a vendor approved on both tenants plus one pending/rejected for negative cases.

### 16.3 Suite registration

New tests under `Modules/{Module}/Tests` must be listed in `phpunit.xml` if a new suite is added (existing pattern). Do not run the suite during planning.

---

## 17. Rollout and rollback (Phases 0–10)

| Phase | Goal | Schema/data | Flag | Rollback | Exit criteria |
|---|---|---|---|---|---|
| **0** | Baseline isolation tests + read-only data audit + constructor/early-resolution audit + **capture the live package surface** (`route:list --name=stancl`, `config('tenancy.bootstrappers')`, `config('tenancy.routes')`) as the Phase 1 before-state | None | — | N/A | Documented gaps; tenant-sensitive constructor work identified/remediated in tasks; live-surface snapshot recorded; critical tests exist even if red |
| **1** | Pin `^3.10` (+ refresh lock hash); run `tenancy:install`; remove generated migrations, `routes/tenant.php`, `mapRoutes()`, `makeTenancyMiddlewareHighestPriority()`; publish config with `bootstrappers => []` and `routes => false`; register hardened provider | None — package-generated migrations are removed before migration execution | `TENANCY_PACKAGE_ENABLED=false` | Remove provider registration and generated/hardened scaffolding; restore Composer constraint/lock | Section 5.5 gate passes; app boots; existing tests green; **live package surface measurably reduced vs the Phase 0 snapshot** (asset route gone, bootstrappers empty) — not "unchanged" |
| **2** | Tenant implements Contract; `id_generator=null`; no UUID/domains migration | None | false | Revert model | Tenant CRUD/API unchanged |
| **3** | TenantContext + init middleware in shadow mode; ResolvesTenantContext delegates | None | shadow | Disable MW | Parity: resolved ids identical |
| **4** | **Faqs pilot:** BelongsToCurrentTenant + scoped validation + isolation tests | Only if Faqs indexes missing | enable for Faqs | Remove trait / disable flag | Faqs isolation green all guards |
| **5** | Core commerce modules (Category, Brand, Product, Cart, Order, …) module-by-module | Indexes/uniques as needed | per-module | Revert module trait | Per-module checklist |
| **6** | Vendor dual-scope: mount missing MW; harden Category/Tax; VendorAdmin flows | None destructive | — | Revert MW mounts | Vendor matrix green |
| **7** | QueueTenancyBootstrapper; rewrite global-sweep jobs; start cache/fs only if ready | None | queue on | Disable bootstrapper | No job leakage tests |
| **8** | Wallet, Payment, Refund, Settlement, Commission | Backfills for FIN nullables | — | Revert traits | Financial suite green |
| **9** | Remove obsolete manual filters where scopes proven; keep dual-scope helpers | None | — | Restore filters from git | Dead-code audit |
| **10** | Production enable + monitoring | — | true | Set false; prior release | SLOs + no isolation incidents |

### 17.1 Observability

- Structured logs: `tenant_id`, `guard`, `vendor_id` (never secrets / other tenants’ PII in user errors)
- Horizon/queue tags = tenant id when Horizon added
- Alert on isolation violations (cross-tenant 200s in synthetic tests)
- Backfill report artifacts stored centrally

### 17.2 Deployment order (each phase)

1. Deploy code with flag off  
2. For Phase 1, complete the Section 5.5 installation gate before running any migration command; for later phases, run only reviewed module-owned migrations (forward-only, reversible `down()`)
3. Enable flag in staging → run isolation suite  
4. Enable production gradually  
5. Monitor  

### 17.3 Phase 1 controlled-install runbook

Execute in this order; do not reorder:

1. Capture repository status and confirm the six expected generated paths do not pre-exist.
2. Run `composer require "stancl/tenancy:^3.10" --no-update`, then `composer update --lock`, then `composer validate --no-check-publish`.
3. Run `php artisan tenancy:install` once.
4. Remove only the newly generated conflicting `tenants` and `domains` migrations and the empty `database/migrations/tenant/` directory.
5. Rewrite `config/tenancy.php` for shared-database mode: `bootstrappers => []` (empty, not merely database-free), `routes => false`, `id_generator => null`, `features => []`.
6. Rewrite the generated `TenancyServiceProvider`: empty every database-lifecycle event pipeline, and **delete `mapRoutes()` and `makeTenancyMiddlewareHighestPriority()`**.
7. Delete `routes/tenant.php`; do not import existing modular API routes into it.
8. Register `TenancyServiceProvider` in `bootstrap/providers.php` after `AppServiceProvider`.
9. Clear configuration/route caches, inspect the route list, and run non-mutating configuration assertions.
10. Run the approved baseline test set only after user confirmation, per repository instructions.

Rollback Phase 1 by removing the provider registration and the three retained generated files (`config/tenancy.php`, `routes/tenant.php`, provider), restoring the Composer constraint/lock, clearing caches, and verifying the pre-install application boot path. The existing Tenant module migration and tenant data are never modified by this rollback.

---

## 18. Risks and mitigations

| Risk | Level | Mitigation |
|---|---|---|
| **`ActiveScope` makes `tenancy()->find()` guard-dependent** — fail-open on `tenant-api` for suspended tenants, hard-fail on queue/CLI | **Critical** | `TenantContext` resolves via `Tenant::withoutActiveScope()` + an explicit surface status policy and passes a **model instance** to `initialize()`; never a scalar. Tests 27–29, 32. Section 6.1 |
| **Deactivating a tenant poisons its queued backlog** (financial jobs → `failed_jobs`) | **Critical** | Choose Section 12.4 Option A (project-owned job middleware) or Option B (+ remove `HasActiveScope` from Tenant) *before* Phase 7; test 32 |
| **Package bootstrappers activate at provider-register time, not behind the app flag** | **Critical** | Phase 1 publishes `bootstrappers => []`; Section 5.5 asserts it explicitly. Do not rely on `TENANCY_PACKAGE_ENABLED` for this |
| Stub `makeTenancyMiddlewareHighestPriority()` inverts auth → init ordering | **Critical** | Delete the method; declare an explicit full priority array in `bootstrap/app.php` (Section 9.2); test 35 |
| `/tenancy/assets/{path?}` is live today and throws an unhandled 500 outside the JSON envelope | Medium | `tenancy.routes = false` in Phase 1; test 33 |
| Introducing a `priority()` array re-sorts existing permission/workspace middleware | Medium | Copy Laravel 12.58's default array verbatim and insert; ship as an isolated commit with the flag off and the full suite green (Section 9.2) |
| `Tenancy::central()` / `runForMultiple()` leak context when a callback throws (no `try`/`finally`) | High | Never call them directly; wrap in `TenantContext`; forbid the `null` fan-out form; tests 29–30 |
| Octane singleton `Tenancy` persists across requests; `octane.flush` is empty | High | Add `Tenancy::class` to `octane.flush` + unconditional terminating `end()`; keep the flag off under Octane until the A→B worker test exists (Section 13.1) |
| `Queue::fake()` silently disables tenant payload stamping → vacuously green leakage tests | High | Run isolation tests on `sync`/`database`; test 31 |
| `BelongsToTenant` pre-loads the `tenant` relation on create → unintended API payload growth | Low | Per-module `whenLoaded('tenant')` check; test 34 |
| `--no-update` leaves `composer.lock` hash stale → CI `composer install` fails | Medium | `composer update --lock` + `composer validate`; Section 2.1 and the 5.5 gate |
| Running migrations immediately after `tenancy:install` | Critical | Remove the generated string-ID `tenants` and `domains` migrations before any migration command; enforce Section 5.5 gate |
| Generated provider creates/deletes tenant databases | Critical | Remove `CreateDatabase`, `MigrateDatabase`, `SeedDatabase`, and `DeleteDatabase` pipelines before provider registration/runtime enablement |
| Generated domain demo route bypasses modular route design | High | Keep `routes/tenant.php` empty and `tenancy.routes=false` until asset/domain routing is separately approved |
| Stock request-data middleware accepts query fallback | Critical | Set `InitializeTenancyByRequestData::$queryParameter=null`; test that `tenant`/`tenant_id` query values cannot initialize tenancy |
| Stock request-data resolver proves identity but not membership | Critical | Use application auth/membership resolver before manual initialization; never treat `tenancy()->find()` as authorization |
| Route middleware initializes after controller construction | High | Enforce side-effect-free constructors, lazy tenant-sensitive work, constructor audit, and binding/action-context tests |
| Global early middleware initializes admin/central routes | High | Do not globally initialize auth-derived tenancy; allowlist any future public-storefront early middleware by host/path and route intent |
| Package unscoped when no tenant | High | Fail-closed middleware + wrapper trait |
| Double source of tenant context | High | Single TenantContext; legacy delegates |
| Admin accidentally scoped | High | Never auto-init on admin-api |
| Vendor MW gaps | High | Phase 6 before those modules get BelongsToTenant |
| Cache bootstrapper + database driver | High | Keep off until Redis tags |
| Global jobs under scopes | High | Fan-out rewrite before enabling scopes on those models |
| Octane / worker leakage | High | `end()` always; sequential job tests |
| Nullable hybrid tables | Med | Exclude from BelongsToTenant |
| Doc/roadmap claiming HasDomains + migrate:fresh | Med | This plan supersedes for stancl work |
| Unbounded composer `*` | Med | Pin `^3.10` |

---

## 19. Acceptance criteria (planning complete when…)

- [x] Package version/compatibility decided from lock + official docs  
- [x] Official `composer require` / `tenancy:install` / provider-registration workflow adapted safely for this existing repository
- [x] Generated installer artifacts have explicit keep/modify/remove dispositions and a pre-migration safety gate
- [x] All package identification methods classified as selected, deferred, or rejected for this architecture
- [x] Request-data identification standardized on header-only `X-Tenant-ID` with membership validation and uniform 404 failures
- [x] Early-identification risk addressed without removing the project's constructor-injected service interfaces
- [x] Single-DB: Database bootstrapper + lifecycle jobs disabled in design  
- [x] Tenant bigint preserved; no UUID migration  
- [x] All modules/tables classified (Section 8)  
- [x] All guards/surfaces in middleware matrix (Section 9)  
- [x] Vendor/user M2M treated correctly (vendors M2M; users single FK)  
- [x] All ~50 jobs classified (Section 12)  
- [x] Raw SQL / validation / cache / schedules addressed  
- [x] Incremental rollout + rollback defined  
- [x] Uncertainties listed (Section 20)  
- [x] Plan verified against the **installed v3.10.1 source**, not documentation alone (Section 2.2)  
- [x] Live pre-implementation package surface documented (Section 3.5)  
- [x] `ActiveScope` × `tenancy()->find()` interaction analysed with binding design rules (Section 6.1)  
- [x] Concrete middleware-priority array specified instead of the stub's inverted ordering (Section 9.2)  
- [x] Queue bootstrapper constraints resolved into an explicit A/B decision (Section 12.4)  
- [ ] **Blocking product decisions A–C answered** (Section 20)  
- [ ] *(Implement later)* Runtime config + pilot Faqs green  

---

## 20. Unresolved decisions / uncertainties

**Blocking product decisions (must be answered before the phase named):**

| # | Decision | Needed by | Default if unanswered |
|---|---|---|---|
| A | **Tenant status policy per surface** — may a *suspended* (`is_active = 0`) tenant's admins still initialize tenancy, and on which routes? Today `ActiveScope` silently says yes for `tenant-api`; the plan's stated intent says no (Section 6.1 rule 3) | Phase 3 | **RESOLVED 2026-08-08** — deny on every surface, except an explicitly enumerated tenant-api allowlist of exactly three capabilities: authentication, own-profile/suspension-state view, and billing/subscription/reactivation. Default-deny; never a pattern. See REQ-077-015a/b/c |
| B | **Section 12.4 Option A vs B** — project-owned job middleware, or `QueueTenancyBootstrapper` plus removing `HasActiveScope` from the Tenant model | Phase 7 | **RESOLVED 2026-08-08 — Option A.** The package queue bootstrapper is never enabled. Each tenant-aware job carries its tenant explicitly and resolves context via `TenantContext`, with an architecture test making omission a build failure. Additionally: work queued for a tenant that is then suspended is **held and auto-resumed on reactivation**, with a bounded max hold period spilling to observable quarantine — never silently failed, never run while suspended. See REQ-077-031/031a/032/032a/032b/033 |
| C | **Is Octane actually deployed?** `laravel/octane` v2.17.3 is installed and `config/octane.php` exists, but `.env` shows no Octane server | Phase 10 | **RESOLVED 2026-08-08 — yes, Octane is in production.** Section 13.1 is now a hard gate, not documentation. Same-worker A→B cross-request isolation must be proven before any production enablement. See REQ-077-017a/b/c, REQ-077-040a |
| D | **Phase 9 posture** — remove manual tenant filters once scopes are proven, or keep them? | Phase 9 | **RESOLVED 2026-08-08 — keep centralized manual filtering permanently as defense in depth**, because `TenantScope` is inert when tenancy is uninitialized. Only scattered ad-hoc filtering is consolidated or removed. Both layers must derive tenant from the same `TenantContext`. See REQ-077-038/038a/038b |

**Lower-priority uncertainties:**

1. Production `.env` values for cache/queue/redis may differ from config defaults — verify before enabling Cache/Redis bootstrappers. Local `.env` reads `DB_CONNECTION=mysql`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `REDIS_CLIENT=phpredis`, confirming the plan's Cache/Redis deferral.  
2. Whether `"stancl/tenancy": "*"` was intentional prep — pin regardless.  
3. Exact S3/CDN key layout for FilesystemTenancyBootstrapper.  
4. Final product intent for `loyalty_tiers` and `order_gift_card_redemptions` nullability.  
5. Whether future storefront custom domains warrant `HasDomains` (separate ADR).  
6. Spec-kit `specs/001-platform-multitenancy` folder is still missing; implementation must enter the repository's mandatory spec-kit pipeline before application code is changed. This file-only planning update does not create it.
7. `tenant_translations` column shape vs FK-only — verify at Phase 2.  

---

## 21. Final recommendation

**Yes — adopt `stancl/tenancy` v3.10.x for this existing single-DB marketplace**, primarily for:

1. Canonical tenant initialization and lifecycle events  
2. Fail-closed Eloquent scoping on **primary** tenant-owned models  
3. Queue (then optionally cache/filesystem) bootstrapping  
4. Validation helpers  

**Retain** custom vendor dual-scoping, JWT/RBAC, repository discipline, and explicit platform-admin central services. **Never** enable multi-database features.

**First implementation milestone (when you choose to implement):**  

1. Pin the existing dependency, run `php artisan tenancy:install`, and complete the Section 5 reconciliation/safety gate with the flag off
2. Register the hardened provider; confirm no database bootstrapper, lifecycle database job, generated schema migration, or demo route remains active
3. Adapt Tenant model to Contract without schema change
4. Ship `TenantContext` + middleware shadow mode
5. Migrate **Faqs** end-to-end with full isolation tests

Do not big-bang BelongsToTenant across commerce/financial modules.

---

## 22. Research evidence index

**Inspected paths (non-exhaustive):**  
`composer.json`, `composer.lock`, `bootstrap/providers.php`, `bootstrap/app.php`, `config/auth.php`, `config/cache.php`, `config/queue.php`, `config/filesystems.php`, `config/database.php`, `phpunit.xml`, `modules_statuses.json`, `Modules/Tenant/App/Models/Tenant.php`, tenants migration, `app/Traits/ResolvesTenantContext.php`, `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`, module RouteServiceProviders, `Modules/*/App/Jobs`, `documentation/multitenancy.md`, `documentation/ecommerce-roadmap.md`, `.specify/memory/*`, `specs/SPEC-KIT-BACKLOG.md`.

**Installed package source read for the 2026-08-08 verification pass** (all under `vendor/stancl/tenancy/`):  
`src/Tenancy.php`, `src/TenancyServiceProvider.php`, `src/Contracts/Tenant.php`, `src/Database/TenantScope.php`, `src/Database/Concerns/{BelongsToTenant,TenantRun,HasInternalKeys,HasScopedValidationRules}.php`, `src/Bootstrappers/QueueTenancyBootstrapper.php`, `src/Middleware/{IdentificationMiddleware,InitializeTenancyByRequestData}.php`, `src/Controllers/TenantAssetsController.php`, `src/Commands/Install.php`, `assets/config.php`, `assets/routes.php`, `assets/TenancyServiceProvider.stub.php`, `assets/tenant_routes.stub.php`, `assets/migrations/*`.

**Application source re-read for the same pass:**  
`app/Scopes/ActiveScope.php`, `app/Traits/HasActiveScope.php`, `app/Traits/ResolvesTenantContext.php`, `Modules/Tenant/App/Models/Tenant.php`, `Modules/Tenant/Database/migrations/2024_04_24_120538_create_tenants_table.php`, `bootstrap/app.php`, `bootstrap/providers.php`, `bootstrap/cache/packages.php`, `config/octane.php`, `.env`.

**Official docs cited:**  
https://tenancyforlaravel.com/ · https://tenancyforlaravel.com/docs/v3/installation · https://tenancyforlaravel.com/docs/v3/single-database-tenancy · https://tenancyforlaravel.com/docs/v3/configuration · https://tenancyforlaravel.com/docs/v3/tenant-identification · https://tenancyforlaravel.com/docs/v3/early-identification · https://tenancyforlaravel.com/docs/v3/manual-initialization

**Out of scope for this file’s creation:** installing/configuring the package, editing PHP, running migrations/tests, writing separate `documentation/planning/*` files.
