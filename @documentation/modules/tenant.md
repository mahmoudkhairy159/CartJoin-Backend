# Tenant Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Multitenancy Infrastructure With Refactoring |
| Target e-commerce action | Keep tenants, tenant admins, branches, roles, owners, and tenant APIs. Refactor TenantContract into plans, subscriptions, agreements, or entitlements after fixing missing model drift. |

## Overview

Reusable tenant organization, tenant-admin, role, owner, branch, and tenant API infrastructure; contract concepts require e-commerce refactoring.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 13 | Modules/Tenant/App/Models/Tenant.php<br>Modules/Tenant/App/Models/TenantAdmin.php<br>Modules/Tenant/App/Models/TenantAdminFcmToken.php<br>Modules/Tenant/App/Models/TenantAdminNotificationSetting.php<br>Modules/Tenant/App/Models/TenantAdminProfile.php<br>Modules/Tenant/App/Models/TenantBranch.php<br>Modules/Tenant/App/Models/TenantBranchTranslation.php<br>Modules/Tenant/App/Models/TenantContractBranch.php<br>Modules/Tenant/App/Models/TenantOTP.php<br>Modules/Tenant/App/Models/TenantOwner.php<br>Modules/Tenant/App/Models/TenantRole.php<br>Modules/Tenant/App/Models/TenantRoleTranslation.php<br>Modules/Tenant/App/Models/TenantTranslation.php |
| Controllers | 18 | Modules/Tenant/App/Http/Controllers/Admin/PermissionsController.php<br>Modules/Tenant/App/Http/Controllers/Admin/TenantAdminController.php<br>Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php<br>Modules/Tenant/App/Http/Controllers/Admin/TenantController.php<br>Modules/Tenant/App/Http/Controllers/Admin/TenantRoleController.php<br>Modules/Tenant/App/Http/Controllers/Api/TenantBranchController.php<br>Modules/Tenant/App/Http/Controllers/Api/TenantController.php<br>Modules/Tenant/App/Http/Controllers/Driver/TenantBranchController.php<br>Modules/Tenant/App/Http/Controllers/Driver/TenantController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/AuthController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/ForgotPasswordController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/PermissionsController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/ResetPasswordController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminNotificationSettingController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/TenantBranchController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/TenantController.php<br>Modules/Tenant/App/Http/Controllers/Tenant/TenantRoleController.php |
| Requests | 34 | Modules/Tenant/App/Http/Requests/Admin/Tenant/GetVehicleModelsByRouteTypeRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/Tenant/ImportTenantsRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/Tenant/StoreTenantRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/Tenant/UpdateTenantRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantAdmin/ImportTenantAdminsRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantAdmin/StoreTenantAdminRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantAdmin/UpdateTenantAdminRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantBranch/StoreTenantBranchRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantBranch/UpdateTenantBranchRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantContract/StoreTenantContractRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantContract/UpdateTenantContractRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantOwner/UpdateTenantOwnerRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantRole/StoreTenantRoleRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/TenantRole/UpdateTenantRoleRequest.php<br>Modules/Tenant/App/Http/Requests/Admin/WorkingHours/UpdateWorkingHoursRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/AuthUpdateTenantAdminRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/ForgotPasswordRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/ForgotPasswordResentCodeRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/TenantAdminLoginRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/TenantAdminResetPasswordRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/TenantAdminVerifyResetPasswordRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Auth/UpdateTenantAdminPasswordRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Tenant/GetVehicleModelsByRouteTypeRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/Tenant/UpdateTenantRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/StoreTenantAdminProfileRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/StoreTenantAdminRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminFcmTokenRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminNotificationSettingsRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminProfileRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantBranch/StoreTenantBranchRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantBranch/UpdateTenantBranchRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/TenantOwner/UpdateTenantOwnerRequest.php<br>Modules/Tenant/App/Http/Requests/Tenant/WorkingHours/UpdateWorkingHoursRequest.php |
| Services | 8 | Modules/Tenant/App/Services/AdditionalRequestValidator.php<br>Modules/Tenant/App/Services/ContractValidationService.php<br>Modules/Tenant/App/Services/DynamicRequestValidator.php<br>Modules/Tenant/App/Services/TenantAdminService.php<br>Modules/Tenant/App/Services/TenantBranchService.php<br>Modules/Tenant/App/Services/TenantContractService.php<br>Modules/Tenant/App/Services/TenantOwnerService.php<br>Modules/Tenant/App/Services/TenantService.php |
| Repositories | 7 | Modules/Tenant/App/Repositories/TenantAdminRepository.php<br>Modules/Tenant/App/Repositories/TenantBranchRepository.php<br>Modules/Tenant/App/Repositories/TenantContractRepository.php<br>Modules/Tenant/App/Repositories/TenantOtpRepository.php<br>Modules/Tenant/App/Repositories/TenantOwnerRepository.php<br>Modules/Tenant/App/Repositories/TenantRepository.php<br>Modules/Tenant/App/Repositories/TenantRoleRepository.php |
| Jobs | 2 | Modules/Tenant/App/Jobs/ImportTenantAdminsJob.php<br>Modules/Tenant/App/Jobs/ImportTenantsJob.php |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 1 | Modules/Tenant/App/Http/Middleware/CheckPermission.php |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| Tenant | code, type, status, email, phone, image, created_by_id, created_by_type, updated_by_id, updated_by_type | workingHours: morphMany(WorkingHour::class, 'workable')<br>dayOff: morphMany(WorkingHour::class, 'workable')->where('is_open', false)<br>workingDays: morphMany(WorkingHour::class, 'workable')->where('is_open', true)<br>owners: hasMany(TenantOwner::class, 'tenant_id')<br>users: hasMany(User::class, 'tenant_id')<br>tenantAdmins: hasMany(TenantAdmin::class, 'tenant_id') | Modules/Tenant/App/Models/Tenant.php |
| TenantAdmin | tenant_id, role_id, name, username, email, phone, password, birth_date, image, email_verified_at, phone_verified_at, status | tenant: belongsTo(Tenant::class)<br>role: belongsTo(TenantRole::class, 'role_id')<br>workingHours: morphMany(WorkingHour::class, 'workable')<br>dayOff: morphMany(WorkingHour::class, 'workable')->where('is_open', false)<br>workingDays: morphMany(WorkingHour::class, 'workable')->where('is_open', true)<br>fcmTokens: hasMany(TenantAdminFcmToken::class) | Modules/Tenant/App/Models/TenantAdmin.php |
| TenantAdminFcmToken | tenant_admin_id, token, device_id, device_type, device_name, app_version, is_active, last_used_at, expires_at | tenantAdmin: belongsTo(TenantAdmin::class) | Modules/Tenant/App/Models/TenantAdminFcmToken.php |
| TenantAdminNotificationSetting | app_updates, tenant_admin_id | tenantAdmin: belongsTo(TenantAdmin::class, 'tenant_admin_id') | Modules/Tenant/App/Models/TenantAdminNotificationSetting.php |
| TenantAdminProfile | admin_id, preferred_locale, bio, preferences, additional_information, date_of_birth, gender, nationality, national_id, address | admin: belongsTo(TenantAdmin::class, 'admin_id') | Modules/Tenant/App/Models/TenantAdminProfile.php |
| TenantBranch | tenant_id, address, latitude, longitude, phone, email, created_by_id, created_by_type, updated_by_id, updated_by_type | tenant: belongsTo(Tenant::class) | Modules/Tenant/App/Models/TenantBranch.php |
| TenantBranchTranslation | tenant_branch_id, locale, name, slug | No relations found | Modules/Tenant/App/Models/TenantBranchTranslation.php |
| TenantContractBranch | tenant_contract_id, tenant_branch_id | tenantContract: belongsTo(TenantContract::class, 'tenant_contract_id')<br>tenantBranch: belongsTo(TenantBranch::class, 'tenant_branch_id') | Modules/Tenant/App/Models/TenantContractBranch.php |
| TenantOTP | otp, admin_id, expires_at | admin: belongsTo(TenantAdmin::class, 'admin_id') | Modules/Tenant/App/Models/TenantOTP.php |
| TenantOwner | tenant_id, name, title, image, phone, email, status, created_by, updated_by | tenant: belongsTo(Tenant::class) | Modules/Tenant/App/Models/TenantOwner.php |
| TenantRole | permission_type, permissions, created_by, updated_by | tenantAdmins: hasMany(TenantAdmin::class, 'role_id') | Modules/Tenant/App/Models/TenantRole.php |
| TenantRoleTranslation | tenant_role_id, locale, name, description | No relations found | Modules/Tenant/App/Models/TenantRoleTranslation.php |
| TenantTranslation | tenant_id, locale, name, slug | No relations found | Modules/Tenant/App/Models/TenantTranslation.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| PermissionsController | index | Modules/Tenant/App/Http/Controllers/Admin/PermissionsController.php |
| TenantAdminController | index, listDropdown, indexTenantAdmins, store, show, update, destroy, importTenantAdmins, validateImportTenantAdmins, exportTenantAdmins, deactivateAdmin, restoreTenantAdminAccount | Modules/Tenant/App/Http/Controllers/Admin/TenantAdminController.php |
| TenantBranchController | index, listDropdown, getByTenantId, store, show, update, destroy, exportTenantBranches | Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php |
| TenantController | index, listDropdown, store, show, update, destroy, updateWorkingHours, updateOwners, importTenants, validateImportTenants, exportTenants, toggleStatus, getVehicleModelsByRouteType | Modules/Tenant/App/Http/Controllers/Admin/TenantController.php |
| TenantRoleController | index, getAllWithoutPagination, store, show, update, destroy | Modules/Tenant/App/Http/Controllers/Admin/TenantRoleController.php |
| TenantBranchController | index, show, getByTenantId | Modules/Tenant/App/Http/Controllers/Api/TenantBranchController.php |
| TenantController | index, show | Modules/Tenant/App/Http/Controllers/Api/TenantController.php |
| TenantBranchController | index, show, getByTenantId | Modules/Tenant/App/Http/Controllers/Driver/TenantBranchController.php |
| TenantController | index, show | Modules/Tenant/App/Http/Controllers/Driver/TenantController.php |
| AuthController | create, get, update, updatePassword, destroy, refresh, setFcmToken, getTestToken, deleteAccount | Modules/Tenant/App/Http/Controllers/Tenant/AuthController.php |
| ForgotPasswordController | forgot, resendCode | Modules/Tenant/App/Http/Controllers/Tenant/ForgotPasswordController.php |
| PermissionsController | index | Modules/Tenant/App/Http/Controllers/Tenant/PermissionsController.php |
| ResetPasswordController | reset, verify | Modules/Tenant/App/Http/Controllers/Tenant/ResetPasswordController.php |
| TenantAdminController | index, store, show, update, destroy, exportTenantAdmins, importTenantAdmins, validateImportTenantAdmins, deactivateAdmin | Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminController.php |
| TenantAdminNotificationSettingController | get, update | Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminNotificationSettingController.php |
| TenantBranchController | index, store, show, update, destroy, getByTenantId | Modules/Tenant/App/Http/Controllers/Tenant/TenantBranchController.php |
| TenantController | show, update, updateWorkingHours, updateOwners, getVehicleModelsByRouteType | Modules/Tenant/App/Http/Controllers/Tenant/TenantController.php |
| TenantRoleController | index, listDropdown, getAllWithoutPagination, show | Modules/Tenant/App/Http/Controllers/Tenant/TenantRoleController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| tenant_admin_fcm_tokens | text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version')<br>timestamp('last_used_at')->nullable()->after('is_active') nullable<br>timestamp('expires_at')->nullable()->after('last_used_at') nullable<br>dropColumn('expires_at')<br>dropColumn('last_used_at')<br>dropColumn('is_active') | Modules/Notification/database/migrations/2024_01_08_000000_update_tenant_admin_fcm_tokens_table.php |
| tenants | id()<br>string('code')->unique()<br>tinyInteger('type')->default(1)->index()<br>tinyInteger('status')->default(1)->index()<br>string('email')->unique()->index()<br>string('phone')->unique()->index()<br>string('image')->nullable() nullable<br>nullableMorphs('created_by')<br>nullableMorphs('updated_by')<br>timestamps() | Modules/Tenant/database/migrations/2024_04_24_120538_create_tenants_table.php |
| tenant_owners | id()<br>foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete() constrained cascadeOnDelete<br>string('name')<br>string('title')->nullable() nullable<br>string('image')->nullable() nullable<br>string('phone')->nullable() nullable<br>string('email')->nullable() nullable<br>tinyInteger('status')->default(1)<br>unsignedBigInteger('created_by')->nullable() nullable<br>unsignedBigInteger('updated_by')->nullable() nullable | Modules/Tenant/database/migrations/2024_04_25_120538_create_tenant_owners_table.php |
| tenant_roles | id()<br>string('permission_type')->nullable() nullable<br>json('permissions')->nullable() nullable<br>unsignedBigInteger('created_by')->nullable() nullable<br>unsignedBigInteger('updated_by')->nullable() nullable<br>timestamps() | Modules/Tenant/database/migrations/2025_02_12_095025_create_tenant_admin_roles_migration.php |
| tenant_admins | id()<br>foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('role_id')->nullable()->constrained('tenant_roles')->onDelete('set null') nullable constrained<br>string('name')<br>string('username')<br>string('email')<br>string('phone')<br>string('password')<br>date('birth_date')->nullable() nullable<br>string('image')->nullable() nullable | Modules/Tenant/database/migrations/2025_02_13_092951_create_tenant_admin_migration.php |
| tenant_translations | id()<br>foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete() constrained cascadeOnDelete<br>string('locale', 10)->index()<br>string('name')->nullable() nullable<br>string('slug', 191)->nullable()->index() nullable | Modules/Tenant/database/migrations/2025_05_15_115712_create_tenant_translations_table.php |
| tenant_branches | id()<br>foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete() constrained cascadeOnDelete<br>text('address')->nullable() nullable<br>decimal('latitude', 10, 7)->nullable() nullable<br>decimal('longitude', 10, 7)->nullable() nullable<br>string('phone')->nullable() nullable<br>string('email')->nullable() nullable<br>nullableMorphs('created_by')<br>nullableMorphs('updated_by')<br>timestamps() | Modules/Tenant/database/migrations/2025_05_19_110913_create_tenant_branches_table.php |
| tenant_branch_translations | id()<br>foreignId('tenant_branch_id')->constrained('tenant_branches')->cascadeOnDelete() constrained cascadeOnDelete<br>string('locale')->index()<br>string('name')->nullable() nullable<br>string('slug')->nullable() nullable | Modules/Tenant/database/migrations/2025_05_19_110931_create_tenant_branch_translations_table.php |
| tenant_contracts | id()<br>string('code')->unique()<br>foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete() constrained cascadeOnDelete<br>tinyInteger('contract_type')<br>unsignedInteger('number_of_routes')->default(0)<br>tinyInteger('payment_terms')<br>unsignedInteger('driver_stop_seconds')->default(0)<br>unsignedInteger('cancellation_minutes')->default(0)<br>unsignedInteger('confirmation_hours')->default(0)<br>tinyInteger('allow_dynamic_requests')->default(1) | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| tenant_contract_branches | id()<br>foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('tenant_branch_id')->constrained('tenant_branches')->cascadeOnDelete() constrained cascadeOnDelete<br>timestamps() | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| tenant_contract_supervisors | id()<br>foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('admin_id')->constrained('admins')->cascadeOnDelete() constrained cascadeOnDelete<br>timestamps() | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| contract_vehicle_types | id()<br>foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete() constrained cascadeOnDelete<br>tinyInteger('section')<br>foreignId('vehicle_model_id')->constrained('vehicle_models')->cascadeOnDelete() constrained cascadeOnDelete<br>year('year_from')->nullable() nullable<br>year('year_to')->nullable() nullable<br>unsignedInteger('capacity')->default(0)<br>timestamps() | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| contract_additional_requests | id()<br>foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete() constrained cascadeOnDelete<br>decimal('pickup_latitude', 10, 8)->nullable() nullable<br>decimal('pickup_longitude', 11, 8)->nullable() nullable<br>string('pickup_address')->nullable() nullable<br>decimal('destination_latitude', 10, 8)->nullable() nullable<br>decimal('destination_longitude', 11, 8)->nullable() nullable<br>string('destination_address')->nullable() nullable<br>decimal('allowed_km', 10, 2)<br>decimal('allowed_hours', 8, 2) | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| contract_additional_request_translations | id()<br>unsignedBigInteger('contract_additional_request_id')<br>string('locale', 10)<br>string('name')->nullable() nullable<br>string('pickup_name')->nullable() nullable<br>string('destination_name')->nullable() nullable | Modules/Tenant/database/migrations/2025_05_20_120538_create_tenant_contracts_table.php |
| tenant_role_translations | id()<br>foreignId('tenant_role_id')->constrained('tenant_roles')->cascadeOnDelete() constrained cascadeOnDelete<br>string('locale', 10)->index()<br>string('name')->nullable() nullable<br>text('description')->nullable() nullable | Modules/Tenant/database/migrations/2025_10_19_104900_create_tenant_role_translations_table.php |
| tenant_admin_o_t_ps | id()<br>string('otp')<br>unsignedBigInteger('admin_id')<br>timestamp('expires_at')<br>timestamps() | Modules/Tenant/database/migrations/2025_11_25_092107_create_tenant_admin_o_t_ps_table.php |
| tenant_admin_profiles | id()<br>foreignId('admin_id')->constrained('tenant_admins')->cascadeOnDelete() constrained cascadeOnDelete<br>string('preferred_locale', 5)->default('ar')<br>text('bio')->nullable() nullable<br>json('preferences')->nullable() nullable<br>json('additional_information')->nullable() nullable<br>date('date_of_birth')->nullable() nullable<br>enum('gender', ['male', 'female', 'other'])->nullable() nullable<br>string('nationality')->nullable() nullable<br>string('national_id')->nullable() nullable | Modules/Tenant/database/migrations/2025_11_26_092107_create_tenant_admin_profiles_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Tenant/routes/admin-api.php | 54 | L11: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L14: Route::controller(TenantController::class)->name('tenants.')->prefix('/tenants')->group(function () {<br>L15: Route::get('/', 'index')->name('index');<br>L16: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L17: Route::post('/', 'store')->name('store');<br>L18: Route::put('/{id}', 'update')->name('update');<br>L19: Route::delete('/{id}', 'destroy')->name('destroy');<br>L20: Route::post('/export', 'exportTenants')->name('export');<br>L21: Route::post('/import', 'importTenants')->name('import');<br>L22: Route::post('/import/validate', 'validateImportTenants')->name('import.validate'); |
| Modules/Tenant/routes/api.php | 5 | L6: Route::prefix('v1')->name('user-api.')->group(function () {<br>L8: Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {<br>L9: Route::get('', 'index')->name('index');<br>L10: Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');<br>L11: Route::get('/{id}', 'show')->name('show'); |
| Modules/Tenant/routes/driver-api.php | 5 | L6: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L8: Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {<br>L9: Route::get('', 'index')->name('index');<br>L10: Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');<br>L11: Route::get('/{id}', 'show')->name('show'); |
| Modules/Tenant/routes/tenant-api.php | 57 | L26: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L28: Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {<br>L29: Route::post('/login', 'create')->name('login');<br>L30: Route::post('/logout', 'destroy')->name('logout');<br>L31: Route::post('/refresh-token', 'refresh')->name('refresh-token');<br>L32: Route::post('/update-info', 'update')->name('update-info');<br>L33: Route::get('/get-info', 'get')->name('get-info');<br>L34: Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');<br>L35: Route::get('/get-test-token', 'getTestToken')->name('getTestToken');<br>L36: Route::delete('/account', 'deleteAccount')->name('delete-account'); |
| Modules/Tenant/routes/web.php | 0 |  |

## Permissions

- `tenant-admins.create`
- `tenant-admins.destroy`
- `tenant-admins.export`
- `tenant-admins.show`
- `tenant-admins.update`
- `tenant-roles.create`
- `tenant-roles.destroy`
- `tenant-roles.show`
- `tenant-roles.update`
- `tenants.create`
- `tenants.destroy`
- `tenants.export`
- `tenants.show`
- `tenants.update`

## Dependencies

Outgoing: Admin, Core, User, Vehicle

Incoming: Admin, Core, User, Vehicle, Notification

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.