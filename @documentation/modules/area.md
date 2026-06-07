# Area Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Location Infrastructure |
| Target e-commerce action | Keep for countries, states, cities, translations, addresses, shipping zones, and tax regions. |

## Overview

Geographic countries, states, cities, translations, and public/admin/driver/tenant lookup APIs.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 6 | Modules/Area/App/Models/City.php<br>Modules/Area/App/Models/CityTranslation.php<br>Modules/Area/App/Models/Country.php<br>Modules/Area/App/Models/CountryTranslation.php<br>Modules/Area/App/Models/State.php<br>Modules/Area/App/Models/StateTranslation.php |
| Controllers | 12 | Modules/Area/App/Http/Controllers/Admin/CityController.php<br>Modules/Area/App/Http/Controllers/Admin/CountryController.php<br>Modules/Area/App/Http/Controllers/Admin/StateController.php<br>Modules/Area/App/Http/Controllers/Api/CityController.php<br>Modules/Area/App/Http/Controllers/Api/CountryController.php<br>Modules/Area/App/Http/Controllers/Api/StateController.php<br>Modules/Area/App/Http/Controllers/Driver/CityController.php<br>Modules/Area/App/Http/Controllers/Driver/CountryController.php<br>Modules/Area/App/Http/Controllers/Driver/StateController.php<br>Modules/Area/App/Http/Controllers/Tenant/CityController.php<br>Modules/Area/App/Http/Controllers/Tenant/CountryController.php<br>Modules/Area/App/Http/Controllers/Tenant/StateController.php |
| Requests | 6 | Modules/Area/App/Http/Requests/Admin/City/StoreCityRequest.php<br>Modules/Area/App/Http/Requests/Admin/City/UpdateCityRequest.php<br>Modules/Area/App/Http/Requests/Admin/Country/StoreCountryRequest.php<br>Modules/Area/App/Http/Requests/Admin/Country/UpdateCountryRequest.php<br>Modules/Area/App/Http/Requests/Admin/State/StoreStateRequest.php<br>Modules/Area/App/Http/Requests/Admin/State/UpdateStateRequest.php |
| Services | 0 | None |
| Repositories | 3 | Modules/Area/App/Repositories/CityRepository.php<br>Modules/Area/App/Repositories/CountryRepository.php<br>Modules/Area/App/Repositories/StateRepository.php |
| Jobs | 0 | None |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| City | longitude, latitude, status, created_by, updated_by, country_id, state_id | country: belongsTo(Country::class, 'country_id')<br>state: belongsTo(State::class, 'state_id')<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by')<br>users: hasMany(User::class, 'city_id') | Modules/Area/App/Models/City.php |
| CityTranslation | name | No relations found | Modules/Area/App/Models/CityTranslation.php |
| Country | code, phone_code, longitude, latitude, geometry, status, created_by, updated_by | states: hasMany(State::class)<br>cities: hasMany(City::class)<br>users: hasMany(User::class, 'country_id')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Area/App/Models/Country.php |
| CountryTranslation | name | No relations found | Modules/Area/App/Models/CountryTranslation.php |
| State | code, longitude, latitude, status, created_by, updated_by, country_id | cities: hasMany(City::class)<br>country: belongsTo(Country::class, 'country_id')<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Area/App/Models/State.php |
| StateTranslation | name | No relations found | Modules/Area/App/Models/StateTranslation.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| CityController | listDropdown, index, getByStateId, getByCountryId, exportCities, store, show, update, destroy, getOnlyTrashed, forceDelete, restore | Modules/Area/App/Http/Controllers/Admin/CityController.php |
| CountryController | listDropdown, index, store, show, update, destroy, getOnlyTrashed, forceDelete, restore | Modules/Area/App/Http/Controllers/Admin/CountryController.php |
| StateController | listDropdown, index, getByCountryId, exportStates, store, show, update, destroy, getOnlyTrashed, forceDelete, restore | Modules/Area/App/Http/Controllers/Admin/StateController.php |
| CityController | getByCountryId, getByStateId, show | Modules/Area/App/Http/Controllers/Api/CityController.php |
| CountryController | index, show | Modules/Area/App/Http/Controllers/Api/CountryController.php |
| StateController | getByCountryId, show | Modules/Area/App/Http/Controllers/Api/StateController.php |
| CityController | getByCountryId, getByStateId, show | Modules/Area/App/Http/Controllers/Driver/CityController.php |
| CountryController | index, show | Modules/Area/App/Http/Controllers/Driver/CountryController.php |
| StateController | getByCountryId, show | Modules/Area/App/Http/Controllers/Driver/StateController.php |
| CityController | getByCountryId, getByStateId, show | Modules/Area/App/Http/Controllers/Tenant/CityController.php |
| CountryController | index, show | Modules/Area/App/Http/Controllers/Tenant/CountryController.php |
| StateController | getByCountryId, show | Modules/Area/App/Http/Controllers/Tenant/StateController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| countries | id()<br>string('code', 10)->unique()<br>string('phone_code')->nullable() nullable<br>decimal('longitude', 10, 7)<br>decimal('latitude', 10, 7)<br>json('geometry')->nullable() nullable<br>foreignId('updated_by')->nullable() nullable<br>foreignId('created_by')->nullable() nullable<br>tinyInteger('status')->default(1)<br>timestamps() | Modules/Area/database/migrations/2024_03_01_122403_create_countries_table.php |
| states | id()<br>foreignId('country_id')->constrained('countries')->onDelete('cascade') constrained<br>string('code', 10)->nullable() nullable<br>decimal('longitude', 10, 7)->nullable() nullable<br>decimal('latitude', 10, 7)->nullable() nullable<br>foreignId('updated_by')->nullable() nullable<br>foreignId('created_by')->nullable() nullable<br>tinyInteger('status')->default(1)<br>timestamps()<br>softDeletes() | Modules/Area/database/migrations/2024_03_01_122413_create_states_table.php |
| cities | id()<br>foreignId('state_id')->constrained('states')->onDelete('cascade') constrained<br>foreignId('country_id')->constrained('countries')->onDelete('cascade') constrained<br>decimal('longitude', 10, 7)->nullable() nullable<br>decimal('latitude', 10, 7)->nullable() nullable<br>foreignId('updated_by')->nullable() nullable<br>foreignId('created_by')->nullable() nullable<br>tinyInteger('status')->default(1)<br>timestamps()<br>softDeletes() | Modules/Area/database/migrations/2024_03_02_122413_create_cities_table.php |
| city_translations | id()<br>foreignId('city_id')->constrained('cities')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('name') | Modules/Area/database/migrations/2024_03_18_123440_create_city_translations_table.php |
| state_translations | id()<br>foreignId('state_id')->constrained('states')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('name') | Modules/Area/database/migrations/2024_03_18_123440_create_state_translations_table.php |
| country_translations | id()<br>foreignId('country_id')->constrained('countries')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('name') | Modules/Area/database/migrations/2024_03_18_123454_create_country_translations_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Area/routes/admin-api.php | 25 | L19: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L23: Route::controller(CountryController::class)->prefix('countries')->as('countries.')->group(function () {<br>L24: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L25: Route::get('/trashed', 'getOnlyTrashed')->name('getOnlyTrashed');<br>L26: Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');<br>L27: Route::post('/restore/{id}', 'restore')->name('restore');<br>L30: Route::apiResource('countries', CountryController::class);<br>L34: Route::get('/states/country/{country_id}', [StateController::class, 'getByCountryId'])->name('states.getByCountryId');<br>L36: Route::controller(StateController::class)->prefix('states')->as('states.')->group(function () {<br>L37: Route::post('/export', 'exportStates')->name('export'); |
| Modules/Area/routes/api.php | 9 | L19: Route::prefix('v1')->name('user-api.')->group(function () {<br>L22: Route::apiResource('countries', CountryController::class)->only(['index', 'show']);<br>L27: Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {<br>L28: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L29: Route::get('/{id}', 'show')->name('show');<br>L35: Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {<br>L36: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L37: Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');<br>L38: Route::get('/{id}', 'show')->name('show'); |
| Modules/Area/routes/driver-api.php | 9 | L19: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L22: Route::apiResource('countries', CountryController::class)->only(['index', 'show']);<br>L27: Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {<br>L28: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L29: Route::get('/{id}', 'show')->name('show');<br>L35: Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {<br>L36: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L37: Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');<br>L38: Route::get('/{id}', 'show')->name('show'); |
| Modules/Area/routes/tenant-api.php | 9 | L19: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L24: Route::apiResource('countries', CountryController::class)->only(['index', 'show']);<br>L29: Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {<br>L30: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L31: Route::get('/{id}', 'show')->name('show');<br>L37: Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {<br>L38: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L39: Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');<br>L40: Route::get('/{id}', 'show')->name('show'); |
| Modules/Area/routes/web.php | 0 |  |

## Permissions

- `cities.create`
- `cities.destroy`
- `cities.export`
- `cities.show`
- `cities.update`
- `countries.create`
- `countries.destroy`
- `countries.show`
- `countries.update`
- `states.create`
- `states.destroy`
- `states.export`
- `states.show`
- `states.update`

## Dependencies

Outgoing: Admin, User

Incoming: Driver, Vehicle, Maintenance

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.