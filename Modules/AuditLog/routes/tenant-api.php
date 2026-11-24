<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\AuditLog\App\Http\Controllers\QueueAuditExportController;
use Modules\AuditLog\App\Http\Controllers\Tenant\AuditLogController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::post('audit-logs/export', QueueAuditExportController::class)
        ->middleware(['tenantPermission:audit-logs.export', 'tenantPermission:reports.export'])
        ->defaults('audit_export_guard', 'tenant-api')->name('audit-logs.queue-export');
    Route::controller(AuditLogController::class)->prefix('audit-logs')->name('audit-logs.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });
});
