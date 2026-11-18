<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Http\Controllers\Webhook\PaymentWebhookController;

/*
|--------------------------------------------------------------------------
| Gateway webhook ingestion
|--------------------------------------------------------------------------
| Unauthenticated surface — the gateway HMAC signature (verified by the
| resolved driver via PaymentGatewayInterface::verifyWebhookSignature) is
| the trust boundary, not a JWT. Mirrors ShippingProvider's webhook routes.
|
| Only online gateways receive webhooks (Paymob). Manual gateways (COD,
| bank transfer) get no webhook — their capture is confirmed by the
| authenticated tenant-admin approve/reject endpoints.
|
| The {provider} segment is the provider code used to resolve the driver
| through its named container binding ("payment-gateway.{code}").
*/

// Rate-limited because the surface is unauthenticated: signature verification
// costs a DB read to load the tenant's credentials, so an unthrottled endpoint
// is a cheap amplification target.
Route::prefix('webhooks/payments')->middleware('throttle:500,1')->group(function () {
    Route::post('/{provider}', [PaymentWebhookController::class, 'store'])
        ->where('provider', '[a-z0-9_]+')
        ->name('webhooks.payments.store');
});
