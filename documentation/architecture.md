# Architecture

## Canonical tenancy boundary

The application uses `stancl/tenancy` as a single-database context and Eloquent
scope layer only. `InitializeCurrentTenant` establishes one module-owned
`Tenant` instance after authentication and before route binding;
`EndTenancyAfterResponse` reverts it unconditionally. Tenant repositories and
raw queries retain explicit predicates, giving two independent enforcement
layers. Package database, route, domain, filesystem, cache, Redis, feature, and
ID-generation facilities are disabled. Background work is either a marked
central job or a per-tenant job using `InitializeTenancyForJob`; scheduled global
work fans out before business processing.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Overview

The application is a **Laravel 12 modular monolith** using `nwidart/laravel-modules`.
Each bounded area of the business is one module. Modules own their migrations,
routes, controllers, form requests, services, repositories, models, resources,
events, jobs, observers, and ACL config.

```mermaid
flowchart TD
  subgraph Clients
    A[Admin client]
    T[Tenant client]
    V[Vendor admin client]
    U[User client]
    P[Public / storefront]
  end

  subgraph API Layer
    AR[admin-api routes]
    TR[tenant-api routes]
    VR[vendor-api routes]
    UR[user-api routes]
  end

  subgraph Middleware
    TRes[Tenant resolver]
    Auth[Auth guard]
    Perm[Permission check]
    Throttle[Rate limiter]
  end

  subgraph Application Layer
    Ctrl[Controller]
    Req[FormRequest]
    Svc[Service]
    Repo[Repository]
    Mdl[Eloquent model]
    Res[JsonResource]
  end

  subgraph Infrastructure
    DB[(Single shared DB)]
    Queue[Redis queues]
    Cache[Redis cache]
    Storage[File storage]
  end

  subgraph Cross-cutting
    Jobs[Background jobs]
    Events[Domain events]
    Notif[Notification channels]
  end

  A --> AR --> Middleware
  T --> TR --> Middleware
  V --> VR --> Middleware
  U --> UR --> Middleware
  P --> UR --> Throttle

  Middleware --> Ctrl
  Ctrl --> Req
  Ctrl --> Svc
  Svc --> Repo
  Repo --> Mdl
  Mdl --> DB
  Ctrl --> Res
  Svc --> Jobs --> Queue
  Svc --> Events --> Notif
  Svc --> Cache
  Mdl --> Storage
```

## Layer Responsibilities

| Layer | Class | Rule |
|---|---|---|
| Routes | `routes/*.php` | Declare URI, method, middleware, controller binding only |
| Controller | `Http/Controllers/*.php` | Validate via FormRequest, call one service method, return resource |
| FormRequest | `Http/Requests/*.php` | Authorization check + validation rules + `failedValidation` override |
| Service | `Services/*.php` | Business logic, orchestration, transaction boundaries |
| Repository | `Repositories/*.php` | All Eloquent / DB queries; returns models or collections |
| Model | `Models/*.php` | Schema definition, relations, scopes, casts, observers |
| Resource | `Http/resources/*.php` | API response shaping — no business logic |
| Job | `Jobs/*.php` | Single queued task — one responsibility |
| Event | domain events fired by services | Decoupled side-effect triggers |
| Listener | `Listeners/*.php` | React to domain events; may dispatch jobs |
| Observer | `Observers/*.php` | Model lifecycle hooks (created_by, cache busting) |

## Vendor Architecture Note

The Vendor module introduces a **dedicated fifth API surface** with its own guard:

| Route File | Guard | Actor Model | Tenant Context |
|---|---|---|---|
| `admin-api.php` | `auth:admin-api` | `Admin` | None (cross-tenant) |
| `tenant-api.php` | `auth:tenant-api` | `TenantAdmin` | From `tenantAdmin->tenant_id` |
| **`vendor-api.php`** | **`auth:vendor-api`** | **`VendorAdmin`** | From `X-Tenant-ID`, validated via `tenant_vendors` pivot |
| `user-api.php` | `auth:user-api` | `User` | From subdomain/header |

The application exposes **four** API surfaces, mirroring the four JWT guards
defined in `config/auth.php` (`admin-api`, `tenant-api`, `vendor-api`,
`user-api`). Each module's `RouteServiceProvider` registers all four route
files plus `web.php`.

> **No separate `public-api.php` surface exists in the implementation.**
> Unauthenticated storefront routes (catalog browse, FAQs)
> are served under `user-api.php` **without** the `auth:user-api`
> middleware, not from a dedicated public file. Earlier planning referenced a
> `public-api.php` file; treat that as folded into the user surface.

`Vendor` itself has **no `tenant_id`** — it is a global organization.
The relationship to a tenant lives in `tenant_vendors` (many-to-many pivot).
A vendor admin can work across multiple tenant workspaces using different tokens.

## Module Structure

```
Modules/{ModuleName}/
  App/
    Contracts/         ServiceInterface files
    Enums/             PHP 8.1 backed enums
    Exports/           Laravel Excel export classes
    Filters/           EloquentFilter filter classes
    Http/
      Controllers/
        Admin/          platform-admin surface
        Tenant/         tenant-admin surface
        Vendor/         vendor-admin surface
        User/           user surface (replaces the former Api/ folder)
      Middleware/
      Requests/
        Admin/{Resource}/
        Tenant/{Resource}/
        Vendor/{Resource}/
        User/{Resource}/
      resources/       JsonResource and ResourceCollection (lowercase)
    Imports/           Laravel Excel import classes
    Jobs/
    Listeners/
    Models/
    Notifications/
    Observers/
    Providers/         ServiceProvider + RouteServiceProvider + EventServiceProvider
    Repositories/
    Scopes/
    Services/
    Traits/
  config/
    acl.php            Permission key definitions
    config.php
  Database/
    Migrations/
    Seeders/
  lang/
  routes/
    admin-api.php      /api/admin/  (auth:admin-api)
    tenant-api.php     /api/tenant/ (auth:tenant-api)
    vendor-api.php     /api/vendor/ (auth:vendor-api)
    user-api.php       /api/user/   (auth:user-api); unauthenticated storefront
                                     routes also live here, minus the auth mw
    web.php
  module.json
```

> **Controller placement:** every module organizes its controllers by surface
> subfolder — `Admin/`, `Tenant/`, `Vendor/`, `User/`. The user-facing surface
> folder is `User/` (renamed from the earlier `Api/` convention), so a user
> controller lives at `App/Http/Controllers/User/XController.php` under the
> namespace `Modules\{Module}\App\Http\Controllers\User`. The `Admin` module is
> the one documented exception: its controllers remain flat in
> `Http/Controllers/` and are referenced by FQCN in `admin-api.php`.

## Module Inventory

### Foundation Modules

| Module | Guards served | Route files used |
|---|---|---|
| Admin | `auth:admin-api` | `admin-api.php` |
| Area | public | `user-api.php` |
| Core | all | all (shared utilities: config, tags, colors, working hours) |
| Notification | all | `admin-api.php`, `tenant-api.php`, `user-api.php` |
| SupportTicket | admin + tenant + user | `admin-api.php`, `tenant-api.php`, `user-api.php` |
| Tenant | `auth:tenant-api` | `admin-api.php`, `tenant-api.php` |
| User | `auth:user-api` | `admin-api.php`, `tenant-api.php`, `user-api.php` |

### Commerce Modules (To Build)

| Module | Guards served | Route files used |
|---|---|---|
| Auth | all guards | all route files |
| Category | admin + tenant + vendor + public | all storefront/catalog route files |
| Brand | admin + tenant + vendor + public | all storefront/catalog route files |
| Product | admin + tenant + vendor + user + public | all four API surfaces |
| Pricing | admin + tenant + vendor + public | `tenant-api.php`, `vendor-api.php` |
| Vendor | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| VendorAdmin | admin + vendor | `admin-api.php`, `vendor-api.php` |
| Banner | admin + tenant + public | `admin-api.php`, `tenant-api.php` |
| FlashSale | admin + tenant + public | `admin-api.php`, `tenant-api.php` |
| Promotion | admin + tenant + public | `tenant-api.php` |
| FAQs | admin + tenant + vendor + user | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| CMS | admin + tenant + public | `admin-api.php`, `tenant-api.php` |
| Wishlist | user | `user-api.php` |
| Cart | user | `user-api.php` |
| Coupon | admin + tenant | `admin-api.php`, `tenant-api.php` |
| Order | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` — no buyer surface; `user-api.php` was deleted when checkout moved to Invoice |
| Invoice | admin + tenant + vendor + user | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php` (buyer: checkout, invoices, credit notes) |
| Inventory | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| Payment | admin + tenant + user | `admin-api.php`, `tenant-api.php`, `user-api.php` webhook |
| Refund | admin + tenant + vendor + user | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| Shipping | admin + tenant + vendor + user | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` webhook |
| ShippingProvider | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| Address | tenant + vendor + user | `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| Review | tenant + vendor + user + public | `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| Return/RMA | tenant + vendor + user | `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| Tax | admin + tenant + vendor + user | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` |
| Commission | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| Settlement/Payout | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| StoreCredit/Wallet | admin + tenant + user | `admin-api.php`, `tenant-api.php`, `user-api.php` |
| Loyalty | tenant + user | `tenant-api.php`, `user-api.php` |
| Notification | all guards | all authenticated route files |
| Dashboard | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| Reports | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| AuditLog | admin + tenant | `admin-api.php`, `tenant-api.php` |

| Settings | admin + tenant + vendor | `admin-api.php`, `tenant-api.php`, `vendor-api.php` |
| Search | tenant + user + public | `tenant-api.php`, `user-api.php` |
| RecommendationEngine | tenant + user + public | `tenant-api.php`, `user-api.php` |

## Dependency Direction Rule

```
Infrastructure (Core, Notification, Area) ← all modules depend on these
Commerce modules → may depend on other commerce modules per the dependency map
Infrastructure modules → must NOT depend on commerce modules
```

Dependency violations are enforced by code review. Never import a
commerce module class into Core, Notification, or Area.

## Queue Architecture

| Queue | Priority | Used By |
|---|---|---|
| `critical` | Highest | Inventory reservations, payment webhook processing |
| `default` | Normal | Notifications, order emails, push messages |
| `exports` | Low | CSV/Excel export generation |
| `imports` | Low | CSV/Excel bulk imports |
| `maintenance` | Lowest | Report snapshots, cache warming, cleanup |

Driver: **Redis**. Workers run with:
`php artisan queue:work --queue=critical,default,exports,imports,maintenance`

## Caching Strategy

| Data | Cache Key | TTL | Invalidation |
|---|---|---|---|
| Dashboard stats | `dashboard:tenant:{id}` | 5 min | New order, stock change |
| Category tree | `categories:tree:{tenant_id}` | 60 min | Category CRUD |
| Active flash sales | `flash_sales:active:{tenant_id}` | 5 min | FlashSale status change |
| Active banners | `banners:{tenant_id}:{placement}` | 10 min | Banner CRUD |
| Report snapshots | `report:{tenant_id}:{type}:{period}` | 1 hour | Daily job regeneration |

Driver: **Redis**. Cache tags used where Redis supports them for grouped invalidation.

## API Versioning Strategy

All public and authenticated API surfaces should be versioned before launch:

| Surface | Prefix | Notes |
|---|---|---|
| Admin | `/api/admin/v1` | Platform operations, moderation, cross-tenant reporting |
| Tenant Admin | `/api/tenant/v1` | Tenant-owned commerce administration |
| Vendor Admin | `/api/vendor/v1` | Dedicated `auth:vendor-api` guard and tenant-vendor workspace validation |
| User | `/api/user/v1` | User account, cart, checkout, orders, wallet, reviews |
| Storefront (unauthenticated) | `/api/user/v1` (no `auth:user-api` mw) | Tenant-resolved catalog, CMS, search, recommendations — same surface, no auth middleware |
| Webhooks | `/api/webhooks/{provider}` | Provider versions handled by adapter payload parser |

Versioning rules:

- Breaking response or request changes require a new API version.
- Resources include stable IDs, status enums, timestamps, and links only when needed by clients.
- Vendor-admin resources never expose data from another vendor or tenant, even if IDs are guessed.
- Deprecations are documented with a migration window before routes are removed.

## Security & Compliance

- Enforce guard-specific authentication, permission checks, policies, and tenant resolution before controllers call services.
- Encrypt secrets, payout references, payment gateway credentials, and sensitive integration tokens.
- Never store raw card data or bank credentials; store provider references and audited webhook payloads only.
- Apply rate limits per tenant, guard, actor, IP, and high-risk action such as login, checkout, coupon validation, and webhook retry.
- Use 404 for cross-tenant resource probes and 403 only for authenticated in-tenant permission failures.
- Keep audit logs for authentication, role changes, settings changes, vendor approvals, product publication, order state transitions, refunds, payouts, and manual inventory changes.
- Plan privacy workflows for account deletion, export, consent, marketing opt-in, and retention windows.
- Add security headers, signed URLs for private media, malware scanning for uploads, and webhook signature verification.

## Scalability & Performance Planning

- Keep the deployment as a modular monolith first, then scale horizontally with stateless API workers behind a load balancer.
- Use Redis for cache, queues, rate limiting, locks, session/token metadata, and short-lived cart/search/recommendation state.
- Split workers by queue priority: `critical`, `default`, `exports`, `imports`, and `maintenance`.
- Add read replicas for reporting/search indexing only after transactional consistency requirements are understood.
- Use composite indexes that start with `tenant_id` for tenant-owned tables and include status/date columns for high-volume dashboards.
- Precompute heavy reports into snapshots and cache dashboard widgets by tenant, vendor, actor, period, currency, and filter hash.
- Push product discovery to Scout with Meilisearch/OpenSearch instead of database `LIKE` queries.
- Keep imports/exports, media transformations, search sync, notifications, report snapshots, payment webhook processing, and payout reconciliation asynchronous.
- Monitor slow queries by tenant and route to detect noisy tenants before they affect the whole shared database.

## Deployment & Infrastructure Recommendations

Recommended production topology:

```mermaid
flowchart LR
  CDN[CDN + WAF] --> LB[Load Balancer]
  LB --> API1[Laravel API Worker]
  LB --> API2[Laravel API Worker]
  API1 --> DB[(Managed MySQL/PostgreSQL)]
  API2 --> DB
  API1 --> Redis[(Redis)]
  API2 --> Redis
  Redis --> Q[Queue Workers]
  Q --> DB
  API1 --> ObjectStore[(S3-compatible Object Storage)]
  Q --> ObjectStore
  API1 --> Search[(Meilisearch/OpenSearch)]
  Q --> Search
```

Infrastructure guidelines:

- Run separate process groups for API, queue workers, scheduler, websocket/notification workers if needed, and Horizon/dashboard monitoring.
- Store uploaded media in object storage with CDN in front; never rely on local disk for production uploads.
- Use managed database backups, point-in-time recovery, migration dry runs, and rollback plans for large schema changes.
- Keep environment configuration outside the repository and rotate secrets through the deployment platform.
- Add observability for request latency, queue depth, failed jobs, webhook failures, payment/refund mismatches, search indexing lag, and tenant-level error rates.
- Deploy with zero-downtime migrations where possible; large table backfills must run as queued/batched maintenance jobs.
