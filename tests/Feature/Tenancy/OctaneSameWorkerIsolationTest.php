<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Stancl\Tenancy\Tenancy;
use Tests\TestCase;

final class OctaneSameWorkerIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_alternating_units_of_work_leave_no_context_behind(): void
    {
        $context = app(TenantContextInterface::class);
        $tenants = [
            Tenant::factory()->create(['is_active' => 1]),
            Tenant::factory()->create(['is_active' => 1]),
        ];

        foreach (range(1, 20) as $iteration) {
            $tenant = $tenants[$iteration % 2];
            try {
                $context->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($context, $tenant, $iteration): void {
                    self::assertSame($tenant->getKey(), $context->id());
                    if ($iteration === 9) {
                        throw new \RuntimeException('expected');
                    }
                });
            } catch (\RuntimeException $exception) {
                self::assertSame('expected', $exception->getMessage());
            }

            self::assertNull($context->id());
            self::assertFalse(app(Tenancy::class)->initialized);
        }
    }

    public function test_octane_flushes_the_package_state_service(): void
    {
        self::assertContains(Tenancy::class, config('octane.flush'));
    }
}
