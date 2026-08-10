<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Jobs\Middleware\InitializeTenancyForJob;
use Tests\Support\Tenancy\TenancyProbeJob;
use Tests\TestCase;

final class JobMutationCheckTest extends TestCase
{
    public function test_probe_job_has_the_tenancy_middleware_that_makes_leakage_test_meaningful(): void
    {
        $middleware = (new TenancyProbeJob(1))->middleware();
        self::assertCount(1, $middleware);
        self::assertInstanceOf(InitializeTenancyForJob::class, $middleware[0]);
    }

    public function test_mutation_procedure_is_documented(): void
    {
        self::assertFileExists(base_path('specs/077-stancl-tenancy-adoption/job-mutation-check.md'));
    }
}
