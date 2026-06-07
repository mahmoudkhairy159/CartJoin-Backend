# API Reference

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration API Posture

This route inventory is static because `php artisan route:list --path=api` currently fails when route rendering queries the missing local `core_configs` table. For the target e-commerce foundation, admin-api, tenant-api, and user-api are reusable API surfaces. driver-api is a legacy transport surface and should be removed or redesigned only if the future commerce platform needs a dedicated vendor, delivery, or fulfillment actor.

Existing Admin, Core, Tenant, User, Area, and Notification endpoints provide reusable patterns for authentication, permissions, CRUD, imports, exports, uploads, support, contact messages, and notifications. Existing Driver, Vehicle, HR, Trip, TenantRoute, route-shift, and transport report endpoints are legacy and should not be used as the basis for new e-commerce features.
This is a static route-source inventory because runtime route rendering currently depends on local database state. URI prefixes come from module RouteServiceProvider files, typically api/admin, api/user, api/driver, api/tenant, plus v1 in route files.

## Common Response Shape

ApiResponseTrait returns success as { data, success: true, statusCode, message? } and errors as { message, success: false, statusCode, errors? }.

## Authentication Notes

- Admin endpoints commonly use auth:admin-api and permission middleware.
- Tenant endpoints commonly use auth:tenant-api and tenantPermission middleware.
- Driver endpoints reference auth:driver-api, which requires manual review because config/auth.php lacks that guard.

## Admin

Back-office administration, JWT auth, roles, permissions, OTP reset, imports, and tenant-contract supervision.

### Modules/Admin/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 22 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 24 | `Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {` |
| 25 | `Route::post('/login', 'create')->name('login');` |
| 26 | `Route::post('/logout', 'destroy')->name('logout');` |
| 27 | `Route::post('/refresh-token', 'refresh')->name('refresh-token');` |
| 28 | `Route::post('/update-info', 'update')->name('update-info');` |
| 29 | `Route::get('/get-info', 'get')->name('get-info');` |
| 34 | `Route::controller(ForgotPasswordController::class)->group(function () {` |
| 35 | `Route::post('/forgot-password', 'forgot')->name('forgot-password');` |
| 36 | `Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');` |
| 42 | `Route::controller(ResetPasswordController::class)->group(function () {` |
| 43 | `Route::post('/reset-password', 'reset')->name('reset');` |
| 44 | `Route::post('/verify-otp-code', 'verify')->name('verify');` |
| 49 | `Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {` |
| 50 | `Route::get('/', 'index')->name('index');` |
| 55 | `Route::controller(RolesController::class)->name('roles.')->prefix('/roles')->group(function () {` |
| 56 | `Route::get('/', 'index')->name('index');` |
| 57 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 58 | `Route::get('/list', 'getAllWithoutPagination')->name('getAllWithoutPagination');` |
| 59 | `Route::get('/{id}', 'show')->name('show');` |
| 60 | `Route::post('/', 'store')->name('store');` |
| 61 | `Route::put('/{id}', 'update')->name('update');` |
| 62 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 67 | `Route::controller(AdminsController::class)->name('admins.')->prefix('/admins')->group(function () {` |
| 68 | `Route::get('/', 'index')->name('index');` |
| 69 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 70 | `Route::get('/{id}', 'show')->name('show');` |
| 71 | `Route::post('/', 'store')->name('store');` |
| 72 | `Route::put('/{id}', 'update')->name('update');` |
| 73 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 74 | `Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');` |
| 75 | `Route::post('/export', 'exportAdmins')->name('export');` |
| 76 | `Route::post('/import', 'importAdmins')->name('import');` |
| 77 | `Route::post('/import/validate', 'validateImportAdmins')->name('import.validate');` |
| 82 | `Route::controller(AuthController::class)->name('auth.')->prefix('/me')->group(function () {` |
| 83 | `Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');` |
| 84 | `Route::get('/get-fcm-token', 'getFcmToken')->name('getFcmToken');` |

### Modules/Admin/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| AdminsController | index, listDropdown, store(StoreAdminRequest), show, update(UpdateAdminRequest), destroy, deactivateAdmin, importAdmins(ImportAdminsRequest), validateImportAdmins(ImportAdminsRequest), exportAdmins | L37: $this->middleware('auth:'.$this->guard);<br>L38: $this->middleware(['permission:admins.show'])->only(['index', 'show']);<br>L39: $this->middleware(['permission:admins.create'])->only(['store', 'importAdmins', 'validateImportAdmins']);<br>L40: $this->middleware(['permission:admins.update'])->only(['update', 'show']);<br>L41: $this->middleware(['permission:admins.destroy'])->only(['destroy']);<br>L42: $this->middleware(['permission:admins.export'])->only(['exportAdmins']); | Modules/Admin/App/Http/Controllers/AdminsController.php |
| AuthController | create(AdminLoginRequest), get, update(AuthUpdateAdminRequest), destroy, refresh, setFcmToken(UpdateFcmTokenRequest), getFcmToken | L32: $this->middleware('auth:'.$this->guard)->except('create'); | Modules/Admin/App/Http/Controllers/AuthController.php |
| ForgotPasswordController | forgot(ForgotPasswordRequest), resendCode(ForgotPasswordResentCodeRequest) | No constructor middleware found | Modules/Admin/App/Http/Controllers/ForgotPasswordController.php |
| PermissionsController | index | L28: $this->middleware(['auth:' . $this->guard]); | Modules/Admin/App/Http/Controllers/PermissionsController.php |
| ResetPasswordController | reset(AdminResetPasswordRequest), verify(AdminVerifyResetPasswordRequest) | No constructor middleware found | Modules/Admin/App/Http/Controllers/ResetPasswordController.php |
| RolesController | index, listDropdown, getAllWithoutPagination, store(StoreRoleRequest), show, update(UpdateRoleRequest), destroy | L37: $this->middleware('auth:'.$this->guard);<br>L38: $this->middleware(['permission:roles.show'])->only(['index', 'show']);<br>L39: $this->middleware(['permission:roles.create'])->only(['store']);<br>L40: $this->middleware(['permission:roles.update'])->only(['update']);<br>L41: $this->middleware(['permission:roles.destroy'])->only(['destroy']); | Modules/Admin/App/Http/Controllers/RolesController.php |

## Core

Shared configuration, tags, colors, support tickets, contact messages, dashboards, presigned uploads, working hours, and report exports.

### Modules/Core/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 25 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 28 | `Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {` |
| 29 | `Route::get('/', 'index')->name('index');` |
| 34 | `Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {` |
| 35 | `Route::get('/', 'index')->name('index');` |
| 36 | `Route::put('/', 'update')->name('update');` |
| 37 | `Route::get('/driver-terms', 'driverTerms')->name('driver-terms');` |
| 38 | `Route::get('/tenant-terms', 'tenantTerms')->name('tenant-terms');` |
| 39 | `Route::get('/client-terms', 'clientTerms')->name('client-terms');` |
| 44 | `Route::controller(ContactMessageController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () {` |
| 45 | `Route::get('/', 'index')->name('index');` |
| 46 | `Route::get('/{id}', 'show')->name('show');` |
| 47 | `Route::put('/{id}/update-status', 'updateStatus')->name('updateStatus');` |
| 48 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 53 | `Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {` |
| 54 | `Route::get('/', 'index')->name('index');` |
| 55 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 56 | `Route::get('/{id}', 'show')->name('show');` |
| 57 | `Route::post('/', 'store')->name('store');` |
| 58 | `Route::put('/{id}', 'update')->name('update');` |
| 59 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 64 | `Route::name('reports.')->prefix('/reports')->group(function () {` |
| 66 | `Route::controller(ContactMessageReportController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () {` |
| 67 | `Route::get('/', 'index')->name('index');` |
| 68 | `Route::get('/export', 'export')->name('export');` |
| 76 | `Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {` |
| 77 | `Route::get('/', 'index')->name('index');` |
| 78 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 79 | `Route::post('/', 'store')->name('store');` |
| 80 | `Route::put('/{id}', 'update')->name('update');` |
| 81 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 86 | `Route::controller(SupportTicketController::class)->name('support-tickets.')->prefix('/support-tickets')->group(function () {` |
| 87 | `Route::get('/', 'index')->name('index');` |
| 88 | `Route::get('/{id}', 'show')->name('show');` |
| 89 | `Route::put('/{id}', 'update')->name('update');` |
| 94 | `Route::controller(ImportTemplateController::class)->name('import-templates.')->prefix('/import-templates')->group(function () {` |
| 95 | `Route::get('/', 'index')->name('index');` |
| 96 | `Route::get('/{key}', 'download')->name('download');` |
| 100 | `Route::controller(PresignedUploadController::class)` |
| 101 | `->name('presigned-upload.')` |
| 102 | `->prefix('/presigned-upload')` |
| 103 | `->middleware('auth:admin-api')` |
| 105 | `Route::post('/', 'generate')->name('generate');` |

### Modules/Core/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 22 | `Route::prefix('v1')->name('api.')->group(function () {` |
| 25 | `Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {` |
| 26 | `Route::get('/', 'index')->name('index');` |
| 27 | `Route::get('/web', 'web')->name('web');` |
| 28 | `Route::get('/mobile', 'mobile')->name('mobile');` |
| 29 | `Route::get('/terms', 'terms')->name('terms');` |
| 34 | `Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {` |
| 35 | `Route::get('/', 'index')->name('index');` |
| 40 | `Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {` |
| 41 | `Route::get('/', 'index')->name('index');` |
| 45 | `Route::controller(ContactMessageController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () {` |
| 46 | `Route::post('/', 'store')->name('store');` |
| 51 | `Route::controller(SupportTicketController::class)->name('support-tickets.')->prefix('/support-tickets')->group(function () {` |
| 52 | `Route::get('/', 'index')->name('index');` |
| 53 | `Route::post('/', 'store')->name('store');` |
| 54 | `Route::get('/{id}', 'show')->name('show');` |
| 58 | `Route::controller(PresignedUploadController::class)` |
| 59 | `->name('presigned-upload.')` |
| 60 | `->prefix('/presigned-upload')` |
| 61 | `->middleware('auth:api')` |
| 63 | `Route::post('/', 'generate')->name('generate');` |

### Modules/Core/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 21 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 24 | `Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {` |
| 25 | `Route::get('/', 'index')->name('index');` |
| 30 | `Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {` |
| 31 | `Route::get('/', 'index')->name('index');` |
| 32 | `Route::get('/web', 'web')->name('web');` |
| 33 | `Route::get('/mobile', 'mobile')->name('mobile');` |
| 34 | `Route::get('/terms', 'terms')->name('terms');` |
| 38 | `Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {` |
| 39 | `Route::get('/', 'index')->name('index');` |
| 44 | `Route::controller(SupportTicketController::class)->name('support-tickets.')->prefix('/support-tickets')->group(function () {` |
| 45 | `Route::get('/', 'index')->name('index');` |
| 46 | `Route::post('/', 'store')->name('store');` |
| 47 | `Route::get('/{id}', 'show')->name('show');` |
| 51 | `Route::controller(PresignedUploadController::class)` |
| 52 | `->name('presigned-upload.')` |
| 53 | `->prefix('/presigned-upload')` |
| 54 | `->middleware('auth:driver-api')` |
| 56 | `Route::post('/', 'generate')->name('generate');` |

### Modules/Core/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 22 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 25 | `Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {` |
| 26 | `Route::get('/', 'index')->name('index');` |
| 30 | `Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {` |
| 31 | `Route::get('/', 'index')->name('index');` |
| 32 | `Route::get('/web', 'web')->name('web');` |
| 33 | `Route::get('/mobile', 'mobile')->name('mobile');` |
| 34 | `Route::get('/terms', 'terms')->name('terms');` |
| 35 | `Route::get('/client-terms', 'clientTerms')->name('client-terms');` |
| 41 | `Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {` |
| 42 | `Route::get('/', 'index')->name('index');` |
| 47 | `Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {` |
| 48 | `Route::get('/', 'index')->name('index');` |
| 53 | `Route::controller(ImportTemplateController::class)->name('import-templates.')->prefix('/import-templates')->group(function () {` |
| 54 | `Route::get('/', 'index')->name('index');` |
| 55 | `Route::get('/{key}', 'download')->name('download');` |
| 59 | `Route::controller(PresignedUploadController::class)` |
| 60 | `->name('presigned-upload.')` |
| 61 | `->prefix('/presigned-upload')` |
| 62 | `->middleware('auth:tenant-api')` |
| 64 | `Route::post('/', 'generate')->name('generate');` |

### Modules/Core/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| ColorController | index(Request), listDropdown(Request), store(StoreColorRequest), update(UpdateColorRequest), destroy | L35: $this->middleware('auth:'.$this->guard);<br>L36: $this->middleware(['permission:colors.show'])->only(['index', 'show']);<br>L37: $this->middleware(['permission:colors.create'])->only(['store']);<br>L38: $this->middleware(['permission:colors.update'])->only(['update']);<br>L39: $this->middleware(['permission:colors.destroy'])->only(['destroy']); | Modules/Core/App/Http/Controllers/Admin/ColorController.php |
| ContactMessageController | index, updateStatus(UpdateContactStatusRequest), show, destroy | L36: $this->middleware('auth:' . $this->guard);<br>L37: $this->middleware(['permission:contact-messages.show'])->only(['index', 'show']);<br>L38: $this->middleware(['permission:contact-messages.create'])->only(['store']);<br>L39: $this->middleware(['permission:contact-messages.update'])->only(['update']);<br>L40: $this->middleware(['permission:contact-messages.destroy'])->only(['destroy']); | Modules/Core/App/Http/Controllers/Admin/ContactMessageController.php |
| CoreConfigController | index, update(UpdateCoreConfigRequest), terms, driverTerms, tenantTerms, clientTerms | L29: $this->middleware('auth:'.$this->guard, ['except' => ['terms', 'driverTerms', 'tenantTerms', 'clientTerms']]);<br>L30: $this->middleware(['permission:configs.show'])->only(['index']);<br>L31: $this->middleware(['permission:configs.update'])->only(['update']); | Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php |
| DashboardController | index | L57: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Admin/DashboardController.php |
| ImportTemplateController | index, download | L53: $this->middleware('auth:'.$this->guard); | Modules/Core/App/Http/Controllers/Admin/ImportTemplateController.php |
| PresignedUploadController | generate(GeneratePresignedUploadRequest) | No constructor middleware found | Modules/Core/App/Http/Controllers/Admin/PresignedUploadController.php |
| ContactMessageReportController | index, export | L35: $this->middleware('auth:' . $this->guard);<br>L37: $this->middleware(['permission:reports.contact-messages.show'])->only(['index', 'show']);<br>L38: $this->middleware(['permission:reports.contact-messages.export'])->only(['export']); | Modules/Core/App/Http/Controllers/Admin/Reports/ContactMessageReportController.php |
| SupportTicketController | index, show, update(UpdateSupportTicketRequest) | L33: $this->middleware('auth:'.$this->guard);<br>L34: $this->middleware(['permission:support-tickets.show'])->only(['index', 'show']);<br>L35: $this->middleware(['permission:support-tickets.update'])->only(['update']); | Modules/Core/App/Http/Controllers/Admin/SupportTicketController.php |
| TagController | index, listDropdown, store(StoreTagRequest), show, update(UpdateTagRequest), destroy | L36: $this->middleware('auth:'.$this->guard);<br>L37: $this->middleware(['permission:tags.show'])->only(['index', 'show']);<br>L38: $this->middleware(['permission:tags.create'])->only(['store']);<br>L39: $this->middleware(['permission:tags.update'])->only(['update']);<br>L40: $this->middleware(['permission:tags.destroy'])->only(['destroy']); | Modules/Core/App/Http/Controllers/Admin/TagController.php |
| ColorController | index(Request) | L29: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Api/ColorController.php |
| ContactMessageController | store(StoreContactMessageRequest) | L29: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Api/ContactMessageController.php |
| CoreConfigController | index, terms, web, mobile | No constructor middleware found | Modules/Core/App/Http/Controllers/Api/CoreConfigController.php |
| PresignedUploadController | generate(GeneratePresignedUploadRequest) | No constructor middleware found | Modules/Core/App/Http/Controllers/Api/PresignedUploadController.php |
| SupportTicketController | index, store(StoreSupportTicketRequest), show | L31: $this->middleware('auth:'.$this->guard); | Modules/Core/App/Http/Controllers/Api/SupportTicketController.php |
| TagController | index | L30: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Api/TagController.php |
| ColorController | index(Request) | L29: $this->middleware('auth:' . $this->guard);<br>L30: $this->middleware(['tenantPermission:colors.show'])->only(['index']); | Modules/Core/App/Http/Controllers/Driver/ColorController.php |
| CoreConfigController | index, web, terms, mobile | No constructor middleware found | Modules/Core/App/Http/Controllers/Driver/CoreConfigController.php |
| PresignedUploadController | generate(GeneratePresignedUploadRequest) | No constructor middleware found | Modules/Core/App/Http/Controllers/Driver/PresignedUploadController.php |
| SupportTicketController | index, store(StoreSupportTicketRequest), show | L33: $this->middleware('auth:'.$this->guard); | Modules/Core/App/Http/Controllers/Driver/SupportTicketController.php |
| TagController | index | L30: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Driver/TagController.php |
| ColorController | index(Request) | L29: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Tenant/ColorController.php |
| CoreConfigController | index, terms, web, mobile, clientTerms | No constructor middleware found | Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php |
| DashboardController | index | L52: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Tenant/DashboardController.php |
| ImportTemplateController | index, download | L24: $this->middleware('auth:'.$this->guard); | Modules/Core/App/Http/Controllers/Tenant/ImportTemplateController.php |
| PresignedUploadController | generate(GeneratePresignedUploadRequest) | No constructor middleware found | Modules/Core/App/Http/Controllers/Tenant/PresignedUploadController.php |
| TagController | index | L31: $this->middleware('auth:' . $this->guard); | Modules/Core/App/Http/Controllers/Tenant/TagController.php |

## User

End-user accounts, JWT auth, OTP/social auth, parent-child relationships, imports, notification settings, and tenant/contract assignment.

### Modules/User/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 17 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 20 | `Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {` |
| 22 | `Route::post('/export', 'exportUsers')->name('export');` |
| 23 | `Route::post('/import', 'importUsers')->name('import');` |
| 24 | `Route::post('/import/validate', 'validateImportUsers')->name('import.validate');` |
| 26 | `Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {` |
| 27 | `Route::get('/', 'index')->name('index');` |
| 28 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 29 | `Route::get('/{id}/route-shifts', 'getUserRoutShifts')->name('getUserRoutShifts');` |
| 30 | `Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers');` |
| 31 | `Route::get('/{id}', 'show')->name('show');` |
| 32 | `Route::get('/{id}/profile', 'showProfile')->name('showProfile');` |
| 33 | `Route::get('/{id}/parents', 'getUserParents')->name('getUserParents');` |
| 34 | `Route::get('/{id}/children', 'getUserChildren')->name('getUserChildren');` |
| 35 | `Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');` |
| 36 | `Route::post('/', 'store')->name('store');` |
| 37 | `Route::put('/{id}', 'update')->name('update');` |
| 38 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 40 | `Route::post('/{id}/restore-account', 'restoreUserAccount')->name('restore-account');` |
| 43 | `Route::post('/assign-parent', 'assignParent')->name('assignParent');` |
| 44 | `Route::post('/{childId}/create-and-assign-parent', 'createAndAssignParent')->name('createAndAssignParent');` |
| 45 | `Route::post('/assign-child', 'assignChild')->name('assignChild');` |
| 46 | `Route::post('/{parentId}/create-and-assign-child', 'createAndAssignChild')->name('createAndAssignChild');` |
| 47 | `Route::delete('/{childId}/remove-parent/{parentId}', 'removeParent')->name('removeParent');` |
| 48 | `Route::delete('/{parentId}/remove-child/{childId}', 'removeChild')->name('removeChild');` |

### Modules/User/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 26 | `Route::prefix('v1')->name('user-api.')->group(function () {` |
| 29 | `Route::controller(UserController::class)->name('users.')->prefix('/me')->group(function () {` |
| 30 | `Route::get('/get', 'get')->name('get');` |
| 31 | `Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');` |
| 32 | `Route::get('/get-test-token', 'getTestToken')->name('getTestToken');` |
| 33 | `Route::get('/parents', 'getUserParents')->name('getUserParents');` |
| 34 | `Route::get('/children', 'getUserChildren')->name('getUserChildren');` |
| 35 | `Route::post('/update-preferences', 'updatePreferences')->name('updatePreferences');` |
| 36 | `Route::post('/update-image', 'updateImage')->name('updateImage');` |
| 37 | `Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');` |
| 38 | `Route::post('/update-language', 'updateLanguage')->name('updateLanguage');` |
| 39 | `Route::post('/update', 'updateUserRequest')->name('updateUserRequest');` |
| 40 | `Route::delete('/logout', 'logout')->name('logout');` |
| 41 | `Route::delete('/account', 'deleteAccount')->name('deleteAccount');` |
| 45 | `Route::controller(UserNotificationSettingController::class)->name('notificationSettings.')->prefix('users/notification-settings')->group(function () {` |
| 46 | `Route::get('/', 'get')->name('get');` |
| 47 | `Route::post('/update', 'update')->name('update');` |
| 50 | `Route::controller(PhoneChangeController::class)->name('users.phone-change.')->prefix('users/phone/change')->group(function () {` |
| 51 | `Route::post('/request', 'requestOtp')->name('request');` |
| 52 | `Route::post('/confirm', 'confirm')->name('confirm');` |
| 58 | `Route::name('users.auth.')->prefix('auth/')->group(function () {` |
| 60 | `Route::controller(LoginController::class)->group(function () {` |
| 61 | `Route::post('/login', 'login')->name('login');` |
| 62 | `Route::post('/token/refresh', 'refresh')->name('refresh-token');` |
| 64 | `Route::delete('/logout', [LogoutController::class, 'logout'])->name('logout');` |
| 66 | `Route::controller(VerificationController::class)->prefix('verification')->group(function () {` |
| 67 | `Route::post('/verify', 'verify')->name('verification.verify');` |
| 68 | `Route::post('/resend', 'resend')->name('verification.resend');` |
| 71 | `Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {` |
| 72 | `Route::post('/', 'forgot')->name('forgot');` |
| 73 | `Route::post('/resend-code', 'resend')->name('resend-code');` |
| 76 | `Route::controller(ResetPasswordController::class)->prefix('reset-password')->name('reset-password.')->group(function () {` |
| 77 | `Route::post('/', 'reset')->name('reset');` |
| 78 | `Route::post('/verify-code', 'verify')->name('verify-code');` |
| 80 | `// Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('reset');` |
| 81 | `Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->name('change-password');` |
| 85 | `Route::post('/social-login', [SocialAuthController::class, 'socialLogin'])->name('social-login');` |
| 88 | `Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');` |
| 89 | `Route::get('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');` |

### Modules/User/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 17 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 22 | `Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {` |
| 23 | `Route::get('/', 'index')->name('index');` |
| 24 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/User/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 17 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 20 | `Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {` |
| 22 | `Route::post('/export', 'exportUsers')->name('export');` |
| 23 | `Route::post('/import', 'importUsers')->name('import');` |
| 24 | `Route::post('/import/validate', 'validateImportUsers')->name('import.validate');` |
| 26 | `Route::controller(UserController::class)->name('users.')->prefix('/users')->group(function () {` |
| 27 | `Route::get('/', 'index')->name('index');` |
| 28 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 29 | `Route::get('/{id}/route-shifts', 'getUserRoutShifts')->name('getUserRoutShifts');` |
| 30 | `Route::get('/tenant/{tenantId}', 'indexTenantUsers')->name('indexTenantUsers');` |
| 31 | `Route::get('/{id}', 'show')->name('show');` |
| 32 | `Route::get('/{id}/profile', 'showProfile')->name('showProfile');` |
| 33 | `Route::get('/{id}/parents', 'getUserParents')->name('getUserParents');` |
| 34 | `Route::get('/{id}/children', 'getUserChildren')->name('getUserChildren');` |
| 35 | `Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');` |
| 36 | `Route::post('/', 'store')->name('store');` |
| 37 | `Route::put('/{id}', 'update')->name('update');` |
| 38 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 41 | `Route::post('/assign-parent', 'assignParent')->name('assignParent');` |
| 42 | `Route::post('/{childId}/create-and-assign-parent', 'createAndAssignParent')->name('createAndAssignParent');` |
| 43 | `Route::post('/assign-child', 'assignChild')->name('assignChild');` |
| 44 | `Route::post('/{parentId}/create-and-assign-child', 'createAndAssignChild')->name('createAndAssignChild');` |
| 45 | `Route::delete('/{childId}/remove-parent/{parentId}', 'removeParent')->name('removeParent');` |
| 46 | `Route::delete('/{parentId}/remove-child/{childId}', 'removeChild')->name('removeChild');` |

### Modules/User/routes/web.php

| Line | Route declaration or metadata |
| --- | --- |
| 17 | `Route::get('/', function () {` |
| 21 | `Route::get('/login', function () {` |
| 32 | `})->name('login');` |

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| UserController | listDropdown, index, getUserRoutShifts, indexTenantUsers, store(StoreUserRequest), show, showProfile, getUserParents, getUserChildren, update(UpdateUserRequest), toggleStatus, destroy, exportUsers, importUsers(ImportUsersRequest), validateImportUsers(ImportUsersRequest), assignParent(AssignParentRequest), createAndAssignParent(StoreParentRequest), assignChild(AssignChildRequest), createAndAssignChild(StoreParentRequest), removeParent | L42: $this->middleware('auth:'.$this->guard);<br>L43: $this->middleware(['permission:users.show'])->only(['index', 'indexTenantUsers', 'show', 'getUserParents', 'getUserChildren']);<br>L44: $this->middleware(['permission:users.create'])->only(['store', 'importUsers', 'validateImportUsers', 'assignParent', 'createAndAssignParent', 'assignChild', 'createAndAssignChild']);<br>L45: $this->middleware(['permission:users.update'])->only(['update', 'show', 'toggleStatus', 'removeParent', 'removeChild', 'restoreUserAccount']);<br>L46: $this->middleware(['permission:users.destroy'])->only(['destroy']);<br>L47: $this->middleware(['permission:users.export'])->only(['exportUsers']);<br>L48: $this->middleware(['adminContractScope'])->only([ | Modules/User/App/Http/Controllers/Admin/UserController.php |
| ChangePasswordController | changePassword(ChangePasswordRequest) | L28: $this->middleware('auth:' . $this->guard); | Modules/User/App/Http/Controllers/Api/Auth/ChangePasswordController.php |
| ForgotPasswordController | forgot(ForgotPasswordRequest), resend(ForgotPasswordRequest) | No constructor middleware found | Modules/User/App/Http/Controllers/Api/Auth/ForgotPasswordController.php |
| LoginController | login(LoginRequest), refresh | L33: $this->middleware('auth:' . $this->guard)->only(['refresh']); | Modules/User/App/Http/Controllers/Api/Auth/LoginController.php |
| LogoutController | logout | L28: $this->middleware('auth:' . $this->guard)->only(['refresh', 'logout']); | Modules/User/App/Http/Controllers/Api/Auth/LogoutController.php |
| PhoneChangeController | requestOtp(RequestPhoneChangeOtpRequest), confirm(ConfirmPhoneChangeRequest) | L23: $this->middleware('auth:'.$this->guard); | Modules/User/App/Http/Controllers/Api/Auth/PhoneChangeController.php |
| ResetPasswordController | reset(ResetPasswordRequest), verify(Request) | No constructor middleware found | Modules/User/App/Http/Controllers/Api/Auth/ResetPasswordController.php |
| SocialAuthController | socialLogin(UserSocialLoginRequest), redirect, callback | No constructor middleware found | Modules/User/App/Http/Controllers/Api/Auth/SocialAuthController.php |
| VerificationController | resend(Request), verify(Request) | L32: $this->middleware('auth:'.$this->guard); | Modules/User/App/Http/Controllers/Api/Auth/VerificationController.php |
| UserController | get, updateImage(UpdateUserImageRequest), updateLanguage(UpdateUserLanguageRequest), setFcmToken(UpdateFcmTokenRequest), logout, getTestToken, updateUserRequest(UpdateUserRequest), getUserParents, getUserChildren, getCurrentRide, deleteAccount | L42: $this->middleware('auth:'.$this->guard)->except('getTestToken'); | Modules/User/App/Http/Controllers/Api/UserController.php |
| UserNotificationSettingController | get, update(UpdateUserNotificationSettingsRequest) | L28: $this->middleware('auth:' . $this->guard); | Modules/User/App/Http/Controllers/Api/UserNotificationSettingController.php |
| UserController | index, show | L33: $this->middleware('auth:' . $this->guard); | Modules/User/App/Http/Controllers/Driver/UserController.php |
| UserController | listDropdown, index, indexTenantUsers, getUserRoutShifts, store(StoreUserRequest), show, showProfile, getUserParents, getUserChildren, update(UpdateUserRequest), toggleStatus, destroy, exportUsers, importUsers(ImportUsersRequest), validateImportUsers(ImportUsersRequest), assignParent(AssignParentRequest), createAndAssignParent(StoreParentRequest), assignChild(AssignChildRequest), createAndAssignChild(StoreParentRequest), removeParent | L44: $this->middleware('auth:'.$this->guard);<br>L46: $this->middleware(['tenantPermission:users.show'])->only(['index', 'indexTenantUsers', 'show', 'getUserParents', 'getUserChildren']);<br>L47: $this->middleware(['tenantPermission:users.create'])->only(['store', 'importUsers', 'validateImportUsers', 'assignParent', 'createAndAssignParent', 'assignChild', 'createAndAssignChild']);<br>L48: $this->middleware(['tenantPermission:users.update'])->only(['update', 'toggleStatus', 'removeParent', 'removeChild']);<br>L49: $this->middleware(['tenantPermission:users.destroy'])->only(['destroy']);<br>L50: $this->middleware(['tenantPermission:users.export'])->only(['exportUsers']); | Modules/User/App/Http/Controllers/Tenant/UserController.php |

## Driver

Driver accounts, auth/profile/license/session data, imports, status control, and driver notification settings.

### Modules/Driver/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 17 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 20 | `Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {` |
| 22 | `Route::post('/export', 'exportDrivers')->name('export');` |
| 23 | `Route::post('/import', 'importDrivers')->name('import');` |
| 24 | `Route::post('/import/validate', 'validateImportDrivers')->name('import.validate');` |
| 26 | `Route::controller(DriverController::class)->name('drivers.')->prefix('/drivers')->group(function () {` |
| 27 | `Route::get('/', 'index')->name('index');` |
| 28 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 29 | `Route::get('/{id}', 'show')->name('show');` |
| 30 | `Route::get('/{id}/profile', 'showProfile')->name('showProfile');` |
| 31 | `Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');` |
| 32 | `Route::post('/', 'store')->name('store');` |
| 33 | `Route::put('/{id}', 'update')->name('update');` |
| 34 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 35 | `Route::post('/{id}/restore-account', 'restoreDriverAccount')->name('restore-account');` |

### Modules/Driver/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 16 | `Route::prefix('v1')->name('user-api.')->group(function () {` |

### Modules/Driver/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 26 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 29 | `Route::middleware(['auth:driver-api', 'driver.session'])->controller(DriverController::class)->name('drivers.')->prefix('/me')->group(function () {` |
| 30 | `Route::get('/get', 'get')->name('get');` |
| 31 | `Route::get('/vehicle', 'getVehicle')->name('getVehicle');` |
| 32 | `Route::get('/current-ride', 'getCurrentRide')->name('getCurrentRide');` |
| 33 | `Route::post('/update-image', 'updateImage')->name('updateImage');` |
| 34 | `Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');` |
| 35 | `Route::post('/update-language', 'updateLanguage')->name('updateLanguage');` |
| 36 | `Route::post('/update-theme', 'updateTheme')->name('updateTheme');` |
| 37 | `Route::post('/update', 'updateDriverRequest')->name('updateDriverRequest');` |
| 41 | `Route::middleware('auth:driver-api')->controller(DriverController::class)->prefix('/me')->group(function () {` |
| 42 | `Route::get('/get-test-token', 'getTestToken')->name('drivers.getTestToken');` |
| 45 | `Route::middleware(['auth:driver-api', 'driver.session'])->controller(DriverNotificationSettingController::class)->name('notificationSettings.')->prefix('me/notification-settings')->group(function () {` |
| 46 | `Route::get('/', 'get')->name('get');` |
| 47 | `Route::post('/update', 'update')->name('update');` |
| 50 | `Route::controller(PhoneChangeController::class)->name('drivers.phone-change.')->prefix('drivers/phone/change')->group(function () {` |
| 51 | `Route::post('/request', 'requestOtp')->middleware('auth:driver-api')->name('request');` |
| 52 | `Route::post('/confirm', 'confirm')->middleware('auth:driver-api')->name('confirm');` |
| 57 | `Route::name('drivers.auth.')->prefix('/auth')->group(function () {` |
| 59 | `Route::controller(LoginController::class)->group(function () {` |
| 60 | `Route::post('/login', 'login')->name('login');` |
| 61 | `Route::post('/token/refresh', 'refresh')->middleware('auth:driver-api')->name('refresh-token');` |
| 62 | `Route::delete('/account', 'deleteAccount')->middleware(['auth:driver-api', 'driver.session'])->name('delete-account');` |
| 64 | `Route::delete('/logout', [LogoutController::class, 'logout'])->middleware('auth:driver-api')->name('logout');` |
| 66 | `Route::controller(VerificationController::class)->prefix('verification')->group(function () {` |
| 67 | `Route::post('/verify', 'verify')->name('verification.verify');` |
| 68 | `Route::post('/resend', 'resend')->name('verification.resend');` |
| 71 | `Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {` |
| 72 | `Route::post('/', 'forgot')->name('forgot');` |
| 73 | `Route::post('/resend-code', 'resend')->name('resend-code');` |
| 76 | `Route::controller(ResetPasswordController::class)->prefix('reset-password')->name('reset-password.')->group(function () {` |
| 77 | `Route::post('/', 'reset')->name('reset');` |
| 78 | `Route::post('/verify-code', 'verify')->name('verify-code');` |
| 80 | `Route::post('/change-password', [ChangePasswordController::class, 'changePassword'])->middleware(['auth:driver-api', 'driver.session'])->name('change-password');` |
| 84 | `Route::post('/social-login', [SocialAuthController::class, 'socialLogin'])->name('social-login');` |
| 87 | `Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');` |
| 88 | `Route::get('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');` |

### Modules/Driver/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| DriverController | index, listDropdown, store(StoreDriverRequest), show, update(UpdateDriverRequest), toggleStatus, destroy, exportDrivers, importDrivers(ImportDriversRequest), validateImportDrivers(ImportDriversRequest), restoreDriverAccount | L39: $this->middleware('auth:'.$this->guard);<br>L40: $this->middleware(['permission:drivers.show'])->only(['index', 'show']);<br>L41: $this->middleware(['permission:drivers.create'])->only(['store', 'importDrivers', 'validateImportDrivers']);<br>L42: $this->middleware(['permission:drivers.update'])->only(['show', 'update',  'toggleStatus', 'restoreDriverAccount']);<br>L43: $this->middleware(['permission:drivers.destroy'])->only(['destroy']);<br>L44: $this->middleware(['permission:drivers.export'])->only(['exportDrivers']); | Modules/Driver/App/Http/Controllers/Admin/DriverController.php |
| ChangePasswordController | changePassword(ChangePasswordRequest) | L29: $this->middleware('auth:'.$this->guard); | Modules/Driver/App/Http/Controllers/Driver/Auth/ChangePasswordController.php |
| ForgotPasswordController | forgot(ForgotPasswordRequest), resend(ForgotPasswordRequest) | No constructor middleware found | Modules/Driver/App/Http/Controllers/Driver/Auth/ForgotPasswordController.php |
| LoginController | login(LoginRequest), refresh, deleteAccount | L31: $this->middleware('auth:'.$this->guard)->only(['refresh', 'deleteAccount']); | Modules/Driver/App/Http/Controllers/Driver/Auth/LoginController.php |
| LogoutController | logout | L25: $this->middleware('auth:'.$this->guard)->only(['refresh', 'logout']); | Modules/Driver/App/Http/Controllers/Driver/Auth/LogoutController.php |
| PhoneChangeController | requestOtp(RequestPhoneChangeOtpRequest), confirm(ConfirmPhoneChangeRequest) | L23: $this->middleware('auth:'.$this->guard); | Modules/Driver/App/Http/Controllers/Driver/Auth/PhoneChangeController.php |
| RegisterController | No public actions found | No constructor middleware found | Modules/Driver/App/Http/Controllers/Driver/Auth/RegisterController.php |
| ResetPasswordController | reset(ResetPasswordRequest), verify(Request) | No constructor middleware found | Modules/Driver/App/Http/Controllers/Driver/Auth/ResetPasswordController.php |
| SocialAuthController | socialLogin(DriverSocialLoginRequest), redirect, callback | No constructor middleware found | Modules/Driver/App/Http/Controllers/Driver/Auth/SocialAuthController.php |
| VerificationController | resend(Request), verify(Request) | L28: $this->middleware('auth:'.$this->guard); | Modules/Driver/App/Http/Controllers/Driver/Auth/VerificationController.php |
| DriverController | get, updateImage(UpdateDriverImageRequest), updateLanguage(UpdateDriverLanguageRequest), updateTheme(UpdateDriverThemeRequest), setFcmToken(UpdateFcmTokenRequest), logout, getTestToken, updateDriverRequest(UpdateDriverRequest), getVehicle, getCurrentRide | L41: $this->middleware('auth:'.$this->guard)->except('getTestToken'); | Modules/Driver/App/Http/Controllers/Driver/DriverController.php |
| DriverNotificationSettingController | get, update(UpdateDriverNotificationSettingsRequest) | L29: $this->middleware('auth:'.$this->guard); | Modules/Driver/App/Http/Controllers/Driver/DriverNotificationSettingController.php |

## Vehicle

Vehicle catalog and fleet data: brands, models, model types, vehicles, images, special options, statuses, imports, and tenant-facing vehicle access.

### Modules/Vehicle/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 21 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 24 | `Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {` |
| 25 | `Route::get('/', 'index')->name('index');` |
| 26 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 27 | `Route::post('/import', 'importVehicleBrandModelType')->name('import');` |
| 28 | `Route::post('/import/validate', 'validateImportVehicleBrandModelType')->name('import.validate');` |
| 29 | `Route::post('/', 'store')->name('store');` |
| 30 | `Route::post('/update/{id}', 'update')->name('update');` |
| 31 | `Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');` |
| 32 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 33 | `Route::post('/reorder', 'reorder')->name('reorder');` |
| 34 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 35 | `Route::get('/{id}', 'show')->name('show');` |
| 40 | `Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {` |
| 41 | `Route::get('/', 'index')->name('index');` |
| 42 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 43 | `Route::post('/', 'store')->name('store');` |
| 44 | `Route::post('/update/{id}', 'update')->name('update');` |
| 45 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 46 | `Route::post('/reorder', 'reorder')->name('reorder');` |
| 47 | `Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');` |
| 48 | `Route::get('/{id}', 'show')->name('show');` |
| 53 | `Route::controller(VehicleModelTypeController::class)->name('vehicle_model_types.')->prefix('/vehicle-model-types')->group(function () {` |
| 54 | `Route::get('/', 'index')->name('index');` |
| 55 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 56 | `Route::post('/', 'store')->name('store');` |
| 57 | `Route::post('/update/{id}', 'update')->name('update');` |
| 58 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 59 | `Route::post('/reorder', 'reorder')->name('reorder');` |
| 60 | `Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');` |
| 61 | `Route::get('/model/{model_id}', 'getByModelId')->name('getByModelId');` |
| 62 | `Route::get('/{id}', 'show')->name('show');` |
| 67 | `Route::controller(SpecialOptionController::class)->name('special_options.')->prefix('/special-options')->group(function () {` |
| 68 | `Route::get('/', 'index')->name('index');` |
| 69 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 70 | `Route::post('/', 'store')->name('store');` |
| 71 | `Route::post('/update/{id}', 'update')->name('update');` |
| 72 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 73 | `Route::post('/reorder', 'reorder')->name('reorder');` |
| 74 | `Route::get('/{id}', 'show')->name('show');` |
| 80 | `Route::controller(VehicleController::class)->prefix('vehicles')->name('vehicles.')->group(function () {` |
| 81 | `Route::get('/', 'index')->name('index');` |
| 82 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 83 | `Route::get('/dropdown', 'listDropdown')->name('dropdown');` |
| 84 | `Route::get('/by-contract', 'getByContract')->name('by-contract');` |
| 85 | `Route::post('/import', 'importVehicles')->name('import');` |
| 86 | `Route::post('/import/validate', 'validateImportVehicles')->name('import.validate');` |
| 87 | `Route::post('/', 'store')->name('store');` |
| 89 | `Route::post('/export', 'exportVehicles')->name('export');` |
| 90 | `Route::get('/{id}', 'show')->name('show');` |
| 91 | `Route::put('/{id}', 'update')->name('update');` |
| 92 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 94 | `Route::post('/reorder', 'reorder')->name('reorder');` |
| 95 | `Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');` |

### Modules/Vehicle/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 21 | `Route::prefix('v1')->name('user-api.')->group(function () {` |
| 24 | `Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {` |
| 25 | `Route::get('/', 'index')->name('index');` |
| 26 | `Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');` |
| 27 | `Route::get('/{id}', 'show')->name('show');` |
| 28 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 33 | `Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {` |
| 34 | `Route::get('/', 'index')->name('index');` |
| 35 | `Route::get('/{id}', 'show')->name('show');` |
| 36 | `Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');` |
| 41 | `Route::controller(VehicleModelTypeController::class)->name('vehicle_model_types.')->prefix('/vehicle-model-types')->group(function () {` |
| 42 | `Route::get('/', 'index')->name('index');` |
| 43 | `Route::get('/{id}', 'show')->name('show');` |
| 44 | `Route::get('/model/{model_id}', 'getByModelId')->name('getByModelId');` |
| 49 | `Route::controller(SpecialOptionController::class)->name('special_options.')->prefix('/special-options')->group(function () {` |
| 50 | `Route::get('/', 'index')->name('index');` |
| 51 | `Route::get('/{id}', 'show')->name('show');` |
| 56 | `Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {` |
| 57 | `Route::get('/', 'index')->name('index');` |
| 58 | `Route::get('/{id}', 'show')->name('show');` |
| 59 | `Route::get('/{id}/models', 'getModelsFromOfficial')->name('getModelsFromOfficial');` |
| 60 | `Route::get('/models/{id}/types', 'getModelsTypesFromOfficial')->name('getModelsTypesFromOfficial');` |

### Modules/Vehicle/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 21 | `Route::prefix('v1')->name('vendor-api.')->group(function () {` |
| 24 | `Route::controller(VehicleBrandController::class)->name('vehicle_brands.')->prefix('/vehicle-brands')->group(function () {` |
| 25 | `Route::get('/', 'index')->name('index');` |
| 26 | `Route::get('/tree/{id?}', 'getFullBrandsTree')->name('tree');` |
| 27 | `Route::get('/{id}', 'show')->name('show');` |
| 28 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 33 | `Route::controller(VehicleModelController::class)->name('vehicle_models.')->prefix('/vehicle-models')->group(function () {` |
| 34 | `Route::get('/', 'index')->name('index');` |
| 35 | `Route::get('/{id}', 'show')->name('show');` |
| 36 | `Route::get('/brand/{brand_id}', 'getByBrandId')->name('getByBrandId');` |
| 41 | `Route::controller(VehicleModelTypeController::class)->name('vehicle_model_types.')->prefix('/vehicle-model-types')->group(function () {` |
| 42 | `Route::get('/', 'index')->name('index');` |
| 43 | `Route::get('/{id}', 'show')->name('show');` |
| 44 | `Route::get('/model/{model_id}', 'getByModelId')->name('getByModelId');` |
| 49 | `Route::controller(SpecialOptionController::class)->name('special_options.')->prefix('/special-options')->group(function () {` |
| 50 | `Route::get('/', 'index')->name('index');` |
| 51 | `Route::get('/{id}', 'show')->name('show');` |
| 56 | `Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {` |
| 57 | `Route::get('/', 'index')->name('index');` |
| 58 | `Route::get('/brands-tree/{id?}', 'getFullBrandsTree')->name('brands-tree');` |
| 59 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Vehicle/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 7 | `Route::controller(VehicleController::class)->name('vehicles.')->prefix('/vehicles')->group(function () {` |
| 8 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |

### Modules/Vehicle/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| SpecialOptionController | index, listDropdown, store(StoreSpecialOptionRequest), show, update(UpdateSpecialOptionRequest), destroy, reorder(SpecialOptionReorderRequest) | L44: $this->middleware('auth:'.$this->guard);<br>L45: $this->middleware(['permission:special-options.show'])->only(['index', 'show']);<br>L46: $this->middleware(['permission:special-options.create'])->only(['store']);<br>L47: $this->middleware(['permission:special-options.update'])->only(['update', 'show']);<br>L48: $this->middleware(['permission:special-options.destroy'])->only(['destroy']);<br>L49: $this->middleware(['permission:special-options.reorder'])->only(['reorder']); | Modules/Vehicle/App/Http/Controllers/Admin/SpecialOptionController.php |
| VehicleBrandController | index, listDropdown, store(StoreVehicleBrandRequest), show, update(UpdateVehicleBrandRequest), destroy, importVehicleBrandModelType(ImportVehicleBrandModelTypeRequest), validateImportVehicleBrandModelType(ImportVehicleBrandModelTypeRequest), reorder(VehicleBrandReorderRequest), getByCountryId, getFullBrandsTree | L46: $this->middleware('auth:'.$this->guard);<br>L47: $this->middleware(['permission:vehicle-brands.show'])->only(['index', 'show']);<br>L48: $this->middleware(['permission:vehicle-brands.create'])->only(['store', 'importVehicleBrandModelType', 'validateImportVehicleBrandModelType']);<br>L49: $this->middleware(['permission:vehicle-brands.update'])->only(['update', 'show']);<br>L50: $this->middleware(['permission:vehicle-brands.destroy'])->only(['destroy']);<br>L51: $this->middleware(['permission:vehicle-brands.reorder'])->only(['reorder']); | Modules/Vehicle/App/Http/Controllers/Admin/VehicleBrandController.php |
| VehicleController | index, importVehicles(ImportVehiclesRequest), validateImportVehicles(ImportVehiclesRequest), store(StoreVehicleRequest), show, update(UpdateVehicleRequest), destroy, exportVehicles, listDropdown, getByContract(GetVehiclesByContractRequest), toggleStatus | L47: $this->middleware('auth:'.$this->guard);<br>L48: $this->middleware(['permission:vehicles.show'])->only(['index', 'show']);<br>L49: $this->middleware(['permission:vehicles.create'])->only(['store', 'importVehicles', 'validateImportVehicles']);<br>L50: $this->middleware(['permission:vehicles.update'])->only(['update', 'show', 'toggleStatus']);<br>L51: $this->middleware(['permission:vehicles.destroy'])->only(['destroy']);<br>L52: $this->middleware(['permission:vehicles.reorder'])->only(['reorder']);<br>L53: $this->middleware(['permission:vehicles.export'])->only(['exportVehicles']); | Modules/Vehicle/App/Http/Controllers/Admin/VehicleController.php |
| VehicleModelController | index, listDropdown, store(StoreVehicleModelRequest), show, update(UpdateVehicleModelRequest), destroy, reorder(VehicleModelReorderRequest), getByBrandId | L44: $this->middleware('auth:'.$this->guard);<br>L45: $this->middleware(['permission:vehicle-models.show'])->only(['index', 'show', 'getByBrandId']);<br>L46: $this->middleware(['permission:vehicle-models.create'])->only(['store']);<br>L47: $this->middleware(['permission:vehicle-models.update'])->only(['update', 'show']);<br>L48: $this->middleware(['permission:vehicle-models.destroy'])->only(['destroy']);<br>L49: $this->middleware(['permission:vehicle-models.reorder'])->only(['reorder']); | Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelController.php |
| VehicleModelTypeController | index, listDropdown, store(StoreVehicleModelTypeRequest), show, update(UpdateVehicleModelTypeRequest), destroy, reorder(VehicleModelTypeReorderRequest), getByModelId | L44: $this->middleware('auth:'.$this->guard);<br>L45: $this->middleware(['permission:vehicle-model-types.show'])->only(['index', 'show', 'getByBrandId', 'getByModelId']);<br>L46: $this->middleware(['permission:vehicle-model-types.create'])->only(['store']);<br>L47: $this->middleware(['permission:vehicle-model-types.update'])->only(['update', 'show']);<br>L48: $this->middleware(['permission:vehicle-model-types.destroy'])->only(['destroy']);<br>L49: $this->middleware(['permission:vehicle-model-types.reorder'])->only(['reorder']); | Modules/Vehicle/App/Http/Controllers/Admin/VehicleModelTypeController.php |
| SpecialOptionController | index, show | L33: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Api/SpecialOptionController.php |
| VehicleBrandController | index, show, getByCountryId, getFullBrandsTree | L34: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Api/VehicleBrandController.php |
| VehicleController | index, show | No constructor middleware found | Modules/Vehicle/App/Http/Controllers/Api/VehicleController.php |
| VehicleModelController | index, show, getByBrandId | L38: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Api/VehicleModelController.php |
| VehicleModelTypeController | index, show, getByModelId | L39: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Api/VehicleModelTypeController.php |
| SpecialOptionController | index, show | L33: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Driver/SpecialOptionController.php |
| VehicleBrandController | index, show, getByCountryId, getFullBrandsTree | L34: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Driver/VehicleBrandController.php |
| VehicleController | index, show, getFullBrandsTree | No constructor middleware found | Modules/Vehicle/App/Http/Controllers/Driver/VehicleController.php |
| VehicleModelController | index, show, getByBrandId | L38: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelController.php |
| VehicleModelTypeController | index, show, getByModelId | L38: // $this->middleware('auth:' . $this->guard); | Modules/Vehicle/App/Http/Controllers/Driver/VehicleModelTypeController.php |
| VehicleController | listDropdown | L35: $this->middleware('auth:'.$this->guard); | Modules/Vehicle/App/Http/Controllers/Tenant/VehicleController.php |

## Tenant

Tenant organizations, tenant admins, roles, owners, branches, contracts, contract branches, and tenant-scoped APIs.

### Modules/Tenant/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 11 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 14 | `Route::controller(TenantController::class)->name('tenants.')->prefix('/tenants')->group(function () {` |
| 15 | `Route::get('/', 'index')->name('index');` |
| 16 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 17 | `Route::post('/', 'store')->name('store');` |
| 18 | `Route::put('/{id}', 'update')->name('update');` |
| 19 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 20 | `Route::post('/export', 'exportTenants')->name('export');` |
| 21 | `Route::post('/import', 'importTenants')->name('import');` |
| 22 | `Route::post('/import/validate', 'validateImportTenants')->name('import.validate');` |
| 23 | `Route::put('/update-working-hours/{id}', 'updateWorkingHours')->name('updateWorkingHours');` |
| 24 | `Route::put('/update-owners/{id}', 'updateOwners')->name('updateOwners');` |
| 25 | `Route::post('/{id}/vehicle-models', 'getVehicleModelsByRouteType')->name('getVehicleModelsByRouteType');` |
| 26 | `Route::put('/{id}/toggle-status', 'toggleStatus')->name('toggleStatus');` |
| 27 | `Route::get('/{id}', 'show')->name('show');` |
| 32 | `Route::controller(TenantContractController::class)` |
| 33 | `->name('tenant-contracts.')` |
| 34 | `->prefix('/tenant-contracts')` |
| 36 | `Route::get('/', 'index')->name('index');` |
| 37 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 38 | `Route::get('/tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');` |
| 39 | `Route::post('/', 'store')->name('store');` |
| 40 | `Route::put('/{id}', 'update')->name('update');` |
| 41 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 42 | `Route::get('/{id}', 'show')->name('show');` |
| 47 | `Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {` |
| 48 | `Route::get('', 'index')->name('index');` |
| 49 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 50 | `Route::get('tenant/{tenantId}', 'indexTenantAdmins')->name('indexTenantAdmins');` |
| 51 | `Route::post('/export', 'exportTenantAdmins')->name('export');` |
| 52 | `Route::post('/import', 'importTenantAdmins')->name('import');` |
| 53 | `Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');` |
| 54 | `Route::post('/', 'store')->name('store');` |
| 55 | `Route::put('/{id}', 'update')->name('update');` |
| 56 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 57 | `Route::get('/{id}', 'show')->name('show');` |
| 58 | `Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');` |
| 59 | `Route::post('/{id}/restore-account', 'restoreTenantAdminAccount')->name('restore-account');` |
| 63 | `Route::controller(PermissionsController::class)->name('tenant-permissions.')->prefix('/tenant-permissions')->group(function () {` |
| 64 | `Route::get('/', 'index')->name('index');` |
| 69 | `Route::controller(TenantRoleController::class)->name('tenant-roles.')->prefix('/tenant-roles')->group(function () {` |
| 70 | `Route::get('/', 'index')->name('index');` |
| 71 | `Route::get('/all', 'getAllWithoutPagination')->name('all');` |
| 72 | `Route::post('/', 'store')->name('store');` |
| 73 | `Route::get('/{id}', 'show')->name('show');` |
| 74 | `Route::put('/{id}', 'update')->name('update');` |
| 75 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 80 | `Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {` |
| 81 | `Route::get('', 'index')->name('index');` |
| 82 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 83 | `Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');` |
| 84 | `Route::get('/{id}', 'show')->name('show');` |
| 85 | `Route::post('/', 'store')->name('store');` |
| 86 | `Route::put('/{id}', 'update')->name('update');` |
| 87 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 88 | `Route::post('/export', 'exportTenantBranches')->name('export');` |

### Modules/Tenant/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('user-api.')->group(function () {` |
| 8 | `Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {` |
| 9 | `Route::get('', 'index')->name('index');` |
| 10 | `Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');` |
| 11 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Tenant/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 8 | `Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {` |
| 9 | `Route::get('', 'index')->name('index');` |
| 10 | `Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');` |
| 11 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Tenant/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 26 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 28 | `Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {` |
| 29 | `Route::post('/login', 'create')->name('login');` |
| 30 | `Route::post('/logout', 'destroy')->name('logout');` |
| 31 | `Route::post('/refresh-token', 'refresh')->name('refresh-token');` |
| 32 | `Route::post('/update-info', 'update')->name('update-info');` |
| 33 | `Route::get('/get-info', 'get')->name('get-info');` |
| 34 | `Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');` |
| 35 | `Route::get('/get-test-token', 'getTestToken')->name('getTestToken');` |
| 36 | `Route::delete('/account', 'deleteAccount')->name('delete-account');` |
| 38 | `Route::post('/change-password', [AuthController::class, 'updatePassword'])->name('change-password');` |
| 41 | `Route::controller(TenantAdminNotificationSettingController::class)->name('notificationSettings.')->prefix('tenant-admins/notification-settings')->group(function () {` |
| 42 | `Route::get('/', 'get')->name('get');` |
| 43 | `Route::post('/update', 'update')->name('update');` |
| 47 | `Route::controller(ForgotPasswordController::class)->group(function () {` |
| 48 | `Route::post('/forgot-password', 'forgot')->name('forgot-password');` |
| 49 | `Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');` |
| 54 | `Route::controller(ResetPasswordController::class)->group(function () {` |
| 55 | `Route::post('/reset-password', 'reset')->name('reset');` |
| 56 | `Route::post('/verify-otp-code', 'verify')->name('verify');` |
| 61 | `Route::controller(TenantController::class)->name('tenants.')->prefix('/me')->group(function () {` |
| 62 | `Route::put('/', 'update')->name('update');` |
| 63 | `Route::get('/', 'show')->name('show');` |
| 64 | `Route::post('/update-working-hours', 'updateWorkingHours')->name('updateWorkingHours');` |
| 65 | `Route::post('/update-owners', 'updateOwners')->name('updateOwners');` |
| 66 | `Route::post('/vehicle-models', 'getVehicleModelsByRouteType')->name('getVehicleModelsByRouteType');` |
| 71 | `Route::controller(TenantRoleController::class)->name('roles.')->prefix('/tenant-roles')->group(function () {` |
| 72 | `Route::get('/', 'index')->name('index');` |
| 73 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 74 | `Route::get('/all', 'getAllWithoutPagination')->name('getAllWithoutPagination');` |
| 75 | `Route::get('/{id}', 'show')->name('show');` |
| 80 | `Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {` |
| 81 | `Route::get('/', 'index')->name('index');` |
| 82 | `Route::post('/', 'store')->name('store');` |
| 83 | `Route::put('/{id}', 'update')->name('update');` |
| 84 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 85 | `Route::get('/{id}', 'show')->name('show');` |
| 86 | `Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');` |
| 87 | `Route::post('/export', 'exportTenantAdmins')->name('export');` |
| 88 | `Route::post('/import', 'importTenantAdmins')->name('import');` |
| 89 | `Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');` |
| 94 | `Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {` |
| 95 | `Route::get('/', 'index')->name('index');` |
| 99 | `Route::controller(TenantController::class)->name('dealer-platform.')->prefix('/dealer-platform')->group(function () {` |
| 100 | `Route::get('/tenants', 'showOtherTenants')->name('showOtherTenants');` |
| 101 | `Route::get('/tenants/{id}', 'showOtherTenant')->name('showOtherTenant');` |
| 105 | `Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {` |
| 106 | `Route::get('', 'index')->name('index');` |
| 107 | `Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');` |
| 108 | `Route::get('/{id}', 'show')->name('show');` |
| 109 | `Route::post('/', 'store')->name('store');` |
| 110 | `Route::put('/{id}', 'update')->name('update');` |
| 111 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 115 | `Route::controller(TenantContractController::class)->name('tenant-contracts.')->prefix('/tenant-contracts')->group(function () {` |
| 116 | `Route::get('/', 'index')->name('index');` |
| 117 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 118 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Tenant/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| PermissionsController | index | L26: $this->middleware( | Modules/Tenant/App/Http/Controllers/Admin/PermissionsController.php |
| TenantAdminController | index, listDropdown, indexTenantAdmins, store(StoreTenantAdminRequest), show, update(UpdateTenantAdminRequest), destroy, importTenantAdmins(ImportTenantAdminsRequest), validateImportTenantAdmins(ImportTenantAdminsRequest), exportTenantAdmins, deactivateAdmin, restoreTenantAdminAccount | L41: $this->middleware('auth:'.$this->guard);<br>L42: $this->middleware(['permission:tenant-admins.show'])->only(['index', 'show']);<br>L43: $this->middleware(['permission:tenant-admins.create'])->only(['store', 'importTenantAdmins', 'validateImportTenantAdmins']);<br>L44: $this->middleware(['permission:tenant-admins.update'])->only(['update', 'restoreTenantAdminAccount']);<br>L45: $this->middleware(['permission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);<br>L46: $this->middleware(['permission:tenant-admins.export'])->only(['exportTenantAdmins']); | Modules/Tenant/App/Http/Controllers/Admin/TenantAdminController.php |
| TenantBranchController | index, listDropdown, getByTenantId, store(StoreTenantBranchRequest), show, update(UpdateTenantBranchRequest), destroy, exportTenantBranches | L42: $this->middleware('auth:'.$this->guard);<br>L43: $this->middleware(['permission:tenants.show'])->only(['index', 'getByTenantId', 'show']);<br>L44: $this->middleware(['permission:tenants.create'])->only(['store']);<br>L45: $this->middleware(['permission:tenants.update'])->only(['update']);<br>L46: $this->middleware(['permission:tenants.destroy'])->only(['destroy']); | Modules/Tenant/App/Http/Controllers/Admin/TenantBranchController.php |
| TenantController | index, listDropdown, store(StoreTenantRequest), show, update(UpdateTenantRequest), destroy, updateWorkingHours(UpdateWorkingHoursRequest), updateOwners(UpdateTenantOwnerRequest), importTenants(ImportTenantsRequest), validateImportTenants(ImportTenantsRequest), exportTenants, toggleStatus, getVehicleModelsByRouteType(GetVehicleModelsByRouteTypeRequest) | L53: $this->middleware('auth:'.$this->guard);<br>L54: $this->middleware(['permission:tenants.show'])->only(['index', 'show']);<br>L55: $this->middleware(['permission:tenants.create'])->only(['store', 'importTenants', 'validateImportTenants']);<br>L56: $this->middleware(['permission:tenants.update'])->only(['update', 'show', 'updateWorkingHours', 'updateOwners', 'toggleStatus']);<br>L57: $this->middleware(['permission:tenants.destroy'])->only(['destroy']);<br>L58: $this->middleware(['permission:tenants.export'])->only(['exportTenants']); | Modules/Tenant/App/Http/Controllers/Admin/TenantController.php |
| TenantRoleController | index, getAllWithoutPagination, store(StoreTenantRoleRequest), show, update(UpdateTenantRoleRequest), destroy | L35: $this->middleware('auth:' . $this->guard);<br>L36: $this->middleware(['permission:tenant-roles.show'])->only(['index','show']);<br>L37: $this->middleware(['permission:tenant-roles.create'])->only(['store']);<br>L38: $this->middleware(['permission:tenant-roles.update'])->only(['update']);<br>L39: $this->middleware(['permission:tenant-roles.destroy'])->only(['destroy']); | Modules/Tenant/App/Http/Controllers/Admin/TenantRoleController.php |
| TenantBranchController | index, show, getByTenantId | L37: $this->middleware('auth:' . $this->guard); | Modules/Tenant/App/Http/Controllers/Api/TenantBranchController.php |
| TenantController | index, show | L37: $this->middleware('auth:' . $this->guard); | Modules/Tenant/App/Http/Controllers/Api/TenantController.php |
| TenantBranchController | index, show, getByTenantId | L37: $this->middleware('auth:' . $this->guard); | Modules/Tenant/App/Http/Controllers/Driver/TenantBranchController.php |
| TenantController | index, show | L37: $this->middleware('auth:' . $this->guard); | Modules/Tenant/App/Http/Controllers/Driver/TenantController.php |
| AuthController | create(TenantAdminLoginRequest), get, update(UpdateTenantAdminRequest), updatePassword(UpdateTenantAdminPasswordRequest), destroy, refresh, setFcmToken(UpdateTenantAdminFcmTokenRequest), getTestToken, deleteAccount | L51: $this->middleware('auth:'.$this->guard)->except('create'); | Modules/Tenant/App/Http/Controllers/Tenant/AuthController.php |
| ForgotPasswordController | forgot(ForgotPasswordRequest), resendCode(ForgotPasswordResentCodeRequest) | No constructor middleware found | Modules/Tenant/App/Http/Controllers/Tenant/ForgotPasswordController.php |
| PermissionsController | index | L26: $this->middleware( | Modules/Tenant/App/Http/Controllers/Tenant/PermissionsController.php |
| ResetPasswordController | reset(TenantAdminResetPasswordRequest), verify(TenantAdminVerifyResetPasswordRequest) | No constructor middleware found | Modules/Tenant/App/Http/Controllers/Tenant/ResetPasswordController.php |
| TenantAdminController | index, store(StoreTenantAdminRequest), show, update(UpdateTenantAdminRequest), destroy, exportTenantAdmins, importTenantAdmins(ImportTenantAdminsRequest), validateImportTenantAdmins(ImportTenantAdminsRequest), deactivateAdmin | L42: $this->middleware('auth:'.$this->guard);<br>L43: $this->middleware(['tenantPermission:tenant-admins.show'])->only(['index', 'show']);<br>L44: $this->middleware(['tenantPermission:tenant-admins.create'])->only(['store', 'importTenantAdmins', 'validateImportTenantAdmins']);<br>L45: $this->middleware(['tenantPermission:tenant-admins.update'])->only(['update']);<br>L46: $this->middleware(['tenantPermission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);<br>L47: $this->middleware(['tenantPermission:tenant-admins.export'])->only(['exportTenantAdmins']); | Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminController.php |
| TenantAdminNotificationSettingController | get, update(UpdateTenantAdminNotificationSettingsRequest) | L28: $this->middleware('auth:' . $this->guard); | Modules/Tenant/App/Http/Controllers/Tenant/TenantAdminNotificationSettingController.php |
| TenantBranchController | index, store(StoreTenantBranchRequest), show, update(UpdateTenantBranchRequest), destroy, getByTenantId | L41: $this->middleware('auth:' . $this->guard);<br>L42: $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['index', 'getByTenantId', 'show']);<br>L43: $this->middleware(['tenantPermission:my-tenant-management.store'])->only(['store']);<br>L44: $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update']);<br>L45: $this->middleware(['tenantPermission:my-tenant-management.destroy'])->only(['destroy']); | Modules/Tenant/App/Http/Controllers/Tenant/TenantBranchController.php |
| TenantController | show, update(UpdateTenantRequest), updateWorkingHours(UpdateWorkingHoursRequest), updateOwners(UpdateTenantOwnerRequest), getVehicleModelsByRouteType(GetVehicleModelsByRouteTypeRequest) | L45: $this->middleware('auth:'.$this->guard);<br>L46: $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['index', 'show']);<br>L47: $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update']);<br>L48: $this->middleware(['tenantPermission:my-tenant-management.update-working-hours'])->only(['updateWorkingHours']);<br>L49: $this->middleware(['tenantPermission:my-tenant-management.update-owners'])->only(['updateOwners']); | Modules/Tenant/App/Http/Controllers/Tenant/TenantController.php |
| TenantRoleController | index, listDropdown, getAllWithoutPagination, show | L38: $this->middleware('auth:'.$this->guard);<br>L39: $this->middleware(['tenantPermission:tenant-roles.show'])->only(['index', 'listDropdown', 'getAllWithoutPagination', 'show']); | Modules/Tenant/App/Http/Controllers/Tenant/TenantRoleController.php |

## Area

Geographic countries, states, cities, translations, and public/admin/driver/tenant lookup APIs.

### Modules/Area/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 19 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 23 | `Route::controller(CountryController::class)->prefix('countries')->as('countries.')->group(function () {` |
| 24 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 25 | `Route::get('/trashed', 'getOnlyTrashed')->name('getOnlyTrashed');` |
| 26 | `Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');` |
| 27 | `Route::post('/restore/{id}', 'restore')->name('restore');` |
| 30 | `Route::apiResource('countries', CountryController::class);` |
| 34 | `Route::get('/states/country/{country_id}', [StateController::class, 'getByCountryId'])->name('states.getByCountryId');` |
| 36 | `Route::controller(StateController::class)->prefix('states')->as('states.')->group(function () {` |
| 37 | `Route::post('/export', 'exportStates')->name('export');` |
| 38 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 39 | `Route::get('/trashed', 'getOnlyTrashed')->name('getOnlyTrashed');` |
| 40 | `Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');` |
| 41 | `Route::post('/restore/{id}', 'restore')->name('restore');` |
| 44 | `Route::apiResource('states', StateController::class);` |
| 48 | `Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {` |
| 49 | `Route::post('/export', 'exportCities')->name('export');` |
| 50 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 51 | `Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');` |
| 54 | `Route::controller(CityController::class)->prefix('cities')->as('cities.')->group(function () {` |
| 55 | `Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');` |
| 56 | `Route::get('/trashed', 'getOnlyTrashed')->name('getOnlyTrashed');` |
| 57 | `Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');` |
| 58 | `Route::post('/restore/{id}', 'restore')->name('restore');` |
| 61 | `Route::apiResource('cities', CityController::class);` |

### Modules/Area/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 19 | `Route::prefix('v1')->name('user-api.')->group(function () {` |
| 22 | `Route::apiResource('countries', CountryController::class)->only(['index', 'show']);` |
| 27 | `Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {` |
| 28 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 29 | `Route::get('/{id}', 'show')->name('show');` |
| 35 | `Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {` |
| 36 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 37 | `Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');` |
| 38 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Area/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 19 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 22 | `Route::apiResource('countries', CountryController::class)->only(['index', 'show']);` |
| 27 | `Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {` |
| 28 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 29 | `Route::get('/{id}', 'show')->name('show');` |
| 35 | `Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {` |
| 36 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 37 | `Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');` |
| 38 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Area/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 19 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 24 | `Route::apiResource('countries', CountryController::class)->only(['index', 'show']);` |
| 29 | `Route::controller(StateController::class)->name('states.')->prefix('/states')->group(function () {` |
| 30 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 31 | `Route::get('/{id}', 'show')->name('show');` |
| 37 | `Route::controller(CityController::class)->name('cities.')->prefix('/cities')->group(function () {` |
| 38 | `Route::get('/country/{country_id}', 'getByCountryId')->name('getByCountryId');` |
| 39 | `Route::get('/state/{state_id}', 'getByStateId')->name('getByStateId');` |
| 40 | `Route::get('/{id}', 'show')->name('show');` |

### Modules/Area/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| CityController | listDropdown, index, getByStateId, getByCountryId, exportCities, store(StoreCityRequest), show, update(UpdateCityRequest), destroy, getOnlyTrashed, forceDelete, restore | L42: $this->middleware('auth:' . $this->guard);<br>L43: $this->middleware(['permission:cities.show'])->only(['index', 'show', 'getByCountryId', 'getByStateId']);<br>L44: $this->middleware(['permission:cities.create'])->only(['store']);<br>L45: $this->middleware(['permission:cities.update'])->only(['update']);<br>L46: $this->middleware(['permission:cities.destroy'])->only(['destroy', 'forceDelete', 'restore', 'getOnlyTrashed']);<br>L47: $this->middleware(['permission:cities.export'])->only(['exportCities']); | Modules/Area/App/Http/Controllers/Admin/CityController.php |
| CountryController | listDropdown, index, store(StoreCountryRequest), show, update(UpdateCountryRequest), destroy, getOnlyTrashed, forceDelete, restore | L37: $this->middleware('auth:'.$this->guard);<br>L38: $this->middleware(['permission:countries.show'])->only(['index', 'show']);<br>L39: $this->middleware(['permission:countries.create'])->only(['store']);<br>L40: $this->middleware(['permission:countries.update'])->only(['update']);<br>L41: $this->middleware(['permission:countries.destroy'])->only(['destroy', 'forceDelete', 'restore', 'getOnlyTrashed']); | Modules/Area/App/Http/Controllers/Admin/CountryController.php |
| StateController | listDropdown, index, getByCountryId, exportStates, store(StoreStateRequest), show, update(UpdateStateRequest), destroy, getOnlyTrashed, forceDelete, restore | L42: $this->middleware('auth:' . $this->guard);<br>L43: $this->middleware(['permission:states.show'])->only(['index', 'show', 'getByCountryId']);<br>L44: $this->middleware(['permission:states.create'])->only(['store']);<br>L45: $this->middleware(['permission:states.update'])->only(['update']);<br>L46: $this->middleware(['permission:states.destroy'])->only(['destroy', 'forceDelete', 'restore', 'getOnlyTrashed']);<br>L47: $this->middleware(['permission:states.export'])->only(['exportStates']); | Modules/Area/App/Http/Controllers/Admin/StateController.php |
| CityController | getByCountryId, getByStateId, show | L31: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Api/CityController.php |
| CountryController | index, show | L34: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Api/CountryController.php |
| StateController | getByCountryId, show | L30: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Api/StateController.php |
| CityController | getByCountryId, getByStateId, show | L31: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Driver/CityController.php |
| CountryController | index, show | L34: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Driver/CountryController.php |
| StateController | getByCountryId, show | L30: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Driver/StateController.php |
| CityController | getByCountryId, getByStateId, show | L31: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Tenant/CityController.php |
| CountryController | index, show | L34: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Tenant/CountryController.php |
| StateController | getByCountryId, show | L30: // $this->middleware('auth:' . $this->guard); | Modules/Area/App/Http/Controllers/Tenant/StateController.php |

## HR

Driver leave requests, resignation requests, payslips, approvals, statistics, and exports.

### Modules/HR/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 8 | `Route::prefix('v1')->name('admin-api.')->group(function () {` |
| 11 | `Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {` |
| 12 | `Route::get('/', 'index')->name('index');` |
| 13 | `Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');` |
| 14 | `Route::post('/', 'store')->name('store');` |
| 15 | `Route::put('/{id}', 'update')->name('update');` |
| 16 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 17 | `Route::get('/{id}', 'show')->name('show');` |
| 18 | `Route::post('/export', 'exportPayslips')->name('export');` |
| 23 | `Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () {` |
| 24 | `Route::get('/', 'index')->name('index');` |
| 25 | `Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');` |
| 26 | `Route::post('/', 'store')->name('store');` |
| 27 | `Route::get('/{id}', 'show')->name('show');` |
| 28 | `Route::put('/{id}', 'update')->name('update');` |
| 29 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 30 | `Route::post('/{id}/approve', 'approve')->name('approve');` |
| 31 | `Route::post('/{id}/reject', 'reject')->name('reject');` |
| 32 | `Route::get('/status/{status}', 'getByStatus')->name('getByStatus');` |
| 33 | `Route::get('/statistics', 'getStatistics')->name('getStatistics');` |
| 34 | `Route::post('/export', 'exportResignationRequests')->name('export');` |
| 39 | `Route::controller(LeaveRequestController::class)->name('leave_requests.')->prefix('/leave-requests')->group(function () {` |
| 40 | `Route::get('/', 'index')->name('index');` |
| 41 | `Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');` |
| 42 | `Route::post('/', 'store')->name('store');` |
| 43 | `Route::get('/{id}', 'show')->name('show');` |
| 44 | `Route::put('/{id}', 'update')->name('update');` |
| 45 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 46 | `Route::post('/{id}/approve', 'approve')->name('approve');` |
| 47 | `Route::post('/{id}/reject', 'reject')->name('reject');` |
| 48 | `Route::get('/status/{status}', 'getByStatus')->name('getByStatus');` |
| 49 | `Route::get('/statistics', 'getStatistics')->name('getStatistics');` |
| 50 | `Route::post('/export', 'exportLeaveRequests')->name('export');` |

### Modules/HR/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('user-api.')->group(function () {` |

### Modules/HR/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 8 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 10 | `Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {` |
| 11 | `Route::get('/', 'index')->name('index');` |
| 12 | `Route::get('/{id}', 'show')->name('show');` |
| 17 | `Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () {` |
| 18 | `Route::get('/', 'index')->name('index');` |
| 19 | `Route::post('/', 'store')->name('store');` |
| 20 | `Route::get('/{id}', 'show')->name('show');` |
| 25 | `Route::controller(LeaveRequestController::class)->name('leave_requests.')->prefix('/leave-requests')->group(function () {` |
| 26 | `Route::get('/', 'index')->name('index');` |
| 27 | `Route::post('/', 'store')->name('store');` |
| 28 | `Route::get('/{id}', 'show')->name('show');` |
| 29 | `Route::put('/{id}', 'update')->name('update');` |
| 30 | `Route::delete('/{id}', 'destroy')->name('destroy');` |

### Modules/HR/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 16 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |

### Modules/HR/routes/web.php

No route declarations found.

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| LeaveRequestController | index, indexByDriverId, store(StoreLeaveRequestRequest), show, update(UpdateLeaveRequestRequest), destroy, approve, reject, getByStatus, getStatistics, exportLeaveRequests | L43: $this->middleware('auth:'.$this->guard);<br>L44: $this->middleware(['permission:leave_requests.show'])->only(['index', 'indexByDriverId', 'show', 'getStatistics']);<br>L45: $this->middleware(['permission:leave_requests.create'])->only(['store']);<br>L46: $this->middleware(['permission:leave_requests.update'])->only(['update', 'approve', 'reject']);<br>L47: $this->middleware(['permission:leave_requests.destroy'])->only(['destroy']);<br>L48: $this->middleware(['permission:leave_requests.export'])->only(['exportLeaveRequests']); | Modules/HR/App/Http/Controllers/Admin/LeaveRequestController.php |
| PayslipController | index, indexByDriverId, store(StorePayslipRequest), show, update(UpdatePayslipRequest), destroy, exportPayslips | L39: $this->middleware('auth:' . $this->guard);<br>L40: $this->middleware(['permission:payslips.show'])->only(['index', 'indexByDriverId', 'show']);<br>L41: $this->middleware(['permission:payslips.create'])->only(['store']);<br>L42: $this->middleware(['permission:payslips.update'])->only(['update']);<br>L43: $this->middleware(['permission:payslips.destroy'])->only(['destroy',]);<br>L44: $this->middleware(['permission:payslips.export'])->only(['exportPayslips']); | Modules/HR/App/Http/Controllers/Admin/PayslipController.php |
| ResignationRequestController | index, indexByDriverId, store(StoreResignationRequestRequest), show, update(UpdateResignationRequestRequest), destroy, approve, reject, getByStatus, getStatistics, exportResignationRequests | L41: $this->middleware('auth:' . $this->guard);<br>L42: $this->middleware(['permission:resignation_requests.show'])->only(['index', 'indexByDriverId', 'show', 'getStatistics']);<br>L43: $this->middleware(['permission:resignation_requests.create'])->only(['store']);<br>L44: $this->middleware(['permission:resignation_requests.update'])->only(['update', 'approve', 'reject']);<br>L45: $this->middleware(['permission:resignation_requests.destroy'])->only(['destroy']);<br>L46: $this->middleware(['permission:resignation_requests.export'])->only(['exportResignationRequests']); | Modules/HR/App/Http/Controllers/Admin/ResignationRequestController.php |
| LeaveRequestController | index, store(StoreLeaveRequestRequest), show, update(UpdateLeaveRequestRequest), destroy | L42: $this->middleware('auth:'.$this->guard); | Modules/HR/App/Http/Controllers/Driver/LeaveRequestController.php |
| PayslipController | index, show | L39: $this->middleware('auth:' . $this->guard); | Modules/HR/App/Http/Controllers/Driver/PayslipController.php |
| ResignationRequestController | index, store(StoreResignationRequestRequest), show | L39: $this->middleware('auth:' . $this->guard); | Modules/HR/App/Http/Controllers/Driver/ResignationRequestController.php |

## Maintenance

Removed from the current workspace. Modules/Maintenance is absent and modules_statuses.json does not list Maintenance. The previous transport maintenance route inventory has been removed from the active API reference.

If an existing deployment still exposes maintenance, fuel/gas, service center, car wash, emergency, or route-maintenance endpoints, treat them as legacy transport artifacts and remove them during cleanup.

## Notification

Notifications, translations, users, topics, subscriptions, FCM tokens, and audience targeting.

### Modules/Notification/routes/admin-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::middleware(['auth:admin-api'])->prefix('v1')->name('admin-api.')->group(function () {` |
| 7 | `Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {` |
| 8 | `Route::get('/', 'index')->name('index');` |
| 9 | `Route::get('/{id}', 'show')->name('show');` |
| 10 | `Route::put('/{id}', 'update')->name('update');` |
| 11 | `Route::delete('/{id}', 'destroy')->name('destroy');` |
| 12 | `Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');` |
| 13 | `Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');` |
| 14 | `Route::get('/statistics/overview', 'statistics')->name('statistics');` |
| 15 | `Route::post('/test', 'test')->name('test');` |
| 16 | `Route::post('/send-notification', 'sendNotification')->name('send-notification');` |
| 17 | `Route::post('/{id}/resend', 'reSendNotification')->name('resend');` |
| 21 | `Route::controller(NotificationController::class)->name('notifications.')->prefix('me/notifications')->group(function () {` |
| 22 | `Route::get('/', 'myIndex')->name('myIndex');` |
| 23 | `Route::post('/{id}/mark-as-read', 'myMarkAsRead')->name('myMarkAsRead');` |
| 24 | `Route::post('/mark-all-as-read', 'myMarkAllAsRead')->name('myMarkAllAsRead');` |

### Modules/Notification/routes/api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('user-api.')->group(function () {` |
| 7 | `Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {` |
| 8 | `Route::middleware('auth:user-api')->group(function () {` |
| 9 | `Route::get('/', 'index')->name('index');` |
| 10 | `Route::get('/{id}', 'show')->name('show');` |
| 11 | `Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');` |
| 12 | `Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');` |
| 14 | `Route::get('/topics', 'topics')->name('topics');` |
| 15 | `Route::get('/subscriptions', 'subscriptions')->name('subscriptions');` |
| 16 | `Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');` |
| 17 | `Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe');` |

### Modules/Notification/routes/driver-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('driver-api.')->group(function () {` |
| 7 | `Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {` |
| 8 | `Route::get('/', 'index')->name('index');` |
| 9 | `Route::get('/{id}', 'show')->name('show');` |
| 10 | `Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');` |
| 11 | `Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');` |
| 13 | `Route::get('/topics', 'topics')->name('topics');` |
| 14 | `Route::get('/subscriptions', 'subscriptions')->name('subscriptions');` |
| 15 | `Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');` |
| 16 | `Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe');` |

### Modules/Notification/routes/tenant-api.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::prefix('v1')->name('tenant-api.')->group(function () {` |
| 7 | `Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {` |
| 8 | `Route::get('/', 'index')->name('index');` |
| 9 | `Route::get('/{id}', 'show')->name('show');` |
| 10 | `Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');` |
| 11 | `Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');` |
| 13 | `Route::get('/topics', 'topics')->name('topics');` |
| 14 | `Route::get('/subscriptions', 'subscriptions')->name('subscriptions');` |
| 15 | `Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');` |
| 16 | `Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe');` |

### Modules/Notification/routes/web.php

| Line | Route declaration or metadata |
| --- | --- |
| 6 | `Route::middleware(['auth', 'verified'])->group(function () {` |
| 7 | `Route::resource('notifications', NotificationController::class)->names('notification');` |

#### Controller Actions And Validation Requests

| Controller | Actions / request classes | Middleware evidence | Path |
| --- | --- | --- | --- |
| NotificationController | index(Request), show, update(Request), destroy, markAsRead, markAllAsRead(Request), statistics, test(Request), sendNotification(SendNotificationRequest), reSendNotification(Request), myIndex, myMarkAsRead, myMarkAllAsRead | L45: $this->middleware('auth:'.$this->guard);<br>L46: $this->middleware(['permission:notifications.show'])->only(['index', 'show', 'statistics']);<br>L47: // $this->middleware(['permission:notifications.update'])->only(['update', 'markAsRead', 'markAllAsRead', 'test']);<br>L48: // $this->middleware(['permission:notifications.destroy'])->only(['destroy']);<br>L49: $this->middleware(['permission:notifications.send'])->only(['sendNotification']);<br>L50: $this->middleware(['permission:notifications.resend'])->only(['reSendNotification']); | Modules/Notification/App/Http/Controllers/Admin/NotificationController.php |
| NotificationController | No public actions found | No constructor middleware found | Modules/Notification/App/Http/Controllers/Api/NotificationController.php |
| BaseUserNotificationController | index(NotificationIndexRequest), show, markAsRead, markAllAsRead, subscribe(TopicSubscriptionRequest), unsubscribe(TopicUnsubscriptionRequest), subscriptions, topics(Request) | L29: $this->middleware('auth:'.$this->guard()); | Modules/Notification/App/Http/Controllers/BaseUserNotificationController.php |
| NotificationController | No public actions found | No constructor middleware found | Modules/Notification/App/Http/Controllers/Driver/NotificationController.php |
| NotificationController | No public actions found | No constructor middleware found | Modules/Notification/App/Http/Controllers/Tenant/NotificationController.php |

## Reports

Enabled in modules_statuses.json but no Modules/Reports directory exists. Requires Manual Review.
No route files found. Requires Manual Review.
