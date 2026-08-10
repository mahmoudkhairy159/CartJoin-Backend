<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Tenant\App\Models\Tenant;
use Tests\Support\Tenancy\AssertsTenantIsolation;
use Tests\TestCase;

final class FaqsTenantIsolationTest extends TestCase
{
    use AssertsTenantIsolation;
    use RefreshDatabase;

    public function test_active_tenant_cannot_read_or_mutate_other_tenant_faq(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $own = Faq::query()->create(['tenant_id' => $first->id, 'is_active' => 1, 'sort_order' => 0]);
        $foreign = Faq::query()->create(['tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 0]);

        $this->assertTenantCanOnlyFindOwnModel(Faq::class, $first, $own, $foreign);
        app(TenantContextInterface::class)->run($first, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($foreign): void {
            self::assertSame(0, Faq::query()->whereKey($foreign->id)->update(['is_active' => 0]));
            self::assertSame(0, Faq::query()->whereKey($foreign->id)->delete());
        });
    }
}
