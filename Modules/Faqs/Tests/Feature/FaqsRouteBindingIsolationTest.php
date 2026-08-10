<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FaqsRouteBindingIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_binding_cannot_resolve_foreign_tenant_record(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $foreign = Faq::query()->create(['tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 0]);

        app(TenantContextInterface::class)->run(
            $first,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            static fn () => self::assertNull((new Faq)->resolveRouteBinding($foreign->id)),
        );
    }
}
