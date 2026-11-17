<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPaymentEvent;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private SubscriptionServiceInterface $billing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['subscription.test_adapter_enabled' => true]);
        $this->billing = app(SubscriptionServiceInterface::class);
    }

    private function plan(array $overrides = []): SubscriptionPlan
    {
        return $this->billing->createPlan(array_replace(['slug' => 'plan-'.Str::lower(Str::random(8)), 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00',
            'trial_days' => 14, 'grace_days' => 7, 'max_products' => 100, 'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1, 'is_published' => 1, 'is_active' => 1, 'is_test' => 1,
            'en' => ['name' => 'Test package'], 'ar' => ['name' => 'باقة اختبار']], $overrides));
    }

    private function activate(Tenant $tenant, SubscriptionPlan $plan): SubscriptionInvoice
    {
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());

        return $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
    }

    public function test_plan_versions_are_immutable_after_publication(): void
    {
        $plan = $this->plan();
        $this->expectException(\DomainException::class);
        $plan->update(['price' => '999.00']);
    }

    public function test_trial_enrollment_is_idempotent_and_uses_the_selected_version(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $first = $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $again = $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        self::assertSame($first->id, $again->id);
        self::assertSame(SubscriptionStatus::TRIALING, $first->status);
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    public function test_confirmed_quote_and_payment_replays_do_not_duplicate_activation(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $key = (string) Str::uuid();
        $first = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], $key);
        self::assertSame($first, $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], $key));
        $event = (string) Str::uuid();
        $paid = $this->billing->testPayment((int) $tenant->id, $first['invoice_id'], $event, true);
        $again = $this->billing->testPayment((int) $tenant->id, $first['invoice_id'], $event, true);
        self::assertSame($paid->id, $again->id);
        self::assertSame(BillingInvoiceStatus::PAID, $paid->status);
        self::assertSame(1, SubscriptionInvoice::count());
        self::assertSame(1, SubscriptionPaymentEvent::count());
        self::assertSame(SubscriptionStatus::ACTIVE, $this->billing->overview((int) $tenant->id)['subscription']->status);
    }

    public function test_expired_quote_cannot_be_confirmed(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $this->travel(16)->minutes();
        $this->expectException(ValidationException::class);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
    }

    public function test_upgrade_proration_uses_exact_decimal_money(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 00:00:00'));
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['price' => '100.00']);
        $this->activate($tenant, $first);
        $this->travel(15)->days();
        $higher = $this->plan(['price' => '200.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $higher->id);
        self::assertSame('upgrade', $quote['kind']);
        self::assertSame('51.61', $quote['total']);
    }

    public function test_downgrade_waits_until_the_current_period_ends(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['price' => '200.00']);
        $this->activate($tenant, $first);
        $lower = $this->plan(['price' => '100.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $lower->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        self::assertSame('scheduled', $change['kind']);
        self::assertNull($change['invoice_id']);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame($first->id, $subscription->plan_id);
        self::assertSame($lower->id, $subscription->pending_plan_id);
    }

    public function test_cycle_retry_creates_one_invoice_and_restricts_new_sales_after_grace(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->activate($tenant, $plan);
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        $this->travel(10)->days();
        $this->billing->processCycle((int) $tenant->id);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        self::assertSame(1, (int) $tenant->fresh()->is_active, 'Servicing is preserved; billing does not suspend the tenant identity.');
    }

    public function test_cancellation_preserves_paid_access_until_period_end(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->activate($tenant, $plan);
        $this->billing->cancel((int) $tenant->id, true);
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(SubscriptionStatus::CANCELLED, $this->billing->overview((int) $tenant->id)['subscription']->status);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    public function test_test_adapter_cannot_capture_in_production(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->app['env'] = 'production';
        $this->expectException(ValidationException::class);
        $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
    }

    public function test_quota_violations_do_not_change_existing_subscription(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['max_products' => 0]);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $this->expectException(ValidationException::class);
        app(EntitlementServiceInterface::class)->assertCapacity((int) $tenant->id, 'products');
    }

    public function test_paid_but_unprovisioned_invoice_is_preserved_and_recoverable(): void
    {
        $tenant = Tenant::factory()->create();
        $large = $this->plan(['max_products' => 10]);
        $small = $this->plan(['max_products' => 1]);
        $this->billing->enroll((int) $tenant->id, (int) $large->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $small->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        Product::factory()->create(['tenant_id' => $tenant->id]);
        $extra = Product::factory()->create(['tenant_id' => $tenant->id]);
        $invoice = $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
        self::assertSame(BillingInvoiceStatus::PAID, $invoice->status);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame('paid_unprovisioned', $subscription->exception_code);
        self::assertSame($large->id, $subscription->plan_id);
        $extra->delete();
        $reconciled = $this->billing->reconcilePaidInvoice((int) $tenant->id, $invoice->id);
        self::assertNull($reconciled->exception_code);
        self::assertSame($small->id, $reconciled->plan_id);
        self::assertSame(1, SubscriptionPaymentEvent::count());
    }

    public function test_old_paid_invoice_cannot_roll_back_a_later_upgrade(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan();
        $old = $this->activate($tenant, $first);
        $higher = $this->plan(['price' => '200.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $higher->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
        try {
            $this->billing->reconcilePaidInvoice((int) $tenant->id, $old->id);
            self::fail('Old bill replaced current package.');
        } catch (ValidationException) {
        }
        self::assertSame($higher->id, $this->billing->overview((int) $tenant->id)['subscription']->plan_id);
    }

    public function test_scheduled_downgrade_revalidates_usage_and_can_be_cancelled(): void
    {
        $tenant = Tenant::factory()->create();
        $large = $this->plan(['max_products' => 10]);
        $this->activate($tenant, $large);
        $small = $this->plan(['max_products' => 1]);
        $quote = $this->billing->quote((int) $tenant->id, (int) $small->id);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        Product::factory()->count(2)->create(['tenant_id' => $tenant->id]);
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame('scheduled_change_blocked', $subscription->exception_code);
        self::assertSame($large->id, $subscription->plan_id);
        self::assertSame(1, SubscriptionInvoice::count());
        $this->billing->cancelScheduledChange((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertNull($this->billing->overview((int) $tenant->id)['subscription']->pending_plan_id);
    }

    public function test_new_plan_version_retires_old_offer_without_changing_existing_contract(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['slug' => 'versioned']);
        $this->activate($tenant, $first);
        $second = $this->plan(['slug' => 'versioned', 'version' => 2, 'price' => '200.00']);
        self::assertFalse($first->fresh()->is_active);
        self::assertSame($first->id, $this->billing->overview((int) $tenant->id)['subscription']->plan_id);
        self::assertSame('100.00', $this->billing->overview((int) $tenant->id)['subscription']->plan->price);
        self::assertSame([$second->id], $this->billing->plans(true)->pluck('id')->all());
    }

    public function test_currency_and_cycle_change_is_quoted_at_renewal_without_conversion(): void
    {
        $tenant = Tenant::factory()->create();
        $monthly = $this->plan();
        $this->activate($tenant, $monthly);
        $annual = $this->plan(['currency_code' => 'USD', 'billing_cycle' => 2, 'price' => '25.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $annual->id);
        self::assertSame('scheduled', $quote['kind']);
        self::assertSame('25.00', $quote['total']);
        self::assertSame('USD', $quote['currency_code']);
        self::assertSame('EGP', $this->billing->overview((int) $tenant->id)['subscription']->plan->currency_code);
    }

    public function test_free_package_activation_and_renewal_do_not_require_payment_evidence(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['price' => '0.00']);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        self::assertSame(BillingInvoiceStatus::PAID, SubscriptionInvoice::findOrFail($change['invoice_id'])->status);
        self::assertSame(0, SubscriptionPaymentEvent::count());
        $this->travel(32)->days();
        $this->billing->processCycle((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(SubscriptionStatus::ACTIVE, $this->billing->overview((int) $tenant->id)['subscription']->status);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    public function test_product_writes_enforce_quota_but_preserve_existing_catalog_servicing(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['max_products' => 1]);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        try {
            Product::factory()->create(['tenant_id' => $tenant->id]);
            self::fail('Product quota bypassed.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('max_products', $e->errors());
        }
        self::assertSame(1, Product::where('tenant_id', $tenant->id)->count());
        $this->travel(15)->days();
        $product->update(['sort_order' => 5]);
        self::assertSame(5, $product->fresh()->sort_order);
        $product->delete();
        self::assertSame(0, Product::where('tenant_id', $tenant->id)->count());
    }

    public function test_staff_reactivation_and_restoration_cannot_bypass_seat_limits(): void
    {
        $tenant = Tenant::factory()->create();
        $active = TenantAdmin::factory()->create(['tenant_id' => $tenant->id]);
        $inactive = TenantAdmin::factory()->inactive()->create(['tenant_id' => $tenant->id]);
        $removed = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'deleted_by_user_at' => now()]);
        $this->billing->enroll((int) $tenant->id, (int) $this->plan(['max_staff' => 1])->id);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::AUTH_CLAIM);
        $staff = app(TenantAdminServiceInterface::class);
        foreach ([fn () => $staff->toggleIsActive((int) $inactive->id, (int) $tenant->id), fn () => $staff->restoreTenantAdminAccount((int) $removed->id, (int) $tenant->id)] as $operation) {
            try {
                $operation();
                self::fail('Seat quota bypassed.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('max_staff', $e->errors());
            }
        }
        self::assertSame(0, (int) $inactive->fresh()->is_active);
        self::assertNotNull($removed->fresh()->deleted_by_user_at);
        $staff->toggleIsActive((int) $active->id, (int) $tenant->id);
        $staff->toggleIsActive((int) $inactive->id, (int) $tenant->id);
        self::assertSame(1, (int) $inactive->fresh()->is_active);
    }

    public function test_confirmed_marketplace_exit_blocks_new_seller_exposure_until_cancelled(): void
    {
        $tenant = Tenant::factory()->create();
        $market = $this->plan(['price' => '200.00']);
        $this->activate($tenant, $market);
        $store = $this->plan(['price' => '100.00', 'marketplace_enabled' => 0, 'max_vendors' => 0]);
        $quote = $this->billing->quote((int) $tenant->id, (int) $store->id);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $entitlements = app(EntitlementServiceInterface::class);
        self::assertFalse($entitlements->marketplaceAllowed((int) $tenant->id));
        try {
            $entitlements->assertCapacity((int) $tenant->id, 'vendors');
            self::fail('New seller exposure during closing.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('subscription', $e->errors());
        }
        self::assertTrue($entitlements->canStartSales((int) $tenant->id), 'First-party Store commerce still works.');
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $own = Product::factory()->create(['tenant_id' => $tenant->id, 'status' => 2, 'published_at' => now()]);
        $own->variants()->update(['price' => '10.00']);
        $external = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'published_at' => now()]);
        $external->variants()->update(['price' => '10.00']);
        self::assertSame([$own->id], Product::published()->pluck('id')->all());
        $this->billing->cancelScheduledChange((int) $tenant->id);
        self::assertTrue($entitlements->marketplaceAllowed((int) $tenant->id));
        self::assertSame(2, Product::published()->count());
    }
}
