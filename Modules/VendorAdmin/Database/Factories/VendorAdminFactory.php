<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * @extends Factory<VendorAdmin>
 */
class VendorAdminFactory extends Factory
{
    protected $model = VendorAdmin::class;

    /**
     * `email` is unique as well as NOT NULL, so it is generated per row rather
     * than fixed — several callers create five admins for one vendor.
     *
     * The role grants everything. A vendor admin without one holds no
     * permissions and is answered 403 by every gated route, which is not what
     * a caller writing `VendorAdmin::factory()->create()` is asking for; the
     * suites that test a *restricted* actor say so with `withPermissions()`.
     */
    public function definition(): array
    {
        return [
            'vendor_id' => 1,
            'role_id' => fn (array $attributes): int => $this->role((int) ($attributes['vendor_id'] ?? 1))->id,
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'is_owner' => 0,
            'blocked' => 0,
        ];
    }

    /** The vendor's owner, the one account its workspace cannot be left without. */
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

    public function forVendor(int $vendorId): static
    {
        return $this->state(fn (): array => ['vendor_id' => $vendorId]);
    }

    /** Grants exactly the keys given, for testing what a permission gates. */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => VendorRole::create([
                'vendor_id' => (int) ($attributes['vendor_id'] ?? 1),
                'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
                'permissions' => $permissions,
            ])->id,
        ]);
    }

    /** One all-granting role per vendor, reused rather than created per admin. */
    private function role(int $vendorId): VendorRole
    {
        return VendorRole::query()->where('vendor_id', $vendorId)->first()
            ?? VendorRole::create([
                'vendor_id' => $vendorId,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ]);
    }
}
