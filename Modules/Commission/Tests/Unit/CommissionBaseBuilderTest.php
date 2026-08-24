<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Builders\CommissionBaseBuilder;
use Modules\Commission\App\Enums\TaxTreatment;
use Modules\Commission\App\Support\CommissionPolicy;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Tests\TestCase;

/**
 * Backs spec US3 base components: tax exclusive (default), tax inclusive,
 * shipping disabled (default) and enabled, zero-total line.
 *
 * From quickstart.md scenario 2: line_total = 115.00, tax_amount = 1.50,
 * quantity = 10 → line_tax = 15.00, line_net = 100.00, commission_base = 100.00.
 */
class CommissionBaseBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_exclusive_default_excludes_tax_from_base(): void
    {
        config()->set('commission.base.tax_treatment', 'exclusive');
        config()->set('commission.base.include_shipping', false);

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10);

        // line_tax = 1.50 × 10 = 15.00
        $this->assertSame('15.00', $base->lineTax);
        // line_net = 115.00 - 15.00 = 100.00
        $this->assertSame('100.00', $base->lineNet);
        // base = line_net (tax exclusive) = 100.00
        $this->assertSame('100.00', $base->base);
        $this->assertSame(TaxTreatment::EXCLUSIVE, $base->taxTreatment);
        $this->assertFalse($base->includeShipping);
        $this->assertSame('0.00', $base->shippingShare);
    }

    public function test_tax_inclusive_keeps_tax_in_base(): void
    {
        config()->set('commission.base.tax_treatment', 'inclusive');
        config()->set('commission.base.include_shipping', false);

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10);

        // base = line_gross (inclusive) = 115.00
        $this->assertSame('115.00', $base->base);
        $this->assertSame(TaxTreatment::INCLUSIVE, $base->taxTreatment);
    }

    public function test_shipping_included_adds_pro_rata_share(): void
    {
        config()->set('commission.base.tax_treatment', 'exclusive');
        config()->set('commission.base.include_shipping', true);

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10, '5.00');

        // base = line_net + shipping_share = 100.00 + 5.00 = 105.00
        $this->assertSame('5.00', $base->shippingShare);
        $this->assertSame('105.00', $base->base);
        $this->assertTrue($base->includeShipping);
    }

    public function test_shipping_excluded_by_default(): void
    {
        config()->set('commission.base.include_shipping', false);

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10, '5.00');

        $this->assertSame('0.00', $base->shippingShare);
        $this->assertSame('100.00', $base->base);
    }

    public function test_zero_total_line_collapses_to_zero_base(): void
    {
        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('0.00', '0.00', 0);

        $this->assertSame('0.00', $base->base);
    }

    public function test_negative_line_total_collapses_to_zero_base(): void
    {
        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('-10.00', '0.00', 1);

        $this->assertSame('0.00', $base->base);
    }

    /**
     * 'inherit' follows the platform tax mode — the same key TaxStage applies
     * when computing the tax this base is derived from. `tenant_settings` no
     * longer carries a per-tenant tax_mode column.
     */
    public function test_inherit_follows_platform_tax_mode(): void
    {
        config()->set('commission.base.tax_treatment', 'inherit');
        config()->set('commission.base.include_shipping', false);
        config()->set('pricing.tenant_tax_mode', 'inclusive');

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10, null, 1);

        $this->assertSame(TaxTreatment::INCLUSIVE, $base->taxTreatment);
        $this->assertSame('115.00', $base->base);
    }

    public function test_inherit_defaults_to_exclusive_when_platform_mode_is_exclusive(): void
    {
        config()->set('commission.base.tax_treatment', 'inherit');
        config()->set('commission.base.include_shipping', false);
        config()->set('pricing.tenant_tax_mode', 'exclusive');

        $builder = new CommissionBaseBuilder(new CommissionPolicy);
        $base = $builder->build('115.00', '1.50', 10);

        $this->assertSame(TaxTreatment::EXCLUSIVE, $base->taxTreatment);
        $this->assertSame('100.00', $base->base);
    }
}
