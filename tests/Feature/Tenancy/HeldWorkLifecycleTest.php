<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Jobs\Middleware\InitializeTenancyForJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class HeldWorkLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_work_is_recorded_and_released_for_later_retry(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 0]);
        $job = new ReleasableProbe;
        $nextCalled = false;

        (new InitializeTenancyForJob((int) $tenant->id))->handle($job, function () use (&$nextCalled): void {
            $nextCalled = true;
        });

        self::assertFalse($nextCalled);
        self::assertTrue($job->released);
        self::assertSame(1, DB::table('held_background_work')->where('tenant_id', $tenant->id)->where('status', 1)->count());
    }
}

final class ReleasableProbe
{
    public bool $released = false;

    public function release(int $delay): void
    {
        $this->released = $delay > 0;
    }
}
