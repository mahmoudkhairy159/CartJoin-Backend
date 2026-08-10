<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Repositories\FaqRepository;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FaqsDefenceInDepthTest extends TestCase
{
    use RefreshDatabase;

    public function test_repository_predicate_rejects_foreign_row_when_package_scope_is_inert(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $foreign = Faq::query()->create(['tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 0]);

        self::assertSame(1, Faq::query()->withoutTenancy()->whereKey($foreign->id)->count());
        $this->expectException(ModelNotFoundException::class);
        app(FaqRepository::class)->findOneByIdForTenant((int) $foreign->id, (int) $first->id);
    }
}
