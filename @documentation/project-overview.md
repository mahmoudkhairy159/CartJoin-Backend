# Project Overview

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Target Business Overview

The target product is a Laravel Multitenancy E-Commerce foundation backed by a single shared database. The intended platform should support tenant organizations that operate stores, catalogs, customers, carts, orders, payments, inventory, shipping, coupons, notifications, reports, and administration workflows.

This checkout currently contains reusable infrastructure from a transport/fleet platform plus legacy transport modules. Documentation should therefore describe the reusable foundation first and keep transport functionality out of the active e-commerce domain narrative.

## Target Business Objectives

- Provide reusable single-database multitenancy infrastructure for tenant organizations.
- Support admin, tenant-admin, and customer authentication with role and permission controls.
- Keep generic user/customer management, tenant management, location data, notifications, file uploads, imports, exports, queues, cache, and shared API response patterns.
- Add commerce modules for products, categories, carts, orders, inventory, coupons, payments, shipping, customer management, vendor management, and reports.
- Isolate and remove inherited transport concepts such as drivers, vehicles, routes, trips, dispatching, fleet maintenance, and driver HR workflows.

## Current Actors And Target Mapping

| Current actor/component | Target interpretation | Migration action |
| --- | --- | --- |
| Admin | Platform back-office operator | Keep |
| Tenant admin | Tenant/store operator | Keep and adapt to commerce operations |
| User | Customer account base | Refactor naming and remove passenger/route assumptions |
| Driver | Transport actor | Legacy; remove or replace only if a commerce delivery/vendor actor is intentionally designed |
| Vehicle | Fleet asset/catalog | Legacy; replace with Product/Catalog modules |
| TenantContract | Tenant contract/supervision boundary | Requires Manual Review; refactor into plans, subscriptions, or tenant commerce agreements |

## Technology Stack

| Concern | Evidence |
| --- | --- |
| Framework | Laravel ^12.0 with PHP ^8.2 |
| Modules | nwidart/laravel-modules ^12.0 |
| Authentication | php-open-source-saver/jwt-auth ^2.8 with admin-api, tenant-api, user-api guards |
| Repository pattern | prettus/l5-repository ^2.10 |
| Queue/cache | Database queue and database cache defaults in config/queue.php and config/cache.php |
| Storage | Local/public disks plus s3 and backups3 in config/filesystems.php |
| External services | Firebase/FCM, Pusher, Stripe, AWS S3, SmsMisr |
| Runtime note | php artisan boots, but route:list fails against the local database because core_configs is missing |

## High-Level Foundation Architecture

```mermaid
flowchart LR
  AdminClient[Admin API client] --> Middleware[Language, timezone, auth, permission middleware]
  TenantClient[Tenant API client] --> Middleware
  CustomerClient[Customer API client] --> Middleware
  Middleware --> Routes[Module route providers]
  Routes --> Controllers[Controllers]
  Controllers --> Requests[Form requests]
  Controllers --> Services[Services]
  Services --> Repositories[Repositories]
  Repositories --> Models[Eloquent models]
  Models --> DB[(Single shared database)]
  Services --> Jobs[Queued jobs]
  Services --> Notifications[Notifications and FCM]
  Services -. future .-> Commerce[Products, carts, orders, payments, shipping]
```
