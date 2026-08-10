<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Tenant\App\Models\Tenant;
use Tests\Support\Tenancy\TenancyProbeJob;
use Tests\TestCase;

final class JobSequentialLeakageTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_sync_jobs_on_one_process_do_not_share_context(): void
    {
        config(['queue.default' => 'sync']);
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);

        TenancyProbeJob::dispatchSync((int) $first->id);
        self::assertNull(app(TenantContextInterface::class)->id());
        TenancyProbeJob::dispatchSync((int) $second->id);
        self::assertNull(app(TenantContextInterface::class)->id());

        self::assertSame([$first->id, $second->id], Faq::query()->withoutTenancy()->orderBy('id')->pluck('tenant_id')->all());
    }
}
