<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Platform;

use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\Platform\ListPublicPlansRequest;
use Modules\Subscription\App\Http\Resources\PublicPlanResource;

final class PublicPlanController extends BillingController
{
    public function __construct(private readonly SubscriptionServiceInterface $service) {}

    public function index(ListPublicPlansRequest $request): JsonResponse
    {
        if ($request->validated('group_family', false)) {
            return $this->execute(fn () => $this->planPage($this->service->publicPlanFamilies(
                $request->filters(), $request->page(), $request->perPage(),
            ), PublicPlanResource::class))->header('Cache-Control', 'no-store, private');
        }

        return $this->execute(fn () => $this->planPage($this->service->publicPlanCatalog(
            $request->filters(), $request->page(), $request->perPage(),
        ), PublicPlanResource::class))->header('Cache-Control', 'no-store, private');
    }
}
