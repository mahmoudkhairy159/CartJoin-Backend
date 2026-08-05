<?php

declare(strict_types=1);

namespace Modules\Tenant\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Tenant\App\Models\Tenant;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $unique = uniqid('t_', true);

        return [
            'code' => $unique,
            'email' => $unique.'@tenant.test',
            'phone' => '0'.(string) mt_rand(100000000, 999999999),
            'is_active' => 1,
        ];
    }
}
