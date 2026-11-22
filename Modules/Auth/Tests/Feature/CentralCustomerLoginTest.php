<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CentralCustomerLoginTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $first;

    private Tenant $second;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        $this->first = Tenant::factory()->create();
        $this->second = Tenant::factory()->create();
        $this->customer = User::factory()->create([
            'tenant_id' => $this->first->id, 'phone' => '201012345678',
            'password' => 'GlobalCustomer@123', 'is_active' => 1, 'blocked' => 0,
        ]);
    }

    public function test_same_phone_and_password_work_at_both_stores_without_registration(): void
    {
        $this->login($this->first)->assertOk()->assertJsonPath('data.user.id', $this->customer->id);
        $this->login($this->second)->assertOk()->assertJsonPath('data.user.id', $this->customer->id);
        self::assertSame(1, DB::table('users')->where('is_guest', 0)->count());
        self::assertSame($this->first->id, $this->customer->fresh()->tenant_id);
        self::assertSame(2, DB::table('tenant_customers')->where('user_id', $this->customer->id)->count());
    }

    public function test_repeated_signins_do_not_duplicate_membership_or_change_origin(): void
    {
        $this->login($this->second)->assertOk();
        $this->login($this->second)->assertOk();
        self::assertSame(1, DB::table('tenant_customers')->where('tenant_id', $this->second->id)->where('user_id', $this->customer->id)->count());
        self::assertSame($this->first->id, $this->customer->fresh()->tenant_id);
    }

    public function test_global_identity_token_uses_request_store_not_signup_store(): void
    {
        $token = $this->login($this->first)->assertOk()->json('data.token');
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $this->second->id])
            ->assertOk()->assertJsonPath('data.id', $this->customer->id)->assertJsonPath('data.tenant_id', $this->first->id);
        self::assertDatabaseHas('tenant_customers', ['tenant_id' => $this->second->id, 'user_id' => $this->customer->id]);
    }

    public function test_missing_store_context_does_not_fall_back_to_signup_origin(): void
    {
        $token = $this->login($this->first)->assertOk()->json('data.token');
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token])->assertNotFound();
    }

    public function test_existing_global_account_with_null_origin_can_login_at_a_shop(): void
    {
        $account = User::factory()->create(['tenant_id' => null, 'phone' => '201012345679', 'password' => 'GlobalCustomer@123']);
        Auth::forgetGuards();
        $this->postJson('/api/user/v1/auth/login', ['identity' => $account->phone, 'password' => 'GlobalCustomer@123'], ['X-Tenant-ID' => $this->second->id])
            ->assertOk()->assertJsonPath('data.user.id', $account->id);
        self::assertNull($account->fresh()->tenant_id);
    }

    public function test_local_block_denies_only_that_store_and_does_not_revoke_global_identity(): void
    {
        $this->login($this->second)->assertOk();
        $version = $this->customer->fresh()->token_version;
        DB::table('tenant_customers')->where('tenant_id', $this->second->id)->where('user_id', $this->customer->id)->update(['blocked' => 1]);
        $this->login($this->second)->assertNotFound();
        $this->login($this->first)->assertOk();
        self::assertSame($version, $this->customer->fresh()->token_version);
    }

    public function test_local_block_is_checked_on_existing_token_requests(): void
    {
        $token = $this->login($this->second)->assertOk()->json('data.token');
        DB::table('tenant_customers')->where('tenant_id', $this->second->id)->where('user_id', $this->customer->id)->update(['is_active' => 0]);
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $this->second->id])->assertNotFound();
    }

    public function test_failed_password_does_not_create_a_relationship(): void
    {
        $this->login($this->second, 'WrongPassword@123')->assertUnauthorized();
        self::assertDatabaseMissing('tenant_customers', ['tenant_id' => $this->second->id, 'user_id' => $this->customer->id]);
    }

    public function test_global_block_denies_both_store_logins(): void
    {
        $this->customer->update(['blocked' => 1]);
        $this->login($this->first)->assertStatus(400);
        $this->login($this->second)->assertStatus(400);
    }

    public function test_customer_addresses_are_created_in_active_store_and_not_visible_elsewhere(): void
    {
        $token = $this->login($this->second)->assertOk()->json('data.token');
        Auth::forgetGuards();
        $response = $this->postJson('/api/user/v1/me/addresses', ['address' => 'Second store address', 'type' => 1], ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $this->second->id]);
        $response->assertCreated();
        $addressId = $response->json('data.id');
        self::assertDatabaseHas('user_addresses', ['id' => $addressId, 'tenant_id' => $this->second->id, 'user_id' => $this->customer->id]);
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/addresses/'.$addressId, ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $this->first->id])->assertNotFound();
    }

    public function test_email_identity_is_global_and_case_insensitive(): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/user/v1/auth/login', ['identity' => strtoupper($this->customer->email), 'password' => 'GlobalCustomer@123'], ['X-Tenant-ID' => $this->second->id])->assertOk()->assertJsonPath('data.user.id', $this->customer->id);
    }

    public function test_host_and_header_tenant_conflict_is_rejected(): void
    {
        Auth::forgetGuards();
        $this->postJson('http://'.$this->first->code.'.example.test/api/user/v1/auth/login', ['identity' => $this->customer->phone, 'password' => 'GlobalCustomer@123'], ['X-Tenant-ID' => $this->second->id])->assertUnauthorized();
    }

    public function test_api_ingress_label_does_not_pin_every_customer_to_one_tenant(): void
    {
        config(['tenancy.central_http_hosts' => [...config('tenancy.central_http_hosts'), 'app-cart-join.example.test']]);
        Auth::forgetGuards();
        $this->postJson('http://app-cart-join.example.test/api/user/v1/auth/login', ['identity' => $this->customer->phone, 'password' => 'GlobalCustomer@123'], ['X-Tenant-ID' => $this->second->id])->assertOk();
    }

    private function login(Tenant $tenant, string $password = 'GlobalCustomer@123'): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/user/v1/auth/login', ['identity' => '+201012345678', 'password' => $password], ['X-Tenant-ID' => $tenant->id]);
    }
}
