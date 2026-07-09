# Phase 1 Data Model: Area Module — Compliance Audit

No new entities, no `up()` schema changes. Documented for completeness.

## Existing Entities (unchanged)

| Entity | Fields (unchanged) | Relationships | Tenant-Scoped? |
|--------|---------------------|----------------|----------------|
| `Country` | id, code (unique), phone_code, longitude, latitude, is_active, created_by, updated_by (soft ref, no FK), timestamps | has many `State`, `City`; has many `CountryTranslation` | No |
| `State` | id, country_id (FK cascade), code (nullable), is_active, timestamps | belongs to `Country`; has many `City`; has many `StateTranslation` | No |
| `City` | id, country_id (FK cascade), state_id (FK cascade), is_active, timestamps | belongs to `Country`, `State`; has many `CityTranslation` | No |

## Migration Delta (down() correction only)

| File | Before | After |
|---|---|---|
| `2024_03_02_122413_create_cities_table.php` | `down()` calls `Schema::table('countries', ...)` to drop `cities`-owned FKs/indexes, then `Schema::dropIfExists('cities')` | `down()` calls `Schema::table('cities', ...)` for the FK/index drops (or relies solely on `dropIfExists`, since dropping the table removes its FKs/indexes implicitly) before `Schema::dropIfExists('cities')` |

## Permission Catalog Delta

| Key | Surface(s) | Registered In |
|---|---|---|
| `countries.export` | admin | `config/acl.php` (new entry, alongside existing `states.export`/`cities.export`) |
| *(structural only, no new keys with real gates)* | tenant | `config/tenant_acl.php` (new file) |
| *(structural only, no new keys with real gates)* | vendor | `config/vendor_acl.php` (new file) |

## New Interfaces (optional, REQ-023-005)

| Interface | Binds To | Purpose |
|---|---|---|
| `CountryRepositoryInterface` | `CountryRepository` | Formalizes existing repository behind an interface |
| `StateRepositoryInterface` | `StateRepository` | Formalizes existing repository behind an interface |
| `CityRepositoryInterface` | `CityRepository` | Formalizes existing repository behind an interface |

## State Transitions

None — no lifecycle model change for Country/State/City.
