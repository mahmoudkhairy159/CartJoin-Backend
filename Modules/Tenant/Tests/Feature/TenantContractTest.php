<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class TenantContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_key_and_internal_state_are_safe(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $tenant->setInternal('request-marker', 'value');

        self::assertIsInt($tenant->getTenantKey());
        self::assertSame('value', $tenant->getInternal('request-marker'));
        self::assertArrayNotHasKey('request-marker', $tenant->toArray());
    }

    public function test_run_restores_central_context_after_throwing(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);

        try {
            $tenant->run(static fn (): never => throw new \RuntimeException('expected'));
            self::fail('Callback did not throw.');
        } catch (\RuntimeException $exception) {
            self::assertSame('expected', $exception->getMessage());
        }

        self::assertFalse($context->check());
        self::assertNull($context->id());
    }

    public function test_run_restores_the_previous_tenant_after_throwing(): void
    {
        $outer = Tenant::factory()->create(['is_active' => 1]);
        $inner = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);
        $context->initialize($outer, Surface::CONSOLE, Origin::UNIT_OF_WORK);

        try {
            $inner->run(static fn (): never => throw new \RuntimeException('expected'));
            self::fail('Callback did not throw.');
        } catch (\RuntimeException $exception) {
            self::assertSame('expected', $exception->getMessage());
        }

        self::assertSame($outer->id, $context->id());
        $context->end();
    }
}
