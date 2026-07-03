# Area Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL).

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
GET    /api/admin/v1/area/countries/export                 exportCountries
GET    /api/admin/v1/area/countries/{id}                   show
POST   /api/admin/v1/area/countries                        store
PUT    /api/admin/v1/area/countries/{id}                   update
DELETE /api/admin/v1/area/countries/{id}                   destroy
PATCH  /api/admin/v1/area/countries/{id}/toggle-is-active  toggleIsActive

# States
GET    /api/admin/v1/area/states                           index
GET    /api/admin/v1/area/states/list-dropdown             listDropdown
GET    /api/admin/v1/area/states/export                    exportStates
GET    /api/admin/v1/area/states/country/{country_id}      getByCountryId
GET    /api/admin/v1/area/states/{id}                      show
POST   /api/admin/v1/area/states                           store
PUT    /api/admin/v1/area/states/{id}                      update
DELETE /api/admin/v1/area/states/{id}                      destroy
PATCH  /api/admin/v1/area/states/{id}/toggle-is-active     toggleIsActive

# Cities
GET    /api/admin/v1/area/cities                           index
GET    /api/admin/v1/area/cities/list-dropdown             listDropdown
GET    /api/admin/v1/area/cities/export                    exportCities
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
