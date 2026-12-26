<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class PlatformMerchantProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '+201099880901';

    protected function setUp(): void
    {
        parent::setUp();
        config(['notification.test_sms_enabled' => true, 'subscription.test_adapter_enabled' => true]);
    }

    public function test_refused_launch_leaves_the_workspace_staged_and_no_launch_audit(): void
    {
        $service = app(MerchantOnboardingServiceInterface::class);
        $result = $service->provisionFromPlatform($this->payload($this->plan()->id), $this->platformAdmin()->id, (string) Str::uuid());
        $tenant = $result['tenant'];
        $owner = TenantAdmin::query()->where('tenant_id', $tenant->id)->where('is_owner', 1)->sole();
        $owner->forceFill(['phone_verified_at' => now(), 'last_login_at' => now()])->save();
        DB::table('tenant_settings')->where('tenant_id', $tenant->id)->update(['currency_id' => 1, 'shipping_origin_country_id' => 1]);
        PaymentGateway::factory()->cod()->create(['tenant_id' => $tenant->id]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'status' => 2, 'published_at' => now()]);
        $product->variants()->update(['price' => '10.00', 'is_active' => 1]);
        self::assertTrue($service->readiness($tenant->id)['can_launch']);
        $veto = true;
        Tenant::updating(static function (Tenant $store) use (&$veto): bool {
            return ! $veto || ! $store->isDirty('launched_at');
        });
        try {
            $service->launch($tenant->id, $owner);
            self::fail('Launch must persist the timestamp before recording success.');
        } catch (\RuntimeException $error) {
            self::assertSame('Tenant write was rejected.', $error->getMessage());
        }
        self::assertTrue($tenant->fresh()->awaitsLaunch());
        $this->assertDatabaseMissing('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'merchant.storefront_launched']);
        $veto = false;
        $service->launch($tenant->id, $owner);
        $service->launch($tenant->id, $owner);
        self::assertNotNull($tenant->fresh()->launched_at);
        self::assertSame(1, DB::table('audit_logs')->where('tenant_id', $tenant->id)->where('event', 'merchant.storefront_launched')->count());
    }

    public function test_direct_provisioning_creates_one_staged_store_and_delivers_verified_setup_in_the_sandbox(): void
    {
        $plan = $this->plan();
        $request = $this->payload((int) $plan->id);
        $headers = [...$this->bearerFor($this->platformAdmin()), 'Idempotency-Key' => (string) Str::uuid()];

        $response = $this->postJson('/api/admin/v1/tenants', $request, $headers)
            ->assertCreated()->assertJsonPath('data.launch_required', true)->assertJsonPath('data.launched_at', null)
            ->assertJsonPath('data.onboarding.steps.package', true)->assertJsonPath('data.onboarding.steps.owner_access', false)
            ->assertJsonPath('data.onboarding.can_launch', false)->assertJsonMissingPath('data.password');
        $tenantId = (int) $response->json('data.id');
        $reference = $response->json('data.owner_setup_reference');
        $this->assertDatabaseHas('tenant_admins', ['tenant_id' => $tenantId, 'phone' => '201099880901', 'is_owner' => 1, 'is_active' => 1, 'phone_verified_at' => null]);
        $this->assertDatabaseHas('tenant_roles', ['tenant_id' => $tenantId, 'permission_type' => TenantRolePermissionType::ALL->value]);
        $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $tenantId, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::TRIALING->value]);
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $tenantId, 'vendor_marketplace_enabled' => 0]);
        $application = MerchantApplication::query()->where('reference', $reference)->sole();
        self::assertSame(MerchantApplication::SOURCE_PLATFORM_PROVISIONING, $application->source);
        $this->assertDatabaseMissing('merchant_application_lifecycle_events', ['application_id' => $application->id]);

        $this->postJson('/api/admin/v1/tenants', $request, $headers)->assertCreated()
            ->assertJsonPath('data.id', $tenantId)->assertJsonPath('data.owner_setup_reference', $reference);
        $this->postJson('/api/admin/v1/tenants', [...$request, 'owner' => [...$request['owner'], 'name' => 'Different Owner']], $headers)
            ->assertConflict()->assertJsonPath('errors.code', 'provisioning_key_reused');
        self::assertSame(1, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->count());

        $setup = ['reference' => $reference, 'phone' => self::OWNER_PHONE];
        $challenge = $this->postJson('/api/platform/v1/merchant-applications/owner-setup/challenge', $setup)
            ->assertAccepted()->json('data.challenge_id');
        $outbox = app(SmsTransportInterface::class)->readTestMessage(self::OWNER_PHONE);
        self::assertTrue($outbox['is_test'] ?? false);
        self::assertSame(1, preg_match('/\b(\d{6})\b/', $outbox['message'], $code));

        $password = 'LocalOwner!902';
        $this->postJson('/api/platform/v1/merchant-applications/owner-setup/complete', [
            ...$setup, 'challenge_id' => $challenge, 'code' => $code[1], 'password' => $password, 'password_confirmation' => $password,
        ])->assertOk()->assertJsonPath('data.tenant_id', $tenantId)->assertJsonPath('data.tenant_code', $response->json('data.code'));
        $this->postJson('/api/tenant/v1/auth/login', ['identity' => self::OWNER_PHONE, 'password' => $password], ['X-Tenant-ID' => (string) $tenantId])->assertOk();
    }

    public function test_partial_or_unauthorized_bundles_create_no_store_and_legacy_create_still_works(): void
    {
        $plan = $this->plan();
        $payload = $this->payload((int) $plan->id);
        $privileged = $this->bearerFor($this->platformAdmin());
        $headers = [...$privileged, 'Idempotency-Key' => (string) Str::uuid()];

        $incomplete = $payload;
        unset($incomplete['owner']);
        $this->postJson('/api/admin/v1/tenants', $incomplete, $headers)->assertUnprocessable();
        $this->postJson('/api/admin/v1/tenants', $payload, $privileged)->assertUnprocessable();

        $limited = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['tenants.create']]);
        $limitedHeaders = $this->bearerFor(Admin::factory()->create(['role_id' => $limited->id]));
        $this->postJson('/api/admin/v1/tenants', $payload, [...$limitedHeaders, 'Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $legacy = $payload;
        unset($legacy['owner'], $legacy['plan_id'], $legacy['commerce_mode']);
        $tenant = $this->postJson('/api/admin/v1/tenants', $legacy, $limitedHeaders)->assertCreated()->assertJsonMissingPath('data.owner_setup_reference');
        $this->assertDatabaseMissing('tenant_subscriptions', ['tenant_id' => $tenant->json('data.id')]);
        $this->assertDatabaseMissing('tenant_admins', ['tenant_id' => $tenant->json('data.id')]);
    }

    public function test_incompatible_plan_rolls_back_provisioning(): void
    {
        $plan = $this->plan();
        $headers = [...$this->bearerFor($this->platformAdmin()), 'Idempotency-Key' => (string) Str::uuid()];
        $this->postJson('/api/admin/v1/tenants', [...$this->payload((int) $plan->id), 'commerce_mode' => 2], $headers)
            ->assertUnprocessable();

        $this->assertDatabaseMissing('tenants', ['code' => 'isolated-direct-store']);
        $this->assertDatabaseMissing('merchant_applications', ['source' => MerchantApplication::SOURCE_PLATFORM_PROVISIONING]);
        $this->assertDatabaseMissing('tenant_admins', ['phone' => '201099880901']);
    }

    public function test_assisted_application_approval_uses_the_same_staged_provisioning(): void
    {
        $plan = $this->plan();
        $reference = $this->postJson('/api/platform/v1/merchant-applications', [
            'business_name' => 'Assisted store', 'owner_name' => 'Assisted owner', 'phone' => self::OWNER_PHONE,
            'requested_mode' => 1, 'plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.reference');
        $application = MerchantApplication::query()->where('reference', $reference)->sole();
        $headers = $this->bearerFor($this->platformAdmin());
        $tenantId = $this->postJson('/api/admin/v1/merchant-applications/'.$application->id.'/approve', [
            'plan_id' => $plan->id, 'review_notes' => 'Verified assisted application in the local sandbox.',
        ], $headers)->assertOk()->assertJsonPath('data.status', 5)->json('data.tenant_id');

        $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $tenantId, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::TRIALING->value]);
        $this->assertDatabaseHas('merchant_owner_setups', ['tenant_id' => $tenantId, 'application_id' => $application->id]);
        $this->assertDatabaseHas('merchant_application_lifecycle_events', ['tenant_id' => $tenantId, 'application_id' => $application->id]);
    }

    private function bearerFor(Admin $admin): array
    {
        $token = Auth::guard('admin-api')->login($admin->fresh());
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    private function platformAdmin(): Admin
    {
        return Admin::factory()->create(['role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id]);
    }

    private function plan(): SubscriptionPlan
    {
        return app(SubscriptionServiceInterface::class)->createPlan([
            'slug' => 'direct-test', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00',
            'trial_days' => 14, 'grace_days' => 7, 'max_staff' => 3, 'marketplace_enabled' => 0, 'is_published' => 1,
            'is_active' => 1, 'is_test' => 1, 'en' => ['name' => 'Sandbox plan'], 'ar' => ['name' => 'باقة تجريبية'],
        ]);
    }

    private function payload(int $planId): array
    {
        return ['code' => 'isolated-direct-store', 'type' => 1, 'is_active' => 1, 'phone' => '+201099880902',
            'en' => ['name' => 'Isolated direct store'], 'ar' => ['name' => 'متجر تجريبي'],
            'owner' => ['name' => 'Initial owner', 'phone' => self::OWNER_PHONE], 'plan_id' => $planId, 'commerce_mode' => 1];
    }
}
