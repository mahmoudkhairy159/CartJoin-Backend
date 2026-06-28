<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\User\UserSocialLoginRequest;
use Modules\User\App\Models\User;
use Modules\User\App\resources\User\User\UserResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class SocialAuthController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected AuthServiceInterface $authService
    ) {}

    public function socialLogin(UserSocialLoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->socialLoginOrRegister(
                $request->input('provider'),
                $request->input('provider_token'),
                $request->only(['device_id', 'device_type', 'phone'])
            );

            return $this->successResponse([
                'user' => new UserResource($loginData['user']),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
            ], __('auth::app.user.login.success'), 200);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                422 => $this->errorResponse([], __('auth::app.user.social.invalid_token'), 422),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function redirect(string $provider): mixed
    {
        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider): JsonResponse
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();

            $user = User::where('email', $socialUser->getEmail())->first();

            if (! $user) {
                $user = User::create([
                    'name' => $socialUser->getName() ?? $socialUser->getNickname(),
                    'email' => $socialUser->getEmail(),
                    'verified_at' => now(),
                    'password' => Str::random(16),
                ]);
            }

            $user->authProviders()->updateOrCreate(
                ['provider' => $provider, 'provider_id' => $socialUser->getId()],
                [
                    'provider_email' => $socialUser->getEmail(),
                    'provider_token' => $socialUser->token,
                    'provider_avatar' => $socialUser->getAvatar(),
                ]
            );

            $token = JWTAuth::fromUser($user);

            return response()->json([
                'token' => $token,
                'expires_in_minutes' => auth()->factory()->getTTL(),
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => 'Social login failed.'], 401);
        }
    }
}
