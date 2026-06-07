# Laravel Multitenancy E-Commerce Knowledge Base

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Project Direction

This repository is being migrated into a Laravel Multitenancy E-Commerce foundation using a single shared database. It was cloned from a transport/fleet operations platform, so the documentation separates reusable platform infrastructure from inherited transport business logic.

The active target domain is e-commerce: tenants, tenant admins, customer accounts, admin operations, location data, notifications, shared configuration, imports, exports, file uploads, queues, cache, permissions, and future commerce modules such as Products, Categories, Orders, Carts, Inventory, Coupons, Payments, Shipping, Customer Management, and Vendor Management.

Transport-specific concepts such as drivers, vehicles, fleet operations, route management, trip management, fleet maintenance, dispatching, driver assignments, and vehicle assignments are legacy components. They are not part of the target e-commerce business domain and should be handled through [Legacy review](legacy-review.md).

## Module Classification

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

## Navigation

- [Project overview](project-overview.md)
- [Architecture](architecture.md)
- [Multitenancy](multitenancy.md)
- [Database](database.md)
- [API reference](api-reference.md)
- [Business rules](business-rules.md)
- [AI context](ai-context.md)
- [Feature development guide](feature-development-guide.md)
- [Dependency map](dependency-map.md)
- [Legacy review](legacy-review.md)
- [Domain migration summary](domain-migration-summary.md)
- [E-commerce roadmap](ecommerce-roadmap.md)

## AI Agent Quick Start

1. Treat this repository as an e-commerce foundation, not a transport product.
2. Preserve reusable multitenancy, auth, permission, repository, queue, cache, notification, file, import, and export patterns.
3. Do not build new features on Driver, Vehicle, HR, Trip, or TenantRoute concepts unless explicitly doing legacy cleanup. Maintenance is already removed.
4. Use tenant_id for tenant-owned commerce data. Use future commerce boundaries such as store_id, vendor_id, order_id, product_id, cart_id, and inventory_location_id where they match the new domain.
5. Fix runtime boot drift before trusting Artisan output.

## Important Entry Points

- bootstrap/app.php: middleware aliases, exception rendering, scheduler, providers.
- config/auth.php: JWT guards and providers.
- Modules/*/App/Providers/*ServiceProvider.php: bindings, observers, migrations.
- Modules/*/App/Providers/RouteServiceProvider.php: route prefixes.
- Modules/*/routes/*.php: endpoint declarations.
- Modules/*/Database/migrations/*.php: schema.
