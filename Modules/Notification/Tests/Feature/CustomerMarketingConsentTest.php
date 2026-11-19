<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerMarketingConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    public function test_central_customer_consent_is_independent_per_store_purpose_and_channel(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $first->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $this->scope($second);
        $service = app(CustomerMarketingConsentInterface::class);
        self::assertSame([false, false, false, false, false, false], array_column($service->preferences($customer->id)['preferences'], 'granted'));
        $service->set($customer->id, 'cart_recovery', 'email', true);
        self::assertTrue($service->allows($second->id, $customer->id, 'cart_recovery', 'email'));
        self::assertFalse($service->allows($second->id, $customer->id, 'offers', 'email'));
        self::assertFalse($service->allows($second->id, $customer->id, 'cart_recovery', 'sms'));
        self::assertFalse($service->allows($first->id, $customer->id, 'cart_recovery', 'email'));
        $this->scope($first);
        self::assertSame([false, false, false, false, false, false], array_column($service->preferences($customer->id)['preferences'], 'granted'));
        self::assertSame((int) $first->id, (int) $customer->fresh()->tenant_id);
    }

    public function test_revocation_is_immediate_and_repeated_identical_writes_are_idempotent(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $this->scope($tenant);
        $service = app(CustomerMarketingConsentInterface::class);
        $service->set($customer->id, 'offers', 'sms', true);
        $service->set($customer->id, 'offers', 'sms', true);
        $service->set($customer->id, 'offers', 'sms', false);
        self::assertFalse($service->allows($tenant->id, $customer->id, 'offers', 'sms'));
        self::assertSame(1, DB::table('customer_marketing_consents')->count());
        self::assertSame(2, DB::table('customer_marketing_consent_events')->count());
    }

    public function test_customer_endpoint_enforces_auth_validation_and_resolved_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $this->scope($tenant);
        $this->getJson('/api/user/v1/marketing-consents')->assertUnauthorized();
        $this->actingAs($customer, 'user-api');
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson('/api/user/v1/marketing-consents')->assertOk()->assertJsonPath('data.preferences.0.granted', false);
        $payload = ['purpose' => 'offers', 'channel' => 'email', 'granted' => true, 'notice_version' => CustomerMarketingConsentService::NOTICE_VERSION];
        $this->putJson('/api/user/v1/marketing-consents', $payload + ['tenant_id' => 999])->assertUnprocessable();
        $this->putJson('/api/user/v1/marketing-consents', $payload + ['user_id' => 999])->assertUnprocessable();
        $this->putJson('/api/user/v1/marketing-consents', ['purpose' => 'transactional'] + $payload)->assertUnprocessable();
        $this->putJson('/api/user/v1/marketing-consents', ['notice_version' => 'stale'] + $payload)->assertUnprocessable();
        $this->putJson('/api/user/v1/marketing-consents', $payload)->assertOk()->assertJsonPath('data.preferences.0.granted', true);
    }

    public function test_a_different_customer_cannot_read_or_change_another_customers_choices(): void
    {
        $tenant = Tenant::factory()->create();
        $first = User::factory()->create(['tenant_id' => $tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $second = User::factory()->create(['tenant_id' => $tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $this->scope($tenant);
        app(CustomerMarketingConsentInterface::class)->set($first->id, 'offers', 'email', true);
        $this->actingAs($second, 'user-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson('/api/user/v1/marketing-consents')->assertOk()->assertJsonPath('data.preferences.0.granted', false);
        $this->putJson('/api/user/v1/marketing-consents', ['purpose' => 'offers', 'channel' => 'email', 'granted' => false, 'notice_version' => CustomerMarketingConsentService::NOTICE_VERSION])->assertOk();
        $this->scope($tenant);
        self::assertTrue(app(CustomerMarketingConsentInterface::class)->allows($tenant->id, $first->id, 'offers', 'email'));
    }

    public function test_send_time_consent_rejects_ineligible_accounts_and_old_notice_versions(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0]);
        $this->scope($tenant);
        $service = app(CustomerMarketingConsentInterface::class);
        $service->set($customer->id, 'offers', 'email', true);
        DB::table('users')->where('id', $customer->id)->update(['blocked' => 1]);
        self::assertFalse($service->allows($tenant->id, $customer->id, 'offers', 'email'));
        DB::table('users')->where('id', $customer->id)->update(['blocked' => 0, 'deleted_by_user_at' => now()]);
        self::assertFalse($service->allows($tenant->id, $customer->id, 'offers', 'email'));
        DB::table('users')->where('id', $customer->id)->update(['deleted_by_user_at' => null]);
        DB::table('customer_marketing_consents')->update(['notice_version' => 'old']);
        self::assertFalse($service->allows($tenant->id, $customer->id, 'offers', 'email'));
        self::assertFalse($service->preferences($customer->id)['preferences'][0]['granted']);
        app(TenantContextInterface::class)->end();
        self::assertFalse($service->allows($tenant->id, $customer->id, 'offers', 'email'));
    }

    private function scope(Tenant $tenant): void
    {
        app(TenantContextInterface::class)->initialize($tenant, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS);
    }
}
