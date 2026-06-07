# User Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Customer Foundation With Refactoring |
| Target e-commerce action | Refactor into Customer/Account semantics. Remove passenger, route-shift, and special-trip assumptions before using it as the e-commerce customer module. |

## Overview

Reusable account/customer foundation with JWT auth, OTP/social auth, imports, notification settings, and tenant assignment; passenger and route assumptions require refactoring.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 5 | Modules/User/App/Models/FcmToken.php<br>Modules/User/App/Models/OTP.php<br>Modules/User/App/Models/User.php<br>Modules/User/App/Models/UserAuthProvider.php<br>Modules/User/App/Models/UserNotificationSetting.php |
| Controllers | 13 | Modules/User/App/Http/Controllers/Admin/UserController.php<br>Modules/User/App/Http/Controllers/Api/Auth/ChangePasswordController.php<br>Modules/User/App/Http/Controllers/Api/Auth/ForgotPasswordController.php<br>Modules/User/App/Http/Controllers/Api/Auth/LoginController.php<br>Modules/User/App/Http/Controllers/Api/Auth/LogoutController.php<br>Modules/User/App/Http/Controllers/Api/Auth/PhoneChangeController.php<br>Modules/User/App/Http/Controllers/Api/Auth/ResetPasswordController.php<br>Modules/User/App/Http/Controllers/Api/Auth/SocialAuthController.php<br>Modules/User/App/Http/Controllers/Api/Auth/VerificationController.php<br>Modules/User/App/Http/Controllers/Api/UserController.php<br>Modules/User/App/Http/Controllers/Api/UserNotificationSettingController.php<br>Modules/User/App/Http/Controllers/Driver/UserController.php<br>Modules/User/App/Http/Controllers/Tenant/UserController.php |
| Requests | 24 | Modules/User/App/Http/Requests/Admin/User/AssignChildRequest.php<br>Modules/User/App/Http/Requests/Admin/User/AssignParentRequest.php<br>Modules/User/App/Http/Requests/Admin/User/ImportUsersRequest.php<br>Modules/User/App/Http/Requests/Admin/User/StoreParentRequest.php<br>Modules/User/App/Http/Requests/Admin/User/StoreUserRequest.php<br>Modules/User/App/Http/Requests/Admin/User/UpdateUserRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/ChangePasswordRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/ConfirmPhoneChangeRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/ForgotPasswordRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/LoginRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/RequestPhoneChangeOtpRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/ResetPasswordRequest.php<br>Modules/User/App/Http/Requests/Api/Auth/UserSocialLoginRequest.php<br>Modules/User/App/Http/Requests/Api/User/UpdateFcmTokenRequest.php<br>Modules/User/App/Http/Requests/Api/User/UpdateUserImageRequest.php<br>Modules/User/App/Http/Requests/Api/User/UpdateUserLanguageRequest.php<br>Modules/User/App/Http/Requests/Api/User/UpdateUserNotificationSettingsRequest.php<br>Modules/User/App/Http/Requests/Api/User/UpdateUserRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/AssignChildRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/AssignParentRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/ImportUsersRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/StoreParentRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/StoreUserRequest.php<br>Modules/User/App/Http/Requests/Tenant/User/UpdateUserRequest.php |
| Services | 2 | Modules/User/App/Services/OtpService.php<br>Modules/User/App/Services/UserService.php |
| Repositories | 2 | Modules/User/App/Repositories/OtpRepository.php<br>Modules/User/App/Repositories/UserRepository.php |
| Jobs | 2 | Modules/User/App/Jobs/ImportUsersJob.php<br>Modules/User/App/Jobs/SendOtpCodeJob.php |
| Events | 2 | Modules/User/App/Events/UserCreated.php<br>Modules/User/App/Events/UserUpdated.php |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| FcmToken | user_id, token, device_id, device_type, device_name, app_version, is_active, last_used_at, expires_at | user: belongsTo(User::class) | Modules/User/App/Models/FcmToken.php |
| OTP | otp, user_id, purpose, target_phone, attempts, max_attempts, expires_at, consumed_at | user: belongsTo(user::class, 'user_id') | Modules/User/App/Models/OTP.php |
| User | name, username, phone, normalized_phone, pending_phone, pending_phone_requested_at, email, password, must_change_password, type, status, blocked | fcmTokens: hasMany(FcmToken::class)<br>notificationSettings: hasOne(UserNotificationSetting::class, 'user_id')<br>otps: hasMany(OTP::class, 'user_id')<br>authProviders: hasMany(\Modules\User\App\Models\UserAuthProvider::class)<br>tenant: belongsTo(Tenant::class)<br>createdBy: belongsTo(Admin::class, 'created_by') | Modules/User/App/Models/User.php |
| UserAuthProvider | user_id, provider, provider_id, provider_email, provider_token, provider_avatar | user: belongsTo(User::class) | Modules/User/App/Models/UserAuthProvider.php |
| UserNotificationSetting | app_updates | user: belongsTo(User::class, 'user_id') | Modules/User/App/Models/UserNotificationSetting.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| UserController | listDropdown, index, getUserRoutShifts, indexTenantUsers, store, show, showProfile, getUserParents, getUserChildren, update, toggleStatus, destroy, exportUsers, importUsers, validateImportUsers, assignParent, createAndAssignParent, assignChild, createAndAssignChild, removeParent | Modules/User/App/Http/Controllers/Admin/UserController.php |
| ChangePasswordController | changePassword | Modules/User/App/Http/Controllers/Api/Auth/ChangePasswordController.php |
| ForgotPasswordController | forgot, resend | Modules/User/App/Http/Controllers/Api/Auth/ForgotPasswordController.php |
| LoginController | login, refresh | Modules/User/App/Http/Controllers/Api/Auth/LoginController.php |
| LogoutController | logout | Modules/User/App/Http/Controllers/Api/Auth/LogoutController.php |
| PhoneChangeController | requestOtp, confirm | Modules/User/App/Http/Controllers/Api/Auth/PhoneChangeController.php |
| ResetPasswordController | reset, verify | Modules/User/App/Http/Controllers/Api/Auth/ResetPasswordController.php |
| SocialAuthController | socialLogin, redirect, callback | Modules/User/App/Http/Controllers/Api/Auth/SocialAuthController.php |
| VerificationController | resend, verify | Modules/User/App/Http/Controllers/Api/Auth/VerificationController.php |
| UserController | get, updateImage, updateLanguage, setFcmToken, logout, getTestToken, updateUserRequest, getUserParents, getUserChildren, getCurrentRide, deleteAccount | Modules/User/App/Http/Controllers/Api/UserController.php |
| UserNotificationSettingController | get, update | Modules/User/App/Http/Controllers/Api/UserNotificationSettingController.php |
| UserController | index, show | Modules/User/App/Http/Controllers/Driver/UserController.php |
| UserController | listDropdown, index, indexTenantUsers, getUserRoutShifts, store, show, showProfile, getUserParents, getUserChildren, update, toggleStatus, destroy, exportUsers, importUsers, validateImportUsers, assignParent, createAndAssignParent, assignChild, createAndAssignChild, removeParent | Modules/User/App/Http/Controllers/Tenant/UserController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| fcm_tokens | text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version')<br>timestamp('last_used_at')->nullable()->after('is_active') nullable<br>timestamp('expires_at')->nullable()->after('last_used_at') nullable<br>dropColumn('expires_at')<br>dropColumn('last_used_at')<br>dropColumn('is_active') | Modules/Notification/database/migrations/2024_01_06_000000_update_fcm_tokens_table.php |
| users | id()<br>string('name')->nullable() nullable<br>string('username')->unique()<br>string('email')->unique()->nullable() nullable<br>string('phone')->unique()->nullable() nullable<br>string('password')->nullable() nullable<br>tinyInteger('type')->default(UserTypeEnum::Employee)->index()<br>tinyInteger('status')->default(1)<br>tinyInteger('blocked')->default(0)<br>tinyInteger('allowed_to_send_special_trip_requests')->default(1) | Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php |
| o_t_ps | id()<br>string('otp')<br>unsignedBigInteger('user_id')<br>timestamp('expires_at')<br>timestamps()<br>string('purpose', 50)->nullable()->after('otp') nullable<br>string('target_phone', 32)->nullable()->after('purpose') nullable<br>unsignedSmallInteger('attempts')->default(0)->after('target_phone')<br>unsignedSmallInteger('max_attempts')->default(5)->after('attempts')<br>timestamp('consumed_at')->nullable()->after('expires_at') nullable | Modules/User/Database/migrations/2024_08_12_090_create_o_t_ps_table.php |
| user_notification_settings | id()<br>tinyInteger('app_updates')->default(0)<br>unsignedBigInteger('user_id')<br>timestamps() | Modules/User/Database/migrations/2024_09_17_101127_create_user_notification_settings_table.php |
| user_auth_providers | id()<br>foreignId('user_id')->constrained('users')->onDelete('cascade') constrained<br>string('provider')<br>string('provider_id')<br>string('provider_email')->nullable() nullable<br>string('provider_token', 512)->nullable() nullable<br>string('provider_avatar')->nullable() nullable<br>timestamps() | Modules/User/Database/migrations/2025_07_15_083635_create_user_auth_providers_table.php |
| route_shift_passengers | id()<br>foreignId('route_shift_id')->constrained('route_shifts')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('pickup_stop_id')->constrained('route_shift_stops')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('drop_off_stop_id')->constrained('route_shift_stops')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('user_id')->constrained('users')->cascadeOnDelete() constrained cascadeOnDelete<br>timestamps()<br>nullableMorphs('created_by')<br>nullableMorphs('updated_by') | Modules/User/Database/migrations/2025_10_30_000004_create_route_shift_passengers_table.php |
| route_shift_reroute_requests | id()<br>foreignId('user_id')->constrained('users')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('old_route_shift_id')->constrained('route_shifts')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('new_route_shift_id')->constrained('route_shifts')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('requested_route_shift_stop_id')->comment('Stop ID chosen by user')<br>foreignId('approved_route_shift_stop_id')->nullable()->comment('Stop ID overridden by admin (optional)') nullable<br>tinyInteger('status')->default(RouteShiftRerouteRequestStatusEnum::PENDING->value)<br>tinyInteger('rejection_reason')->nullable() nullable<br>text('admin_notes')->nullable() nullable<br>foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained | Modules/User/Database/migrations/2025_10_31_000005_create_route_shift_reroute_requests_table.php |
| parent_child_relationships | id()<br>foreignId('parent_id')->constrained('users')->cascadeOnDelete() constrained cascadeOnDelete<br>foreignId('child_id')->constrained('users')->cascadeOnDelete() constrained cascadeOnDelete<br>timestamps() | Modules/User/Database/migrations/2025_11_26_092107_create_parent_child_relationships_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/User/routes/admin-api.php | 25 | L17: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L20: Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {<br>L22: Route::post('/export', 'exportUsers')->name('export');<br>L23: Route::post('/import', 'importUsers')->name('import');<br>L24: Route::post('/import/validate', 'validateImportUsers')->name('import.validate');<br>L26: Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {<br>L27: Route::get('/', 'index')->name('index');<br>L28: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L29: Route::get('/{id}/route-shifts', 'getUserRoutShifts')->name('getUserRoutShifts');<br>L30: Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers'); |
| Modules/User/routes/api.php | 38 | L26: Route::prefix('v1')->name('user-api.')->group(function () {<br>L29: Route::controller(UserController::class)->name('users.')->prefix('/me')->group(function () {<br>L30: Route::get('/get', 'get')->name('get');<br>L31: Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');<br>L32: Route::get('/get-test-token', 'getTestToken')->name('getTestToken');<br>L33: Route::get('/parents', 'getUserParents')->name('getUserParents');<br>L34: Route::get('/children', 'getUserChildren')->name('getUserChildren');<br>L35: Route::post('/update-preferences', 'updatePreferences')->name('updatePreferences');<br>L36: Route::post('/update-image', 'updateImage')->name('updateImage');<br>L37: Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken'); |
| Modules/User/routes/driver-api.php | 4 | L17: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L22: Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {<br>L23: Route::get('/', 'index')->name('index');<br>L24: Route::get('/{id}', 'show')->name('show'); |
| Modules/User/routes/tenant-api.php | 24 | L17: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L20: Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {<br>L22: Route::post('/export', 'exportUsers')->name('export');<br>L23: Route::post('/import', 'importUsers')->name('import');<br>L24: Route::post('/import/validate', 'validateImportUsers')->name('import.validate');<br>L26: Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {<br>L27: Route::get('/', 'index')->name('index');<br>L28: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L29: Route::get('/{id}/route-shifts', 'getUserRoutShifts')->name('getUserRoutShifts');<br>L30: Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers'); |
| Modules/User/routes/web.php | 2 | L17: Route::get('/', function () {<br>L21: Route::get('/login', function () {<br>L32: })->name('login'); |

## Permissions

- `users.create`
- `users.destroy`
- `users.export`
- `users.show`
- `users.update`

## Dependencies

Outgoing: Admin, Core, Tenant

Incoming: Admin, Core, Tenant, Area, Notification

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.