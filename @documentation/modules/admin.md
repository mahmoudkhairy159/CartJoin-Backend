# Admin Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Infrastructure |
| Target e-commerce action | Keep for platform administration, JWT auth, roles, permissions, OTP reset, imports, exports, and CRUD patterns. Add commerce permissions as new modules are introduced. |

## Overview

Back-office administration, JWT auth, roles, permissions, OTP reset, imports, and tenant-contract supervision.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 4 | Modules/Admin/App/Models/Admin.php<br>Modules/Admin/App/Models/AdminOTP.php<br>Modules/Admin/App/Models/Role.php<br>Modules/Admin/App/Models/RoleTranslation.php |
| Controllers | 6 | Modules/Admin/App/Http/Controllers/AdminsController.php<br>Modules/Admin/App/Http/Controllers/AuthController.php<br>Modules/Admin/App/Http/Controllers/ForgotPasswordController.php<br>Modules/Admin/App/Http/Controllers/PermissionsController.php<br>Modules/Admin/App/Http/Controllers/ResetPasswordController.php<br>Modules/Admin/App/Http/Controllers/RolesController.php |
| Requests | 12 | Modules/Admin/App/Http/Requests/Admin/ImportAdminsRequest.php<br>Modules/Admin/App/Http/Requests/Admin/StoreAdminRequest.php<br>Modules/Admin/App/Http/Requests/Admin/UpdateAdminRequest.php<br>Modules/Admin/App/Http/Requests/Admin/UpdateFcmTokenRequest.php<br>Modules/Admin/App/Http/Requests/Auth/AdminLoginRequest.php<br>Modules/Admin/App/Http/Requests/Auth/AdminResetPasswordRequest.php<br>Modules/Admin/App/Http/Requests/Auth/AdminVerifyResetPasswordRequest.php<br>Modules/Admin/App/Http/Requests/Auth/AuthUpdateAdminRequest.php<br>Modules/Admin/App/Http/Requests/Auth/ForgotPasswordRequest.php<br>Modules/Admin/App/Http/Requests/Auth/ForgotPasswordResentCodeRequest.php<br>Modules/Admin/App/Http/Requests/Role/StoreRoleRequest.php<br>Modules/Admin/App/Http/Requests/Role/UpdateRoleRequest.php |
| Services | 6 | Modules/Admin/App/Services/AdminService.php<br>Modules/Admin/App/Services/AdminTenantContractAccessService.php<br>Modules/Admin/App/Services/AuthService.php<br>Modules/Admin/App/Services/PasswordResetService.php<br>Modules/Admin/App/Services/PermissionService.php<br>Modules/Admin/App/Services/RoleService.php |
| Repositories | 4 | Modules/Admin/App/Repositories/AdminOtpRepository.php<br>Modules/Admin/App/Repositories/AdminRepository.php<br>Modules/Admin/App/Repositories/PermissionRepository.php<br>Modules/Admin/App/Repositories/RoleRepository.php |
| Jobs | 1 | Modules/Admin/App/Jobs/ImportAdminsJob.php |
| Events | 0 | None |
| Listeners | 1 | Modules/Admin/App/Listeners/NotifyAdminsOfContactMessage.php |
| Policies | 0 | None |
| Middleware | 2 | Modules/Admin/App/Http/Middleware/CheckPermission.php<br>Modules/Admin/App/Http/Middleware/EnsureAdminCanManageTenantContractData.php |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| Admin | name, username, email, phone, birth_date, password, image, role_id, status, blocked, created_by, updated_by | role: belongsTo(\Modules\Admin\App\Models\Role::class, 'role_id')<br>otps: hasMany(\Modules\Admin\App\Models\AdminOTP::class, 'admin_id')<br>fcmTokens: hasMany(AdminFcmToken::class, 'admin_id')<br>supervisedContracts: belongsToMany(\Modules\Tenant\App\Models\TenantContract::class, 'tenant_contract_supervisors', 'admin_id', 'tenant_contract_id') ->withTimestamps() | Modules/Admin/App/Models/Admin.php |
| AdminOTP | otp, admin_id, expires_at | admin: belongsTo(Admin::class, 'admin_id') | Modules/Admin/App/Models/AdminOTP.php |
| Role | permission_type, permissions, can_control_any_contract, created_by, updated_by | admins: hasMany(Admin::class) | Modules/Admin/App/Models/Role.php |
| RoleTranslation | name, description | No relations found | Modules/Admin/App/Models/RoleTranslation.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| AdminsController | index, listDropdown, store, show, update, destroy, deactivateAdmin, importAdmins, validateImportAdmins, exportAdmins | Modules/Admin/App/Http/Controllers/AdminsController.php |
| AuthController | create, get, update, destroy, refresh, setFcmToken, getFcmToken | Modules/Admin/App/Http/Controllers/AuthController.php |
| ForgotPasswordController | forgot, resendCode | Modules/Admin/App/Http/Controllers/ForgotPasswordController.php |
| PermissionsController | index | Modules/Admin/App/Http/Controllers/PermissionsController.php |
| ResetPasswordController | reset, verify | Modules/Admin/App/Http/Controllers/ResetPasswordController.php |
| RolesController | index, listDropdown, getAllWithoutPagination, store, show, update, destroy | Modules/Admin/App/Http/Controllers/RolesController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| roles | id()<br>string('permission_type')->nullable() nullable<br>unsignedBigInteger('created_by')->nullable() nullable<br>unsignedBigInteger('updated_by')->nullable() nullable<br>json('permissions')->nullable() nullable<br>timestamps()<br>tinyInteger('can_control_any_contract')->default(0)->after('permissions')<br>dropColumn('can_control_any_contract') | Modules/Admin/Database/migrations/2024_02_12_095025_create_roles_migration.php |
| admins | id()<br>string('name')<br>string('username')->unique()<br>string('email')->unique()->nullable() nullable<br>string('phone')->unique()->nullable() nullable<br>date('birth_date')->nullable() nullable<br>string('password')->nullable() nullable<br>string('image')->nullable() nullable<br>boolean('status')->default(1)<br>boolean('blocked')->default(0) | Modules/Admin/Database/migrations/2024_02_13_092951_create_admin_migration.php |
| role_translations | id()<br>foreignId('role_id')->constrained('roles')->onDelete('cascade') constrained<br>string('locale')->index()<br>string('name')<br>text('description')->nullable() nullable | Modules/Admin/Database/migrations/2024_02_13_095025_create_role_translations_migration.php |
| admin_o_t_ps | id()<br>string('otp')<br>unsignedBigInteger('admin_id')<br>timestamp('expires_at')<br>timestamps() | Modules/Admin/Database/migrations/2024_11_25_092107_create_admin_o_t_ps_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Admin/routes/admin-api.php | 37 | L22: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L24: Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {<br>L25: Route::post('/login', 'create')->name('login');<br>L26: Route::post('/logout', 'destroy')->name('logout');<br>L27: Route::post('/refresh-token', 'refresh')->name('refresh-token');<br>L28: Route::post('/update-info', 'update')->name('update-info');<br>L29: Route::get('/get-info', 'get')->name('get-info');<br>L34: Route::controller(ForgotPasswordController::class)->group(function () {<br>L35: Route::post('/forgot-password', 'forgot')->name('forgot-password');<br>L36: Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code'); |
| Modules/Admin/routes/web.php | 0 |  |

## Permissions

- `admins.create`
- `admins.destroy`
- `admins.export`
- `admins.show`
- `admins.update`
- `roles.create`
- `roles.destroy`
- `roles.show`
- `roles.update`

## Dependencies

Outgoing: Core, User, Tenant, Notification

Incoming: Core, User, Driver, Vehicle, Tenant, Area, HR, Maintenance, Notification

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.