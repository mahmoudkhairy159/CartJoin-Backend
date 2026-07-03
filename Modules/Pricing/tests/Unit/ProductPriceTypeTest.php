<?php

namespace Modules\Pricing\Tests\Unit;

use Modules\Pricing\App\Enums\ProductPriceType;
use Tests\TestCase;

/**
 * ProductPriceType enum — tinyInteger-backed per the project's standing enum
 * rule (ContactMessageStatus pattern). Spec Decision #3.
 */
class ProductPriceTypeTest extends TestCase
{
    public function test_values_are_tinyinteger(): void
    {
        $values = ProductPriceType::values();

        $this->assertSame([1, 2, 3], $values);
    }

    public function test_default_value_for_regular(): void
    {
        $this->assertSame(1, ProductPriceType::REGULAR->value);
    }

    public function test_labels_return_localized_strings(): void
    {
        // labels() is a 0-indexed list (one label per case, in declaration order).
        // Test env loads the English lang catalog (pricing::app.product-price.type.*).
        $labels = ProductPriceType::labels();

        $this->assertCount(3, $labels);
        $this->assertSame(['Regular', 'Wholesale', 'Member'], $labels);
    }

    public function test_each_case_has_a_label(): void
    {
        foreach (ProductPriceType::cases() as $case) {
            $this->assertNotEmpty($case->label());
        }
    }
}
