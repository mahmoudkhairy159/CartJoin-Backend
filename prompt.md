# Module Directory Structure Standardization Prompt

Standardize the internal directory structure and routing layout of **ALL modules** under `Modules/` to match `Modules/Admin` — the canonical reference module for this multitenant marketplace.

---

## Context

This is a Laravel 12 modular monolith (`nwidart/laravel-modules`) with 4 JWT guards in `config/auth.php`:

| Guard        | URL prefix     |
|--------------|----------------|
| `admin-api`  | `/api/admin/`  |
| `tenant-api` | `/api/tenant/` |
| `vendor-api` | `/api/vendor/` |
| `user-api`   | `/api/user/`   |

**Read before starting:**

- `AGENTS.md`
- `documentation/diagrams/architecture.md`

---

## Reference Module: `Modules/Admin`

Use Admin as the template for routes and providers. Use `Modules/Core` as the secondary reference for controller subfolder organization (Admin/Tenant/Api).

---

## 1. Top-Level Module Layout

Every module must have (create missing folders with `.gitkeep` where empty):

```
Modules/{Module}/
├── App/
│   ├── Contracts/
│   ├── Exports/              (if module has exports)
│   ├── Filters/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/        ← platform admin surface
│   │   │   ├── Tenant/       ← tenant admin surface
│   │   │   ├── Vendor/       ← vendor admin surface
│   │   │   └── User/          ← user surface
│   │   ├── Middleware/
│   │   └── Requests/
│   │       ├── Admin/{Resource}/
│   │       ├── Tenant/{Resource}/
│   │       ├── Vendor/{Resource}/
│   │       └── User/{Resource}/
│   ├── Imports/              (if applicable)
│   ├── Jobs/                 (if applicable)
│   ├── Listeners/            (if applicable)
│   ├── Models/
│   ├── Notifications/        (if applicable)
│   ├── Observers/            (if applicable)
│   ├── Providers/
│   │   ├── {Module}ServiceProvider.php
│   │   ├── RouteServiceProvider.php
│   │   └── EventServiceProvider.php (if events exist)
│   ├── Repositories/
│   ├── resources/            ← lowercase (Admin module convention)
│   │   ├── Admin/{Resource}/
│   │   ├── Tenant/{Resource}/
│   │   ├── Vendor/{Resource}/
│   │   └── User/{Resource}/
│   ├── Scopes/               (if applicable)
│   ├── Services/
│   └── Traits/               (if applicable)
├── config/
├── Database/
│   ├── migrations/
│   └── Seeders/
├── lang/
│   └── en/                  
│   └── ar/                  
├── resources/                ← Blade/views/assets (module-level)
├── routes/
│   ├── web.php
│   ├── admin-api.php
│   ├── tenant-api.php
│   ├── vendor-api.php
│   └── user-api.php               ← user-api surface 
├── module.json
├── composer.json             (if module already has one)
└── tests/
    ├── Feature/
    └── Unit/
```

---

## 2. RouteServiceProvider.php

Copy the exact pattern from `Modules/Admin/App/Providers/RouteServiceProvider.php`, changing only:

- `$name = '{Module}'`
- `$moduleNamespace = 'Modules\{Module}\App\Http\Controllers'`

It must register all 5 surfaces:

| Method                | Route file       | Prefix       | Controller namespace      |
|-----------------------|------------------|--------------|---------------------------|
| `mapWebRoutes()`      | `web.php`        | —            | `$moduleNamespace`        |
| `mapAdminApiRoutes()` | `admin-api.php`  | `api/admin`  | `$moduleNamespace\Admin`  |
| `mapTenantApiRoutes()`| `tenant-api.php` | `api/tenant` | `$moduleNamespace\Tenant` |
| `mapVendorApiRoutes()`| `vendor-api.php` | `api/vendor` | `$moduleNamespace\Vendor` |
| `mapApiRoutes()`      | `user-api.php`        | `api/user`   | `$moduleNamespace\Api`    |

---
note rename all route files from api.php to user-api.php and adjust the RouteServiceProvider for each module
## 3. Route Files

Each module must have all 5 route files.

### Populated routes

Follow Admin's style in `Modules/Admin/routes/admin-api.php`:

- Header comment block
- `Route::prefix('v1')->name('{surface}-api.')->group(function () { ... });`
- Use explicit FQCN imports: `use Modules\{Module}\App\Http\Controllers\{Surface}\{Controller};`
- Use `Route::controller(...)` groups (Admin convention)

### Empty surfaces

Stub only (like Admin's empty `tenant-api.php`, `vendor-api.php`, `api.php`):

```php
<?php

```

### Route name prefixes

| File             | Route name prefix |
|------------------|-------------------|
| `admin-api.php`  | `admin-api.`      |
| `tenant-api.php` | `tenant-api.`     |
| `vendor-api.php` | `vendor-api.`     |
| `user-api.php` instead of `api.php`       | `user-api.`       |

---

## 4. Controller / Request / Resource Placement

For modules that already have code (e.g. `Core`, `Area`, `Tenant`, `User`):

1. Move flat `App/Http/Controllers/*Controller.php` into the correct `{Admin|Tenant|Vendor|Api}/` subfolder.
2. Update PHP namespaces accordingly.
3. Move Form Requests into matching `Http/Requests/{Surface}/{Resource}/` folders.
4. Move API resources into `App/resources/{Surface}/{Resource}/` (lowercase `resources`).

**Admin module exception:** Admin's own controllers are still flat in `Http/Controllers/` but loaded via| `user-api.php` instead of `api.php`  with full FQCN. Either:

- **(Preferred)** move them to `Http/Controllers/Admin/` and update namespaces + route imports, OR
- leave Admin module controllers flat but ensure all **other** modules use subfolders.

---

## 5. Migrate Legacy Routes

Many stub modules still have old | `user-api.php` instead of `api.php`  content like:

```php
use Modules\Product\Http\Controllers\ProductController; // WRONG namespace
Route::middleware(['auth:sanctum'])->...
```

For each module with existing routes:

1. Identify which guard/surface each route belongs to.
2. Move route definitions to the correct file (`admin-api.php`, `tenant-api.php`, `vendor-api.php`, or| `user-api.php` instead of `api.php` ).
3. Fix controller imports to `Modules\{Module}\App\Http\Controllers\{Surface}\...`
4. Replace `auth:sanctum` with the correct guard: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, or `auth:user-api`.
5. Leave| `user-api.php` instead of `api.php`  as an empty stub after migration if no user-api routes exist.

Do **NOT** use a single shared| `user-api.php` instead of `api.php`  for admin routes anymore.

---

## Scope: All Modules

Process every directory under `Modules/` (~54–56 modules). Discover dynamically; do not hardcode the count.

Include at minimum:

Address, Admin, Area, AuditLog, Auth, Banner, Branch, Brand, Cart, Category, Cms, CommerceReport, Commission, ContactMessage, Core, Coupon, Currency, Dashboard, Faqs, FlashSale, GiftCard, ImportExport, Inventory, Loyalty, MarketplaceOperations, MediaUpload, Notification, Order, OrderReturn, Payment, PriceList, Pricing, Product, ProductVariant, Promotion, RecommendationEngine, Refund, Review, Search, Seo, Settings, SettlementPayout, Shipping, ShippingProvider, Storefront, SupportTicket, Tax, Tenant, User, Vendor, VendorAdmin, Wallet, Webhook, Wishlist

---

## Rules (Do Not Violate)

- **Do NOT** add business logic, new endpoints, or implement CRUD — structure + routing migration only.
- **Do NOT** change database migrations or model behavior.
- **Do NOT** commit unless explicitly asked.
- Preserve existing route URLs/paths where routes already work; only reorganize files/namespaces.
- Use `declare(strict_types=1);` in any new PHP files you create.
- Run `./vendor/bin/pint` on changed PHP files when done.
- Run `php artisan route:list --columns=method,uri,name,action` to verify no broken routes.
- Run `php artisan test` if quick smoke tests exist; report failures.

---

## Deliverables

1. **Checklist table:** Module | RouteServiceProvider ✓ | 5 route files ✓ | Controller subdirs ✓ | Legacy routes migrated ✓
2. **List** of modules that intentionally have empty surfaces (no routes for that actor yet).
3. **List** of any breaking namespace/import fixes that need follow-up feature work.
4. **Summary** of files changed per module (grouped logically).

---

## Suggested Execution Order

1. Audit all modules — diff against Admin reference.
2. Update/create `RouteServiceProvider.php` where not already matching Admin.
3. Create missing route stub files.
4. Scaffold missing `App/` subdirectories with `.gitkeep`.
5. Migrate existing controllers/requests/resources/routes into correct surface folders.
6. Fix broken imports and namespaces.
7. Pint + `route:list` verification.
8. Report completion checklist.

**Start with a full audit, then process modules in batches of 10, reporting progress after each batch.**
