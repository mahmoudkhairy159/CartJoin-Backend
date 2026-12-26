<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers\Platform;

use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Contracts\ApplicationCorrectionInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Http\Controllers\BillingController;
use Modules\Subscription\App\Http\Requests\ApplicationStatusRequest;
use Modules\Subscription\App\Http\Requests\PublicApplicationRequest;
use Modules\Subscription\App\Http\Requests\ApplicationCorrectionRequest;

final class ApplicationController extends BillingController
{
    public function __construct(private readonly MerchantOnboardingServiceInterface $service) {}

    public function status(ApplicationStatusRequest $request): JsonResponse
    {
        return $this->execute(fn () => ['status' => $this->service->lookupStatus(
            $request->validated('reference'), $request->validated('phone'),
        )])->header('Cache-Control', 'no-store');
    }

    public function correctionChallenge(ApplicationStatusRequest $request, ApplicationCorrectionInterface $corrections): JsonResponse
    {
        return $this->execute(fn () => $corrections->challenge($request->validated('reference'), $request->validated('phone')))
            ->header('Cache-Control', 'no-store');
    }

    public function resubmit(ApplicationCorrectionRequest $request, ApplicationCorrectionInterface $corrections): JsonResponse
    {
        return $this->execute(fn () => $corrections->resubmit($request->validated()))->header('Cache-Control', 'no-store');
    }

    public function submit(PublicApplicationRequest $request): JsonResponse
    {
        return $this->execute(function () use ($request) {
            $application = $this->service->submit($request->validated());

            return ['reference' => $application->reference, 'status' => $application->status->value, 'message' => __('subscription::app.application-received')];
        }, 201);
    }
}
