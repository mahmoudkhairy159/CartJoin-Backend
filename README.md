# Laravel Multitenancy E-Commerce Single DB

Laravel foundation for building a multitenant e-commerce platform on one shared database. The current codebase provides reusable platform infrastructure: authentication, authorization, tenant administration, user accounts, location data, notifications, support tickets, imports, exports, file uploads, queues, cache, and shared API patterns.

## Current Scope

- Laravel 12 modular monolith using `nwidart/laravel-modules`.
- Single database multitenancy with tenant-owned records scoped by `tenant_id`.
- JWT guards for platform admins, tenant admins, and users.
- Reusable modules: Admin, Area, Core, Notification, Tenant, and User.
- Commerce modules still to implement: Products, Categories, Carts, Orders, Inventory, Coupons, Payments, Shipping, Customer Management, Vendor Management, Vendor Admin guard/workflows, and marketplace operations.

## Documentation

Start with [@documentation/README.md](@documentation/README.md) for the architecture notes, active modules, API surfaces, multitenancy guidance, and commerce roadmap.

## Useful Commands

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan test
```

## Development Notes

Keep tenant-owned commerce data scoped by `tenant_id`, reuse existing FormRequest/Service/Repository/Resource conventions, and add permissions for every new admin or tenant workflow.
