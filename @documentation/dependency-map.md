# Dependency Map

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Domain Migration Dependency View

Read this dependency map through the target e-commerce lens. Dependencies among Admin, Core, Tenant, User, Area, and Notification are foundation dependencies. Dependencies from those modules into Driver, Vehicle, HR, Trip, or TenantRoute are legacy coupling that should be removed before building commerce features on top.

Maintenance has already been removed from the current workspace and modules_statuses.json. If references to Maintenance appear in older documentation, generated artifacts, database tables, or deployments, treat them as stale cleanup items.

Target commerce dependencies should flow from future modules such as Product, Category, Cart, Order, Inventory, Coupon, Payment, Shipping, Customer, Vendor, and Reports into shared infrastructure, not into transport modules.

## Module Dependency Graph

| Module | Outgoing dependencies | Incoming dependencies | Cycle risk |
| --- | --- | --- | --- |
| Admin | Core, User, Tenant, Notification | Core, User, Driver, Vehicle, Tenant, Area, HR, Notification | Possible bidirectional coupling |
| Core | Admin, User, Driver, Vehicle, Tenant, HR | Admin, User, Driver, Vehicle, Tenant, HR, Notification | Possible bidirectional coupling |
| User | Admin, Core, Tenant | Admin, Core, Tenant, Area, Notification | Possible bidirectional coupling |
| Driver | Admin, Core, Vehicle, Area | Core, Vehicle, HR, Notification | Possible bidirectional coupling |
| Vehicle | Admin, Core, Driver, Tenant, Area | Core, Driver, Tenant | Possible bidirectional coupling |
| Tenant | Admin, Core, User, Vehicle | Admin, Core, User, Vehicle, Notification | Possible bidirectional coupling |
| Area | Admin, User | Driver, Vehicle | No obvious cycle |
| HR | Admin, Core, Driver, Notification | Core | Possible bidirectional coupling |
| Notification | Admin, Core, User, Driver, Tenant | Admin, HR | Possible bidirectional coupling |
| Reports | Missing module directory | Requires Manual Review | Requires Manual Review |
| Maintenance | Removed module directory | Not listed in modules_statuses.json | Historical cleanup note |

```mermaid
flowchart LR
  Admin --> Core
  Admin --> User
  Admin --> Tenant
  Admin --> Notification
  Core --> Admin
  Core --> User
  Core --> Driver
  Core --> Vehicle
  Core --> Tenant
  Core --> HR
  User --> Admin
  User --> Core
  User --> Tenant
  Driver --> Admin
  Driver --> Core
  Driver --> Vehicle
  Driver --> Area
  Vehicle --> Admin
  Vehicle --> Core
  Vehicle --> Driver
  Vehicle --> Tenant
  Vehicle --> Area
  Tenant --> Admin
  Tenant --> Core
  Tenant --> User
  Tenant --> Vehicle
  Area --> Admin
  Area --> User
  HR --> Admin
  HR --> Core
  HR --> Driver
  HR --> Notification
  Notification --> Admin
  Notification --> Core
  Notification --> User
  Notification --> Driver
  Notification --> Tenant
  Maintenance[Removed Maintenance] -. removed .-> LegacyCleanup[Legacy cleanup]
```

## Shared Services

Shared cross-cutting code lives in app/Traits, app/Helpers, app/Support, bootstrap/app.php middleware aliases, and config/*.

## Circular Dependency Risks

Admin and Tenant are tightly coupled through roles and contract supervision. User depends on Tenant for tenant/contract validation. Core dashboard/report code references User and absent trip/route concepts.
