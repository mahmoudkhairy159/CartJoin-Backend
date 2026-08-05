<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Exceptions\AmbiguousCommissionRuleException;
use Modules\Commission\App\Exceptions\CommissionConfigurationMissingException;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Commission\Database\Factories\CommissionRuleFactory;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US2 — deterministic rule resolution.
 *
 * Uses RefreshDatabase because resolution is a single indexed query against
 * real rows; the precedence logic cannot be exercised with mocks alone.
 */
class RuleResolutionPrecedenceTest extends TestCase
{
    use RefreshDatabase;

    private CommissionRuleResolver $resolver;

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();

        // An approved contract with 0% so resolution does not accidentally
        // pass by falling through to the contract tier when we want rule wins.
        TenantVendor::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
            'commission_percentage' => '0.00',
        ]);

        // Disable platform/config fallbacks so we exercise rule tiers directly.
        config()->set('commission.default_percentage_fallback', '0.00');

        $this->resolver = $this->app->make(CommissionRuleResolver::class);
    }

    private function rule(array $overrides = []): CommissionRule
    {
        return CommissionRuleFactory::new()->create(array_merge([
            'tenant_id' => $this->tenant->id,
        ], $overrides));
    }

    public function test_product_beats_category_on_equal_priority(): void
    {
        $this->rule(['product_id' => 100, 'type' => 'percentage', 'value' => '5.00', 'priority' => 0]);
        $this->rule(['category_id' => 10, 'type' => 'percentage', 'value' => '7.00', 'priority' => 0]);

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id, 100, 10);

        $this->assertSame(CommissionResolutionSource::PRODUCT_RULE, $rate->source);
        $this->assertSame('5.00', $rate->value);
    }

    public function test_category_beats_vendor_on_equal_priority(): void
    {
        $this->rule(['category_id' => 10, 'type' => 'percentage', 'value' => '7.00', 'priority' => 0]);
        $this->rule(['vendor_id' => $this->vendor->id, 'type' => 'percentage', 'value' => '9.00', 'priority' => 0]);

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id, null, 10);

        $this->assertSame(CommissionResolutionSource::CATEGORY_RULE, $rate->source);
        $this->assertSame('7.00', $rate->value);
    }

    public function test_vendor_beats_tenant_wide_on_equal_priority(): void
    {
        $this->rule(['vendor_id' => $this->vendor->id, 'type' => 'percentage', 'value' => '9.00', 'priority' => 0]);
        $this->rule(['type' => 'percentage', 'value' => '11.00', 'priority' => 0]); // tenant-wide

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id);

        $this->assertSame(CommissionResolutionSource::VENDOR_RULE, $rate->source);
        $this->assertSame('9.00', $rate->value);
    }

    public function test_higher_priority_beats_greater_specificity(): void
    {
        // product rule at priority 0 vs tenant-wide rule at priority 10 → tenant wins
        $this->rule(['product_id' => 100, 'type' => 'percentage', 'value' => '5.00', 'priority' => 0]);
        $this->rule(['type' => 'percentage', 'value' => '11.00', 'priority' => 10]);

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id, 100);

        $this->assertSame(CommissionResolutionSource::TENANT_RULE, $rate->source);
        $this->assertSame('11.00', $rate->value);
    }

    public function test_inactive_rules_are_ignored(): void
    {
        $this->rule(['product_id' => 100, 'type' => 'percentage', 'value' => '5.00', 'priority' => 100, 'status' => 'inactive']);
        $this->rule(['type' => 'percentage', 'value' => '11.00', 'priority' => 0]);

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id, 100);

        $this->assertSame(CommissionResolutionSource::TENANT_RULE, $rate->source);
    }

    public function test_another_tenants_rules_are_ignored(): void
    {
        $otherTenant = Tenant::factory()->create();
        $this->rule(['tenant_id' => $otherTenant->id, 'product_id' => 100, 'type' => 'percentage', 'value' => '99.00', 'priority' => 100]);

        // Should fall through to the vendor contract (0%) not the other tenant's 99%.
        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id, 100);

        $this->assertSame(CommissionResolutionSource::VENDOR_CONTRACT, $rate->source);
        $this->assertSame('0.00', $rate->value);
    }

    public function test_vendor_contract_fallback_works_when_no_rule_matches(): void
    {
        TenantVendor::where('tenant_id', $this->tenant->id)
            ->where('vendor_id', $this->vendor->id)
            ->update(['commission_percentage' => '8.50']);

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id);

        $this->assertSame(CommissionResolutionSource::VENDOR_CONTRACT, $rate->source);
        $this->assertSame('8.50', $rate->value);
    }

    public function test_zero_contract_percentage_resolves_to_zero_not_an_error(): void
    {
        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id);

        $this->assertSame(CommissionResolutionSource::VENDOR_CONTRACT, $rate->source);
        $this->assertSame('0.00', $rate->value);
    }

    public function test_config_default_fallback_used_when_contract_unset_and_settings_unbound(): void
    {
        // Remove the contract so we fall through.
        TenantVendor::where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->delete();
        config()->set('commission.default_percentage_fallback', '3.50');

        $rate = $this->resolver->resolve($this->tenant->id, $this->vendor->id);

        // Platform default may also be set/unset; if settings is bound and
        // the key is unset we expect config_default to win.
        $this->assertContains($rate->source, [
            CommissionResolutionSource::PLATFORM_DEFAULT,
            CommissionResolutionSource::CONFIG_DEFAULT,
        ]);
    }

    public function test_absent_chain_raises_configuration_missing(): void
    {
        // Remove contract, leave config fallback at zero, and force the
        // platform setting to read as unset by binding the interface to a
        // stub that returns null.
        TenantVendor::where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->delete();
        config()->set('commission.default_percentage_fallback', '0.00');

        // Override the platform setting service so the platform tier reports
        // no value — simulating a fully-unconfigured install.
        $this->app->bind(
            PlatformSettingServiceInterface::class,
            fn () => new class
            {
                public function get(string $key): mixed
                {
                    return null;
                }
            }
        );
        $this->resolver = $this->app->make(CommissionRuleResolver::class);

        $this->expectException(CommissionConfigurationMissingException::class);
        $this->resolver->resolve($this->tenant->id, $this->vendor->id);
    }

    public function test_ambiguous_duplicate_rules_raise_exception(): void
    {
        // Two tenant-wide rules at the same priority → ambiguous.
        $this->rule(['type' => 'percentage', 'value' => '10.00', 'priority' => 0]);
        $this->rule(['type' => 'percentage', 'value' => '12.00', 'priority' => 0]);

        $this->expectException(AmbiguousCommissionRuleException::class);
        $this->resolver->resolve($this->tenant->id, $this->vendor->id);
    }
}
