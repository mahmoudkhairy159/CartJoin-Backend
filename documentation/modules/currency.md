# Currency Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Currency`
**Guards**: `admin-api` (write), `tenant-api` / `vendor-api` / `user-api` (read-only)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P0 — foundational; must run before Cart, Order, Payment, PriceList, GiftCard, Wallet, SettlementPayout, ShippingProvider

> **Status: Implemented.** Full admin CRUD (activate/deactivate) plus
> read-only Tenant/Vendor/User surfaces are live. **Cart is a live consumer**:
> `Modules\Cart\App\Services\CartService::resolveCurrencyId()` resolves a new
> cart's currency via the producer-owned
> `CurrencyServiceInterface::findDefault()` contract (constitution Principle
> II — 056-currency-audit), preferring `config('cart.default_currency')` and
> falling back to the first currency row. The remaining modules that will
> reference `currency_id` (Order, Payment, PriceList, GiftCard, Wallet,
> SettlementPayout, ShippingProvider) are still planned.

## Responsibility

Manages the global list of ISO 4217 currencies available on the platform.
Currencies are **platform-level (not tenant-scoped)** reference data and are
referenced by FK (`currency_id`) from all modules that deal with monetary values.

- **Admin** is the only surface that can create/update/activate/deactivate a
  currency.
- **Tenant admins** select their store's active currency from this list via
  `tenant_settings.currency_id` (read-only browsing + dropdown).
- **Vendors** read the catalog for pricing/FX context (read-only).
- **Users** see the active catalog on the storefront (read-only).

Financial records (orders, payments, refunds, etc.) each store a direct
`currency_id` FK for referential integrity.

> **Tenant isolation note:** Currency is global reference data with no
> `tenant_id`, so the constitution's tenant-scoping rules do not apply. There is
> no tenant context to resolve and no 404-on-wrong-tenant behaviour here.

## Architecture (Vendor-style layering)

Built on `Modules/BaseModule`, following the project's
`Controller → ServiceInterface → Service → Repository → Model` convention:

```
Http/Controllers/{Admin,Tenant,Vendor,User}/CurrencyController   ← extends BaseController
        │  (dependency-injects CurrencyServiceInterface)
        ▼
Contracts/CurrencyServiceInterface   ← extends BaseServiceInterface
        │
        ▼
Services/CurrencyService             ← extends BaseService
        │  (stamps created_by/updated_by from admin-api guard)
        ▼
Repositories/CurrencyRepository      ← extends CustomBaseRepository (prettus)
        │
        ▼
Models/Currency, Models/CurrencyTranslation   ← Translatable + Filterable + HasActiveScope
```

- `BaseController` provides the shared `handleIndex/handleShow/handleStore/
  handleUpdate/handleDestroy` action bodies and `ApiResponseTrait`; each
  concrete controller supplies only the overridable hooks
  (`resourceClass`, `collectionClass`, `indexFilters`, `indexWith`,
  `createdMessage`, …) and its guard-specific permission middleware.
- `CurrencyServiceProvider` binds `CurrencyServiceInterface → CurrencyService`
  and merges `config/acl.php` into the global `acl` config key (same pattern as
  the `Vendor` and `Core` modules). `CurrencyServiceInterface` exposes
  `findByCode(string $code)` (throws on miss) for the admin/tenant CRUD surface
  and `findDefault(string $preferredCode): ?Currency` (never throws; returns
  null only on an empty table) for cross-module consumers — `Modules\Cart\App\
  Services\CartService::resolveCurrencyId()` uses `findDefault()` to resolve a
  new cart's currency with graceful fallback to the first currency row
  (REQ-056-002, 056-currency-audit, constitution Principle II).
- RBAC is the project's custom config-driven middleware, NOT spatie:
  - Admin:    `permission:currencies.{show|create|update|destroy}`
  - Tenant:   `tenantPermission:currencies.show`
  - Vendor:   `vendorPermission:currencies.show`
  - User:     authenticated only (no permission check)

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Currency` | `currencies` | `code` (ISO 4217, unique), `symbol`, `exchange_rate` (relative to USD), `is_active` (0=Inactive, 1=Active), `created_by`, `updated_by` |
| `CurrencyTranslation` | `currency_translations` | `currency_id`, `locale`, `name` |

- `Currency` uses `Astrotomic\Translatable` (`$translatedAttributes = ['name']`),
  `EloquentFilter\Filterable` (`modelFilter()` → `CurrencyFilter`), and the
  global `App\Scopes\ActiveScope` via `HasActiveScope` (inactive rows are hidden
  from non-admin surfaces automatically).
- Relations: `createdBy` / `updatedBy` → `Modules\Admin\App\Models\Admin`,
  `translations` → `CurrencyTranslation`.

## Migrations

| File | Table | Notes |
|---|---|---|
| `2026_06_20_004000_create_currencies_table.php` | `currencies` | Runs before all modules that reference currencies |
| `2026_06_20_004001_create_currency_translations_table.php` | `currency_translations` | Astrotomic-translatable translation rows |
| `2026_08_22_120000_add_currency_id_to_countries_table.php` | `countries` | Nullable `currency_id` FK → currencies (`restrictOnDelete`); lives in Currency because Area migrates first |

## Seeders

| Seeder | Notes |
|---|---|
| `CurrencySeeder` | Builds unique ISO codes from `database/data/countries.json` (`currency`, `currency_name`, `currency_symbol`); `updateOrCreate` by `code`; USD-relative rates for common MENA/global codes |
| `CurrencyDatabaseSeeder` | Calls `CurrencySeeder` |

`DatabaseSeeder` runs `CurrencySeeder` **before** `CountrySeeder` so countries can resolve `currency_id`.

## Database Tables

### `currencies`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar(10) | unique; ISO 4217 (3 uppercase letters, e.g. USD) |
| `symbol` | varchar(10) | nullable |
| `exchange_rate` | decimal(15,6) | default `1.000000` (relative to USD) |
| `created_by` | bigint unsigned | nullable; index (FK → admins, audit) |
| `updated_by` | bigint unsigned | nullable; index (FK → admins, audit) |
| `is_active` | tinyint unsigned | default `1` (0=Inactive, 1=Active); index |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `currency_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `currency_id` | bigint unsigned | FK → currencies, cascade |
| `locale` | varchar | index |
| `name` | varchar | — |

Unique: `(currency_id, locale)`

---

## Modules That Reference `currency_id`

| Module | Table | Nullable |
|---|---|---|
| Area | `countries` | yes (nullable FK, `restrictOnDelete`) |
| Tenant | `tenant_settings` | yes (nullable, `onDelete('set null')`) |
| PriceList | `price_lists` | no |
| Cart | `carts` | no |
| Order | `orders` | no |
| Payment | `payment_intents` | no |
| Payment | `payments` | no |
| Payment | `refunds` | no |
| GiftCard | `gift_cards` | no |
| Wallet | `wallet_accounts` | no |
| SettlementPayout | `payouts` | no |
| ShippingProvider | `provider_rate_quotes` | no |

## API Endpoints

### Admin surface (`api/admin/v1/currencies`, guard `admin-api`) — the ONLY write surface

```
GET     /api/admin/v1/currencies                 index            currencies.show
GET     /api/admin/v1/currencies/list-dropdown   listDropdown     currencies.show   (lightweight picker)
POST    /api/admin/v1/currencies                 store            currencies.create
GET     /api/admin/v1/currencies/{id}            show             currencies.show
PUT     /api/admin/v1/currencies/{id}            update           currencies.update
DELETE  /api/admin/v1/currencies/{id}            destroy          currencies.destroy
POST    /api/admin/v1/currencies/{id}/activate   activate         currencies.update
POST    /api/admin/v1/currencies/{id}/deactivate deactivate       currencies.update
```

### Tenant surface (`api/tenant/v1/currencies`, guard `tenant-api`) — read-only, active only

```
GET     /api/tenant/v1/currencies               index          tenantPermission:currencies.show
GET     /api/tenant/v1/currencies/list-dropdown listDropdown   tenantPermission:currencies.show
GET     /api/tenant/v1/currencies/{id}          show           tenantPermission:currencies.show
```

### Vendor surface (`api/vendor/v1/currencies`, guard `vendor-api`) — read-only, active only

```
GET     /api/vendor/v1/currencies        index   vendorPermission:currencies.show
GET     /api/vendor/v1/currencies/{id}   show    vendorPermission:currencies.show
```

### User surface (`api/user/v1/currencies`, guard `user-api`) — storefront read-only, active only

```
GET     /api/user/v1/currencies        index   (authenticated only)
GET     /api/user/v1/currencies/{id}   show    (authenticated only)
```

## Request / Response Shapes

### `StoreCurrencyRequest` / `UpdateCurrencyRequest`

```jsonc
{
  "en":  { "name": "US Dollar" },          // required per supported locale
  "ar":  { "name": "دولار أمريكي" },        // required per supported locale
  "code": "USD",                            // required, regex /^[A-Z]{3}$/, unique:currencies,code
  "symbol": "$",                            // nullable, max:10
  "exchange_rate": 1.000000,                // nullable, numeric, min:0, decimal:0,6
  "is_active": 1                            // nullable, in:0,1
}
```

- `UpdateCurrencyRequest` ignores the current row on the `code` unique rule
  (`Rule::unique(...)->ignore($id)`).
- `created_by` / `updated_by` are **not** accepted from the body; the service
  stamps them from `Auth::guard('admin-api')->id()`.

### Admin resource (`CurrencyResource`)

```jsonc
{
  "id": 1,
  "name": "US Dollar",                 // translated (default locale)
  "code": "USD",
  "symbol": "$",
  "exchange_rate": "1.000000",          // cast to string (decimal:6)
  "is_active": 1,
  "translations": [ /* full locale rows, when loaded */ ],
  "created_by": 3, "updated_by": 3,
  "created_at": "...", "updated_at": "...",
  "created_by_admin": { /* whenLoaded */ },
  "updated_by_admin": { /* whenLoaded */ }
}
```

The paginated index/collection uses the lighter `BaseCurrencyResource` shape;
the dropdown uses `CurrencyDropdownResource` (`{id, name}` via
`AdminDropdownResourceTrait`). Tenant/Vendor resources omit the audit columns;
the User resource exposes only `{id, name, code, symbol}`.

## Filters (`CurrencyFilter`)

Applied via `?...` query params on every index/dropdown call:

- `search` — LIKE on `code` / `symbol` + `orWhereTranslationLike('name')`
- `code` — LIKE on `code`
- `isActive` — exact `is_active` (non-admin surfaces force `isActive=1`)
- `createdBy` / `updatedBy` — exact admin id
- `exchangeRateRange` — `whereBetween('exchange_rate', [min, max])`
- `dateRange` — `whereBetween('created_at', [from, to])`

## Business Rules

- Currency codes must be valid ISO 4217 codes (3 uppercase letters, e.g. `USD`,
  `EUR`, `SAR`).
- `exchange_rate` is relative to USD (USD = `1.000000`).
- Only active currencies may be selected by tenants or used in new financial
  records.
- **Deactivating** a currency (`POST .../{id}/deactivate`) does not alter
  existing records; it only prevents new usage.
- Currency records are **never hard-deleted** — soft-deactivate via
  `is_active = 0` (or `DELETE` for cleanup of an unreferenced row, which the
  admin `destroy` action still permits under the `currencies.destroy`
  permission).
- `onDelete('restrict')` on all non-nullable FK columns prevents accidental
  deletion of a currency still referenced in active records.
- Non-admin surfaces (tenant/vendor/user) always pass `['isActive' => 1]`, so
  inactive currencies are never exposed regardless of the global `ActiveScope`.

## Localization & Permissions

- Lang files: `lang/en/app.php`, `lang/ar/app.php` under
  `currency::app.{admin|tenant|vendor}.currencies.*` (created/updated/deleted/
  activated/deactivated/not-found messages).
- ACL group `currencies` (sort `10`) defined in `config/acl.php`, merged into the
  global `acl` config by `CurrencyServiceProvider`; surfaced in the admin role
  editor via `core()->getACL()`.

## File Map

```
Modules/Currency/
├── App/
│   ├── Contracts/CurrencyServiceInterface.php
│   ├── Filters/CurrencyFilter.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/CurrencyController.php
│   │   │   ├── Tenant/CurrencyController.php
│   │   │   ├── Vendor/CurrencyController.php
│   │   │   └── User/CurrencyController.php
│   │   └── Requests/Admin/Currency/{Store,Update}CurrencyRequest.php
│   ├── Models/{Currency,CurrencyTranslation}.php
│   ├── Providers/{Currency,Event,Route}ServiceProvider.php
│   ├── Repositories/CurrencyRepository.php
│   ├── Services/CurrencyService.php
│   └── resources/
│       ├── Admin/Currency/{Base,}Currency{Resource,Collection},Dropdown{Resource,Collection}.php
│       ├── Tenant/Currency/{CurrencyResource,CurrencyCollection}.php
│       ├── Vendor/Currency/{CurrencyResource,CurrencyCollection}.php
│       └── User/Currency/{CurrencyResource,CurrencyCollection}.php
├── config/{config,acl}.php
├── Database/migrations/2026_06_20_00400{0,1}_*.php
├── lang/{en,ar}/app.php
└── routes/{admin,tenant,vendor,user}-api.php
```
