<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;

final class OnboardingController extends BillingController
{
    public function __construct(private readonly MerchantOnboardingServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:subscriptions.show')->only('show');
        $this->middleware('tenantPermission:subscriptions.manage')->only('launch');
    }

    public function show(): JsonResponse
    {
        return $this->execute(fn () => $this->service->readiness(app(TenantContextInterface::class)->id() ?? throw new ModelNotFoundException));
    }

    public function launch(): JsonResponse
    {
        return $this->execute(fn () => $this->service->launch(
            app(TenantContextInterface::class)->id() ?? throw new ModelNotFoundException,
            Auth::guard('tenant-api')->user(),
        ));
    }
}
