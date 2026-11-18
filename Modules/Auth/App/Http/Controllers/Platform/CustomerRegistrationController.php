<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\Auth\App\Http\Requests\Platform\GlobalCustomerRecoveryRequest;
use Modules\Auth\App\Http\Requests\Platform\GlobalCustomerResetRequest;
use Modules\Auth\App\Http\Requests\Platform\RegisterCustomerRequest;
use Modules\Auth\App\Http\Requests\Platform\RequestCustomerRegistrationChallengeRequest;

final class CustomerRegistrationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CustomerRegistrationServiceInterface $registration,
        private readonly GlobalCustomerRecoveryServiceInterface $recovery,
    ) {}

    public function challenge(RequestCustomerRegistrationChallengeRequest $request): JsonResponse
    {
        return $this->successResponse($this->registration->requestChallenge($request->validated('phone'), $request->ip(), app()->getLocale()), '', 202)
            ->header('Cache-Control', 'no-store');
    }

    public function register(RegisterCustomerRequest $request): JsonResponse
    {
        $session = $this->registration->register($request->validated());

        return $this->successResponse([
            'name' => $session['user']->name, 'token' => $session['token'], 'expires_in_minutes' => $session['expires_in_minutes'],
        ], '', 201)->header('Cache-Control', 'no-store');
    }

    public function forgotPassword(GlobalCustomerRecoveryRequest $request): JsonResponse
    {
        $this->recovery->requestRecovery($request->validated('identity'), $request->ip(), app()->getLocale());

        return $this->messageResponse(__('auth::customer.recovery_requested'))->header('Cache-Control', 'no-store');
    }

    public function resetPassword(GlobalCustomerResetRequest $request): JsonResponse
    {
        $this->recovery->reset($request->validated());

        return $this->messageResponse(__('auth::customer.password_reset'))->header('Cache-Control', 'no-store');
    }
}
