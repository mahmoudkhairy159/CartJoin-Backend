<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;

final class BillingNoticeController extends BillingController
{
    public function __construct(private readonly BillingNoticeServiceInterface $notices)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:subscriptions.show')->only('index');
        $this->middleware('permission:subscriptions.manage')->only('retry');
    }

    public function index(int $tenantId): JsonResponse
    {
        return $this->execute(fn () => $this->notices->history($tenantId))->header('Cache-Control', 'private, no-store');
    }

    public function retry(int $tenantId, int $noticeId): JsonResponse
    {
        return $this->execute(fn () => $this->notices->retry($tenantId, $noticeId), 202)->header('Cache-Control', 'private, no-store');
    }
}
