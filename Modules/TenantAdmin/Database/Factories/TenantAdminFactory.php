<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\TenantAdmin\App\Models\TenantAdmin;

/**
 * @extends Factory<TenantAdmin>
 */
class TenantAdminFactory extends Factory
{
    protected $model = TenantAdmin::class;

    /**
     * `name`, `username`, `email`, `phone` and `password` are all NOT NULL with
     * no database default, so every one of them is produced here — the callers
     * of this factory only ever override `tenant_id`.
     */
    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'role_id' => null,
            'name' => $this->faker->name(),
            'username' => $this->faker->unique()->userName(),
            'email' => $this->faker->unique()->safeEmail(),
            // The same `+` and 10-15 digit shape the import and the form
            // requests validate against.
            'phone' => '+2'.$this->faker->unique()->numerify('##########'),
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
            'is_owner' => 0,
        ];
    }

    /** The store's owner, who cannot be deactivated or removed by a colleague. */
    public function owner(): static
    {
        return $this->state(fn (): array => ['is_owner' => 1]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => 0]);
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['blocked' => 1]);
    }

    public function forTenant(int $tenantId): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenantId]);
    }
}
