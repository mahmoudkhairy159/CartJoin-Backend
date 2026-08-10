<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class TenantContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_nested_contexts_unwind_even_when_inner_callback_throws(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);

        $context->run($first, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($context, $first, $second): void {
            self::assertSame($first->getKey(), $context->id());
            try {
                $context->run($second, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, static fn (): never => throw new \RuntimeException('expected'));
            } catch (\RuntimeException) {
                self::assertSame($first->getKey(), $context->id());
            }
        });

        self::assertFalse($context->check());
        $context->end();
        $context->end();
        self::assertNull($context->id());
    }

    public function test_repeated_resolution_reuses_the_loaded_tenant(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);
        $queries = 0;
        \DB::listen(function ($query) use (&$queries): void {
            if (str_contains(strtolower($query->sql), 'from `tenants`') || str_contains(strtolower($query->sql), 'from "tenants"')) {
                $queries++;
            }
        });

        $resolved = $context->resolve((int) $tenant->getKey(), Surface::CONSOLE);
        $context->observe($resolved, Surface::CONSOLE, Origin::UNIT_OF_WORK);
        $context->resolve((int) $tenant->getKey(), Surface::CONSOLE);

        self::assertSame(1, $queries);
        $context->end();
    }
}
