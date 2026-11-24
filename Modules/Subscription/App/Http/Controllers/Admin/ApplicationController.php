<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Resources\PlanResource;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\BillingActionRequest;
use Modules\Subscription\App\Http\Resources\ApplicationCollection;
use Modules\Subscription\App\Http\Resources\ApplicationResource;

final class ApplicationController extends BillingController
{
    public function __construct(private readonly MerchantOnboardingServiceInterface $service)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:merchant-applications.show')->only(['index', 'readiness', 'reviewHistory', 'offers']);
        $this->middleware('permission:merchant-applications.manage')->only(['approveApplication', 'rejectApplication', 'claimApplication', 'requestCorrections', 'linkDuplicate']);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->execute(fn () => new ApplicationCollection($this->service->applications($request->integer('status') ?: null, ApiPagination::limit($request->query('per_page'), 20))));
    }

    public function approveApplication(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->approve($id, (int) $request->validated('plan_id'), (int) Auth::guard('admin-api')->id(), $request->validated('review_notes'), $request->validated('revision'), $request->validated('duplicate_override'))));
    }

    public function rejectApplication(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->reject($id, (int) Auth::guard('admin-api')->id(), $request->validated('review_notes'))));
    }

    public function requestCorrections(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->requestCorrections(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'), $request->validated('review_notes'),
        )));
    }

    public function linkDuplicate(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->linkDuplicate(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'), $request->validated('review_notes'),
        )));
    }

    public function claimApplication(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->claim(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'),
        )));
    }

    public function offers(Request $request, SubscriptionServiceInterface $plans): JsonResponse
    {
        return $this->execute(fn () => $this->planPage($plans->planPage(
            true, $this->planFilters($request), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20),
        ), PlanResource::class));
    }

    public function reviewHistory(int $id): JsonResponse
    {
        return $this->execute(fn () => $this->service->reviews($id))->header('Cache-Control', 'private, no-store');
    }

    public function readiness(int $tenantId): JsonResponse
    {
        return $this->execute(fn () => $this->service->readiness($tenantId));
    }
}
