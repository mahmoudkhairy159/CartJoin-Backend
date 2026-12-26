<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Contracts\CustomerSessionRepositoryInterface;
use Modules\User\App\Enums\CustomerSessionSurface;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class PlatformCustomerSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_login_returns_only_identity_without_enrolling_a_store(): void
    {
        config(['tenancy.enabled' => true]);
        $customer = User::factory()->create();
        $relationships = DB::table('tenant_customers')->where('user_id', $customer->id)->count();
        $login = $this->postJson('/api/platform/v1/customer/login', [
            'identity' => $customer->email,
            'password' => 'Sup3rSecret!1',
        ])->assertOk()->assertJsonPath('data.name', $customer->name)->assertJsonMissingPath('data.user');
        $this->app['auth']->forgetGuards();
        $this->withToken($login->json('data.token'))->getJson('/api/platform/v1/customer/session')
            ->assertOk()->assertJsonPath('data.name', $customer->name);
        $this->assertSame($relationships, DB::table('tenant_customers')->where('user_id', $customer->id)->count());
    }

    public function test_customer_session_paging_keeps_ownership_and_private_fields_on_both_surfaces(): void
    {
        $customer = User::factory()->create()->refresh();
        $other = User::factory()->create()->refresh();
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $sessions = app(CustomerSessionRepositoryInterface::class);
        for ($i = 0; $i < 20; $i++) {
            $sessions->start($customer, CustomerSessionSurface::Storefront, 60);
        }
        $sessions->start($other, CustomerSessionSurface::Platform, 60);
        $login = $this->postJson('/api/platform/v1/customer/login', [
            'identity' => $customer->email,
            'password' => 'Sup3rSecret!1',
        ])->assertOk();

        foreach (['/api/platform/v1/customer/sessions', '/api/user/v1/auth/sessions'] as $path) {
            $headers = ['Authorization' => 'Bearer '.$login->json('data.token')];
            if (str_starts_with($path, '/api/user/')) {
                $headers['X-Tenant-ID'] = (string) $tenant->id;
            }
            $this->app['auth']->forgetGuards();
            $this->getJson($path.'?page=2&per_page=1', $headers)
                ->assertOk()->assertJsonPath('data.pagination.total', 21)
                ->assertJsonPath('data.pagination.per_page', 20)
                ->assertJsonPath('data.pagination.current_page', 2)
                ->assertJsonCount(1, 'data.data')->assertJsonMissingPath('data.data.0.session_hash')
                ->assertJsonMissingPath('data.data.0.user_id')->assertJsonPath('data.data.0.current', false);
            $this->getJson($path.'?page[]=2', $headers)->assertUnprocessable()->assertJsonValidationErrors('page');
        }
    }

    public function test_platform_rejects_invalid_credentials_and_anonymous_sessions(): void
    {
        $customer = User::factory()->create();
        $this->postJson('/api/platform/v1/customer/login', ['identity' => $customer->email, 'password' => 'incorrect'])
            ->assertUnauthorized()->assertJsonMissingPath('data.token');
        $this->getJson('/api/platform/v1/customer/session')->assertUnauthorized();
    }
}
