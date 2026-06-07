# Architecture

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Target Architecture

The target architecture is a Laravel modular monolith for multitenant e-commerce using one shared database. Each business capability should live in a Laravel module with its own routes, controllers, form requests, services, repositories, resources, jobs, providers, observers, and migrations. Tenant isolation is enforced through tenant-aware schema fields, request validation, guard context, permissions, middleware, and query scopes.

The current implementation already provides much of the foundation: JWT authentication, admin and tenant permissions, module providers, repository/service layering, shared API responses, queues, cache, file upload helpers, notification infrastructure, import/export jobs, and location data. Transport/fleet modules remain in the codebase but are legacy and should not shape new commerce architecture.

```mermaid
flowchart LR
  Clients[Admin, tenant, customer clients] --> Pipeline[API middleware pipeline]
  Pipeline --> ModuleRoutes[Module route providers]
  ModuleRoutes --> Controllers[Controllers]
  Controllers --> Requests[Form requests]
  Controllers --> Services[Domain services]
  Services --> Repositories[Repositories]
  Repositories --> Models[Eloquent models]
  Models --> Database[(Single shared database)]
  Services --> Jobs[Queued jobs]
  Services --> Integrations[FCM, Pusher, Stripe, S3, SMS]
```

## Module Boundaries

| Module | Domain role for e-commerce foundation | Recommendation | Evidence |
| --- | --- | --- | --- |
| Admin | Reusable infrastructure | Keep and adapt permission names as commerce modules are added. | 4 models, 6 controllers, 5 migrations, 2 route files |
| Core | Reusable infrastructure with legacy report/dashboard references | Keep shared configuration, uploads, tags, colors, contact messages, support tickets, imports, exports, caching, and jobs. Refactor dashboards/reports away from trips/routes. | 8 models, 26 controllers, 8 migrations, 5 route files |
| Tenant | Reusable multitenancy infrastructure with contract drift | Keep tenant organizations, tenant admins, branches, roles, owners, and tenant-scoped APIs. Refactor tenant contracts into plans/subscriptions or commerce agreements. | 13 models, 18 controllers, 12 migrations, 5 route files |
| User | Reusable identity/customer base with passenger residue | Refactor into Customer/Account semantics; remove passenger, trip, and route-shift fields. | 5 models, 13 controllers, 11 migrations, 5 route files |
| Area | Reusable location infrastructure | Keep for countries, states, cities, translations, addresses, shipping zones, and tax regions. | 6 models, 12 controllers, 6 migrations, 5 route files |
| Notification | Reusable communication infrastructure | Keep and retarget audiences to admins, tenants, customers, vendors, and order events. | 6 models, 5 controllers, 9 migrations, 5 route files |
| Reports | Missing target capability | Recreate or disable. Future reports should cover orders, revenue, inventory, customers, vendors, and tenant activity. | Enabled in modules_statuses.json but no Modules/Reports directory |
| Driver | Legacy transport domain component | Remove or replace with Vendor/Fulfillment Actor only if a marketplace/shipping model needs it. | 8 models, 12 controllers, 13 migrations, 4 route files |
| Vehicle | Legacy transport domain component | Remove. If useful, mine import/catalog patterns before replacing with Product/Catalog modules. | 11 models, 16 controllers, 15 migrations, 5 route files |
| HR | Legacy transport domain component | Remove unless a generic staff-management requirement is intentionally introduced. | 3 models, 6 controllers, 3 migrations, 5 route files |
| Maintenance | Removed legacy transport component | Already removed from Modules and modules_statuses.json. Keep only as historical cleanup note; do not build on it. | No module directory; not enabled |

## Recommended Commerce Module Boundaries

| Future module | Responsibility | Expected tenant boundary |
| --- | --- | --- |
| Product | Products, variants, media, attributes, SEO metadata | tenant_id, category_id, vendor_id when applicable |
| Category | Category tree, translations, ordering, visibility | tenant_id |
| Cart | Customer cart, cart items, pricing snapshots | tenant_id, user_id/customer_id |
| Order | Orders, order items, statuses, fulfillment state | tenant_id, customer_id, address_id |
| Inventory | Stock records, reservations, adjustments, warehouses | tenant_id, product_variant_id, inventory_location_id |
| Coupon | Promotions, coupon codes, campaign rules | tenant_id |
| Payment | Payment intents, transactions, refunds, webhooks | tenant_id, order_id |
| Shipping | Shipping methods, zones, rates, labels, tracking | tenant_id, area/location references |
| Customer | Customer profile extensions, addresses, preferences | tenant_id, user_id |
| Vendor | Marketplace vendor profiles and permissions if needed | tenant_id, vendor_id |

## Service And Repository Layer

The codebase uses service interfaces bound in module service providers and Prettus repositories for persistence access. Preserve that pattern for commerce features when business logic or query reuse is meaningful. Keep controllers thin: validate with FormRequests, call services, and return Resources or ApiResponseTrait payloads.

## Middleware Architecture

| Alias | Target use | Evidence |
| --- | --- | --- |
| permission | Admin permission checks | Modules/Admin/App/Http/Middleware/CheckPermission.php |
| tenantPermission | Tenant-admin permission checks | Modules/Tenant/App/Http/Middleware/CheckPermission.php |
| adminContractScope | Legacy tenant-contract supervision | Modules/Admin/App/Http/Middleware/EnsureAdminCanManageTenantContractData.php |
| driver.session | Legacy driver single-session enforcement | Modules/Driver/App/Http/Middleware/EnforceSingleSession.php |
| API prepend | Language and timezone setup | App/Http/Middleware/SetApiLanguage.php and App/Http/Middleware/SetTimezone.php |

## Authentication And Authorization

JWT guards configured in config/auth.php are admin-api, tenant-api, and user-api. These map well to platform admins, tenant operators, and customers. Driver routes use auth:driver-api, but that guard is missing from config/auth.php and belongs to legacy transport cleanup.

## Queue, Cache, Storage, And Integrations

The default queue connection is database. The default cache store is database. Storage includes local/public disks plus S3 and backup S3. Current integrations include Firebase/FCM, Pusher, Stripe, AWS S3, and SmsMisr; Stripe should be reused for commerce payments after a dedicated Payment module is introduced.
