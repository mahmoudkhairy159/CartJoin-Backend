<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class ScopingPrimitiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_without_context_raises_typed_exception(): void
    {
        $this->expectException(TenantContextMissing::class);
        Faq::query()->create(['is_active' => 1, 'sort_order' => 0]);
    }

    public function test_scope_is_inert_centrally_and_active_inside_context(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        Faq::query()->create(['tenant_id' => $first->id, 'is_active' => 1, 'sort_order' => 0]);
        Faq::query()->create(['tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 0]);

        self::assertSame(2, Faq::query()->count());
        app(TenantContextInterface::class)->run(
            $first,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            static fn () => self::assertSame(1, Faq::query()->count()),
        );
        self::assertSame(2, Faq::query()->withoutTenancy()->count());
    }
}
