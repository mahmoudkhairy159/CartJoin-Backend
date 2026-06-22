<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\UserSocialLoginRequest;
use Modules\User\App\Models\User;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class SocialAuthController extends Controller
{
    use ApiResponseTrait;

    protected $userService;

    public function __construct(UserServiceInterface $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Social login/register endpoint
     *
     * @param  Request  $request  (expects 'provider' and 'provider_token')
     */
    public function socialLogin(UserSocialLoginRequest $request)
    {
        $provider = $request->input('provider');
        $providerToken = $request->input('provider_token');
        $deviceData = $request->only(['device_id', 'device_type', 'phone']); // optional
        $result = $this->userService->socialLoginOrRegister($provider, $providerToken, $deviceData);
        if ($result['success']) {
            return $this->successResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        } else {
            return $this->errorResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        }
    }

    /**
     * Redirect to provider for browser-based OAuth
     */
    public function redirect($provider)
    {
        return Socialite::driver($provider)->redirect();
    }

    /**
     * Handle provider callback for browser-based OAuth
     */
    public function callback($provider)
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();
            // Find or create user
            $user = User::where('email', $socialUser->getEmail())->first();
            if (! $user) {
                $user = User::create([
                    'name' => $socialUser->getName() ?? $socialUser->getNickname(),
                    'email' => $socialUser->getEmail(),
                    'email_verified_at' => now(),
                    'password' => Str::random(16),
                    'avatar' => $socialUser->getAvatar(),
                ]);
            }
            // Link provider (if not already linked)
            $user->authProviders()->updateOrCreate(
                [
                    'provider' => $provider,
                    'provider_id' => $socialUser->getId(),
                ],
                [
                    'provider_email' => $socialUser->getEmail(),
                    'provider_token' => $socialUser->token,
                    'provider_avatar' => $socialUser->getAvatar(),
                ]
            );
            Auth::login($user);
            // Return JWT token and user info for SPA/mobile
            $jwtToken = app(JWTSubject::class) ? JWTAuth::fromUser($user) : null;

            return response()->json([
                'token' => $jwtToken,
                'user' => $user,
                'expires_in_minutes' => Auth::factory()->getTTL(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Social login failed.'], 401);
        }
    }
}
