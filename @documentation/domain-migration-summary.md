# Domain Migration Summary

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Migration Goal

Transform the cloned transport/fleet operations codebase into a clean Laravel Multitenancy E-Commerce foundation while preserving reusable infrastructure and removing transport-specific technical debt.

## Safe To Keep As Reusable Infrastructure

| Component | Keep because | Notes |
| --- | --- | --- |
| Admin module | Auth, roles, permissions, admin CRUD, OTP reset, import/export patterns | Rename or add permissions for commerce modules as they are built |
| Tenant module | Tenant organizations, tenant admins, branches, owners, tenant-side APIs | Refactor contract concepts before relying on them |
| User module | Account auth, OTP/social auth, profile, FCM, import/export patterns | Recast as Customer or Account and remove passenger/route fields |
| Area module | Country/state/city hierarchy and translations | Useful for shipping zones, addresses, tax regions, and localization |
| Notification module | Topics, subscriptions, FCM tokens, audience targeting | Retarget audiences to admins, tenant admins, customers, and vendors |
| Core module | Config, support tickets, contact messages, uploads, tags, colors, imports, reports scaffolding | Refactor dashboard/report queries away from transport data |
| Repository/service patterns | Consistent business layer and query abstraction | Use for commerce modules where the abstraction earns its keep |
| Jobs and queues | Imports, notifications, async processing | Reuse for catalog imports, order emails, inventory sync, payment webhooks |
| Middleware and guards | API language/timezone, auth, permissions, tenant restrictions | Keep admin-api, tenant-api, user-api |
| File/storage setup | Local/public/S3 disks and presigned upload flow | Reuse for product media, invoices, and tenant assets |

## Inherited Transport Domain Components

| Component | Why it is transport-specific | Recommendation |
| --- | --- | --- |
| Driver module | Driver accounts, licenses, sessions, driver FCM, driver APIs | Remove or replace with a purpose-built Vendor/Fulfillment actor only if required |
| Vehicle module | Vehicle brands/models/types, fleet vehicles, vehicle images/options | Remove and replace with Product/Catalog modules |
| HR module | Driver leave, resignation, payslip workflows | Remove unless a generic staff module is explicitly needed |
| Maintenance module | Fuel brands, gas stations, car washes, emergencies, service routes, maintenance routes | Already removed from current workspace; keep only as historical legacy cleanup note |
| TenantRoute references | Route shifts, route passengers, reroute requests | Remove unresolved references |
| Trip references | Trip requests, trip statuses, trip approval/cancel/split flows | Remove unresolved references |
| Driver API surface | auth:driver-api routes and middleware | Remove with Driver module or redesign for vendors/delivery partners |

## Recommended For Removal

- Driver module and driver routes.
- Vehicle module and vehicle routes, after confirming no reusable import helpers need extraction.
- HR module if it remains driver-specific.
- Maintenance module is already removed from the current workspace; verify no stale database tables or permissions remain in deployments.
- Trip and TenantRoute unresolved references.
- Transport-specific migrations such as route_shift_passengers, route_shift_reroute_requests, driver tables, vehicle tables, and maintenance route tables.
- Legacy permissions tied to drivers, vehicles, HR, maintenance, trips, route shifts, and dispatching.

## Recommended For Refactoring

- User module into Customer/Account semantics.
- TenantContract and contract supervision into e-commerce tenant plans, subscriptions, tenant agreements, or store entitlements. Requires Manual Review because TenantContract model files are missing.
- Core dashboard/report controllers into commerce dashboards and reports.
- Notification audience targeting from admin/tenant/driver/user to admin/tenant/customer/vendor.
- Area APIs to support addresses, shipping zones, and tax regions.
- Import/export templates from transport datasets to product, customer, inventory, and order datasets.

## Target E-Commerce Gaps

- Product catalog, variants, attributes, media, and translations.
- Category hierarchy and storefront visibility.
- Customer profiles, addresses, wishlists, and preferences.
- Cart and checkout flows.
- Orders, order items, statuses, returns, cancellations, refunds, and invoices.
- Inventory stock, reservations, warehouses/locations, and adjustments.
- Coupons, campaigns, discounts, and pricing rules.
- Payments, payment webhooks, refunds, and reconciliation.
- Shipping methods, rates, zones, tracking, and fulfillment providers.
- Vendor/store management if marketplace behavior is required.
- Commerce reports for sales, revenue, inventory, customers, payments, and tenant activity.
- Seeders and fixtures for the target commerce domain.
- PHPUnit feature tests for target APIs.

## Boot And Drift Risks

- TenantContract and ContractAdditionalRequest model files remain absent while services/controllers still reference them. TenantServiceProvider no longer registers those observers, so this is no longer the current boot blocker. Requires Manual Review.
- modules_statuses.json enables Reports, but Modules/Reports is absent.
- Driver routes use auth:driver-api, but config/auth.php does not define that guard.
- Admin contract middleware references missing TenantRoute and Trip classes.
