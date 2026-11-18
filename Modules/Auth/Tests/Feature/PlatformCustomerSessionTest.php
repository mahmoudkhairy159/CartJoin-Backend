<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class PlatformCustomerSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_login_returns_only_identity_without_enrolling_a_store(): void
    {
        config(['tenancy.enabled' => true]);
        $customer = User::factory()->create();
        $relationships = \Illuminate\Support\Facades\DB::table('tenant_customers')->where('user_id', $customer->id)->count();
        $login = $this->postJson('/api/platform/v1/customer/login', [
            'identity' => $customer->email,
            'password' => 'Sup3rSecret!1',
        ])->assertOk()->assertJsonPath('data.name', $customer->name)->assertJsonMissingPath('data.user');
        $this->app['auth']->forgetGuards();
        $this->withToken($login->json('data.token'))->getJson('/api/platform/v1/customer/session')
            ->assertOk()->assertJsonPath('data.name', $customer->name);
        $this->assertSame($relationships, \Illuminate\Support\Facades\DB::table('tenant_customers')->where('user_id', $customer->id)->count());
    }

    public function test_platform_rejects_invalid_credentials_and_anonymous_sessions(): void
    {
        $customer = User::factory()->create();
        $this->postJson('/api/platform/v1/customer/login', ['identity' => $customer->email, 'password' => 'incorrect'])
            ->assertUnauthorized()->assertJsonMissingPath('data.token');
        $this->getJson('/api/platform/v1/customer/session')->assertUnauthorized();
    }
}
