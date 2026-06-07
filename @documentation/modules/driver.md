# Driver Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Legacy Transport Domain Component |
| Target e-commerce action | Remove, or replace with a purpose-built Vendor/Fulfillment actor only if required. Do not use this as an active e-commerce module. |

## Overview

Legacy transport driver account and session data. Retained only for cleanup analysis.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 8 | Modules/Driver/App/Models/Driver.php<br>Modules/Driver/App/Models/DriverAuthProvider.php<br>Modules/Driver/App/Models/DriverFcmToken.php<br>Modules/Driver/App/Models/DriverLicense.php<br>Modules/Driver/App/Models/DriverNotificationSetting.php<br>Modules/Driver/App/Models/DriverOTP.php<br>Modules/Driver/App/Models/DriverProfile.php<br>Modules/Driver/App/Models/DriverSession.php |
| Controllers | 12 | Modules/Driver/App/Http/Controllers/Admin/DriverController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/ChangePasswordController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/ForgotPasswordController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/LoginController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/LogoutController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/PhoneChangeController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/RegisterController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/ResetPasswordController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/SocialAuthController.php<br>Modules/Driver/App/Http/Controllers/Driver/Auth/VerificationController.php<br>Modules/Driver/App/Http/Controllers/Driver/DriverController.php<br>Modules/Driver/App/Http/Controllers/Driver/DriverNotificationSettingController.php |
| Requests | 16 | Modules/Driver/App/Http/Requests/Admin/Driver/ImportDriversRequest.php<br>Modules/Driver/App/Http/Requests/Admin/Driver/StoreDriverRequest.php<br>Modules/Driver/App/Http/Requests/Admin/Driver/UpdateDriverRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/ChangePasswordRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/ConfirmPhoneChangeRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/DriverSocialLoginRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/ForgotPasswordRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/LoginRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/RequestPhoneChangeOtpRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Auth/ResetPasswordRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateDriverImageRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateDriverLanguageRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateDriverNotificationSettingsRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateDriverRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateDriverThemeRequest.php<br>Modules/Driver/App/Http/Requests/Driver/Driver/UpdateFcmTokenRequest.php |
| Services | 2 | Modules/Driver/App/Services/DriverService.php<br>Modules/Driver/App/Services/OtpService.php |
| Repositories | 2 | Modules/Driver/App/Repositories/DriverRepository.php<br>Modules/Driver/App/Repositories/OtpRepository.php |
| Jobs | 2 | Modules/Driver/App/Jobs/ImportDriversJob.php<br>Modules/Driver/App/Jobs/SendOtpCodeJob.php |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 1 | Modules/Driver/App/Http/Middleware/EnforceSingleSession.php |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| Driver | name, username, phone, normalized_phone, pending_phone, pending_phone_requested_at, email, password, must_change_password, status, blocked, image | notificationSettings: hasOne(DriverNotificationSetting::class, 'driver_id')<br>otps: hasMany(DriverOTP::class, 'driver_id')<br>authProviders: hasMany(\Modules\Driver\App\Models\DriverAuthProvider::class)<br>createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by')<br>license: hasOne(DriverLicense::class, 'driver_id') | Modules/Driver/App/Models/Driver.php |
| DriverAuthProvider | driver_id, provider, provider_id, provider_email, provider_token, provider_avatar | driver: belongsTo(Driver::class) | Modules/Driver/App/Models/DriverAuthProvider.php |
| DriverFcmToken | driver_id, token, device_id, device_type, device_name, app_version, is_active, last_used_at, expires_at | driver: belongsTo(Driver::class) | Modules/Driver/App/Models/DriverFcmToken.php |
| DriverLicense | driver_id, image, license_number, issue_date, expiry_date, plate_type, issuing_authority, license_class, restrictions, is_valid, notes, created_by | driver: belongsTo(Driver::class, 'driver_id') | Modules/Driver/App/Models/DriverLicense.php |
| DriverNotificationSetting | app_updates | driver: belongsTo(Driver::class, 'driver_id') | Modules/Driver/App/Models/DriverNotificationSetting.php |
| DriverOTP | otp, driver_id, purpose, target_phone, attempts, max_attempts, expires_at, consumed_at | driver: belongsTo(Driver::class, 'driver_id') | Modules/Driver/App/Models/DriverOTP.php |
| DriverProfile | driver_id, preferred_locale, dark_mode, bio, preferences, additional_information, date_of_birth, nationality, national_id, home_area, address, address_latitude | driver: belongsTo(Driver::class, 'driver_id')<br>homeArea: belongsTo(City::class, 'home_area')<br>nationalityCountry: belongsTo(Country::class, 'nationality') | Modules/Driver/App/Models/DriverProfile.php |
| DriverSession | driver_id, token_version, device_id, ip_address, last_used_at | driver: belongsTo(Driver::class) | Modules/Driver/App/Models/DriverSession.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| DriverController | index, listDropdown, store, show, update, toggleStatus, destroy, exportDrivers, importDrivers, validateImportDrivers, restoreDriverAccount | Modules/Driver/App/Http/Controllers/Admin/DriverController.php |
| ChangePasswordController | changePassword | Modules/Driver/App/Http/Controllers/Driver/Auth/ChangePasswordController.php |
| ForgotPasswordController | forgot, resend | Modules/Driver/App/Http/Controllers/Driver/Auth/ForgotPasswordController.php |
| LoginController | login, refresh, deleteAccount | Modules/Driver/App/Http/Controllers/Driver/Auth/LoginController.php |
| LogoutController | logout | Modules/Driver/App/Http/Controllers/Driver/Auth/LogoutController.php |
| PhoneChangeController | requestOtp, confirm | Modules/Driver/App/Http/Controllers/Driver/Auth/PhoneChangeController.php |
| RegisterController | No public actions found | Modules/Driver/App/Http/Controllers/Driver/Auth/RegisterController.php |
| ResetPasswordController | reset, verify | Modules/Driver/App/Http/Controllers/Driver/Auth/ResetPasswordController.php |
| SocialAuthController | socialLogin, redirect, callback | Modules/Driver/App/Http/Controllers/Driver/Auth/SocialAuthController.php |
| VerificationController | resend, verify | Modules/Driver/App/Http/Controllers/Driver/Auth/VerificationController.php |
| DriverController | get, updateImage, updateLanguage, updateTheme, setFcmToken, logout, getTestToken, updateDriverRequest, getVehicle, getCurrentRide | Modules/Driver/App/Http/Controllers/Driver/DriverController.php |
| DriverNotificationSettingController | get, update | Modules/Driver/App/Http/Controllers/Driver/DriverNotificationSettingController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| drivers | id()<br>string('name')<br>string('username')->unique()<br>string('email')->unique()<br>string('phone')->unique()<br>string('password')<br>string('image')->nullable() nullable<br>tinyInteger('status')->default(DriverStatus::ACTIVE->value)<br>boolean('blocked')->default(0)<br>unsignedBigInteger('created_by')->nullable() nullable | Modules/Driver/Database/migrations/2024_08_11_090034_create_drivers_table.php |
| driver_licenses | id()<br>foreignId('driver_id')->constrained('drivers')->onDelete('cascade') constrained<br>string('image')->nullable() nullable<br>string('license_number')->unique()<br>date('issue_date')<br>date('expiry_date')<br>json('plate_type')->nullable() nullable<br>string('issuing_authority')->nullable() nullable<br>tinyInteger('license_class')->nullable() nullable<br>json('restrictions')->nullable() nullable | Modules/Driver/Database/migrations/2024_08_12_090_create_driver_licenses_table.php |
| driver_o_t_ps | id()<br>string('otp')<br>unsignedBigInteger('driver_id')<br>timestamp('expires_at')<br>timestamps()<br>string('purpose', 50)->nullable()->after('otp') nullable<br>string('target_phone', 32)->nullable()->after('purpose') nullable<br>unsignedSmallInteger('attempts')->default(0)->after('target_phone')<br>unsignedSmallInteger('max_attempts')->default(5)->after('attempts')<br>timestamp('consumed_at')->nullable()->after('expires_at') nullable | Modules/Driver/Database/migrations/2024_08_12_090_create_driver_o_t_ps_table.php |
| driver_profiles | id()<br>foreignId('driver_id')->constrained('drivers')->onDelete('cascade') constrained<br>string('preferred_locale', 5)->default('ar')<br>tinyInteger('dark_mode')->default(0)<br>text('bio')->nullable() nullable<br>json('preferences')->nullable() nullable<br>json('additional_information')->nullable() nullable<br>date('date_of_birth')->nullable() nullable<br>foreignId('nationality')->nullable()->constrained('countries')->nullOnDelete() nullable constrained<br>string('national_id')->nullable() nullable | Modules/Driver/Database/migrations/2024_08_12_090_create_driver_profiles_table.php |
| driver_fcm_tokens | id()<br>unsignedBigInteger('driver_id')->nullable() nullable<br>string('token')->nullable() nullable<br>string('device_id')->nullable() nullable<br>timestamps()<br>text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version') | Modules/Driver/Database/migrations/2024_09_13_105039_create_driver_fcm_tokens_table.php |
| driver_notification_settings | id()<br>tinyInteger('app_updates')->default(0)<br>unsignedBigInteger('driver_id')<br>timestamps() | Modules/Driver/Database/migrations/2024_09_17_101127_create_driver_notification_settings_table.php |
| driver_auth_providers | id()<br>foreignId('driver_id')->constrained('drivers')->onDelete('cascade') constrained<br>string('provider')<br>string('provider_id')<br>string('provider_email')->nullable() nullable<br>string('provider_token', 512)->nullable() nullable<br>string('provider_avatar')->nullable() nullable<br>timestamps() | Modules/Driver/Database/migrations/2025_07_15_083635_create_driver_auth_providers_table.php |
| driver_sessions | id()<br>foreignId('driver_id')->constrained('drivers')->cascadeOnDelete() constrained cascadeOnDelete<br>unsignedInteger('token_version')<br>string('device_id')->nullable() nullable<br>string('ip_address')->nullable() nullable<br>timestamp('last_used_at')->nullable() nullable<br>timestamps() | Modules/Driver/Database/migrations/2026_04_15_100001_create_driver_sessions_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Driver/routes/admin-api.php | 15 | L17: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L20: Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {<br>L22: Route::post('/export', 'exportDrivers')->name('export');<br>L23: Route::post('/import', 'importDrivers')->name('import');<br>L24: Route::post('/import/validate', 'validateImportDrivers')->name('import.validate');<br>L26: Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {<br>L27: Route::get('/', 'index')->name('index');<br>L28: Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');<br>L29: Route::get('/{id}', 'show')->name('show');<br>L30: Route::get('/{id}/profile', 'showProfile')->name('showProfile'); |
| Modules/Driver/routes/api.php | 1 | L16: Route::prefix('v1')->name('user-api.')->group(function () { |
| Modules/Driver/routes/driver-api.php | 37 | L26: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L29: Route::middleware(['auth:driver-api', 'driver.session'])->controller(DriverController::class)->name('drivers.')->prefix('/me')->group(function () {<br>L30: Route::get('/get', 'get')->name('get');<br>L31: Route::get('/vehicle', 'getVehicle')->name('getVehicle');<br>L32: Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');<br>L33: Route::post('/update-image', 'updateImage')->name('updateImage');<br>L34: Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');<br>L35: Route::post('/update-language', 'updateLanguage')->name('updateLanguage');<br>L36: Route::post('/update-theme', 'updateTheme')->name('updateTheme');<br>L37: Route::post('/update', 'updateDriverRequest')->name('updateDriverRequest'); |
| Modules/Driver/routes/web.php | 0 |  |

## Permissions

- `drivers.create`
- `drivers.destroy`
- `drivers.export`
- `drivers.show`
- `drivers.update`

## Dependencies

Outgoing: Admin, Core, Vehicle, Area, Maintenance

Incoming: Core, Vehicle, HR, Maintenance, Notification

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.