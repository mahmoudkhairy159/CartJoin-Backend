<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Unit;

use Modules\Core\App\Enums\WeekDay;
use Tests\TestCase;

/**
 * REQ-022-007 / US5 — WeekDay standard backed-enum helpers.
 *
 * Constitution Principle III: WeekDay gains the canonical helper set
 * (getValues/getNames/toArray/isValidValue/isValidName) alongside its
 * existing custom helpers (label/options/fromCarbonDayOfWeek), which must
 * remain unchanged.
 *
 * Extends the app TestCase (not PHPUnit's base) so the __() translation helper
 * used by label()/options() resolves via the Laravel container — no database
 * is touched, so it runs without the cross-module migration graph.
 */
class WeekDayEnumTest extends TestCase
{
    public function test_standard_helpers_return_the_backed_values(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], WeekDay::getValues());
        $this->assertSame(
            ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            WeekDay::getNames()
        );
        $this->assertSame(
            ['Sunday' => 1, 'Monday' => 2, 'Tuesday' => 3, 'Wednesday' => 4, 'Thursday' => 5, 'Friday' => 6, 'Saturday' => 7],
            WeekDay::toArray()
        );
    }

    public function test_validators_check_value_and_name(): void
    {
        $this->assertTrue(WeekDay::isValidValue(1));
        $this->assertFalse(WeekDay::isValidValue(0));   // 0 is not a backed value
        $this->assertFalse(WeekDay::isValidValue(99));
        $this->assertTrue(WeekDay::isValidName('Monday'));
        $this->assertFalse(WeekDay::isValidName('Funday'));
    }

    public function test_existing_custom_helpers_behave_unchanged(): void
    {
        // Carbon dayOfWeek: Sunday=0 ... Saturday=6; enum is Sunday=1 ... Saturday=7,
        // so fromCarbonDayOfWeek adds 1.
        $this->assertSame(WeekDay::Sunday, WeekDay::fromCarbonDayOfWeek(0));
        $this->assertSame(WeekDay::Monday, WeekDay::fromCarbonDayOfWeek(1));
        $this->assertSame(WeekDay::Saturday, WeekDay::fromCarbonDayOfWeek(6));

        $options = WeekDay::options();
        $this->assertCount(7, $options);
        $this->assertArrayHasKey('value', $options[0]);
        $this->assertArrayHasKey('label', $options[0]);
        $this->assertSame(1, $options[0]['value']);
    }
}
