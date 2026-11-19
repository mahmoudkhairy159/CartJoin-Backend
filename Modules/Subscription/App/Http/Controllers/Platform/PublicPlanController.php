<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Platform;

use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Resources\PlanResource;

final class PublicPlanController extends BillingController
{
    public function __construct(private readonly SubscriptionServiceInterface $service) {}

    public function index(): JsonResponse
    {
        return $this->execute(fn () => PlanResource::collection($this->service->plans(true)))->header('Cache-Control', 'no-store, private');
    }
}
