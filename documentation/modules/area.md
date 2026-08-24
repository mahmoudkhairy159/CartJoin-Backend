# Area Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL); compliance audit `023-area-audit` merged 2026-07-25 (Cities migration `down()` corrected; `tenant_acl.php`/`vendor_acl.php` added; `countries.export` registered), followed by a post-audit review pass on 2026-07-25 that fixed the tenant ACL merge key, added the missing translation keys, unified the read surfaces behind `GeoReadController`, and normalized the vendor response envelope.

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
| Capability contract | `ScopedByCountryInterface` (State, City), `ScopedByStateInterface` (City) |
| Service | `CountryService`, `StateService`, `CityService` |
| Repository | `CountryRepository`, `StateRepository`, `CityRepository` |
| Filter | `CountryFilter`, `StateFilter`, `CityFilter` (EloquentFilter) |
| Export | `CountriesExport`, `StatesExport`, `CitiesExport` (BaseExportFile) |
| Shared read controller | `Http/Controllers/Concerns/GeoReadController` + `ReadsByCountry` / `ReadsByState` traits |

### ACL Config Files

Area ships three ACL catalogs, all merged into the platform config by
`AreaServiceProvider::registerConfig()` (Constitution Principle IV):

| File | Merged Into | Surface | Notes |
|---|---|---|---|
| `config/acl.php` | `config('acl')` | admin | Includes `countries.export`, `states.export`, `cities.export` alongside the standard `show`/`create`/`update`/`destroy` keys per group. |
| `config/tenant_acl.php` | `config('tenant-acl')` | tenant | **Structural** — registered read `.show` keys for future use. No permission middleware is wired to any existing tenant read route, so tenant behavior is unchanged. |
| `config/vendor_acl.php` | `config('vendor-acl')` | vendor | **Structural** — registered `vendor.{resource}.show` keys (platform convention) for future use. No permission middleware is wired to any existing vendor read route, so vendor behavior is unchanged. |

> **Merge keys are hyphenated.** `App\Helpers\Core::getTenantACL()` / `getVendorACL()`
> read `config('tenant-acl')` and `config('vendor-acl')`. Merging a tenant catalog
> into `tenant_acl` (underscore) parses fine and passes a naive config assertion,
> but the group never reaches the platform permission catalog. The three merges
> run once at the end of `registerConfig()`, outside its per-file loop.

Each ACL entry's `name` is a translation key resolved at render time by
`Core::localizePermissionGroup()`. Group labels point at
`area::app.{tenant,vendor}-acl.{group}.{group}` and permission labels at
`…{group}.show`; the lang arrays are nested one level per group because
Laravel's dotted lookup cannot resolve a flat `'countries.show'` key nested
inside a group. A missing entry renders the raw `area::app.…` string in the UI
rather than erroring, so `AreaAclRegressionTest` asserts every label resolves.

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
- **REQ-023-005 (repository interfaces) intentionally skipped — and this is the
  correct call, not a deferral.** Every other module in the platform has its
  services inject the concrete Repository directly; only the Service is bound
  behind an interface. Area matches that convention, so the requirement should
  be considered closed rather than carried forward.

### Post-Audit Review (2026-07-25)

A follow-up review of the merged audit found and fixed four further issues:

- **Tenant ACL merge key was `tenant_acl`, not `tenant-acl`.** The file existed
  and parsed, but the groups never appeared in `Core::getTenantACL()`, so
  REQ-023-002 was satisfied on paper only. The three ACL merges also ran once
  per config file because they sat inside `registerConfig()`'s directory loop;
  they now run once, after it.
- **Missing translation keys.** `area::app.{countries,states,cities}.not-found`
  and `.is-active-updated-successfully` were referenced by controllers but
  absent from `lang/en` and `lang/ar` (so those responses echoed raw keys), as
  were all of the new `tenant-acl` / `vendor-acl` labels. All are now present in
  both locales.
- **Vendor list responses had no pagination.** `Vendor/*Collection` relied on
  `$collects` alone while Tenant/User returned a `{data, pagination}` envelope.
  All three surfaces now share one envelope, and their detail resources expose
  the same fields.
- **`CacheKeysType::STATES_CACHE` was defined as the string `'CITIES_CACHE'`.**
  Because both constants resolved to the same value, `CacheServiceProvider`'s
  keyed array collapsed the two entries and the states closure silently replaced
  the cities one. (`app/Types/CacheKeysType.php`, outside the module.)

### Admin Controllers
Extend `BaseController` — use `handleIndex`, `handleShow`, `handleStore`, `handleUpdate`, `handleDestroy`, `handleExport`.

### User / Tenant / Vendor Controllers

All nine read-only controllers extend
`Modules\Area\App\Http\Controllers\Concerns\GeoReadController` and carry no logic
of their own — they supply the guard name, the service, the Resource/Collection
classes, the selected columns and the not-found message. `getByCountryId` comes
from the `ReadsByCountry` trait (State, City) and `getByStateId` from
`ReadsByState` (City), each backed by the matching capability contract.

Behaviour guaranteed by the base class, for every surface:

- List endpoints return `{data, pagination}` and are pinned to `isActive => 1`;
  `country_id` / `state_id` query params narrow the list further.
- `show()` returns 404 for an inactive record. This is enforced explicitly
  rather than left to `App\Scopes\ActiveScope`, which the tenant guard bypasses.
- `user-api` is public (`requiresAuthentication()` returns `false`); `tenant-api`
  and `vendor-api` sit behind `auth:<guard>`.

Before this refactor each surface held its own byte-identical copy of these
methods (~700 duplicated lines), which is how the Vendor pagination drift went
unnoticed.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Country` | `countries` | `code` (ISO 3166-1), `phone_code`, `timezone` (IANA), `currency_id` (nullable FK → currencies), `is_active` |
| `CountryTranslation` | `country_translations` | `country_id`, `locale`, `name` |
| `State` | `states` | `country_id`, `code`, `is_active` |
| `StateTranslation` | `state_translations` | `state_id`, `locale`, `name` |
| `City` | `cities` | `state_id`, `country_id`, `is_active` |
| `CityTranslation` | `city_translations` | `city_id`, `locale`, `name` |

## API Endpoints

### Admin (`admin-api` guard)

```
# Countries
GET    /api/admin/v1/area/countries                        index (filterable: search, isActive, currencyId)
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
GET  /api/tenant/v1/area/countries                        index (isActive=1; filterable: currencyId)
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
GET  /api/vendor/v1/area/countries                        index (isActive=1; filterable: currencyId)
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
GET  /api/user/v1/area/countries                          index (isActive=1; filterable: currencyId)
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
| `timezone` | varchar(64) | nullable; IANA zone name (e.g. `Africa/Cairo`). Seeded from `countries.json`'s first `timezones[].zoneName`. Read by `TenantSettingObserver` to derive `tenant_settings.timezone` from a tenant's shipping-origin country |
| `longitude` | decimal(10,7) | — |
| `latitude` | decimal(10,7) | — |
| `currency_id` | bigint unsigned | nullable FK → currencies, restrictOnDelete; indexed |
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
| `tenant_settings` | `shipping_origin_country_id` / `_state_id` / `_city_id` for rate calculation; `countries.timezone` also derives `tenant_settings.timezone` |
| `currencies` | Optional default currency per country via `countries.currency_id` |

## Country ↔ Currency response shape

| Surface | `currency_id` in JSON | Nested `currency` |
|---|---|---|
| Admin | yes (`number\|null`) | yes when eager-loaded (`BaseCurrencyResource` or `null`) |
| Tenant / Vendor / User | no | yes when eager-loaded (surface CurrencyResource or `null`) |

Admin store/update accept optional `currency_id` (`nullable\|exists:currencies,id`).
List filter on all surfaces: `?currencyId=`.

## Caching

`app/Providers/CacheServiceProvider.php` registers three container singletons
that lazily cache full active lists for five days:

| Key | Backed by |
|---|---|
| `COUNTRIES_CACHE_{locale}` | `CountryRepository::getAllActive($locale)` |
| `CITIES_CACHE` | `CityRepository::getAll()` |
| `STATES_CACHE` | `StateRepository::getAll()` |

Admin write endpoints invalidate these via `BaseController::deleteCache()`.
They also invalidate the per-country keys `CITIES_CACHE_{countryId}` /
`STATES_CACHE_{countryId}` (`CacheKeysType::citiesCacheKey()` /
`statesCacheKey()`). **Nothing populates those per-country keys** — the cached
readers that once did had no callers and were removed in the post-audit review,
so those invalidation calls are currently no-ops kept for when a per-country
cached read is reintroduced. The read surfaces are paginated and filterable and
deliberately do not read from these caches.

## Dependencies

Area depends on **Currency** for the optional `countries.currency_id` FK and
`Country::currency()` Eloquent relation. The FK migration lives in the Currency
module so it runs after `currencies` exists (`module_order`: Area → Currency).
All other modules consume Area as global geography reference data.
