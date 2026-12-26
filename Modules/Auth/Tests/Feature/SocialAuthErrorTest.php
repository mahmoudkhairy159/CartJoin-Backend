<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialIdentity;
use Mockery;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Http\Controllers\User\SocialAuthController;
use Modules\Auth\App\Http\Requests\User\UserSocialLoginRequest;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

final class SocialAuthErrorTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_social_sign_in_routes_stay_unavailable(): void
    {
        $this->withHeader('X-Tenant-ID', (string) Tenant::factory()->create()->id);
        Socialite::shouldReceive('driver')->never();
        $this->postJson('/api/user/v1/auth/social-login')->assertNotFound()
            ->assertJsonPath('message', __('auth::customer.social_unavailable'));
        foreach (['redirect', 'callback'] as $path) {
            $this->getJson('/api/user/v1/auth/social/google/'.$path)->assertNotFound()
                ->assertJsonPath('message', __('auth::customer.social_unavailable'));
        }
    }

    #[TestWith(['en', 'invalid_token'])]
    #[TestWith(['ar', 'invalid_token'])]
    #[TestWith(['en', 'email_required'])]
    #[TestWith(['ar', 'email_required'])]
    #[TestWith(['en', 'existing_account'])]
    #[TestWith(['ar', 'existing_account'])]
    public function test_social_sign_in_rejections_use_the_requested_language(string $locale, string $reason): void
    {
        app()->setLocale($locale);
        $tenant = Tenant::factory()->create();
        request()->headers->set('X-Tenant-ID', (string) $tenant->id);
        $driver = Mockery::mock();
        Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($driver);
        $driver->shouldReceive('stateless')->twice()->andReturnSelf();
        $provider = $driver->shouldReceive('userFromToken', 'user')->once();
        if ($reason === 'invalid_token') {
            $provider->andThrow(new RuntimeException('private-provider-detail'));
        } else {
            $email = null;
            if ($reason === 'existing_account') {
                $email = 'existing@example.test';
                User::factory()->create(['tenant_id' => $tenant->id, 'email' => $email, 'is_guest' => 0]);
            }
            $provider->andReturn((new SocialIdentity)->map(['id' => 'fixture', 'email' => $email]));
        }
        $key = 'auth::app.user.social.'.$reason;
        self::assertTrue(app('translator')->hasForLocale($key, $locale));
        $controller = app(SocialAuthController::class);
        foreach ([$controller->socialLogin($this->loginRequest()), $controller->callback('google')] as $response) {
            TestResponse::fromBaseResponse($response)->assertUnprocessable()
                ->assertJsonPath('statusCode', 422)->assertJsonPath('success', false)
                ->assertJsonPath('message', __($key))->assertDontSee('private-provider-detail');
        }
    }

    public function test_social_sign_in_does_not_trust_unexpected_errors_with_code_422(): void
    {
        $service = $this->mock(AuthServiceInterface::class);
        $service->shouldReceive('socialLoginOrRegister', 'socialCallbackLogin')->once()
            ->andThrow(new RuntimeException('private-provider-detail', 422));
        $controller = app(SocialAuthController::class);
        foreach ([$controller->socialLogin($this->loginRequest()), $controller->callback('google')] as $response) {
            TestResponse::fromBaseResponse($response)->assertUnprocessable()
                ->assertJsonPath('statusCode', 422)->assertJsonPath('success', false)
                ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))
                ->assertHeader('X-Error-Reference')->assertDontSee('private-provider-detail');
        }
    }

    private function loginRequest(): UserSocialLoginRequest
    {
        return new UserSocialLoginRequest(['provider' => 'google', 'provider_token' => 'fixture']);
    }
}
