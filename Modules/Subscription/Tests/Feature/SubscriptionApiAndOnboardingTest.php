<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class SubscriptionApiAndOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'subscription.test_adapter_enabled' => true]);
    }

    private function plan(array $extra = []): SubscriptionPlan
    {
        return app(SubscriptionServiceInterface::class)->createPlan(array_replace(['slug' => 'test-'.Str::lower(Str::random(8)), 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 14, 'grace_days' => 7,
            'max_products' => 100, 'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1, 'is_published' => 1, 'is_active' => 1, 'is_test' => 1, 'en' => ['name' => 'Test plan'], 'ar' => ['name' => 'باقة اختبار']], $extra));
    }

    private function platformAdmin(): Admin
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        return Admin::factory()->create(['role_id' => $role->id]);
    }

    private function staff(Tenant $tenant, bool $permitted = true): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => $permitted ? 1 : 2, 'permissions' => []]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }

    private function application(): array
    {
        return ['business_name' => 'Independent shop', 'owner_name' => 'Shop Owner', 'phone' => '+201012345678', 'requested_mode' => 1, 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_public_plans_work_without_a_tenant_and_exclude_private_drafts(): void
    {
        $public = $this->plan();
        $this->plan(['is_published' => 0]);
        $this->plan(['is_active' => 0]);
        $this->getJson('/api/platform/v1/plans')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->id)->assertJsonPath('data.0.is_test', true);
    }

    public function test_public_application_is_idempotent_and_returns_no_contact_or_credentials(): void
    {
        $payload = $this->application();
        $first = $this->postJson('/api/platform/v1/merchant-applications', $payload)->assertCreated()->assertJsonMissingPath('data.phone')->assertJsonMissingPath('data.password');
        $again = $this->postJson('/api/platform/v1/merchant-applications', $payload)->assertCreated();
        self::assertSame($first->json('data.reference'), $again->json('data.reference'));
        self::assertSame(1, DB::table('merchant_applications')->count());
        self::assertSame(0, Tenant::count());
    }

    public function test_public_status_requires_reference_and_matching_contact_and_only_returns_state(): void
    {
        $payload = $this->application();
        $reference = $this->postJson('/api/platform/v1/merchant-applications', $payload)->assertCreated()->json('data.reference');
        $path = '/api/platform/v1/merchant-applications/status';
        $status = $this->postJson($path, ['reference' => $reference, 'phone' => $payload['phone']])->assertOk();
        self::assertSame(['status' => 1], $status->json('data'));
        $this->postJson($path, ['reference' => $reference, 'phone' => '+201011111111'])->assertNotFound();
        $this->postJson($path, ['reference' => (string) Str::uuid(), 'phone' => $payload['phone']])->assertNotFound();
    }

    public function test_application_cannot_choose_tenant_scope_or_self_approve(): void
    {
        $this->postJson('/api/platform/v1/merchant-applications', [...$this->application(), 'tenant_id' => 99])->assertUnprocessable();
        $this->postJson('/api/admin/v1/merchant-applications/1/approve', ['plan_id' => 1, 'review_notes' => 'Reviewed demo application'])->assertUnauthorized();
    }

    public function test_private_billing_endpoints_require_authentication_and_permission(): void
    {
        $this->getJson('/api/tenant/v1/subscription')->assertUnauthorized();
        $tenant = Tenant::factory()->create();
        $this->actingAs($this->staff($tenant, false), 'tenant-api')->getJson('/api/tenant/v1/subscription')->assertForbidden();
    }

    public function test_tenant_cannot_read_another_tenants_billing_invoice(): void
    {
        $first = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $plan = $this->plan();
        $billing = app(SubscriptionServiceInterface::class);
        $billing->enroll((int) $first->id, (int) $plan->id);
        $quote = $billing->quote((int) $first->id, (int) $plan->id);
        $change = $billing->requestChange((int) $first->id, $quote['quote_id'], (string) Str::uuid());
        $this->actingAs($this->staff($other), 'tenant-api')->getJson('/api/tenant/v1/subscription/invoices/'.$change['invoice_id'])->assertNotFound();
    }

    public function test_authorized_approval_provisions_once_and_keeps_owner_secret_private(): void
    {
        $plan = $this->plan();
        $application = app(MerchantOnboardingServiceInterface::class)->submit($this->application());
        $admin = $this->platformAdmin();
        $first = $this->actingAs($admin, 'admin-api')->postJson('/api/admin/v1/merchant-applications/'.$application->id.'/approve', ['plan_id' => $plan->id, 'review_notes' => 'Assisted business review passed'])->assertOk()->assertJsonPath('data.status', 5)->assertJsonMissingPath('data.password');
        $this->postJson('/api/admin/v1/merchant-applications/'.$application->id.'/approve', ['plan_id' => $plan->id, 'review_notes' => 'Idempotent retry after network loss'])->assertOk();
        self::assertSame(1, Tenant::count());
        self::assertSame(1, TenantAdmin::count());
        self::assertSame(1, DB::table('tenant_subscriptions')->count());
        $owner = TenantAdmin::firstOrFail();
        self::assertSame(1, (int) $owner->is_owner);
        self::assertSame($first->json('data.tenant_id'), $owner->tenant_id);
        self::assertNull($owner->phone_verified_at, 'Review does not falsely mark phone ownership verified.');
    }

    public function test_admin_can_publish_bilingual_plan_with_standard_envelope(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'admin-api')->postJson('/api/admin/v1/subscription-plans', ['slug' => 'store-demo', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '125.50',
            'trial_days' => 14, 'grace_days' => 7, 'max_products' => 10, 'max_vendors' => 0, 'max_staff' => 2, 'marketplace_enabled' => 0, 'is_published' => 1, 'is_active' => 1, 'is_test' => 1,
            'en' => ['name' => 'Store test'], 'ar' => ['name' => 'متجر اختبار']])->assertCreated()->assertJsonPath('statusCode', 201)->assertJsonPath('data.price', '125.50');
    }

    public function test_catalog_capacity_failure_is_an_actionable_422_and_does_not_insert(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $plan = $this->plan(['max_products' => 0]);
        app(SubscriptionServiceInterface::class)->enroll((int) $tenant->id, (int) $plan->id);
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/product/products', ['type' => 1, 'en' => ['name' => 'Quota test'], 'ar' => ['name' => 'اختبار الحد']])->assertUnprocessable()->assertJsonValidationErrors('max_products');
        self::assertSame(0, DB::table('products')->where('tenant_id', $tenant->id)->count());
    }
}
