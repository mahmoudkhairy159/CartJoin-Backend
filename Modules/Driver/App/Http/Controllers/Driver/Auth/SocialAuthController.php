<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Auth\DriverSocialLoginRequest;
use Modules\Driver\App\Models\Driver;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class SocialAuthController extends Controller
{
    use ApiResponseTrait;

    protected $driverService;

    public function __construct(DriverServiceInterface $driverService)
    {
        $this->driverService = $driverService;
    }

    /**
     * Social login/register endpoint
     *
     * @param  Request  $request  (expects 'provider' and 'provider_token')
     */
    public function socialLogin(DriverSocialLoginRequest $request)
    {
        $provider = $request->input('provider');
        $providerToken = $request->input('provider_token');
        $deviceData = $request->only(['device_id', 'device_type', 'phone']); // optional
        $result = $this->driverService->socialLoginOrRegister($provider, $providerToken, $deviceData);

        return $this->respondFromServiceResult($result);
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
            $socialDriver = Socialite::driver($provider)->stateless()->driver();
            // Find or create driver
            $driver = Driver::where('email', $socialDriver->getEmail())->first();
            if (! $driver) {
                $driver = Driver::create([
                    'name' => $socialDriver->getName() ?? $socialDriver->getNickname(),
                    'email' => $socialDriver->getEmail(),
                    'email_verified_at' => now(),
                    'password' => Str::random(16),
                    'avatar' => $socialDriver->getAvatar(),
                ]);
            }
            // Link provider (if not already linked)
            $driver->authProviders()->updateOrCreate(
                [
                    'provider' => $provider,
                    'provider_id' => $socialDriver->getId(),
                ],
                [
                    'provider_email' => $socialDriver->getEmail(),
                    'provider_token' => $socialDriver->token,
                    'provider_avatar' => $socialDriver->getAvatar(),
                ]
            );
            Auth::login($driver);
            // Return JWT token and driver info for SPA/mobile
            $jwtToken = app(JWTSubject::class) ? JWTAuth::fromUser($driver) : null;

            return response()->json([
                'token' => $jwtToken,
                'driver' => $driver,
                'expires_in_minutes' => Auth::factory()->getTTL(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => __('driver::app.auth.social.login_failed')], 401);
        }
    }

    private function respondFromServiceResult(array $result)
    {
        if ($result['success']) {
            return $this->successResponse($result['data'], $result['message'], $result['status']);
        }

        return $this->errorResponse($result['data'], $result['message'], $result['status']);
    }
}
