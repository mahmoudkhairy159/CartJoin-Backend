<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;

final class PaymobSubscriptionWebhookController extends BillingController
{
    public function __invoke(Request $request, LiveSubscriptionPaymentInterface $payments): JsonResponse
    {
        return $this->execute(function () use ($request, $payments): array {
            $payments->handlePaymobCallback($request);

            return [];
        });
    }
}
