# HR Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Legacy Transport Domain Component |
| Target e-commerce action | Remove unless a generic staff management module is intentionally designed. Current workflows are driver-scoped. |

## Overview

Legacy driver-scoped HR workflows. Retained only for cleanup analysis.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 3 | Modules/HR/App/Models/LeaveRequest.php<br>Modules/HR/App/Models/Payslip.php<br>Modules/HR/App/Models/ResignationRequest.php |
| Controllers | 6 | Modules/HR/App/Http/Controllers/Admin/LeaveRequestController.php<br>Modules/HR/App/Http/Controllers/Admin/PayslipController.php<br>Modules/HR/App/Http/Controllers/Admin/ResignationRequestController.php<br>Modules/HR/App/Http/Controllers/Driver/LeaveRequestController.php<br>Modules/HR/App/Http/Controllers/Driver/PayslipController.php<br>Modules/HR/App/Http/Controllers/Driver/ResignationRequestController.php |
| Requests | 10 | Modules/HR/App/Http/Requests/Admin/LeaveRequest/StoreLeaveRequestRequest.php<br>Modules/HR/App/Http/Requests/Admin/LeaveRequest/UpdateLeaveRequestRequest.php<br>Modules/HR/App/Http/Requests/Admin/Payslip/StorePayslipRequest.php<br>Modules/HR/App/Http/Requests/Admin/Payslip/UpdatePayslipRequest.php<br>Modules/HR/App/Http/Requests/Admin/ResignationRequest/StoreResignationRequestRequest.php<br>Modules/HR/App/Http/Requests/Admin/ResignationRequest/UpdateResignationRequestRequest.php<br>Modules/HR/App/Http/Requests/Driver/LeaveRequest/StoreLeaveRequestRequest.php<br>Modules/HR/App/Http/Requests/Driver/LeaveRequest/UpdateLeaveRequestRequest.php<br>Modules/HR/App/Http/Requests/Driver/ResignationRequest/StoreResignationRequestRequest.php<br>Modules/HR/App/Http/Requests/Driver/ResignationRequest/UpdateResignationRequestRequest.php |
| Services | 3 | Modules/HR/App/Services/LeaveRequestService.php<br>Modules/HR/App/Services/PayslipService.php<br>Modules/HR/App/Services/ResignationRequestService.php |
| Repositories | 3 | Modules/HR/App/Repositories/LeaveRequestRepository.php<br>Modules/HR/App/Repositories/PayslipRepository.php<br>Modules/HR/App/Repositories/ResignationRequestRepository.php |
| Jobs | 0 | None |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| LeaveRequest | driver_id, type, request_type, start_date, end_date, start_time, end_time, is_half_day, total_days, reason, status, attachment | driver: belongsTo(Driver::class, 'driver_id')<br>approver: belongsTo(Admin::class, 'approved_by')<br>approvedBy: belongsTo(Admin::class, 'approved_by', 'id') | Modules/HR/App/Models/LeaveRequest.php |
| Payslip | driver_id, pay_year, pay_month, attachment, attachment_type, created_by_id, created_by_type, updated_by_id, updated_by_type | driver: belongsTo(Driver::class, 'driver_id') | Modules/HR/App/Models/Payslip.php |
| ResignationRequest | driver_id, last_working_day, reason, resignation_type, attachment, attachment_type, status, hr_comments, reviewed_by, reviewed_at, created_by_id, created_by_type | driver: belongsTo(Driver::class, 'driver_id')<br>reviewedBy: belongsTo(Admin::class, 'reviewed_by') | Modules/HR/App/Models/ResignationRequest.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| LeaveRequestController | index, indexByDriverId, store, show, update, destroy, approve, reject, getByStatus, getStatistics, exportLeaveRequests | Modules/HR/App/Http/Controllers/Admin/LeaveRequestController.php |
| PayslipController | index, indexByDriverId, store, show, update, destroy, exportPayslips | Modules/HR/App/Http/Controllers/Admin/PayslipController.php |
| ResignationRequestController | index, indexByDriverId, store, show, update, destroy, approve, reject, getByStatus, getStatistics, exportResignationRequests | Modules/HR/App/Http/Controllers/Admin/ResignationRequestController.php |
| LeaveRequestController | index, store, show, update, destroy | Modules/HR/App/Http/Controllers/Driver/LeaveRequestController.php |
| PayslipController | index, show | Modules/HR/App/Http/Controllers/Driver/PayslipController.php |
| ResignationRequestController | index, store, show | Modules/HR/App/Http/Controllers/Driver/ResignationRequestController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| leave_requests | id()<br>foreignId('driver_id')->constrained('drivers')->cascadeOnDelete() constrained cascadeOnDelete<br>tinyInteger('request_type')->nullable() nullable<br>tinyInteger('type')->default(LeaveTypeEnum::LEAVE->value)<br>date('start_date')->comment('First day of time off')<br>date('end_date')->comment('Last day of time off')<br>timestamp('start_time')->nullable()->comment('For partial day requests') nullable<br>timestamp('end_time')->nullable()->comment('For partial day requests') nullable<br>boolean('is_half_day')->default(false)->comment('Whether this is a half-day request')<br>integer('total_days') | Modules/HR/database/migrations/2024_11_25_092107_create_leave_requests_table.php |
| resignation_requests | id()<br>foreignId('driver_id')->constrained('drivers')->cascadeOnDelete() constrained cascadeOnDelete<br>date('last_working_day')->nullable() nullable<br>text('reason')<br>tinyInteger('resignation_type')->default(ResignationRequestTypeEnum::VOLUNTARY->value)<br>string('attachment')->nullable() nullable<br>tinyInteger('attachment_type')->default(AttachmentTypeEnum::IMAGE->value)<br>tinyInteger('status')->default(ResignationRequestStatusEnum::PENDING->value)<br>text('hr_comments')->nullable() nullable<br>foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete() nullable constrained | Modules/HR/database/migrations/2024_11_26_092107_create_resignation_requests_table.php |
| payslips | id()<br>foreignId('driver_id')->constrained('drivers')->cascadeOnDelete() constrained cascadeOnDelete<br>year('pay_year')<br>tinyInteger('pay_month')->comment('1-12 representing January to December')<br>string('attachment')->nullable() nullable<br>tinyInteger('attachment_type')->default(AttachmentTypeEnum::IMAGE->value)<br>nullableMorphs('created_by')<br>nullableMorphs('updated_by')<br>timestamps() | Modules/HR/database/migrations/2024_11_27_092107_create_payslips_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/HR/routes/admin-api.php | 33 | L8: Route::prefix('v1')->name('admin-api.')->group(function () {<br>L11: Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {<br>L12: Route::get('/', 'index')->name('index');<br>L13: Route::get('/driver/{driverId}', 'indexByDriverId')->name('indexByDriverId');<br>L14: Route::post('/', 'store')->name('store');<br>L15: Route::put('/{id}', 'update')->name('update');<br>L16: Route::delete('/{id}', 'destroy')->name('destroy');<br>L17: Route::get('/{id}', 'show')->name('show');<br>L18: Route::post('/export', 'exportPayslips')->name('export');<br>L23: Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () { |
| Modules/HR/routes/api.php | 1 | L6: Route::prefix('v1')->name('user-api.')->group(function () { |
| Modules/HR/routes/driver-api.php | 14 | L8: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L10: Route::controller(PayslipController::class)->name('payslips.')->prefix('/payslips')->group(function () {<br>L11: Route::get('/', 'index')->name('index');<br>L12: Route::get('/{id}', 'show')->name('show');<br>L17: Route::controller(ResignationRequestController::class)->name('resignation_requests.')->prefix('/resignation-requests')->group(function () {<br>L18: Route::get('/', 'index')->name('index');<br>L19: Route::post('/', 'store')->name('store');<br>L20: Route::get('/{id}', 'show')->name('show');<br>L25: Route::controller(LeaveRequestController::class)->name('leave_requests.')->prefix('/leave-requests')->group(function () {<br>L26: Route::get('/', 'index')->name('index'); |
| Modules/HR/routes/tenant-api.php | 1 | L16: Route::prefix('v1')->name('tenant-api.')->group(function () { |
| Modules/HR/routes/web.php | 0 |  |

## Permissions

- `leave_requests.create`
- `leave_requests.destroy`
- `leave_requests.export`
- `leave_requests.show`
- `leave_requests.update`
- `payslips.create`
- `payslips.destroy`
- `payslips.export`
- `payslips.show`
- `payslips.update`
- `resignation_requests.create`
- `resignation_requests.destroy`
- `resignation_requests.export`
- `resignation_requests.show`
- `resignation_requests.update`

## Dependencies

Outgoing: Admin, Core, Driver, Notification

Incoming: Core

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.