# Feature Development Guide

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Development Posture

Build future work for the Laravel Multitenancy E-Commerce target domain. Preserve reusable Laravel infrastructure, but do not extend Driver, Vehicle, HR, Trip, or TenantRoute concepts for new commerce behavior.

## Add A New Commerce Module

Follow the existing nwidart shape: Modules/<Name>/App for code, Modules/<Name>/routes for routes, module migrations under Database/migrations or database/migrations, module.json for metadata, and service/route providers. Register status in modules_statuses.json.

Recommended first modules are Product, Category, Customer, Cart, Order, Inventory, Coupon, Payment, Shipping, Vendor, and Reports.

## Add A New API

1. Add the route to admin-api.php, tenant-api.php, or api.php.
2. Add the controller under the matching surface namespace.
3. Add FormRequest validation with tenant ownership rules.
4. Add Resource/Collection output.
5. Add guard and permission middleware.
6. Add service/repository methods when business logic or queries are reusable.
7. Add tests after Artisan boot is repaired.

## Add Tenant-Aware Commerce Models

- Use tenant_id for tenant-owned records.
- Use commerce-specific relationships such as product_id, product_variant_id, category_id, customer_id, cart_id, order_id, payment_id, shipment_id, vendor_id, and inventory_location_id.
- Add foreign keys and indexes in migrations.
- Validate tenant ownership for every cross-table reference.
- In tenant APIs, force tenant scope from the authenticated tenant admin.
- In customer APIs, prevent cross-tenant reads and writes even when IDs are guessed.
- In admin APIs, preserve platform permission checks and any future tenant restriction model.

## Suggested Module Order

1. Product and Category.
2. Customer profile and addresses.
3. Cart and checkout draft state.
4. Order and order items.
5. Inventory and stock reservations.
6. Payment with Stripe webhook handling.
7. Shipping zones, methods, rates, and tracking.
8. Coupons and promotions.
9. Reports and dashboards.

## Add Jobs, Events, Listeners

Use module-local Jobs, Events, and Listeners folders. Implement ShouldQueue for asynchronous jobs and store IDs instead of large model graphs. Good commerce candidates include product import, inventory import, order confirmation, payment webhook processing, invoice generation, and notification dispatch.

## Add Permissions

Add admin permissions to config/acl.php and tenant permissions to config/tenant_acl.php. Protect controllers with permission or tenantPermission middleware. Prefer commerce permission names such as products.show, products.create, orders.update, inventory.adjust, coupons.destroy, and reports.export.

## Add Migrations

Keep migrations in the owning module, add tenant indexes, use composite unique constraints for tenant-scoped natural keys, and add soft deletes only where restore/force-delete behavior exists. Avoid referencing legacy transport tables from new commerce migrations.
