<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\Admin\ApproveApplicationRequest;
use Modules\Subscription\App\Http\Requests\Admin\ClaimApplicationRequest;
use Modules\Subscription\App\Http\Requests\Admin\LinkDuplicateRequest;
use Modules\Subscription\App\Http\Requests\Admin\ListApplicationOffersRequest;
use Modules\Subscription\App\Http\Requests\Admin\ListApplicationsRequest;
use Modules\Subscription\App\Http\Requests\Admin\RejectApplicationRequest;
use Modules\Subscription\App\Http\Requests\Admin\RequestCorrectionsRequest;
use Modules\Subscription\App\Http\Resources\ApplicationCollection;
use Modules\Subscription\App\Http\Resources\ApplicationResource;
use Modules\Subscription\App\Http\Resources\PlanResource;

final class ApplicationController extends BillingController
{
    public function __construct(private readonly MerchantOnboardingServiceInterface $service)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:merchant-applications.show')->only(['index', 'readiness', 'reviewHistory', 'offers']);
        $this->middleware('permission:merchant-applications.manage')->only(['approveApplication', 'rejectApplication', 'claimApplication', 'requestCorrections', 'linkDuplicate']);
    }

    public function index(ListApplicationsRequest $request): JsonResponse
    {
        $status = $request->validated('status');

        return $this->execute(fn () => new ApplicationCollection($this->service->applications(
            $status === null ? null : (int) $status, $request->perPage(),
        )));
    }

    public function approveApplication(ApproveApplicationRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->approve(
            $id, (int) $request->validated('plan_id'), (int) Auth::guard('admin-api')->id(),
            $request->validated('review_notes'), $request->revision(), $request->validated('duplicate_override'),
        )));
    }

    public function rejectApplication(RejectApplicationRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->reject(
            $id, (int) Auth::guard('admin-api')->id(),
            $request->validated('review_notes'), $request->revision(),
        )));
    }

    public function requestCorrections(RequestCorrectionsRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->requestCorrections(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'), $request->validated('review_notes'),
        )));
    }

    public function linkDuplicate(LinkDuplicateRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->linkDuplicate(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'), $request->validated('review_notes'),
        )));
    }

    public function claimApplication(ClaimApplicationRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->claim(
            $id, (int) Auth::guard('admin-api')->id(), (int) $request->validated('revision'),
        )));
    }

    public function offers(ListApplicationOffersRequest $request, SubscriptionServiceInterface $plans): JsonResponse
    {
        return $this->execute(fn () => $this->planPage($plans->planPage(
            true, $request->filters(), $request->page(), $request->perPage(),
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
