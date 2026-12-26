<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\SubscriptionFinanceReviewInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\RefundReviewRequest;

final class SubscriptionFinanceController extends BillingController
{
    public function __construct(private readonly SubscriptionFinanceReviewInterface $finance)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware(['auth:admin-api', 'permission:subscriptions.finance']);
    }

    public function index(): JsonResponse
    {
        return $this->execute(fn () => $this->finance->queue())->header('Cache-Control', 'private, no-store');
    }

    public function submit(RefundReviewRequest $request, int $tenantId, int $invoiceId): JsonResponse
    {
        return $this->execute(fn () => $this->finance->requestRefundReview(
            $tenantId, $invoiceId, (int) Auth::guard('admin-api')->id(), $request->validated(),
        ), 201);
    }

    public function approve(int $tenantId, int $id): JsonResponse
    {
        return $this->execute(fn () => $this->finance->approveRefundReview($tenantId, $id, (int) Auth::guard('admin-api')->id()));
    }
}
