<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Platform;

use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\CompleteOwnerSetupRequest;
use Modules\Subscription\App\Http\Requests\OwnerSetupChallengeRequest;

final class MerchantOwnerSetupController extends BillingController
{
    public function __construct(private readonly MerchantOwnerSetupServiceInterface $service) {}

    public function challenge(OwnerSetupChallengeRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->service->challenge($request->validated('reference'), $request->validated('phone')), 202)
            ->header('Cache-Control', 'no-store');
    }

    public function complete(CompleteOwnerSetupRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->execute(fn () => $this->service->complete($data['reference'], $data['phone'], $data['challenge_id'], $data['code'], $data['password']))
            ->header('Cache-Control', 'no-store');
    }
}
