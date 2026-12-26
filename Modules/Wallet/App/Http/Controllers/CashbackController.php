<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\App\Contracts\WalletCashbackInterface;
use Modules\Wallet\App\Http\Requests\Tenant\CashbackPolicyRequest;
use Modules\Wallet\App\Http\Requests\User\CashbackActivityRequest;

final class CashbackController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly WalletCashbackInterface $cashback, private readonly TenantContextInterface $context) {}

    public function policy(CashbackPolicyRequest $request): JsonResponse
    {
        return $this->successResponse($this->cashback->policy($this->tenantId(), $request->integer('currency_id')), __('wallet::app.cashback-policy'));
    }

    public function configure(CashbackPolicyRequest $request): JsonResponse
    {
        $policy = $this->cashback->configure($this->tenantId(), $request->integer('currency_id'), $request->integer('basis_points'),
            (int) $request->user('tenant-api')->getKey());

        return $this->successResponse($policy, __('wallet::app.cashback-policy'));
    }

    public function activity(CashbackActivityRequest $request): JsonResponse
    {
        $activity = $this->cashback->activity($this->tenantId(), (int) $request->user('user-api')->getKey(), (int) $request->validated('page', 1));

        return $this->successResponse($activity, __('wallet::app.cashback-activity'));
    }

    private function tenantId(): int
    {
        return $this->context->id() ?? throw new TenantContextMissing(self::class);
    }
}
