<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\Webhook\BostaWebhookController;
use Modules\ShippingProvider\App\Http\Controllers\Webhook\ShippingWebhookController;

/*
|--------------------------------------------------------------------------
| Carrier webhook ingestion
|--------------------------------------------------------------------------
| Unauthenticated surface — the carrier signature (verified by the resolved
| driver via CarrierInterface::verifyWebhookSignature) is the trust boundary,
| not a JWT. The {provider} segment is the provider `code` used to resolve
| the driver through its named container binding.
*/

Route::prefix('webhooks/shipping-providers')->group(function () {
    Route::post('/bosta', BostaWebhookController::class)->middleware('throttle:240,1')->name('webhooks.shipping-providers.bosta');
    Route::post('/{provider}', [ShippingWebhookController::class, 'store'])
        ->where('provider', '[a-z0-9\-]+')
        ->name('webhooks.shipping-providers.store');
});
