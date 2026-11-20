<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Http\Controllers\GiftCardOperationsController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    $giftCardSurface = 'tenant-api';

    require __DIR__.'/gift-card-operations.php';

    foreach (['hold' => 'suspend', 'release' => 'resume'] as $action => $permission) {
        Route::post("gift-card-security-cases/{publicId}/{$action}", [GiftCardOperationsController::class, 'command'])
            ->whereUuid('publicId')->defaults('action', $action)->defaults('gift_card_surface', $giftCardSurface)
            ->defaults('gift_card_case_kind', GiftCardCaseKind::SECURITY->value)
            ->middleware(['tenantPermission:gift-cards.security.manage', 'tenantPermission:gift-cards.'.$permission])
            ->name('gift-card-security-cases.'.$action);
    }
    Route::get('gift-card-exports', [GiftCardOperationsController::class, 'exports'])
        ->defaults('gift_card_surface', $giftCardSurface)->middleware('tenantPermission:gift-cards.export')->name('gift-cards.exports.index');
    Route::get('gift-card-exports/{publicId}', [GiftCardOperationsController::class, 'exportStatus'])->whereUuid('publicId')
        ->defaults('gift_card_surface', $giftCardSurface)->middleware('tenantPermission:gift-cards.export')->name('gift-cards.exports.show');
    Route::get('gift-card-exports/{publicId}/download', [GiftCardOperationsController::class, 'exportDownload'])->whereUuid('publicId')
        ->defaults('gift_card_surface', $giftCardSurface)->middleware('tenantPermission:gift-cards.export')->name('gift-cards.exports.download');
});
