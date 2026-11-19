<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\BillingNoticeSettingsRequest;
use Modules\Subscription\App\Http\Requests\BillingNoticeVerifyRequest;

final class BillingNoticeSettingsController extends BillingController
{
    public function __construct(private readonly BillingNoticeSettingsServiceInterface $settings)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:subscriptions.show');
        $this->middleware('tenantPermission:subscriptions.manage')->only('update');
    }

    public function show(): JsonResponse
    {
        return $this->execute(fn () => $this->settings->settings($this->tenantId(), (int) Auth::guard('tenant-api')->id()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(BillingNoticeSettingsRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->settings->update(
            $this->tenantId(),
            (int) Auth::guard('tenant-api')->id(),
            BillingNoticeMode::from((int) $request->validated('mode')),
            array_map('intval', $request->validated('delegate_ids')),
        ))->header('Cache-Control', 'private, no-store');
    }

    public function challenge(): JsonResponse
    {
        return $this->execute(fn () => $this->settings->challenge($this->tenantId(), (int) Auth::guard('tenant-api')->id()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function verify(BillingNoticeVerifyRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->settings->verify($this->tenantId(), (int) Auth::guard('tenant-api')->id(), $request->validated('code')))
            ->header('Cache-Control', 'private, no-store');
    }

    private function tenantId(): int
    {
        return app(TenantContextInterface::class)->id() ?? throw new ModelNotFoundException;
    }
}
