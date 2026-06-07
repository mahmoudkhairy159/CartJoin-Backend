# Core Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Infrastructure With Refactoring |
| Target e-commerce action | Keep shared configuration, uploads, tags, colors, support tickets, contact messages, queue/cache patterns, imports, and exports. Refactor dashboard/report logic away from trips/routes. |

## Overview

Shared configuration, tags, colors, support tickets, contact messages, dashboards, presigned uploads, working hours, and report exports.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 8 | Modules/Core/App/Models/Color.php<br>Modules/Core/App/Models/ColorTranslation.php<br>Modules/Core/App/Models/ContactMessage.php<br>Modules/Core/App/Models/CoreConfig.php<br>Modules/Core/App/Models/SupportTicket.php<br>Modules/Core/App/Models/Tag.php<br>Modules/Core/App/Models/WorkingHour.php<br>Modules/Core/App/Models/WorkingHourSlot.php |
| Controllers | 26 | Modules/Core/App/Http/Controllers/Admin/ColorController.php<br>Modules/Core/App/Http/Controllers/Admin/ContactMessageController.php<br>Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php<br>Modules/Core/App/Http/Controllers/Admin/DashboardController.php<br>Modules/Core/App/Http/Controllers/Admin/ImportTemplateController.php<br>Modules/Core/App/Http/Controllers/Admin/PresignedUploadController.php<br>Modules/Core/App/Http/Controllers/Admin/Reports/ContactMessageReportController.php<br>Modules/Core/App/Http/Controllers/Admin/SupportTicketController.php<br>Modules/Core/App/Http/Controllers/Admin/TagController.php<br>Modules/Core/App/Http/Controllers/Api/ColorController.php<br>Modules/Core/App/Http/Controllers/Api/ContactMessageController.php<br>Modules/Core/App/Http/Controllers/Api/CoreConfigController.php<br>Modules/Core/App/Http/Controllers/Api/PresignedUploadController.php<br>Modules/Core/App/Http/Controllers/Api/SupportTicketController.php<br>Modules/Core/App/Http/Controllers/Api/TagController.php<br>Modules/Core/App/Http/Controllers/Driver/ColorController.php<br>Modules/Core/App/Http/Controllers/Driver/CoreConfigController.php<br>Modules/Core/App/Http/Controllers/Driver/PresignedUploadController.php<br>Modules/Core/App/Http/Controllers/Driver/SupportTicketController.php<br>Modules/Core/App/Http/Controllers/Driver/TagController.php<br>Modules/Core/App/Http/Controllers/Tenant/ColorController.php<br>Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php<br>Modules/Core/App/Http/Controllers/Tenant/DashboardController.php<br>Modules/Core/App/Http/Controllers/Tenant/ImportTemplateController.php<br>Modules/Core/App/Http/Controllers/Tenant/PresignedUploadController.php<br>Modules/Core/App/Http/Controllers/Tenant/TagController.php |
| Requests | 15 | Modules/Core/App/Http/Requests/Admin/Color/StoreColorRequest.php<br>Modules/Core/App/Http/Requests/Admin/Color/UpdateColorRequest.php<br>Modules/Core/App/Http/Requests/Admin/Contacts/UpdateContactStatusRequest.php<br>Modules/Core/App/Http/Requests/Admin/CoreConfig/UpdateCoreConfigRequest.php<br>Modules/Core/App/Http/Requests/Admin/PresignedUpload/GeneratePresignedUploadRequest.php<br>Modules/Core/App/Http/Requests/Admin/SupportTicket/UpdateSupportTicketRequest.php<br>Modules/Core/App/Http/Requests/Admin/Tags/StoreTagRequest.php<br>Modules/Core/App/Http/Requests/Admin/Tags/UpdateTagRequest.php<br>Modules/Core/App/Http/Requests/Api/Contacts/StoreContactMessageRequest.php<br>Modules/Core/App/Http/Requests/Api/PresignedUpload/GeneratePresignedUploadRequest.php<br>Modules/Core/App/Http/Requests/Api/SupportTicket/StoreSupportTicketRequest.php<br>Modules/Core/App/Http/Requests/Driver/PresignedUpload/GeneratePresignedUploadRequest.php<br>Modules/Core/App/Http/Requests/Driver/SupportTicket/StoreSupportTicketRequest.php<br>Modules/Core/App/Http/Requests/PresignedUpload/BaseGeneratePresignedUploadRequest.php<br>Modules/Core/App/Http/Requests/Tenant/PresignedUpload/GeneratePresignedUploadRequest.php |
| Services | 8 | Modules/Core/App/Services/ColorService.php<br>Modules/Core/App/Services/PresignedUpload/FileNameSanitizer.php<br>Modules/Core/App/Services/PresignedUpload/ModelRegistry.php<br>Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php<br>Modules/Core/App/Services/PresignedUpload/S3ClientFactory.php<br>Modules/Core/App/Services/ResourceScheduleConflictService.php<br>Modules/Core/App/Services/SupportTicketService.php<br>Modules/Core/App/Services/WorkingHoursService.php |
| Repositories | 6 | Modules/Core/App/Repositories/ColorRepository.php<br>Modules/Core/App/Repositories/ContactMessageRepository.php<br>Modules/Core/App/Repositories/CoreConfigRepository.php<br>Modules/Core/App/Repositories/SupportTicketRepository.php<br>Modules/Core/App/Repositories/TagRepository.php<br>Modules/Core/App/Repositories/WorkingHourRepository.php |
| Jobs | 0 | None |
| Events | 4 | Modules/Core/App/Events/ContactMessageCreated.php<br>Modules/Core/App/Events/SystemAlert.php<br>Modules/Core/App/Events/SystemMaintenance.php<br>Modules/Core/App/Events/SystemUpdate.php |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| Color | code | No relations found | Modules/Core/App/Models/Color.php |
| ColorTranslation | color_id, locale, title | color: belongsTo(Color::class) | Modules/Core/App/Models/ColorTranslation.php |
| ContactMessage | name, phone, email, status, message, feedback, updated_by, user_id | user: belongsTo(User::class) | Modules/Core/App/Models/ContactMessage.php |
| CoreConfig | type, display_name, value, key, section | No relations found | Modules/Core/App/Models/CoreConfig.php |
| SupportTicket | description, image, status, created_by_type, created_by_id, response, reviewed_by, reviewed_at | reviewedBy: belongsTo(Admin::class, 'reviewed_by')<br>creator: morphTo('created_by') | Modules/Core/App/Models/SupportTicket.php |
| Tag | name, status, created_by, updated_by | createdBy: belongsTo(Admin::class, 'created_by')<br>updatedBy: belongsTo(Admin::class, 'updated_by') | Modules/Core/App/Models/Tag.php |
| WorkingHour | workable_type, workable_id, day, is_open | slots: hasMany(WorkingHourSlot::class) | Modules/Core/App/Models/WorkingHour.php |
| WorkingHourSlot | start_time, end_time, working_hour_id | workingHour: belongsTo(WorkingHour::class) | Modules/Core/App/Models/WorkingHourSlot.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| ColorController | index, listDropdown, store, update, destroy | Modules/Core/App/Http/Controllers/Admin/ColorController.php |
| ContactMessageController | index, updateStatus, show, destroy | Modules/Core/App/Http/Controllers/Admin/ContactMessageController.php |
| CoreConfigController | index, update, terms, driverTerms, tenantTerms, clientTerms | Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php |
| DashboardController | index | Modules/Core/App/Http/Controllers/Admin/DashboardController.php |
| ImportTemplateController | index, download | Modules/Core/App/Http/Controllers/Admin/ImportTemplateController.php |
| PresignedUploadController | generate | Modules/Core/App/Http/Controllers/Admin/PresignedUploadController.php |
| ContactMessageReportController | index, export | Modules/Core/App/Http/Controllers/Admin/Reports/ContactMessageReportController.php |
| SupportTicketController | index, show, update | Modules/Core/App/Http/Controllers/Admin/SupportTicketController.php |
| TagController | index, listDropdown, store, show, update, destroy | Modules/Core/App/Http/Controllers/Admin/TagController.php |
| ColorController | index | Modules/Core/App/Http/Controllers/Api/ColorController.php |
| ContactMessageController | store | Modules/Core/App/Http/Controllers/Api/ContactMessageController.php |
| CoreConfigController | index, terms, web, mobile | Modules/Core/App/Http/Controllers/Api/CoreConfigController.php |
| PresignedUploadController | generate | Modules/Core/App/Http/Controllers/Api/PresignedUploadController.php |
| SupportTicketController | index, store, show | Modules/Core/App/Http/Controllers/Api/SupportTicketController.php |
| TagController | index | Modules/Core/App/Http/Controllers/Api/TagController.php |
| ColorController | index | Modules/Core/App/Http/Controllers/Driver/ColorController.php |
| CoreConfigController | index, web, terms, mobile | Modules/Core/App/Http/Controllers/Driver/CoreConfigController.php |
| PresignedUploadController | generate | Modules/Core/App/Http/Controllers/Driver/PresignedUploadController.php |
| SupportTicketController | index, store, show | Modules/Core/App/Http/Controllers/Driver/SupportTicketController.php |
| TagController | index | Modules/Core/App/Http/Controllers/Driver/TagController.php |
| ColorController | index | Modules/Core/App/Http/Controllers/Tenant/ColorController.php |
| CoreConfigController | index, terms, web, mobile, clientTerms | Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php |
| DashboardController | index | Modules/Core/App/Http/Controllers/Tenant/DashboardController.php |
| ImportTemplateController | index, download | Modules/Core/App/Http/Controllers/Tenant/ImportTemplateController.php |
| PresignedUploadController | generate | Modules/Core/App/Http/Controllers/Tenant/PresignedUploadController.php |
| TagController | index | Modules/Core/App/Http/Controllers/Tenant/TagController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| core_configs | id()<br>string('type')->nullable() nullable<br>string('display_name')->nullable() nullable<br>string('key')->unique()->nullable() nullable<br>text('value')->nullable() nullable<br>string('section')->nullable() nullable<br>timestamps() | Modules/Core/Database/migrations/2024_04_24_120538_create_core_configs_table.php |
| tags | id()<br>string('name')<br>tinyInteger('status')->default(1)<br>foreignId('updated_by')->nullable() nullable<br>foreignId('created_by')->nullable() nullable<br>timestamps() | Modules/Core/Database/migrations/2024_08_13_095642_create_tags_table.php |
| contact_messages | id()<br>string('name')->nullable() nullable<br>string('phone')->nullable() nullable<br>string('email')->nullable() nullable<br>string('status')->nullable() nullable<br>text('message')->nullable() nullable<br>text('feedback')->nullable() nullable<br>foreignId('user_id')->nullable() nullable<br>foreignId('updated_by')->nullable() nullable<br>timestamps() | Modules/Core/Database/migrations/2024_08_13_095651_create_contact_messages_table.php |
| working_hours | id()<br>morphs('workable')<br>tinyInteger('day')<br>boolean('is_open')->default(false)<br>timestamps() | Modules/Core/Database/migrations/2025_05_18_111725_create_working_hours_table.php |
| working_hour_slots | id()<br>foreignId('working_hour_id')->constrained('working_hours') constrained<br>time('start_time')<br>time('end_time')<br>timestamps() | Modules/Core/Database/migrations/2025_05_18_111744_create_working_hour_slots_table.php |
| colors | id()<br>string('code')->nullable() nullable | Modules/Core/Database/migrations/2025_06_03_121920_create_colors_table.php |
| color_translations | id()<br>foreignId('color_id')->constrained()->onDelete('cascade') constrained<br>string('locale')->index()<br>string('title') | Modules/Core/Database/migrations/2025_06_03_122007_create_color_translations_table.php |
| support_tickets | id()<br>text('description')<br>string('image')->nullable() nullable<br>string('status')->default('submitted')<br>string('created_by_type')->nullable() nullable<br>unsignedBigInteger('created_by_id')->nullable() nullable<br>text('response')->nullable() nullable<br>foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained<br>timestamp('reviewed_at')->nullable() nullable<br>timestamps() | Modules/Core/Database/migrations/2025_11_27_124529_create_support_tickets_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Core/routes/admin-api.php | 40 | L25: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L28: Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {<br>L29: Route::get('/', 'index')->name('index');<br>L34: Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {<br>L35: Route::get('/', 'index')->name('index');<br>L36: Route::put('/', 'update')->name('update');<br>L37: Route::get('/driver-terms', 'driverTerms')->name('driver-terms');<br>L38: Route::get('/tenant-terms', 'tenantTerms')->name('tenant-terms');<br>L39: Route::get('/client-terms', 'clientTerms')->name('client-terms');<br>L44: Route::controller(ContactMessageController::class)->name('contact-messages.')->prefix('/contact-messages')->group(function () { |
| Modules/Core/routes/api.php | 18 | L22: Route::prefix('v1')->name('api.')->group(function () {<br>L25: Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {<br>L26: Route::get('/', 'index')->name('index');<br>L27: Route::get('/web', 'web')->name('web');<br>L28: Route::get('/mobile', 'mobile')->name('mobile');<br>L29: Route::get('/terms', 'terms')->name('terms');<br>L34: Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {<br>L35: Route::get('/', 'index')->name('index');<br>L40: Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {<br>L41: Route::get('/', 'index')->name('index'); |
| Modules/Core/routes/driver-api.php | 16 | L21: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L24: Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {<br>L25: Route::get('/', 'index')->name('index');<br>L30: Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {<br>L31: Route::get('/', 'index')->name('index');<br>L32: Route::get('/web', 'web')->name('web');<br>L33: Route::get('/mobile', 'mobile')->name('mobile');<br>L34: Route::get('/terms', 'terms')->name('terms');<br>L38: Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {<br>L39: Route::get('/', 'index')->name('index'); |
| Modules/Core/routes/tenant-api.php | 18 | L22: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L25: Route::controller(DashboardController::class)->name('dashboard.')->prefix('/dashboard')->group(function () {<br>L26: Route::get('/', 'index')->name('index');<br>L30: Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {<br>L31: Route::get('/', 'index')->name('index');<br>L32: Route::get('/web', 'web')->name('web');<br>L33: Route::get('/mobile', 'mobile')->name('mobile');<br>L34: Route::get('/terms', 'terms')->name('terms');<br>L35: Route::get('/client-terms', 'clientTerms')->name('client-terms');<br>L41: Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () { |
| Modules/Core/routes/web.php | 0 |  |

## Permissions

- `colors.create`
- `colors.destroy`
- `colors.show`
- `colors.update`
- `configs.show`
- `configs.update`
- `contact-messages.create`
- `contact-messages.destroy`
- `contact-messages.show`
- `contact-messages.update`
- `reports.contact-messages.export`
- `reports.contact-messages.show`
- `support-tickets.show`
- `support-tickets.update`
- `tags.create`
- `tags.destroy`
- `tags.show`
- `tags.update`

## Dependencies

Outgoing: Admin, User, Driver, Vehicle, Tenant, HR, Maintenance

Incoming: Admin, User, Driver, Vehicle, Tenant, HR, Maintenance, Notification

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.