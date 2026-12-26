<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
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
        $this->getJson('/api/platform/v1/plans')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $public->id)->assertJsonPath('data.data.0.is_test', true);
    }

    public function test_public_plan_query_rejects_malformed_filters_and_preserves_grouping_aliases(): void
    {
        $path = '/api/platform/v1/plans';
        $this->getJson($path.'?page=0&per_page[]=2&id=abc&groupFamily=bad&marketplace_enabled[]=1&search[]=bad')
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['page', 'per_page', 'id', 'group_family', 'marketplace_enabled', 'search']);
        $plan = $this->plan();
        $this->plan(['is_published' => 0]);
        $this->getJson($path.'?perPage=900&groupFamily=true&currencyCode=EGP&marketplaceEnabled=yes')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $plan->id);
        $this->getJson($path.'?marketplaceEnabled=false')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_public_plans_preserve_trimmed_search_prefix_for_long_queries(): void
    {
        $name = str_repeat('م', 100);
        $plan = $this->plan(['ar' => ['name' => $name]]);
        $this->getJson('/api/platform/v1/plans?search='.rawurlencode('  '.$name.'tail  '))
            ->assertOk()->assertJsonPath('data.data.0.id', $plan->id);
    }

    public function test_admin_billing_queries_validate_only_supported_filters_after_authentication(): void
    {
        $tenant = Tenant::factory()->create();
        $plans = '/api/admin/v1/subscription-plans';
        $this->getJson($plans.'?page=0')->assertUnauthorized();
        $this->actingAs($this->platformAdmin(), 'admin-api');
        $this->getJson($plans.'?acquirable=wrong&is_published[]=no&slug[]=bad&currency_code=wrong')
            ->assertUnprocessable()->assertJsonValidationErrors(['acquirable', 'is_published', 'slug', 'currency_code']);
        $this->plan();
        $draft = $this->plan(['is_published' => 0]);
        $this->getJson($plans.'?acquirable=false&isPublished=0&perPage=1')
            ->assertOk()->assertJsonPath('data.data.0.id', $draft->id);
        $applications = '/api/admin/v1/merchant-applications';
        $this->getJson($applications.'?status=999&page=-1')->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'page']);
        $this->getJson($applications.'?status=1&perPage=2')->assertOk()->assertJsonPath('data.pagination.per_page', 2);
        $this->getJson($applications.'/offers?search[]=bad')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->getJson($applications.'/offers?acquirable=0&perPage=2')->assertOk()->assertJsonCount(1, 'data.data');
        $invoices = '/api/admin/v1/tenants/'.$tenant->id.'/subscription/invoices';
        $this->getJson($invoices.'?per_page=bad')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson($invoices.'?perPage=8')->assertOk()->assertJsonPath('data.pagination.per_page', 8);
    }

    public function test_tenant_subscription_pages_preserve_permissions_defaults_and_caps(): void
    {
        $tenant = Tenant::factory()->create();
        $api = '/api/tenant/v1/subscription/';
        $this->actingAs($this->staff($tenant, false), 'tenant-api')->getJson($api.'plans?page=0')->assertForbidden();
        $this->actingAs($this->staff($tenant), 'tenant-api');
        foreach (['plans', 'invoices'] as $resource) {
            $this->getJson($api.$resource.'?page[]=1&perPage=0')->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
            $this->getJson($api.$resource)->assertOk()->assertJsonPath('data.pagination.per_page', 20);
            $this->getJson($api.$resource.'?perPage=200')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        }
    }

    public function test_operational_access_hides_billing_and_other_actions_and_keeps_included_export_after_trial(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => 2,
            'permissions' => ['catalog.products.create', 'catalog.products.export'],
        ]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $plan = $this->plan(['trial_days' => 0, 'feature_keys' => ['tenant.catalog.export']]);
        app(SubscriptionServiceInterface::class)->enroll((int) $tenant->id, (int) $plan->id);

        $this->actingAs($actor, 'tenant-api')->getJson('/api/tenant/v1/feature-access')
            ->assertOk()
            ->assertJsonCount(2, 'data.actions')
            ->assertJsonFragment(['key' => 'tenant.catalog.create', 'available' => false, 'reason' => 'service_restricted'])
            ->assertJsonFragment(['key' => 'tenant.catalog.export', 'available' => true, 'reason' => 'included'])
            ->assertJsonPath('data.quotas.products.limit', 100)
            ->assertJsonMissingPath('data.quotas.vendors')
            ->assertJsonMissingPath('data.plan');
        $this->getJson('/api/tenant/v1/subscription')->assertForbidden();
    }

    public function test_selected_export_rejects_the_whole_selection_if_an_id_is_missing_or_foreign(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $inScope = Product::factory()->create(['tenant_id' => $tenant->id]);
        $foreign = Product::factory()->create(['tenant_id' => $other->id]);
        $path = '/api/tenant/v1/product/products/export?product_ids[]='.$inScope->id.'&product_ids[]=';

        $this->actingAs($this->staff($tenant), 'tenant-api')->getJson($path.$foreign->id)->assertNotFound();
        $this->getJson($path.($foreign->id + 1000))->assertNotFound();
    }

    public function test_closed_buyer_rollout_preserves_draft_access_but_blocks_publish_and_expansion(): void
    {
        config(['flashsale.buyer_release_override' => 'off']);
        $tenant = Tenant::factory()->create();

        $this->actingAs($this->staff($tenant), 'tenant-api')->getJson('/api/tenant/v1/feature-access')
            ->assertOk()
            ->assertJsonFragment(['key' => 'tenant.flash-sales.draft', 'available' => true, 'reason' => 'included'])
            ->assertJsonFragment(['key' => 'tenant.flash-sales.publish', 'available' => false, 'reason' => 'release_unavailable'])
            ->assertJsonFragment(['key' => 'tenant.flash-sales.expand', 'available' => false, 'reason' => 'release_unavailable']);
    }

    public function test_feature_policy_rejects_stale_edits_and_keeps_history_tenant_scoped(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $path = '/api/tenant/v1/feature-policies';
        $changes = ['master_enabled' => false, 'default_enabled' => false, 'reason' => 'Pause catalog imports'];

        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($this->staff($tenant, false), 'tenant-api')->getJson($path.'/history')->assertForbidden();
        $this->actingAs($this->staff($tenant), 'tenant-api')->getJson($path)->assertOk()->assertHeader('X-Settings-Revision', '0');
        $this->putJson($path.'/tenant.catalog.import', $changes)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->putJson($path.'/tenant.catalog.import', $changes, ['X-Settings-Revision' => '0'])->assertOk()
            ->assertHeader('X-Settings-Revision', '1')->assertJsonPath('data.master_enabled', false);
        $this->putJson($path.'/tenant.catalog.import', array_replace($changes, ['master_enabled' => true]), ['X-Settings-Revision' => '0'])
            ->assertConflict()->assertHeader('X-Settings-Revision', '1');
        $this->getJson($path.'/history')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reason', $changes['reason']);
        $this->actingAs($this->staff($other), 'tenant-api')->getJson($path.'/history')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_catalog_separates_test_and_commercial_versions_and_localizes_grants(): void
    {
        $slug = 'store-monthly';
        $commercial = $this->plan(['slug' => $slug, 'is_test' => 0, 'marketplace_enabled' => 0, 'feature_keys' => ['tenant.catalog.import']]);
        $test = $this->plan(['slug' => $slug, 'version' => 2, 'marketplace_enabled' => 0, 'feature_keys' => ['tenant.coupons.create']]);
        self::assertTrue($commercial->refresh()->is_active);
        $this->getJson('/api/platform/v1/plans')->assertOk()->assertJsonCount(2, 'data.data');

        $newCommercial = $this->plan(['slug' => $slug, 'version' => 3, 'is_test' => 0, 'marketplace_enabled' => 0]);
        self::assertTrue($test->refresh()->is_active);
        self::assertFalse($commercial->refresh()->is_active);
        self::assertSame(['tenant.catalog.import'], $newCommercial->effectiveFeatureKeys());

        $this->app->instance('env', 'production');
        $this->getJson('/api/platform/v1/plans', ['Accept-Language' => 'ar-EG'])
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $newCommercial->id)
            ->assertJsonPath('data.data.0.package_key', 'store')
            ->assertJsonPath('data.data.0.is_acquirable', true)
            ->assertJsonPath('data.data.0.feature_details.0.label', 'استيراد الكتالوج')
            ->assertJsonMissingPath('data.data.0.slug')
            ->assertJsonMissingPath('data.data.0.is_active')
            ->assertJsonMissingPath('data.data.0.is_published')
            ->assertJsonMissingPath('data.data.0.feature_details.0.audience');
        $this->getJson('/api/platform/v1/plans', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.data.0.feature_details.0.label', 'Catalog import');
        $this->postJson('/api/platform/v1/merchant-applications', [...$this->application(), 'plan_id' => $test->id])
            ->assertUnprocessable()->assertJsonValidationErrors('plan_id')->assertJsonPath('errors.code', 'offer_unavailable');
    }

    public function test_rejection_requires_a_current_review_and_accepts_an_idempotent_replay(): void
    {
        $service = app(MerchantOnboardingServiceInterface::class);
        $application = $service->submit($this->application());
        $this->actingAs($this->platformAdmin(), 'admin-api');
        $path = '/api/admin/v1/merchant-applications/'.$application->id;
        $notes = ['review_notes' => 'Does not meet the review criteria.'];
        $this->postJson($path.'/claim', ['revision' => 1])->assertOk();
        $this->postJson($path.'/reject', $notes + ['revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson($path.'/reject', $notes + ['revision' => 0])->assertUnprocessable();
        $this->assertDatabaseCount('merchant_application_reviews', 1);
        $this->assertDatabaseCount('merchant_application_lifecycle_events', 1);

        $this->postJson($path.'/reject', $notes + ['revision' => '2'])->assertOk()->assertJsonPath('data.revision', 3);
        $this->postJson($path.'/reject', $notes + ['revision' => 2])->assertOk()->assertJsonPath('data.revision', 3);
        $this->assertDatabaseCount('merchant_application_reviews', 2);
        $this->assertDatabaseCount('merchant_application_lifecycle_events', 2);
    }

    public function test_rejection_cannot_replace_a_closed_duplicate_or_pending_corrections(): void
    {
        $service = app(MerchantOnboardingServiceInterface::class);
        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'admin-api');
        $application = $service->submit($this->application());
        $service->requestCorrections($application->id, $admin->id, 1, 'Please update your store details.');
        $path = '/api/admin/v1/merchant-applications/'.$application->id.'/reject';
        $notes = ['review_notes' => 'Stale application rejection.'];
        $this->postJson($path, $notes + ['revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('application');
        DB::table('merchant_applications')->where('id', $application->id)->update(['status' => ApplicationStatus::CLOSED->value]);
        $this->postJson($path, $notes)->assertUnprocessable()->assertJsonValidationErrors('application');
        $this->assertDatabaseHas('merchant_applications', ['id' => $application->id, 'status' => ApplicationStatus::CLOSED->value, 'revision' => 2]);
        $this->assertDatabaseCount('merchant_application_reviews', 1);
        $this->assertDatabaseCount('merchant_application_lifecycle_events', 1);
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

    public function test_original_application_replays_after_offer_retirement_and_reviewer_replacement(): void
    {
        $original = $this->plan();
        $replacement = $this->plan();
        $payload = [...$this->application(), 'plan_id' => $original->id];
        $path = '/api/platform/v1/merchant-applications';
        $reference = $this->postJson($path, $payload)->assertCreated()->json('data.reference');
        app(SubscriptionServiceInterface::class)->retirePlan((int) $original->id);

        $this->postJson($path, [...$payload, 'idempotency_key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('plan_id')->assertJsonPath('errors.code', 'offer_unavailable');
        $this->postJson($path, $payload)->assertCreated()->assertJsonPath('data.reference', $reference);

        $applicationId = DB::table('merchant_applications')->where('reference', $reference)->value('id');
        $this->actingAs($this->platformAdmin(), 'admin-api')->postJson("/api/admin/v1/merchant-applications/{$applicationId}/approve", [
            'plan_id' => $replacement->id,
            'review_notes' => 'Reviewed and agreed on the new offer.',
        ])->assertOk()->assertJsonPath('data.requested_offer.plan_id', $original->id)->assertJsonPath('data.plan_id', $replacement->id);
        $this->postJson($path, $payload)->assertCreated()->assertJsonPath('data.reference', $reference);
        $this->postJson($path, [...$payload, 'plan_id' => $replacement->id])
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        self::assertSame(1, DB::table('merchant_applications')->count());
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
