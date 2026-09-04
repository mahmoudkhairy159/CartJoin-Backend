<?php

declare(strict_types=1);

namespace Modules\User\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

/**
 * @extends Factory<User>
 *
 * `username` and `tenant_id` are the only NOT NULL columns without a database
 * default on `users`, so both must always be produced here. `tenant_id`
 * resolves lazily to a factory-built tenant, letting a caller that does not
 * care about tenancy write `User::factory()->create()` while a caller that
 * does can still pass its own `tenant_id` through.
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        $unique = Str::random(12);

        return [
            'name' => 'Test User '.$unique,
            'username' => 'user_'.Str::lower($unique),
            'email' => 'user_'.Str::lower($unique).'@example.test',
            'phone' => '01'.(string) mt_rand(100000000, 999999999),
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
            'tenant_id' => fn (): int => (int) Tenant::factory()->create()->id,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => 0,
        ]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'blocked' => 1,
        ]);
    }
}
