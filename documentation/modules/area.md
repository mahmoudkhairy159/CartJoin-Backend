# Area Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL); compliance audit `023-area-audit` merged 2026-07-25 (Cities migration `down()` corrected; `tenant_acl.php`/`vendor_acl.php` added; `countries.export` registered).

**Namespace**: `Modules\Area`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`

## Responsibility

Provides global geographic reference data: countries, states (governorates/provinces),
and cities — all with multilingual translations. Area data is **not tenant-scoped**;
it is shared across all tenants as a global lookup catalog.

## Architecture

Follows the Service Interface → Service → Repository → Model pattern consistent with the rest of the application.

```
Controller
  └── ServiceInterface (DI-bound in AreaServiceProvider)
        └── Service (extends BaseService)
              └── Repository (extends CustomBaseRepository)
                    └── Model (Astrotomic Translatable)
```

### Key Classes

| Layer | Class |
|---|---|
| Interface | `CountryServiceInterface`, `StateServiceInterface`, `CityServiceInterface` |
| Service | `CountryService`, `StateService`, `CityService` |
| Repository | `CountryRepository`, `StateRepository`, `CityRepository` |
| Filter | `CountryFilter`, `StateFilter`, `CityFilter` (EloquentFilter) |
| Export | `CountriesExport`, `StatesExport`, `CitiesExport` (BaseExportFile) |

### ACL Config Files

Area ships three ACL catalogs, all merged into the platform config by
`AreaServiceProvider::registerConfig()` (Constitution Principle IV):

| File | Merged Into | Surface | Notes |
|---|---|---|---|
| `config/acl.php` | `config('acl')` | admin | Includes `countries.export`, `states.export`, `cities.export` alongside the standard `show`/`create`/`update`/`destroy` keys per group. |
| `config/tenant_acl.php` | `config('tenant_acl')` | tenant | **Structural** — registered read `.show` keys for future use. No permission middleware is wired to any existing tenant read route, so tenant behavior is unchanged. |
| `config/vendor_acl.php` | `config('vendor-acl')` | vendor | **Structural** — registered `vendor.{resource}.show` keys (platform convention) for future use. No permission middleware is wired to any existing vendor read route, so vendor behavior is unchanged. |

### Compliance Notes (`023-area-audit`)

- **Cities migration `down()` corrected (REQ-023-001).** The
  `2024_03_02_122413_create_cities_table` migration's `down()` previously
  targeted `countries` to drop foreign keys/indexes that belong to `cities`,
  so `migrate:rollback` threw. Dropping a table implicitly removes its FKs and
  indexes, so `down()` is now a single `Schema::dropIfExists('cities')` —
  Constitution Principle V (every migration MUST have a matching `down()`).
- **`countries.export` registered (REQ-023-004).** The admin
  `area/countries/export` route already carried `permission:countries.export`
  middleware, but the key was missing from `config/acl.php`, denying every
  admin unconditionally. It is now registered alongside `states.export` /
  `cities.export`, so admins granted the permission can export.
- **Tenant/Vendor ACL files added (REQ-023-002 / REQ-023-003).** Required by
  Principle IV; see the ACL Config Files table above. Zero behavior change to
  existing Tenant/Vendor read endpoints.
- **REQ-023-005 (repository interfaces) intentionally skipped.** It was the
  explicitly-optional hardening item in `023-area-audit`; US1 (CRITICAL) and
  US2 (HIGH) — the items required for full constitutional compliance — are
  complete. Area's services continue to type-hint the concrete
  `CountryRepository` / `StateRepository` / `CityRepository`.

### Admin Controllers
Extend `BaseController` — use `handleIndex`, `handleShow`, `handleStore`, `handleUpdate`, `handleDestroy`, `handleExport`.

### User / Tenant / Vendor Controllers
Use plain `Controller` + `ApiResponseTrait`, inject service interfaces directly.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Country` | `countries` | `code` (ISO 3166-1), `phone_code`, `currency_code`, `is_active` |
| `CountryTranslation` | `country_translations` | `country_id`, `locale`, `name` |
| `State` | `states` | `country_id`, `code`, `is_active` |
| `StateTranslation` | `state_translations` | `state_id`, `locale`, `name` |
| `City` | `cities` | `state_id`, `country_id`, `is_active` |
| `CityTranslation` | `city_translations` | `city_id`, `locale`, `name` |

## API Endpoints

### Admin (`admin-api` guard)

```
# Countries
GET    /api/admin/v1/area/countries                        index (filterable: search, isActive, code)
GET    /api/admin/v1/area/countries/list-dropdown          listDropdown
GET    /api/admin/v1/area/countries/export                 exportCountries  (permission: countries.export)
GET    /api/admin/v1/area/countries/{id}                   show
POST   /api/admin/v1/area/countries                        store
PUT    /api/admin/v1/area/countries/{id}                   update
DELETE /api/admin/v1/area/countries/{id}                   destroy
PATCH  /api/admin/v1/area/countries/{id}/toggle-is-active  toggleIsActive

# States
GET    /api/admin/v1/area/states                           index
GET    /api/admin/v1/area/states/list-dropdown             listDropdown
GET    /api/admin/v1/area/states/export                    exportStates     (permission: states.export)
GET    /api/admin/v1/area/states/country/{country_id}      getByCountryId
GET    /api/admin/v1/area/states/{id}                      show
POST   /api/admin/v1/area/states                           store
PUT    /api/admin/v1/area/states/{id}                      update
DELETE /api/admin/v1/area/states/{id}                      destroy
PATCH  /api/admin/v1/area/states/{id}/toggle-is-active     toggleIsActive

# Cities
GET    /api/admin/v1/area/cities                           index
GET    /api/admin/v1/area/cities/list-dropdown             listDropdown
GET    /api/admin/v1/area/cities/export                    exportCities     (permission: cities.export)
GET    /api/admin/v1/area/cities/country/{country_id}      getByCountryId
GET    /api/admin/v1/area/cities/state/{state_id}          getByStateId
GET    /api/admin/v1/area/cities/{id}                      show
POST   /api/admin/v1/area/cities                           store
PUT    /api/admin/v1/area/cities/{id}                      update
DELETE /api/admin/v1/area/cities/{id}                      destroy
PATCH  /api/admin/v1/area/cities/{id}/toggle-is-active     toggleIsActive
```

### Tenant (`tenant-api` guard, auth required)

```
GET  /api/tenant/v1/area/countries                        index (isActive=1)
GET  /api/tenant/v1/area/countries/{id}                   show
GET  /api/tenant/v1/area/states                           index (?country_id filter)
GET  /api/tenant/v1/area/states/country/{country_id}      getByCountryId
GET  /api/tenant/v1/area/states/{id}                      show
GET  /api/tenant/v1/area/cities                           index (?country_id, ?state_id filter)
GET  /api/tenant/v1/area/cities/country/{country_id}      getByCountryId
GET  /api/tenant/v1/area/cities/state/{state_id}          getByStateId
GET  /api/tenant/v1/area/cities/{id}                      show
```

### Vendor (`vendor-api` guard, auth required)

```
GET  /api/vendor/v1/area/countries                        index (isActive=1)
GET  /api/vendor/v1/area/countries/{id}                   show
GET  /api/vendor/v1/area/states                           index (?country_id filter)
GET  /api/vendor/v1/area/states/country/{country_id}      getByCountryId
GET  /api/vendor/v1/area/states/{id}                      show
GET  /api/vendor/v1/area/cities                           index (?country_id, ?state_id filter)
GET  /api/vendor/v1/area/cities/country/{country_id}      getByCountryId
GET  /api/vendor/v1/area/cities/state/{state_id}          getByStateId
GET  /api/vendor/v1/area/cities/{id}                      show
```

### User (`user-api` guard, public — no auth required)

```
GET  /api/user/v1/area/countries                          index (isActive=1)
GET  /api/user/v1/area/countries/{id}                     show
GET  /api/user/v1/area/states                             index (?country_id filter)
GET  /api/user/v1/area/states/country/{country_id}        getByCountryId
GET  /api/user/v1/area/states/{id}                        show
GET  /api/user/v1/area/cities                             index (?country_id, ?state_id filter)
GET  /api/user/v1/area/cities/country/{country_id}        getByCountryId
GET  /api/user/v1/area/cities/state/{state_id}            getByStateId
GET  /api/user/v1/area/cities/{id}                        show
```

## Database Tables

### `countries`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar(10) | unique |
| `phone_code` | varchar | nullable |
| `longitude` | decimal(10,7) | — |
| `latitude` | decimal(10,7) | — |
| `updated_by` | bigint unsigned | nullable; soft ref (no FK) |
| `created_by` | bigint unsigned | nullable; soft ref (no FK) |
| `is_active` | tinyint | default `1`; indexed |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `country_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `country_id` | bigint unsigned | FK → countries, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | — |

Unique: `(country_id, locale)`

---

### `states`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `country_id` | bigint unsigned | FK → countries, cascade; indexed |
| `code` | varchar(10) | nullable |
| `longitude` | decimal(10,7) | nullable |
| `latitude` | decimal(10,7) | nullable |
| `updated_by` | bigint unsigned | nullable; soft ref (no FK) |
| `created_by` | bigint unsigned | nullable; soft ref (no FK) |
| `is_active` | tinyint | default `1`; indexed |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `state_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `state_id` | bigint unsigned | FK → states, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | — |

Unique: `(state_id, locale)`

---

### `cities`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `state_id` | bigint unsigned | FK → states, cascade; indexed |
| `country_id` | bigint unsigned | FK → countries, cascade; indexed |
| `longitude` | decimal(10,7) | nullable |
| `latitude` | decimal(10,7) | nullable |
| `updated_by` | bigint unsigned | nullable; soft ref (no FK) |
| `created_by` | bigint unsigned | nullable; soft ref (no FK) |
| `is_active` | tinyint | default `1`; indexed |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `city_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `city_id` | bigint unsigned | FK → cities, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | — |

Unique: `(city_id, locale)`

---

## Commerce Usage

| Consumer | How Area is Used |
|---|---|
| `user_addresses` | `city_id`, `state_id`, `country_id` FK references |
| `vendor_addresses` | `city_id`, `state_id`, `country_id` FK references |
| `tenant_branches` | Branch location city/state reference |
| `shipping_zones` | `shipping_zone_regions` maps zone to countries/states/cities |
| `shipping_methods` | Carrier origin and destination resolution |
| `inventory_locations` | Warehouse location area reference |
| `tenant_settings` | `shipping_origin_country_id` for rate calculation |

## Dependencies

None — Area is global reference data consumed by other modules.
