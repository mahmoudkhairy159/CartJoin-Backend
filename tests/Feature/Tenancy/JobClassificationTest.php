<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

final class JobClassificationTest extends TestCase
{
    public function test_every_queued_job_declares_its_tenancy_mode(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('Modules')));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || ! str_ends_with($file->getFilename(), 'Job.php')) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            if (! str_contains($contents, 'ShouldQueue')) {
                continue;
            }

            $tenantAware = str_contains($contents, 'TenantAwareJob') || str_contains($contents, 'InitializeTenancyForJob');
            $central = str_contains($contents, 'RunsWithoutTenancy');

            self::assertNotSame($tenantAware, $central, "Job must declare exactly one tenancy mode: {$file->getPathname()}");
        }
    }

    public function test_optional_all_tenant_ids_are_absent_from_jobs(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('Modules')));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && str_ends_with($file->getFilename(), 'Job.php')) {
                self::assertStringNotContainsString('?int $tenantId = null', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }
}
