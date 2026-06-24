<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Traits\OtpTrait;

class VerificationController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected UserServiceInterface $userService
    ) {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard);
    }

    public function resend(Request $request): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.user.verification.disabled'), 404);
    }

    public function verify(Request $request): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.user.verification.disabled'), 404);
    }
}
