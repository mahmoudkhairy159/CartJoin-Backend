<?php

declare(strict_types=1);

namespace Modules\Currency\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Currency\App\Models\Currency;

/**
 * @extends Factory<Currency>
 */
class CurrencyFactory extends Factory
{
    protected $model = Currency::class;

    /**
     * `code` is the only NOT NULL column without a default, and it is unique —
     * every caller creates its currency with no arguments, so the code has to
     * differ per row rather than being a fixed 'USD'.
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->lexify('???')),
            'symbol' => '$',
            'exchange_rate' => '1.000000',
            'is_active' => 1,
        ];
    }

    /** The base currency, for a test that needs a recognisable one. */
    public function usd(): static
    {
        return $this->state(fn (): array => [
            'code' => 'USD',
            'symbol' => '$',
            'exchange_rate' => '1.000000',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => 0]);
    }
}
