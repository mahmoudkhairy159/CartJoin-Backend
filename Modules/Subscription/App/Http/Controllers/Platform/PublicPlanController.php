<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Platform;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Resources\PublicPlanResource;

final class PublicPlanController extends BillingController
{
    public function __construct(private readonly SubscriptionServiceInterface $service) {}

    public function index(Request $request): JsonResponse
    {
        if ($request->boolean('group_family')) {
            return $this->execute(fn () => $this->planPage($this->service->publicPlanFamilies(
                $this->planFilters($request), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20),
            ), PublicPlanResource::class))->header('Cache-Control', 'no-store, private');
        }

        return $this->execute(fn () => $this->planPage($this->service->publicPlanCatalog(
            $this->planFilters($request), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20),
        ), PublicPlanResource::class))->header('Cache-Control', 'no-store, private');
    }
}
