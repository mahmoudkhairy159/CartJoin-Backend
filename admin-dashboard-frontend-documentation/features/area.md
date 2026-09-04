# Area (Geo) — Platform

**Status: implemented.** Delivered by `specs/006-geo-areas`. This document is both the verified
API contract and the record of what shipped; where the two could drift, the "As built" section
below names the file that decides.

## As built

| What | Where |
| --- | --- |
| Feature code | `src/app/features/geo/` |
| Types | `src/app/domain/models/geo.model.ts` |
| API services | `services/{countries,states,cities}-api.service.ts` over `services/geo-api.service.ts` |
| Level dispatch | `services/geo-resource.service.ts` |
| Option cache | `services/geo-lookup.service.ts` |
| Cascading picker | `components/geo-cascade/` |
| Screens | `pages/geo-{list,form,detail}/` — **one component each, parameterised by the route's `geoLevel`** |
| Per-level differences | `geo-level.config.ts` |
| Routes | `geo.routes.ts` → `/geo/countries`, `/geo/states`, `/geo/cities` |
| Permissions | `geo.permissions.ts` — 15 generated keys |
| i18n | `geo.*` in `public/i18n/{en,ar}.json` |
| Spec artefacts | `specs/006-geo-areas/` |

Two decisions are worth stating up front because they differ from what a reader would expect:

1. **Three resources, one set of screens.** Countries, states and cities are the same screen three
   times over — same envelope, paging, filter mechanism, message-only writes, toggle and
   synchronous export. Nine near-identical page components would have been the largest block of
   copy-pasted feature logic in the application, so the list, form and detail screens are written
   once and read their differences from `geo-level.config.ts`.
2. **The parent-scoped read routes are deliberately unwired.** See Constraint 1 and the
   Deviations section.

## Scope

Platform-admin management of the platform-wide geography reference tree — **countries → states →
cities** — as three sibling CRUD resources under a shared `/area` path prefix, plus per-resource
`/list-dropdown`, **synchronous** `/export`, a `PATCH …/toggle-is-active` status flip, and the two
parent-scoped read endpoints that back cascading selects (`/area/states/country/{id}`,
`/area/cities/country/{id}`, `/area/cities/state/{id}`). **27 endpoints total** — 8 countries, 9
states, 10 cities — matching `frontend-implementation-plan.md:959`.

Geography is **platform-level reference data**, not tenant-owned: no `tenant_id` column on any of
the three tables (`2024_03_01_122403_create_countries_table.php:14-26`,
`2024_03_01_122413_create_states_table.php:50-62`,
`2024_03_02_122413_create_cities_table.php:92-105`), no `X-Tenant-ID`, no `tenantId` filter. The
admin surface is the only write surface; tenant, vendor and user surfaces are read-only and pinned
to active rows through a shared base controller
(`Modules/Area/App/Http/Controllers/Concerns/GeoReadController.php:95-104`).

Users: platform operators holding `countries.*` / `states.* `/ `cities.*` permissions. Referenced
in the plan under **Platform** nav (`frontend-implementation-plan.md:274`), in the endpoint
inventory (`:959`), in the caching rules for cascading selects (`:629`), in the **sync** export
list (`:592-595`), and in the Phase 4 blueprint batch (`:1087-1088`).

Source: `Modules/Area/routes/admin-api.php`,
`Modules/Area/App/Http/Controllers/Admin/{CountryController,StateController,CityController}.php`,
`Modules/Area/App/Http/Requests/Admin/{Country,State,City}/`,
`Modules/Area/App/resources/Admin/`, `Modules/Area/App/Services/`,
`Modules/Area/App/Repositories/`, `Modules/Area/App/Models/{Country,State,City}.php`,
`Modules/Area/App/Filters/`, `Modules/Area/App/Exports/`, `Modules/Area/config/acl.php`,
`Modules/Area/lang/{en,ar}/app.php`, `app/Types/CacheKeysType.php`,
`Modules/BaseModule/App/Http/Controllers/BaseController.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Area/routes/admin-api.php:14-61`

### Countries — 8

| Operation        | Method   | Path                                        | Permission middleware | Frontend method       |
| ---------------- | -------- | -------------------------------------------- | --------------------- | --------------------- |
| List             | `GET`    | `/area/countries`                            | `countries.show`      | `list(query)`         |
| Dropdown feed    | `GET`    | `/area/countries/list-dropdown`              | `countries.show`      | `listDropdown(query)` |
| Export (**sync**)| `GET`    | `/area/countries/export`                     | `countries.export`    | `export(query)`       |
| Show             | `GET`    | `/area/countries/{country}`                  | `countries.show`      | `show(id)`            |
| Create           | `POST`   | `/area/countries`                            | `countries.create`    | `create(payload)`     |
| Update           | `PUT`    | `/area/countries/{country}`                  | `countries.update`    | `update(id, payload)` |
| Delete           | `DELETE` | `/area/countries/{country}`                  | `countries.destroy`   | `destroy(id)`         |
| Toggle active    | `PATCH`  | `/area/countries/{id}/toggle-is-active`      | `countries.update`    | `toggleIsActive(id)`  |

Routes: `admin-api.php:17-29`; middleware map `CountryController.php:35-40`.

### States — 9

| Operation         | Method   | Path                                    | Permission middleware | Frontend method          |
| ----------------- | -------- | ---------------------------------------- | --------------------- | ------------------------ |
| List              | `GET`    | `/area/states`                           | `states.show`         | `list(query)`            |
| Dropdown feed     | `GET`    | `/area/states/list-dropdown`             | `states.show`         | `listDropdown(query)`    |
| Export (**sync**) | `GET`    | `/area/states/export`                    | `states.export`       | `export(query)`          |
| **By country**    | `GET`    | `/area/states/country/{country_id}`      | `states.show`         | `byCountry(countryId)`   |
| Show              | `GET`    | `/area/states/{state}`                   | `states.show`         | `show(id)`               |
| Create            | `POST`   | `/area/states`                           | `states.create`       | `create(payload)`        |
| Update            | `PUT`    | `/area/states/{state}`                   | `states.update`       | `update(id, payload)`    |
| Delete            | `DELETE` | `/area/states/{state}`                   | `states.destroy`      | `destroy(id)`            |
| Toggle active     | `PATCH`  | `/area/states/{id}/toggle-is-active`     | `states.update`       | `toggleIsActive(id)`     |

Routes: `admin-api.php:31-44`; middleware map `StateController.php:35-40`.

### Cities — 10

| Operation         | Method   | Path                                    | Permission middleware | Frontend method          |
| ----------------- | -------- | ---------------------------------------- | --------------------- | ------------------------ |
| List              | `GET`    | `/area/cities`                           | `cities.show`         | `list(query)`            |
| Dropdown feed     | `GET`    | `/area/cities/list-dropdown`             | `cities.show`         | `listDropdown(query)`    |
| Export (**sync**) | `GET`    | `/area/cities/export`                    | `cities.export`       | `export(query)`          |
| **By country**    | `GET`    | `/area/cities/country/{country_id}`      | `cities.show`         | `byCountry(countryId)`   |
| **By state**      | `GET`    | `/area/cities/state/{state_id}`          | `cities.show`         | `byState(stateId)`       |
| Show              | `GET`    | `/area/cities/{city}`                    | `cities.show`         | `show(id)`               |
| Create            | `POST`   | `/area/cities`                           | `cities.create`       | `create(payload)`        |
| Update            | `PUT`    | `/area/cities/{city}`                    | `cities.update`       | `update(id, payload)`    |
| Delete            | `DELETE` | `/area/cities/{city}`                    | `cities.destroy`      | `destroy(id)`            |
| Toggle active     | `PATCH`  | `/area/cities/{id}/toggle-is-active`     | `cities.update`       | `toggleIsActive(id)`     |

Routes: `admin-api.php:46-60`; middleware map `CityController.php:35-40`.

Cross-cutting notes:

- **The status action is `PATCH …/toggle-is-active`, not `PUT` and not `POST`**
  (`admin-api.php:20,35,51`). This differs from Currencies' `POST …/activate` + `POST …/deactivate`
  (see `currencies.md`) and from Tenants/Vendors' `PUT` toggles
  (`frontend-implementation-plan.md:546-547`). It is a **true toggle** — the server flips the
  current value (Constraint 4).
- **Export is SYNCHRONOUS for all three resources** — `GET …/export` streams an `.xlsx` directly,
  no job id, no polling (`CountryService.php:47-73`, `StateService.php:55-81`,
  `CityService.php:62-88`; matches `frontend-implementation-plan.md:592-595`). Use
  `<app-export-button mode="sync">`. There is **no throttle middleware** on these three routes
  (`admin-api.php:19,33,48`), unlike coupons.
- **Export has its own permission key** per resource (`countries.export`, `states.export`,
  `cities.export` — `Modules/Area/config/acl.php:12-15,38-41,64-67`), separate from `show`.
- **CRUD routes come from `Route::apiResource`**, so the path parameter is `{country}` / `{state}`
  / `{city}`, while the toggle route uses `{id}` (`admin-api.php:20,22-29`). Positionally identical
  for the client — but the difference is load-bearing server-side for
  `UpdateCountryRequest`'s unique rule (Constraint 8).
- Static segments (`list-dropdown`, `export`, `country/{…}`, `state/{…}`) are all registered
  **before** the `apiResource` block (`admin-api.php:17-21` vs `:22`), so none of them is ever
  swallowed by `show`.
- No import endpoint, no bulk endpoints, no reorder.

## Screens

Sidebar group **Platform → Geo**, with three children. Each child entry is hidden when its own
`*.show` permission is missing; the group header hides when all three are missing.

All twelve routes are served by three components (`GeoListComponent`, `GeoFormComponent`,
`GeoDetailComponent`), each reading its level from the route's `geoLevel` data. The parent `/geo`
route is gated on **any** of the three `*.show` keys, because the three are independent ACL groups
and an operator may hold `cities.show` alone; each child route still enforces its own key.

| Route                          | Screen      | Route permission    | Other guards          |
| ------------------------------ | ----------- | ------------------- | --------------------- |
| `/geo/countries`               | List        | `countries.show`    | —                     |
| `/geo/countries/new`           | Create form | `countries.create`  | `unsavedChangesGuard` |
| `/geo/countries/:id`           | Detail      | `countries.show`    | —                     |
| `/geo/countries/:id/edit`      | Edit form   | `countries.update`  | `unsavedChangesGuard` |
| `/geo/states`                  | List        | `states.show`       | —                     |
| `/geo/states/new`              | Create form | `states.create`     | `unsavedChangesGuard` |
| `/geo/states/:id`              | Detail      | `states.show`       | —                     |
| `/geo/states/:id/edit`         | Edit form   | `states.update`     | `unsavedChangesGuard` |
| `/geo/cities`                  | List        | `cities.show`       | —                     |
| `/geo/cities/new`              | Create form | `cities.create`     | `unsavedChangesGuard` |
| `/geo/cities/:id`              | Detail      | `cities.show`       | —                     |
| `/geo/cities/:id/edit`         | Edit form   | `cities.update`     | `unsavedChangesGuard` |

Shape per `frontend-implementation-plan.md:663-668`. The countries list supports `currencyId`,
the states list supports a `countryId` filter and the cities list supports `countryId` + `stateId`
(Constraint 6) — persist them in the URL query so a drill-down from a country detail page ("view
states") is shareable.

## Models

Three parallel models, all `astrotomic/laravel-translatable` with a single translated attribute
`name` (`Country.php:31`, `State.php:32`, `City.php:32`).

- `Country` — `{ id, currency_id, code, phone_code, name, currency?, longitude, latitude, is_active, created_at, updated_at, translations }` (`CountryResource.php:12-28`). The frontend maps `currency_id` to `currencyId`; `currency` is nullable and uses the admin base currency shape.
- `State` — `{ id, country_id, country_name?, code, name, is_active, longitude, latitude, created_at, updated_at, translations }` (`StateResource.php:12-30`).
- `City` — `{ id, country_id, state_id, country_name?, state_name?, longitude, latitude, name, is_active, created_at, updated_at, translations }` (`CityResource.php:12-33`).
- `GeoDropdownOption` — `{ id, name }` for all three
  (`CountryDropdownResource.php:14-17`, `StateDropdownResource.php:14-17`,
  `CityDropdownResource.php:14-17` → `app/Traits/AdminDropdownResourceTrait.php:12-24`).
- Payload types: `CountryPayload`, `StatePayload`, `CityPayload` (see Validation Rules) — create
  and update are **identical** for every resource, so one type each.

No enums anywhere on this feature. `is_active` is a `0 | 1` tinyint
(`…create_countries_table.php:23`, `…create_states_table.php:58`, `…create_cities_table.php:100`),
per `frontend-implementation-plan.md:555` — render via `status-chip` with a local dictionary.
`longitude`/`latitude` are `DECIMAL(10,7)` in the DB but are **validated and sent as strings**
(Constraint 9).

## Payload and Response Shapes

### Create / update — countries

```jsonc
// POST /area/countries   ·   PUT /area/countries/{country}   (identical bodies)
{
  "en": { "name": "Saudi Arabia" },
  "ar": { "name": "المملكة العربية السعودية" },
  "code": "SA",             // required, unique across countries
  "phone_code": "+966",     // required (no format rule)
  "currency_id": 3,          // nullable, exists:currencies,id; send null or omit when unset
  "longitude": "45.0792",   // required STRING
  "latitude": "23.8859",    // required STRING
  "is_active": 1            // REQUIRED (0 | 1) — not optional, see Validation Rules
}
```

### Create / update — states

```jsonc
// POST /area/states   ·   PUT /area/states/{state}
{
  "en": { "name": "Riyadh Province" },
  "ar": { "name": "منطقة الرياض" },
  "country_id": 12,         // required, exists:countries,id
  "code": "01",             // nullable
  "longitude": "46.6753",
  "latitude": "24.7136",
  "is_active": 1
}
```

### Create / update — cities

```jsonc
// POST /area/cities   ·   PUT /area/cities/{city}
{
  "en": { "name": "Riyadh" },
  "ar": { "name": "الرياض" },
  "country_id": 12,         // required, exists:countries,id
  "state_id": 34,           // required, exists:states,id  — NOT cross-validated, see Constraint 10
  "longitude": "46.6753",
  "latitude": "24.7136",
  "is_active": 1
}
```

### List / show responses

All three lists use the standard paginated envelope
(`frontend-implementation-plan.md:467-473`; `CountryCollection.php:17-31`,
`StateCollection.php:17-31`, `CityCollection.php:17-31`), `per_page` default **10**
(`BaseController.php:176`). **List and show share one Resource class per resource** — the
difference is only in which relations are eager-loaded (Constraint 3).

```jsonc
// GET /area/cities → items[]
{
  "id": 77,
  "country_id": 12,
  "state_id": 34,
  "country_name": "Saudi Arabia",   // present only when the `country` relation is loaded
  "state_name": "Riyadh Province",  // present only when the `state` relation is loaded
  "longitude": "46.6753000",
  "latitude": "24.7136000",
  "name": "Riyadh",                  // translated to Accept-Language
  "is_active": 1,
  "updated_at": "2026-08-01T10:00:00+00:00",   // ISO-8601 with offset, NOT the usual microsecond form
  "created_at": "2026-08-01T10:00:00+00:00",
  "translations": { "en": { "name": "Riyadh" }, "ar": { "name": "الرياض" } }
}
```

`translations` comes from `getTranslationsArray()`
(`vendor/astrotomic/laravel-translatable/src/Translatable/Translatable.php:264`) — a **locale-keyed
map**, not the array-of-rows shape that `currencies.md`'s detail returns. Feed it straight back
into the translatable form group.

### Dropdown responses

```jsonc
// GET /area/countries/list-dropdown?per_page=200
{ "data": { "data": [ { "id": 12, "name": "Saudi Arabia" } ], "pagination": { … } } }
```

**Paginated, default `per_page=10`** for all three
(`CountryController.php:103-118`, `StateController.php:103-118`, `CityController.php:103-118` →
`AdminDropdown::perPageFromRequestDefault(10)`, `app/Support/AdminDropdown.php:56-59`). A country
picker that does not pass `per_page` will silently show only the first 10 countries — always pass
an explicit `per_page` (Constraint 5).

### Cascading (parent-scoped) responses

`GET /area/states/country/{country_id}` and `GET /area/cities/{country|state}/{id}` return the
**full paginated list collection**, not the dropdown shape
(`StateController.php:120-133`, `CityController.php:120-148`) — same row shape as the list above,
`per_page` default 10.

### Mutation responses

Message-only for every write, including the toggle (`BaseController.php:211-248`;
`CountryController.php:148-162`, `StateController.php:190-206`, `CityController.php:205-221`).
Create is `201`, everything else `200`.

```jsonc
{ "message": "City status updated successfully", "statusCode": 200, "success": true }
```

### Export response

`GET /area/{resource}/export` returns a binary `.xlsx` stream on success
(`CityService.php:78-80`), **or a JSON error envelope with HTTP 400** when the filtered set is
empty (Constraint 12).

## Validation Rules

Every rule set below applies **identically to create and update** — there is no `sometimes`
anywhere, so **PUT is a full replacement** and every required field must be resent.

### Countries (`StoreCountryRequest.php:15-29`, `UpdateCountryRequest.php:15-28`)

| Field           | Rule                                                              | Notes |
| --------------- | ------------------------------------------------------------------ | ----- |
| `{locale}.name` | required, string, `max:255` — for every supported locale (`en`, `ar`) | `config/laravellocalization.php:45,239` |
| `code`          | required, `unique:countries,code` (update: `unique:countries,code,{route country}`) | **No length or format rule** — ISO-3166 alpha-2 is a UI convention only; the column is `string(10)` (`…create_countries_table.php:16`) |
| `phone_code`    | required                                                           | No format rule at all — no `+`, no numeric check |
| `longitude`     | required, string                                                   | See Constraint 9 |
| `latitude`      | required, string                                                   | See Constraint 9 |
| `is_active`     | **required**, `in:0,1`                                             | Required, not nullable — the create form must always submit a value |

### States (`StoreStateRequest.php:14-30`, `UpdateStateRequest.php:14-30`)

| Field           | Rule                                          | Notes |
| --------------- | ---------------------------------------------- | ----- |
| `{locale}.name` | required, string, `max:255`                    | |
| `country_id`    | required, `exists:countries,id`                 | Picker from `/area/countries/list-dropdown` |
| `code`          | **nullable** (no type/length rule)              | The only optional field in the whole feature |
| `longitude`     | required, string                                | Column is nullable in the DB but required by the request |
| `latitude`      | required, string                                | Same |
| `is_active`     | required, `in:0,1`                              | |

### Cities (`StoreCityRequest.php:14-30`, `UpdateCityRequest.php:14-30`)

| Field           | Rule                                | Notes |
| --------------- | ------------------------------------ | ----- |
| `{locale}.name` | required, string, `max:255`          | |
| `country_id`    | required, `exists:countries,id`      | |
| `state_id`      | required, `exists:states,id`         | **Not** validated against `country_id` — Constraint 10 |
| `longitude`     | required, string                     | |
| `latitude`      | required, string                     | |
| `is_active`     | required, `in:0,1`                   | |

422 bodies follow `BaseFormRequest::failedValidation()`
(`Modules/BaseModule/App/Http/Requests/BaseFormRequest.php:18-25`) with dotted locale keys
(`en.name`, `ar.name`) that must be mapped into the translatable form group.

The toggle endpoints take **no body and no request class** (`CountryController.php:148-162` etc.).

## Verified Contract Constraints

1. **The cascading select contract, precisely.** Two viable feeds exist per level and they behave
   differently:

   | Feed | Path | Shape | Filters honoured | Includes inactive? | `per_page` default |
   | --- | --- | --- | --- | --- | --- |
   | Parent-scoped read | `GET /area/states/country/{id}` | full `StateResource` rows, paginated (`StateController.php:120-133`) | **none** — the controller passes no filters (`:123-127`) | **yes** (Constraint 2) | 10 |
   | Parent-scoped read | `GET /area/cities/country/{id}` | full `CityResource` rows, paginated (`CityController.php:120-133`) | **none** | **yes** | 10 |
   | Parent-scoped read | `GET /area/cities/state/{id}` | full `CityResource` rows, paginated (`CityController.php:135-148`) | **none** | **yes** | 10 |
   | Dropdown | `GET /area/states/list-dropdown?countryId={id}` | `{id,name}`, paginated (`StateController.php:103-118`) | `search`, `isActive`, `countryId` | only if `isActive` omitted | 10 |
   | Dropdown | `GET /area/cities/list-dropdown?countryId=&stateId=` | `{id,name}`, paginated (`CityController.php:103-118`) | `search`, `isActive`, `countryId`, `stateId` | only if `isActive` omitted | 10 |

   `frontend-implementation-plan.md:629` prescribes the **parent-scoped reads** for cascading
   selects; the code shows those reads accept **no `search` and no `isActive`** and cap at 10 rows
   without an explicit `per_page`. **Recommendation, stated as a deviation from the plan:** use
   `…/list-dropdown?countryId=…` / `?stateId=…` with an explicit `per_page` and `isActive=1` for
   *form* pickers (server-side search, small payload, active-only), and reserve
   `/area/states/country/{id}` and `/area/cities/state/{id}` for *listing* a parent's children on a
   detail screen, where the full row shape is what you want. Whichever is chosen, it must be a
   single documented choice per select — do not mix.

   Cascade behaviour in the form: selecting a country → reset `state_id` and `city`-level state,
   then fetch states for that country; selecting a state → reset the city selection, then fetch
   cities for that state. On the **city** form both `country_id` and `state_id` are submitted, so
   the country select must remain visible and must be re-derived from `state.country_id` when
   editing an existing city.
2. **Admin reads are NOT filtered to active rows.** `Country`/`State`/`City` use `HasActiveScope`,
   whose global scope short-circuits for the `admin-api` guard
   (`app/Scopes/ActiveScope.php:15-23`). Combined with Constraint 1, **every admin geo read —
   index, show, list-dropdown, and the parent-scoped reads — returns inactive rows too.** Only the
   tenant/vendor/user surfaces pin `isActive => 1`
   (`GeoReadController.php:95-104`, `ReadsByCountry.php:21-35`, `ReadsByState.php:21-35`). If an
   admin form should offer only usable geography, the frontend must send `isActive=1` itself.
3. **List and show share one Resource per resource; only the eager-loads differ.**
   `CountryResource` is used for both (`CountryController.php:48-56`), and likewise for states and
   cities. `country_name` / `state_name` appear only when the relation is loaded — which it is on
   both index and show for states (`StateController.php:63-76`) and cities
   (`CityController.php:63-76`), so the parent-name column never needs a second request. **But the
   parent-scoped reads load different relations**: `/area/cities/country/{id}` loads
   `translations, state` (no `country`) and `/area/cities/state/{id}` loads
   `translations, country` (no `state`) (`CityController.php:126,141`) — so exactly one of
   `country_name` / `state_name` is missing depending on which endpoint you called. Render those
   two fields optionally.
4. **`toggle-is-active` is a real server-side flip, and it is not idempotent.**
   `toggleIsActive()` reads the row and writes `! $row->is_active`
   (`CountryRepository.php:96-101`, `StateRepository.php:146-151`, `CityRepository.php:44-49`). The
   client cannot request a target state, and a double-click flips twice. Disable the control while
   in flight, and always refetch the row afterwards — the response is message-only (Constraint 7)
   and carries no new `is_active`. Note `! $city->is_active` yields a PHP boolean, persisted as
   `1`/`0` into a tinyint column, so reads stay `0 | 1`.
5. **Dropdowns are paginated with a default of 10 and no default ordering by name.** All three
   `listDropdown()` actions call `service->getAll(...)` with
   `AdminDropdown::perPageFromRequestDefault(10)` (`CountryController.php:105-114` etc.), and
   sorting falls through to `applyDefaultSorting()` → `created_at desc`
   (`CustomBaseRepository.php:243-247`). So a country picker without `per_page` shows **10
   arbitrary-looking countries in reverse creation order**. Always pass `per_page` (e.g. 300 for
   countries) and sort client-side by the localized `name` for display, or drive the picker by
   server-side `search`. The repositories *do* ship `listForDropdown()` helpers with `->active()`
   and `orderBy('created_at','asc')` (`CountryRepository.php:84-94`) — **the controllers do not use
   them**; the behaviour above is what actually ships.
6. **Filter whitelists differ per resource and are narrow.**
   - Countries: `search`, `isActive` only (`CountryController.php:58-61`) — `CountryFilter`
     implements `search` (translated name **or** `code`) and `isActive`
     (`CountryFilter.php:9-19`). `documentation/modules/area.md:152` advertises a `code` filter on
     the countries index; **no such filter method exists and the controller does not whitelist it**
     — follow the code, there is no code filter.
   - States: `search`, `isActive`, `countryId` (`StateController.php:58-61`; `StateFilter.php:9-26`).
   - Cities: `search`, `isActive`, `countryId`, `stateId` (`CityController.php:58-61`;
     `CityFilter.php:9-33`).
   `search` matches the **translated** name (`whereTranslationLike`) plus `code` for countries and
   states; for cities it matches the translated name only. Unknown filter keys are silently
   dropped by `tucker-eric/eloquentfilter` — a filter control with no backing method looks like it
   works and filters nothing.
7. **Every write is message-only, including toggles.** Create/update/delete/toggle return
   `{ message, statusCode, success }` with no `data`. Never read back an id, a slug, or a status.
8. **Route parameter names differ between the CRUD and toggle routes, and one request depends on
   it.** `apiResource` binds `{country}`/`{state}`/`{city}` (`admin-api.php:22-29,37-44,53-60`)
   while the toggle route binds `{id}` (`:20,35,51`). `UpdateCountryRequest.php:21` builds its
   unique rule from `$this->route('country')` — correct for the `PUT` route. Client-side this is
   invisible (positional path segments), but **do not "normalize" the toggle path to `{country}`**
   or reuse a shared path builder that assumes one parameter name.
9. **`longitude` / `latitude` are validated as strings and returned as strings.** Rules are
   `['required','string']` (e.g. `StoreCityRequest.php:23-24`) over `DECIMAL(10,7)` columns
   (`…create_cities_table.php:96-97`). Sending a JSON **number** fails validation with "must be a
   string". Send `"46.6753"`, keep the value a string end-to-end, and never `parseFloat` for
   round-tripping (same discipline as money, `frontend-implementation-plan.md:557`). Responses echo
   the DB precision, e.g. `"46.6753000"` — do not string-compare a submitted value against the
   response to detect changes.
10. **`state_id` and `country_id` on a city ARE now cross-validated.** ~~Both are checked only with
    `exists:`~~ — that was true when this document was written, and a city could be persisted with
    a `state_id` belonging to a different country for a 201. **Fixed by this feature**:
    `Store`/`UpdateCityRequest` now use
    `Rule::exists('states','id')->where('country_id', $this->input('country_id'))`, so a mismatched
    pair is a 422 on `state_id`. Covered by
    `Modules/Area/Tests/Feature/CityGeoIntegrityTest.php`. The cascading select still prevents the
    mismatch client-side; it is no longer the *only* thing that does.
11. **Deleting a country or state cascades in the database.** `states.country_id` and
    `cities.{state_id,country_id}` are all `constrained(...)->onDelete('cascade')`
    (`…create_states_table.php:52`, `…create_cities_table.php:94-95`). **Deleting one country
    silently deletes all of its states and all of their cities**, with no warning from the API and a
    message-only 200. The confirm dialog for country/state deletion **must** state this explicitly;
    ideally fetch the child counts first (`/area/states/country/{id}` and
    `/area/cities/country/{id}` expose `pagination.total`) and show them in the dialog. Toggling a
    country inactive does **not** cascade (`CountryRepository.php:96-101`), so an inactive country
    can still own active states — surface the parent's status on child rows.
12. **Sync export returns JSON 400 when the filtered set is empty.** Each service counts first and,
    on zero rows, returns `['success' => false, 'message' => 'No countries found…', 'data' =>
    ['estimated_count' => 0]]` (`CountryService.php:50-58`, `StateService.php:58-66`,
    `CityService.php:65-73`), which `BaseController::handleImportResult()` turns into a **400 error
    envelope** (`BaseController.php:292-300`). Because the request is issued with
    `responseType: 'blob'`, that JSON arrives as a `Blob` — the export button must inspect
    `Content-Type` (or the HTTP status) and parse the blob as text before showing the message.
    A thrown export also returns 400 via the same path (`CityService.php:81-87`). Never assume a
    2xx-shaped binary.
13. **Export sends every query parameter as a filter.** `handleExport()` uses
    `exportFilters()`, whose base implementation is `request()->all()`
    (`BaseController.php:254-257`) — the Area controllers do not override it
    (`CountryController.php:164-167`, `StateController.php:208-211`, `CityController.php:223-226`).
    So the export honours the same `search`/`isActive`/`countryId`/`stateId` filters as the list
    (unknown keys are ignored), and the export button should simply forward the current filter-bar
    state. Chunk size is fixed at 1000 server-side.
14. **Server-side geo caches exist and are only partly invalidated by these writes.** Country,
    state and city writes call `deleteCache(CacheKeysType::CITIES_CACHE)` plus the per-country keys
    `STATES_CACHE_{countryId}` / `CITIES_CACHE_{countryId}`
    (`CountryController.php:123,136,143,152`, `StateController.php:141-142,164-168,181-182,195-196`,
    `CityController.php:157-158,179-183,196-197,210-211`). They **never** invalidate
    `COUNTRIES_CACHE_{locale}` or the global `STATES_CACHE` key, both registered with a **5-day
    TTL** (`app/Providers/CacheServiceProvider.php:47-76`, `app/Types/CacheKeysType.php:9-34`).
    Those keys feed other read paths, not the admin list — but it means a country edited here can
    remain stale elsewhere for up to five days. Backend follow-up; nothing the frontend can fix.
15. **Client-side caching rules.** Per `frontend-implementation-plan.md:626-628`: cache each
    `/list-dropdown` feed and each parent-scoped read with `shareReplay(1)`, keyed by
    resource **and parent id** (`states:country:12`, `cities:state:34`) **and locale**. Invalidate
    on: any create/update/delete/toggle of that resource; **any country mutation must invalidate the
    state and city caches too, and any state mutation must invalidate the city caches** — mirroring
    exactly what the server does to its own keys (Constraint 14), because a cascade delete
    (Constraint 11) can remove children the client still has cached. Paginated list screens are
    never cached (`:628`).
16. **Sorting is whitelisted to `id`, `created_at`, `updated_at`.** None of the three controllers
    overrides `indexSortableColumns()`, so the base default applies
    (`BaseController.php:77-80`), and anything else falls back to `created_at desc`
    (`CustomBaseRepository.php:211-246`). Do not offer sortable headers on `name`, `code` or
    `phone_code`.
17. **No `X-Tenant-ID`, no `tenantId` filter, no tenant column.**
    `frontend-implementation-plan.md:412,443`; confirmed against all three migrations (Scope).
18. **Gating is UX only.** Keys are `countries|states|cities` × `show|export|create|update|destroy`
    (`Modules/Area/config/acl.php:3-83`); the server re-checks per action
    (`CountryController.php:35-40`, `StateController.php:35-40`, `CityController.php:35-40`) and
    returns 403 with a matching body `statusCode`
    (`Modules/Admin/App/Http/Middleware/CheckPermission.php:17-35`).

## Error Handling

| Status | Where it occurs                                                        | Rendering                                                                                                     |
| ------ | ------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| `422`  | create/update validation on any of the three resources                   | Field mapping incl. dotted `en.name` / `ar.name`; `country_id` / `state_id` `exists` failures map onto the cascading selects |
| `404`  | `show` / `update` / `destroy` / `toggle-is-active` with an unknown id     | `"Country not found"` / `"State not found"` / `"City not found"` (`lang/en/app.php:20,36,52`); not-found state, never a logout (`frontend-implementation-plan.md:420`) |
| `400`  | **export with an empty result set** (Constraint 12)                      | Parse the blob, show "No countries/states/cities match these filters" as an info state — **not** an error toast |
| `403`  | permission denied (incl. `*.export` missing while `*.show` is granted)   | `/forbidden` on route entry; hide the export button when `*.export` is absent so a 403 is unreachable in practice |
| `500`  | index failure, or a delete blocked by a constraint                       | Delete: "could not be deleted — it may still be in use". Otherwise error state + retry                        |
| `401`  | expired/invalid token                                                    | One refresh + replay, else session clear (`frontend-implementation-plan.md:418`)                                |

Never happens here: 429 on export (no throttle on these routes, unlike the throttled sync exports
at `frontend-implementation-plan.md:594-595`); an async job id or polling payload (export is sync);
a cross-tenant 404 (no tenant dimension).

## Screen States

| Screen                  | States                                                                                                                                                                                                                          |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Countries list          | loading · error + retry · ready: table (`code`, `name`, `phone_code`, active chip, actions) · filter bar (`search`, `isActive` — **no code filter**, Constraint 6) · export button (sync, gated on `countries.export`) · empty · out-of-range page recovery |
| States list             | as above plus a `countryId` filter (country picker) and a `country_name` column                                                                                                                                                   |
| Cities list             | as above plus `countryId` + `stateId` filters and `country_name` / `state_name` columns                                                                                                                                          |
| Country form            | loading (edit) · not-found · ready: translatable name tabs, `code`, `phone_code`, lat/lng string inputs, required active switch · submitting · 422 mapping · unsaved-changes confirm                                              |
| State form              | as above plus a **country select** (dropdown feed, Constraint 1) that must be populated before the form is usable in edit mode                                                                                                    |
| City form               | as above plus the **two-level cascade**: country select → state select (disabled and empty until a country is chosen; cleared when the country changes) → lat/lng. In edit mode both selects are pre-seeded from the row's `country_id`/`state_id` and the state feed is fetched for the row's country before the form is enabled |
| Cascading select        | idle (disabled, "select a country first") · loading (spinner in the select) · ready · empty ("no states for this country" — a legitimate state, not an error) · error + retry without losing the parent selection                  |
| Toggle action           | idle → submitting (control disabled, no optimistic flip — Constraint 4) → success (refetch row + invalidate that resource's caches and its children's, Constraint 15) → failure (toast)                                            |
| Delete (country/state)  | `ConfirmDialog` (`frontend-implementation-plan.md:1380`) that **names the cascade** and, where fetched, the child counts (Constraint 11) → submitting → success (refetch + cache invalidation incl. children) → 500 fallback copy |
| Export                  | idle → downloading (button spinner) → file saved · **empty-result info state parsed from the 400 blob** (Constraint 12) · error toast                                                                                              |

## i18n and RTL

- UI strings from `public/i18n/{en,ar}.json`. Server copy exists under `area::app.{countries,states,cities}.*`
  (`Modules/Area/lang/en/app.php:6-53`, `Modules/Area/lang/ar/app.php`) — `show`, `export`,
  `create`, `update`, `destroy`, `created-successfully`, `updated-successfully`,
  `deleted-successfully`, **`is-active-updated-successfully`**, `created-failed`, `updated-failed`,
  `deleted-failed`, `not-found`, plus `area::app.export.no_{countries,states,cities}_found` and
  `area::app.export.failed_to_start` (`lang/en/app.php:54-59`) for the empty-export state. Reuse
  those en/ar pairs.
- Note the English source strings are inconsistently cased (`'countries' => 'countries'`,
  `'create' => 'create a Country'`, `lang/en/app.php:7,10`) — **do not** surface those raw server
  labels as UI headings; use the frontend dictionary and keep the server copy for toast text only.
- `name` is locale-resolved by `Accept-Language` (`frontend-implementation-plan.md:408`), so a
  locale switch must refetch lists **and bust every geo dropdown/parent-scoped cache** (Constraint
  15). Cache keys must include the locale.
- The edit form shows all locales at once (both `required`). `translations` arrives as a
  locale-keyed map and maps 1:1 onto the translatable form group.
- RTL: `code`, `phone_code` and lat/lng are Latin/numeric and must be bidi-isolated
  (`dir="ltr"` / `unicode-bidi: isolate`) inside Arabic rows — a phone code like `+966` will
  otherwise render as `966+`. The cascading selects need logical CSS properties so the
  country → state → city visual chain reverses correctly in RTL.
- Verify light/dark, LTR/RTL, and narrow-width stacked-card tables.

## Deviations from the master plan

Two, both deliberate and both recorded in `frontend-implementation-plan.md` §14.

1. **Cascading selects use `…/list-dropdown?countryId=` / `?stateId=`, not the parent-scoped
   reads** that `frontend-implementation-plan.md:629` prescribes. The parent-scoped reads accept no
   `search`, no `isActive` and no filters of any kind, and cap at ten rows without an explicit
   `per_page` (Constraint 1). The dropdown feeds do everything a picker needs and return a tenth of
   the payload. `GET /area/states/country/{id}`, `GET /area/cities/country/{id}` and
   `GET /area/cities/state/{id}` are therefore **not called anywhere**; the services carry a comment
   saying so, so the next reader does not assume they were forgotten.
2. **Pickers do not pin `isActive=1`.** The admin guard is exempt from the global active scope
   (Constraint 2), and this surface exists to manage inactive geography. Filtering it out would
   make a record whose parent was later deactivated impossible to re-open for editing, because
   `entity-select` could no longer resolve the stored id to a name and would render `#34`.

## Backend changes made by this feature

All three are additive; nothing an already-shipped screen reads was changed or removed.

| # | Change | Files | Test |
| --- | --- | --- | --- |
| B1 | Resolved `country_name` / `state_name` / `city_name` on both address resources, plus the `country()` / `state()` / `city()` relations and the eager loads that populate them | `Modules/Tenant/App/Models/BranchAddress.php`, `Modules/TenantAdmin/App/Models/TenantAdminAddress.php`, the three address resources, `TenantBranchController::index/showWith()`, `TenantAdminController::showWith()` | `TenantBranchAddressGeographyTest`, `TenantAdminAddressGeographyTest` |
| B2 | A city's `state_id` must belong to its `country_id` | `Store`/`UpdateCityRequest` | `CityGeoIntegrityTest` |
| B3 | Tenant-admin `address.{country_id,state_id,city_id}` must exist, and must agree with their parent **when that parent was supplied** | `Store`/`UpdateTenantAdminRequest`, `Requests/Concerns/ValidatesAddressGeography.php` | `TenantAdminAddressGeographyTest` |

B3's correlation is conditional on purpose: a caller that sends `city_id` alone is still validated
for existence rather than rejected for omitting a field it never sent.

## Consuming screens

| Screen | What changed |
| --- | --- |
| Tenant branch detail | Renders "Country / State / City" from the resolved names. Read-only — `ValidatesBranchAddress` accepts none of the three ids from any surface, so no control is offered for a field the platform would ignore. |
| Tenant admin detail | Same, read-only display of the stored chain. |
| Tenant admin form | Gains the shared cascade. The three ids **are** writable here, are seeded from the stored address, and are re-sent unchanged when the operator edits something else — so an unrelated edit cannot erase them. A 422 on `address.city_id` lands on the city picker. |

Unresolvable levels — an id whose record has since been deleted, where the relation loads empty
and the name comes back `null` — are dropped from the chain rather than padded with placeholders,
so a partially-filled address reads as "Egypt", never "Egypt / — / —".

## Shared Building Blocks

Consumed unchanged: `entity-card`, `data-table`, `filter-bar` (both the static-select and remote
`entity` filter kinds), `status-chip`, `confirm-dialog` via `createConfirmAction`,
`empty-state`, `error-state`, `loading-block`, `not-found-state`, `detail-page`, `detail-header`,
`info-card`, `translatable-input`, `location-picker-field`, `location-map`, `entity-select`,
`ListPageController`, `createAsyncFormSubmit`, `permissionGuard`, `unsavedChangesGuard`,
`*appHasPermission`, `translatedComputed`.

Contributed back, three things:

1. **`<app-export-button mode="sync">`** — this feature is the first synchronous-export consumer,
   so the mode was added generically for the ~10 other resources that need it (Audit Logs, Brands,
   Categories, FAQs, Taxes …). Its blob-plus-JSON-error handling is Constraint 12, and the
   empty-result case renders as *information*, not as an error. The async path is untouched.
2. **`ApiError.blob` + `readBlobErrorMessage()`** — a failed `responseType: 'blob'` request carries
   its JSON envelope as an undecoded `Blob` that `mapHttpError` cannot read (`Blob.text()` is
   async). Rather than discarding it, the blob rides on the error and the caller parses it.
3. **`<app-geo-cascade>`** — the `country → state → city` control, with reset-on-parent-change,
   parent-scoped refetch, disable-on-the-control (not just in the view), and the caching of
   Constraint 15. It lives in `features/geo/components/`, **not** in `shared/`, because it is bound
   to this feature's API services and option cache — the same reason a tenant picker would live
   with tenants. Consumers import it across features exactly as the branch list already imports
   `TenantsApiService`. Tenant admins consume it today; vendor and user addresses will.

`entity-select` also gained an opt-in **`reloadToken`** input: options were previously loaded once
on init and on each search keystroke, which is right for a fixed option set and wrong for one
scoped to a parent. Left at its default the component behaves exactly as before.

## Verification

Frontend specs (all green in `ng test`):

| Spec | Covers |
| --- | --- |
| `services/geo-api.service.spec.ts` | Path and verb per level; the toggle is **PATCH**; the export is **GET + blob** with paging stripped; `per_page` always explicit on dropdown calls; `isActive` never pinned on a dropdown; only each level's whitelisted filters reach the wire, asserted against a hostile query object; `sortBy` emitted only for `id`/`created_at`/`updated_at`; coordinates stay strings; no async-export route is ever addressed. |
| `pages/geo-list/geo-list.component.spec.ts` | Level-driven columns and filters; loading and level-specific empty states; every write affordance hidden from a view-only operator; export gated on the level's own `*.export`; a status flip refetches instead of guessing; the country delete dialog names the cascade and its counts, degrades to the count-free warning when the lookup fails, and skips the lookup for a city. |
| `pages/geo-form/geo-form.component.spec.ts` | Per-level required fields; the state disabled until a country is chosen; seeding an existing record without the cascade clearing it; a `PUT` carrying every required field; dotted `ar.name` 422s mapped onto the translatable group; caches dropped after a write. |
| `pages/geo-form/geo-form-payload.spec.ts` | Coordinates serialized as strings; `is_active` as a `0 \| 1`; an empty state code as `null`, not `''`; only each level's own keys emitted. |
| `components/geo-cascade/geo-cascade.component.spec.ts` | Dependent levels disabled without a parent; children cleared on an operator change and **not** on a programmatic seed; child options refetched scoped to the new parent; `isActive` never pinned. |
| `shared/components/export-button/export-button-sync.component.spec.ts` | One request, no job; a second click refused while in flight; a 400 JSON-in-blob rendered as information with the platform's own message and no `role="alert"`; any other status rendered as an error with a retry; a non-JSON body falling back to the generic message. |
| `features/tenant-branches/.../tenant-branch-detail.component.spec.ts` | Geography rendered by name; an unresolvable level dropped; the row omitted entirely when nothing resolved. |
| `features/tenant-admins/.../tenant-admin-detail.component.spec.ts` | The same, plus the empty case. |
| `features/tenant-admins/.../tenant-admin-form.component.spec.ts` | Stored geography seeded without being cleared; re-sent untouched so an unrelated edit cannot erase it; an `address.city_id` 422 mapped onto the picker. |

Backend feature tests: `Modules/Area/Tests/Feature/CityGeoIntegrityTest.php`,
`Modules/TenantAdmin/Tests/Feature/TenantAdminAddressGeographyTest.php`,
`Modules/Tenant/Tests/Feature/TenantBranchAddressGeographyTest.php` — 11 tests, all passing.

Gates: `npm run gen:types:check` (no enum or ACL key moved — this feature adds neither),
`ng build`, `ng test`, `./vendor/bin/pint`.

## Known Limitations and Open Questions

Closed by this feature:

- ~~`state_id` is not validated against `country_id`~~ — fixed (Constraint 10, backend change B2).
- ~~The plan's prescribed cascading endpoints cannot filter or search~~ — resolved by deviating to
  the dropdown feeds; see Deviations. The parent-scoped reads remain unwired and unfiltered.
- ~~Address geography is unreadable on consuming screens~~ — fixed (backend change B1).
- ~~Tenant-admin address geography accepts any integer~~ — fixed (backend change B3).

Still open, and none of them blocking:

- **Cascade deletes have no dry run.** There is no impact-preview endpoint, so the child counts in
  the country/state confirm dialog are best-effort: two ordinary list reads with `per_page=1`. A
  failed count degrades the dialog to a cascade warning without numbers rather than blocking a
  legitimate deletion. A real "delete impact" endpoint would make this safe rather than careful.
- **Dropdown ordering is `created_at desc`, not alphabetical** (Constraint 5). The repositories
  ship unused `listForDropdown()` helpers that would have sorted ascending and filtered to active;
  the controllers do not use them. Server-side `search` is the primary affordance, and options are
  sorted by localized name within the fetched page. Either the controllers should use those helpers
  or they should be deleted — backend cleanup, not a frontend bug.
- **`COUNTRIES_CACHE_{locale}` and the global `STATES_CACHE` are never invalidated by admin writes**
  (Constraint 14). Those keys feed other read paths, not this one, but a country edited here can
  remain stale elsewhere for up to five days. Backend follow-up; nothing the frontend can fix.
- **No `code` filter on countries despite `documentation/modules/area.md:152` claiming one**
  (Constraint 6). Code followed; the module doc is stale. `search` already matches the code.
- **No import.** Unlike Admins and Users, bulk geography seeding is a `php artisan db:seed`
  operation, not an API one. If operations need it, it does not exist.
- **`phone_code` has no server-side format validation.** The form constrains it lightly rather than
  strictly, because legacy rows exist that a stricter pattern would make un-editable.
- **Coordinates are required by the request rules but nullable in the schema.** A legacy row with
  null coordinates cannot be saved until the operator picks a point. That is the platform's rule,
  not a frontend choice, but it is the one place an existing record can block its own edit.
