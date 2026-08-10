<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class OctaneSoakTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_hundred_alternating_contexts_do_not_leak(): void
    {
        $context = app(TenantContextInterface::class);
        $tenants = [Tenant::factory()->create(['is_active' => 1]), Tenant::factory()->create(['is_active' => 1])];

        foreach (range(0, 99) as $iteration) {
            $tenant = $tenants[$iteration % 2];
            $context->run(
                $tenant,
                Surface::CONSOLE,
                Origin::UNIT_OF_WORK,
                static fn (Tenant $active): bool => $active->is($tenant),
            );
            self::assertNull($context->id());
        }
    }
}
