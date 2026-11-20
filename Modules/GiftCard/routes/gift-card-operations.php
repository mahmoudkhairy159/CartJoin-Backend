<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Http\Controllers\GiftCardOperationsController;

$operations = GiftCardOperationsController::class;
$scope = $giftCardSurface;
$isAdmin = $scope === 'admin-api';
$permission = $isAdmin ? 'permission' : 'tenantPermission';

Route::get('gift-card-reconciliation-runs', [$operations, 'runs'])->defaults('gift_card_surface', $scope)
    ->middleware($permission.':'.($isAdmin ? 'gift-cards.reconcile' : 'gift-cards.reconciliation.show'))
    ->name('gift-cards.reconciliation-runs.index');
Route::get('gift-card-reconciliation-runs/{publicId}', [$operations, 'showRun'])->whereUuid('publicId')->defaults('gift_card_surface', $scope)
    ->middleware($permission.':'.($isAdmin ? 'gift-cards.reconcile' : 'gift-cards.reconciliation.show'))
    ->name('gift-cards.reconciliation-runs.show');
Route::post('gift-card-reconciliation-runs', [$operations, 'startRun'])->defaults('gift_card_surface', $scope)
    ->middleware($permission.':gift-cards.reconciliation.manage')
    ->name('gift-cards.reconciliation-runs.store');

foreach ([GiftCardCaseKind::RECONCILIATION, GiftCardCaseKind::SECURITY] as $kind) {
    $path = 'gift-card-'.$kind->key().'-cases';
    $read = $isAdmin
        ? ($kind === GiftCardCaseKind::SECURITY ? 'gift-cards.security-monitor' : 'gift-cards.reconcile')
        : 'gift-cards.'.$kind->key().'.show';
    $manage = 'gift-cards.'.$kind->key().'.manage';
    $actions = $kind === GiftCardCaseKind::RECONCILIATION
        ? ['assign', 'recheck', 'verify', 'resolve', 'dismiss']
        : ['assign', 'acknowledge', 'investigate', 'resolve', 'dismiss'];
    Route::get($path, [$operations, 'cases'])->defaults('gift_card_surface', $scope)->defaults('gift_card_case_kind', $kind->value)
        ->middleware($permission.':'.$read)->name($path.'.index');
    Route::get($path.'/{publicId}', [$operations, 'showCase'])->whereUuid('publicId')->defaults('gift_card_surface', $scope)
        ->defaults('gift_card_case_kind', $kind->value)->middleware($permission.':'.$read)->name($path.'.show');
    Route::post($path.'/{publicId}/{action}', [$operations, 'command'])->whereUuid('publicId')->whereIn('action', $actions)
        ->defaults('gift_card_surface', $scope)->defaults('gift_card_case_kind', $kind->value)
        ->middleware($permission.':'.$manage)->name($path.'.command');
}
