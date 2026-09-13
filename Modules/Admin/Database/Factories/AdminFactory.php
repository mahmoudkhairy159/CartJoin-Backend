<?php

declare(strict_types=1);

namespace Modules\Admin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    protected $model = Admin::class;

    /**
     * `role_id` is NOT NULL and restricted on delete, so an admin cannot exist
     * without a role. Callers build these with no arguments at all, so one is
     * resolved here: the existing super-admin role when the seeder has run,
     * otherwise a fresh custom role, rather than a hardcoded id that only
     * happens to exist in some suites.
     */
    public function definition(): array
    {
        return [
            'role_id' => fn (): int => $this->role()->id,
            'name' => $this->faker->name(),
            'username' => $this->faker->unique()->userName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => '+2'.$this->faker->unique()->numerify('##########'),
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ];
    }

    /** Grants everything — the actor most controller tests need. */
    public function superAdmin(): static
    {
        return $this->state(fn (): array => [
            'role_id' => Role::query()->find(Role::SUPER_ADMIN_ID)?->id
                ?? Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
        ]);
    }

    /** Grants exactly the keys given, for testing what a permission gates. */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn (): array => [
            'role_id' => Role::create([
                'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
                'permissions' => $permissions,
            ])->id,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => 0]);
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['blocked' => 1]);
    }

    private function role(): Role
    {
        return Role::query()->first()
            ?? Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
    }
}
