<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class SuspendedTenantGuardIndependenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolution_does_not_depend_on_the_default_auth_guard(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);

        foreach (['tenant-api', 'admin-api', 'user-api'] as $guard) {
            Auth::shouldUse($guard);
            self::assertSame(
                $tenant->getKey(),
                $context->resolve((int) $tenant->id, Surface::CONSOLE)->getKey(),
            );
        }

        $tenant->forceFill(['is_active' => 0])->save();
        self::assertSame(
            $tenant->getKey(),
            $context->resolve((int) $tenant->id, Surface::PLATFORM_ADMIN)->getKey(),
        );
    }
}
