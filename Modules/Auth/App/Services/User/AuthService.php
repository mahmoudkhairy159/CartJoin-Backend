<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\PhoneNormalizer;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;
use Modules\User\App\resources\Api\User\UserResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService implements AuthServiceInterface
{
    private string $guard = 'user-api';

    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    /** @throws Exception */
    public function login(array $credentials): array
    {
        $identity          = (string) ($credentials['identity'] ?? '');
        $normalizedPhone   = PhoneNormalizer::normalizePhone($identity);
        $phoneLoginEnabled = (bool) config('user_auth.user.phone_login_enabled', true);
        $dualLoginEnabled  = (bool) config('user_auth.user.dual_login_enabled', true);

        $lookupIdentity = $normalizedPhone ?? $identity;
        $user           = $this->userRepository->findByIdentity($lookupIdentity);

        if ($user) {
            $this->validateUserForLogin($user);
            $user->load('tenant');
        }

        if (! $user) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        $authCredentials = ['password' => $credentials['password']];

        if ($phoneLoginEnabled && $normalizedPhone !== null) {
            $authCredentials['phone'] = $normalizedPhone;
        } else {
            $authCredentials['email'] = $user->email;
        }

        if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($user);
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        $this->userRepository->resetLoginAttempts($user->id);
        $user->last_login_at = now();
        $user->save();

        $this->validateUserStatus($user);

        return [
            'success' => true,
            'data'    => [
                'user'                => new UserResource($user),
                'token'               => $jwtToken,
                'expires_in_minutes'  => Auth::factory()->getTTL(),
                'verification_needed' => false,
            ],
            'message' => __('auth::app.user.login.success'),
            'status'  => 200,
        ];
    }

    public function getAuthenticatedUser(): User
    {
        return Auth::guard($this->guard)->user();
    }

    public function logout(): void
    {
        auth()->guard($this->guard)->logout();
    }

    public function refreshToken(): array
    {
        return [
            'token'              => Auth::refresh(),
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []): array
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->userFromToken($providerToken);

            $user = $this->userRepository->where('email', $socialUser->getEmail())->first();

            if (! $user) {
                $user = $this->userRepository->createOne([
                    'name'              => $socialUser->getName() ?? $socialUser->getNickname(),
                    'email'             => $socialUser->getEmail(),
                    'email_verified_at' => now(),
                    'password'          => Str::random(16),
                    'avatar'            => $socialUser->getAvatar(),
                    'is_active'         => 1,
                ]);
            }

            $user->authProviders()->updateOrCreate(
                ['provider' => $provider, 'provider_id' => $socialUser->getId()],
                [
                    'provider_email'  => $socialUser->getEmail(),
                    'provider_token'  => $socialUser->token,
                    'provider_avatar' => $socialUser->getAvatar(),
                ]
            );

            $jwtToken = JWTAuth::fromUser($user);

            return [
                'success' => true,
                'data'    => [
                    'user'               => new UserResource($user),
                    'token'              => $jwtToken,
                    'expires_in_minutes' => Auth::factory()->getTTL(),
                ],
                'message' => __('auth::app.user.login.success'),
                'status'  => 200,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'data'    => [],
                'message' => __('auth::app.user.social.invalid_token'),
                'status'  => 422,
            ];
        }
    }

    public function setFcmToken(array $data): mixed
    {
        return $this->userRepository->setFcmToken($data);
    }

    public function getTestToken(): array
    {
        $user  = $this->userRepository->first();
        $token = auth($this->guard)->fromUser($user);

        return [
            'token' => $token,
            'user'  => new UserResource($user),
        ];
    }

    public function deleteAccount(int $id): bool
    {
        $user = $this->userRepository->find($id);

        if (! $user) {
            return false;
        }

        $user->update(['deleted_by_user_at' => now()]);
        auth()->guard($this->guard)->logout();

        return true;
    }

    /** @throws Exception */
    private function validateUserForLogin(User $user): void
    {
        if ($user->blocked) {
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if ($user->deleted_by_user_at) {
            throw new Exception(__('auth::app.user.account.deleted-message'), 400);
        }
    }

    private function handleFailedLogin(?User $user): void
    {
        if ($user) {
            $user->increment('login_attempts');
            $user->last_failed_login_at = now();
            $user->save();
        }
    }

    /** @throws Exception */
    private function validateUserStatus(User $user): void
    {
        if ($user->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if (! $user->is_active && $user->phone_verified_at) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_inactive'), 403);
        }
    }
}
