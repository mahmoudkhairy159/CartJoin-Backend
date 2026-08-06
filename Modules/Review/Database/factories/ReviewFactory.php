<?php

declare(strict_types=1);

namespace Modules\Review\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'product_id' => 1,
            'user_id' => 1,
            'order_item_id' => null,
            'rating' => $this->faker->numberBetween(1, 5),
            'title' => $this->faker->optional()->sentence,
            'body' => $this->faker->optional()->paragraph,
            'status' => ReviewStatus::PENDING->value,
            'is_verified_purchase' => 0,
            'helpful_count' => 0,
        ];
    }
}
