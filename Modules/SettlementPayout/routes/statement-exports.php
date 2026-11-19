<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Http\Controllers\StatementExportController;

foreach (StatementExportType::cases() as $statementType) {
    $resource = $statementType->resource();
    $permission = $statementPermission.':'.$statementType->permission($statementGuard);
    $defaults = static fn ($route) => $route->defaults('statement_guard', $statementGuard)
        ->defaults('statement_type', $statementType->value)->middleware($permission);

    $defaults(Route::post($resource.'/export', [StatementExportController::class, 'store']))->name($resource.'.export');
    $defaults(Route::get($resource.'/exports/{id}', [StatementExportController::class, 'status']))->whereUuid('id')->name($resource.'.export-status');
    $defaults(Route::get($resource.'/exports/{id}/download', [StatementExportController::class, 'download']))->whereUuid('id')->name($resource.'.export-download');
}
