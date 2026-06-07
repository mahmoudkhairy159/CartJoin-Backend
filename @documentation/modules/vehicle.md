# Vehicle Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Legacy Transport Domain Component |
| Target e-commerce action | Remove and replace with Product/Catalog modules. Generic import or media patterns may be extracted before removal. |

## Overview

Legacy transport fleet catalog data. Replace with Product and Category modules for e-commerce.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 11 | Modules/Vehicle/App/Models/SpecialOption.php<br>Modules/Vehicle/App/Models/SpecialOptionTranslation.php<br>Modules/Vehicle/App/Models/Vehicle.php<br>Modules/Vehicle/App/Models/VehicleBrand.php<br>Modules/Vehicle/App/Models/VehicleBrandTranslation.php<br>Modules/Vehicle/App/Models/VehicleImage.php<br>Modules/Vehicle/App/Models/VehicleModel.php<br>Modules/Vehicle/App/Models/VehicleModelImage.php<br>Modules/Vehicle/App/Models/VehicleModelTranslation.php<br>Modules/Vehicle/App/Models/VehicleModelType.php<br>Modules/Vehicle/App/Models/VehicleModelTypeTranslation.php |
| Controllers | 16 | Modules/Vehicle/App/Http/Controllers/Admin/SpecialOptionController.php<br>Modules/Vehicle/App/Http/Controllers/Admin/VehicleBrandController.php<br>Modules/Vehicle/App/Http/Controllers/Admin/VehicleController.php<br>Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelController.php<br>Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelTypeController.php<br>Modules/Vehicle/App/Http/Controllers/Api/SpecialOptionController.php<br>Modules/Vehicle/App/Http/Controllers/Api/VehicleBrandController.php<br>Modules/Vehicle/App/Http/Controllers/Api/VehicleController.php<br>Modules/Vehicle/App/Http/Controllers/Api/VehicleModelController.php<br>Modules/Vehicle/App/Http/Controllers/Api/VehicleModelTypeController.php<br>Modules/Vehicle/App/Http/Controllers/Driver/SpecialOptionController.php<br>Modules/Vehicle/App/Http/Controllers/Driver/VehicleBrandController.php<br>Modules/Vehicle/App/Http/Controllers/Driver/VehicleController.php<br>Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelController.php<br>Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelTypeController.php<br>Modules/Vehicle/App/Http/Controllers/Tenant/VehicleController.php |
| Requests | 17 | Modules/Vehicle/App/Http/Requests/Admin/Brand/StoreVehicleBrandRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Brand/UpdateVehicleBrandRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Brand/VehicleBrandReorderRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/ImportVehicleBrandModelTypeRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/SpecialOption/SpecialOptionReorderRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/SpecialOption/StoreSpecialOptionRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/SpecialOption/UpdateSpecialOptionRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Vehicle/GetVehiclesByContractRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Vehicle/ImportVehiclesRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Vehicle/StoreVehicleRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/Vehicle/UpdateVehicleRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModel/StoreVehicleModelRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModel/UpdateVehicleModelRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModel/VehicleModelReorderRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModelType/StoreVehicleModelTypeRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModelType/UpdateVehicleModelTypeRequest.php<br>Modules/Vehicle/App/Http/Requests/Admin/VehicleModelType/VehicleModelTypeReorderRequest.php |
| Services | 5 | Modules/Vehicle/App/Services/SpecialOptionService.php<br>Modules/Vehicle/App/Services/VehicleBrandService.php<br>Modules/Vehicle/App/Services/VehicleModelService.php<br>Modules/Vehicle/App/Services/VehicleModelTypeService.php<br>Modules/Vehicle/App/Services/VehicleService.php |
| Repositories | 5 | Modules/Vehicle/App/Repositories/SpecialOptionRepository.php<br>Modules/Vehicle/App/Repositories/VehicleBrandRepository.php<br>Modules/Vehicle/App/Repositories/VehicleModelRepository.php<br>Modules/Vehicle/App/Repositories/VehicleModelTypeRepository.php<br>Modules/Vehicle/App/Repositories/VehicleRepository.php |
| Jobs | 2 | Modules/Vehicle/App/Jobs/ImportVehicleBrandModelTypeJob.php<br>Modules/Vehicle/App/Jobs/ImportVehiclesJob.php |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| SpecialOption | image, status, order, created_by, updated_by | createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by')<br>vehicles: belongsToMany(Vehicle::class, 'vehicle_special_option') | Modules/Vehicle/App/Models/SpecialOption.php |
| SpecialOptionTranslation | title, description, slug | No relations found | Modules/Vehicle/App/Models/SpecialOptionTranslation.php |
| Vehicle | driver_id, vehicle_brand_id, vehicle_model_id, vehicle_model_type_id, country_id, year, body_type, fuel_type, gearbox, status, is_owned, base_image | vehicleBrand: belongsTo(VehicleBrand::class, 'vehicle_brand_id')<br>vehicleModel: belongsTo(VehicleModel::class, 'vehicle_model_id')<br>vehicleModelType: belongsTo(VehicleModelType::class, 'vehicle_model_type_id')<br>images: hasMany(VehicleImage::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Vehicle/App/Models/Vehicle.php |
| VehicleBrand | logo_white, logo_black, status, order, country_id, created_by, updated_by | country: belongsTo(Country::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by')<br>models: hasMany(VehicleModel::class, 'vehicle_brand_id')<br>vehicles: hasMany(Vehicle::class, 'vehicle_brand_id') | Modules/Vehicle/App/Models/VehicleBrand.php |
| VehicleBrandTranslation | title, description, slug | No relations found | Modules/Vehicle/App/Models/VehicleBrandTranslation.php |
| VehicleImage | vehiclel_id, image, created_by, updated_by | vehicle: belongsTo(Vehicle::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Vehicle/App/Models/VehicleImage.php |
| VehicleModel | vehicle_brand_id, base_image, status, order, country_id, created_by, updated_by | brand: belongsTo(VehicleBrand::class, 'vehicle_brand_id')<br>types: hasMany(VehicleModelType::class, 'vehicle_model_id')<br>country: belongsTo(Country::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by')<br>officials: hasMany(Vehicle::class, 'vehicle_model_id') | Modules/Vehicle/App/Models/VehicleModel.php |
| VehicleModelImage | vehicle_model_id, image, created_by, updated_by | vehicleModel: belongsTo(VehicleModel::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Vehicle/App/Models/VehicleModelImage.php |
| VehicleModelTranslation | title, description, slug | No relations found | Modules/Vehicle/App/Models/VehicleModelTranslation.php |
| VehicleModelType | vehicle_brand_id, vehicle_model_id, status, order, created_by, updated_by | brand: belongsTo(VehicleBrand::class, 'vehicle_brand_id')<br>model: belongsTo(VehicleModel::class, 'vehicle_model_id')<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Vehicle/App/Models/VehicleModelType.php |
| VehicleModelTypeTranslation | title, description, slug | No relations found | Modules/Vehicle/App/Models/VehicleModelTypeTranslation.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| SpecialOptionController | index, listDropdown, store, show, update, destroy, reorder | Modules/Vehicle/App/Http/Controllers/Admin/SpecialOptionController.php |
| VehicleBrandController | index, listDropdown, store, show, update, destroy, importVehicleBrandModelType, validateImportVehicleBrandModelType, reorder, getByCountryId, getFullBrandsTree | Modules/Vehicle/App/Http/Controllers/Admin/VehicleBrandController.php |
| VehicleController | index, importVehicles, validateImportVehicles, store, show, update, destroy, exportVehicles, listDropdown, getByContract, toggleStatus | Modules/Vehicle/App/Http/Controllers/Admin/VehicleController.php |
| VehicleModelController | index, listDropdown, store, show, update, destroy, reorder, getByBrandId | Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelController.php |
| VehicleModelTypeController | index, listDropdown, store, show, update, destroy, reorder, getByModelId | Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelTypeController.php |
| SpecialOptionController | index, show | Modules/Vehicle/App/Http/Controllers/Api/SpecialOptionController.php |
| VehicleBrandController | index, show, getByCountryId, getFullBrandsTree | Modules/Vehicle/App/Http/Controllers/Api/VehicleBrandController.php |
| VehicleController | index, show | Modules/Vehicle/App/Http/Controllers/Api/VehicleController.php |
| VehicleModelController | index, show, getByBrandId | Modules/Vehicle/App/Http/Controllers/Api/VehicleModelController.php |
| VehicleModelTypeController | index, show, getByModelId | Modules/Vehicle/App/Http/Controllers/Api/VehicleModelTypeController.php |
| SpecialOptionController | index, show | Modules/Vehicle/App/Http/Controllers/Driver/SpecialOptionController.php |
| VehicleBrandController | index, show, getByCountryId, getFullBrandsTree | Modules/Vehicle/App/Http/Controllers/Driver/VehicleBrandController.php |
| VehicleController | index, show, getFullBrandsTree | Modules/Vehicle/App/Http/Controllers/Driver/VehicleController.php |
| VehicleModelController | index, show, getByBrandId | Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelController.php |
| VehicleModelTypeController | index, show, getByModelId | Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelTypeController.php |
| VehicleController | listDropdown | Modules/Vehicle/App/Http/Controllers/Tenant/VehicleController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| vehicle_brands | id()<br>foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete() nullable constrained<br>text('logo_white')->nullable() nullable<br>text('logo_black')->nullable() nullable<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>tinyInteger('status')->default(1)<br>smallInteger('order')->default(1)<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_12_091810_create_vehicle_brands_table.php |
| vehicle_brand_translations | id()<br>foreignId('vehicle_brand_id')->constrained('vehicle_brands')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('title')->nullable() nullable<br>text('description')->nullable() nullable<br>string('slug')->nullable() nullable | Modules/Vehicle/Database/migrations/2025_05_12_091811_create_vehicle_brand_translations_table.php |
| vehicle_models | id()<br>foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete() nullable constrained<br>foreignId('vehicle_brand_id')->nullable()->constrained('vehicle_brands')->nullOnDelete() nullable constrained<br>text('base_image')->nullable() nullable<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>tinyInteger('status')->default(1)<br>smallInteger('order')->default(1)<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_12_091815_create_vehicle_models_table.php |
| vehicle_model_translations | id()<br>foreignId('vehicle_model_id')->constrained('vehicle_models')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('title')->nullable() nullable<br>text('description')->nullable() nullable<br>string('slug')->nullable() nullable | Modules/Vehicle/Database/migrations/2025_05_12_091832_create_vehicle_model_translations_table.php |
| vehicle_model_types | id()<br>foreignId('vehicle_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete() nullable constrained<br>foreignId('vehicle_brand_id')->nullable()->constrained('vehicle_brands')->nullOnDelete() nullable constrained<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>tinyInteger('status')->default(1)<br>smallInteger('order')->default(1)<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_12_133927_create_vehicle_model_types_table.php |
| vehicle_model_type_translations | id()<br>foreignId('vehicle_model_type_id')->constrained('vehicle_model_types')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('title')->nullable() nullable<br>text('description')->nullable() nullable<br>string('slug')->nullable() nullable | Modules/Vehicle/Database/migrations/2025_05_12_133943_create_vehicle_model_type_translations_table.php |
| vehicles | id()<br>foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete() nullable constrained<br>foreignId('vehicle_brand_id')->nullable()->constrained('vehicle_brands')->nullOnDelete() nullable constrained<br>foreignId('vehicle_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete() nullable constrained<br>foreignId('vehicle_model_type_id')->nullable()->constrained('vehicle_model_types')->nullOnDelete() nullable constrained<br>foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete() nullable constrained<br>year('year')<br>tinyInteger('body_type')->nullable() nullable<br>tinyInteger('fuel_type')->nullable() nullable<br>tinyInteger('gearbox')->nullable() nullable | Modules/Vehicle/Database/migrations/2025_05_15_091820_create_vehicles_table.php |
| vehicle_images | id()<br>foreignId('vehicle_id')->constrained()->cascadeOnDelete() constrained cascadeOnDelete<br>string('image')<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_15_091823_create_vehicle_images_table.php |
| special_options | id()<br>tinyInteger('status')->default(1)<br>smallInteger('order')->default(0)<br>string('image')->nullable() nullable<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_15_091824_create_special_options_table.php |
| vehicle_special_option | id()<br>foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('special_option_id')->constrained('special_options')->cascadeOnDelete() constrained cascadeOnDelete<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_15_091825_create_vehicle_special_option_table.php |
| special_option_translations | id()<br>foreignId('special_option_id')->constrained('special_options')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('title')->nullable() nullable<br>text('description')->nullable() nullable<br>string('slug')->nullable() nullable | Modules/Vehicle/Database/migrations/2025_05_15_091826_create_special_option_translations_table.php |
| vehicle_model_images | id()<br>foreignId('vehicle_model_id')->constrained('vehicle_models')->cascadeOnDelete() constrained cascadeOnDelete<br>string('image')<br>foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>timestamps() | Modules/Vehicle/Database/migrations/2025_05_15_102600_create_vehicle_model_images_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Vehicle/routes/admin-api.php | 54 | L21: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L24: Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {<br>L25: Route::get('/', 'index')->name('index');<br>L26: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L27: Route::post('/import', 'importVehicleBrandModelType')->name('import');<br>L28: Route::post('/import/validate', 'validateImportVehicleBrandModelType')->name('import.validate');<br>L29: Route::post('/', 'store')->name('store');<br>L30: Route::post('/update/{id}', 'update')->name('update');<br>L31: Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');<br>L32: Route::delete('/{id}', 'destroy')->name('destroy'); |
| Modules/Vehicle/routes/api.php | 22 | L21: Route::prefix('v1')->name('user-api.')->group(function () {<br>L24: Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {<br>L25: Route::get('/', 'index')->name('index');<br>L26: Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');<br>L27: Route::get('/{id}', 'show')->name('show');<br>L28: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L33: Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {<br>L34: Route::get('/', 'index')->name('index');<br>L35: Route::get('/{id}', 'show')->name('show');<br>L36: Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId'); |
| Modules/Vehicle/routes/driver-api.php | 21 | L21: Route::prefix('v1')->name('vendor-api.')->group(function () {<br>L24: Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {<br>L25: Route::get('/', 'index')->name('index');<br>L26: Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');<br>L27: Route::get('/{id}', 'show')->name('show');<br>L28: Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');<br>L33: Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {<br>L34: Route::get('/', 'index')->name('index');<br>L35: Route::get('/{id}', 'show')->name('show');<br>L36: Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId'); |
| Modules/Vehicle/routes/tenant-api.php | 3 | L6: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L7: Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {<br>L8: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown'); |
| Modules/Vehicle/routes/web.php | 0 |  |

## Permissions

- `special-options.create`
- `special-options.destroy`
- `special-options.reorder`
- `special-options.show`
- `special-options.update`
- `vehicle-brands.create`
- `vehicle-brands.destroy`
- `vehicle-brands.reorder`
- `vehicle-brands.show`
- `vehicle-brands.update`
- `vehicle-model-types.create`
- `vehicle-model-types.destroy`
- `vehicle-model-types.reorder`
- `vehicle-model-types.show`
- `vehicle-model-types.update`
- `vehicle-models.create`
- `vehicle-models.destroy`
- `vehicle-models.reorder`
- `vehicle-models.show`
- `vehicle-models.update`
- `vehicles.create`
- `vehicles.destroy`
- `vehicles.export`
- `vehicles.reorder`
- `vehicles.show`
- `vehicles.update`

## Dependencies

Outgoing: Admin, Core, Driver, Tenant, Area, Maintenance

Incoming: Core, Driver, Tenant, Maintenance

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.