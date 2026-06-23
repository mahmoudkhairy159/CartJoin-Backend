# Area Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Area`
**Route files**: `user-api.php` (public), `admin-api.php` (admin management)

## Responsibility

Provides global geographic reference data: countries, states (governorates/provinces),
and cities — all with multilingual translations. Area data is **not tenant-scoped**;
it is shared across all tenants as a global lookup catalog.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Country` | `countries` | `code` (ISO 3166-1), `phone_code`, `currency_code`, `is_active` |
| `CountryTranslation` | `country_translations` | `country_id`, `locale`, `name` |
| `State` | `states` | `country_id`, `code`, `is_active` |
| `StateTranslation` | `state_translations` | `state_id`, `locale`, `name` |
| `City` | `cities` | `state_id`, `is_active` |
| `CityTranslation` | `city_translations` | `city_id`, `locale`, `name` |

## API Endpoints

```
// Public (no auth)
GET  /api/user/area/countries
GET  /api/user/area/states?country_id={id}
GET  /api/user/area/cities?state_id={id}

// Admin management
GET|POST         /api/admin/area/countries
GET|PUT|DELETE   /api/admin/area/countries/{country}
GET|POST         /api/admin/area/states
GET|PUT|DELETE   /api/admin/area/states/{state}
GET|POST         /api/admin/area/cities
GET|PUT|DELETE   /api/admin/area/cities/{city}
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
| `tenant_branches` | Branch location city/state reference |
| `shipping_zones` | `shipping_zone_regions` maps zone to countries/states/cities |
| `shipping_methods` | Carrier origin and destination resolution |
| `inventory_locations` | Warehouse location area reference |
| `tenant_settings` | `shipping_origin_country_id` for rate calculation |

## Dependencies

None — Area is global reference data consumed by other modules.
