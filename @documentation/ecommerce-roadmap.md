# E-Commerce Roadmap

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Phase 1: Stabilize The Foundation

- Fix or remove missing TenantContract and ContractAdditionalRequest references before relying on contract flows.
- Disable or recreate the missing Reports module.
- Decide whether tenant contracts become plans/subscriptions or are removed.
- Remove driver-api guard usage unless a redesigned commerce actor needs it.
- Run php artisan route:list after local database readiness is fixed and regenerate API references from runtime metadata.

## Phase 2: Remove Legacy Transport Surface

- Remove Driver, Vehicle, and HR modules; Maintenance has already been removed from active configuration after verifying dependencies.
- Remove Trip and TenantRoute references from middleware, services, migrations, reports, dashboards, and requests.
- Delete or quarantine transport-specific permissions, route files, jobs, imports, exports, and seeders.
- Keep generic helpers by extracting them into Core or a shared support layer before deleting modules.

## Phase 3: Establish Commerce Domain Core

- Add Product, Category, Customer, Cart, Order, Inventory, Coupon, Payment, Shipping, and Report modules.
- Define tenant-aware schemas with tenant_id and commerce-specific foreign keys.
- Build admin and tenant-admin CRUD for catalog, pricing, stock, and orders.
- Reuse notification infrastructure for order, payment, stock, and account events.
- Reuse file upload infrastructure for product media and tenant assets.

## Phase 4: Customer And Storefront APIs

- Refactor User into Customer/Account APIs.
- Add customer addresses, cart operations, checkout, order history, payment confirmation, coupon application, and notification preferences.
- Add public catalog browsing APIs with tenant scoping, localization, search, filters, and pagination.

## Phase 5: Operations, Reporting, And Quality

- Implement commerce dashboards and reports.
- Add import/export templates for products, inventory, customers, and orders.
- Add tests for tenant isolation, permissions, checkout, payments, inventory reservations, and order state transitions.
- Add observability around jobs, payment webhooks, queue failures, and notification delivery.
