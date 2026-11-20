<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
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
        $this->middleware('permission:merchant-applications.show')->only(['index', 'readiness']);
        $this->middleware('permission:merchant-applications.manage')->only(['approveApplication', 'rejectApplication']);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->execute(fn () => new ApplicationCollection($this->service->applications($request->integer('status') ?: null, ApiPagination::limit($request->query('per_page'), 20))));
    }

    public function approveApplication(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->approve($id, (int) $request->validated('plan_id'), (int) Auth::guard('admin-api')->id(), $request->validated('review_notes'))));
    }

    public function rejectApplication(BillingActionRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ApplicationResource($this->service->reject($id, (int) Auth::guard('admin-api')->id(), $request->validated('review_notes'))));
    }

    public function readiness(int $tenantId): JsonResponse
    {
        return $this->execute(fn () => $this->service->readiness($tenantId));
    }
}
