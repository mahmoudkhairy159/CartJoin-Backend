<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

final class TenancyArchitectureTest extends TestCase
{
    public function test_package_api_is_confined_to_tenancy_infrastructure(): void
    {
        $allowed = [
            'app/Models/Concerns/BelongsToCurrentTenant.php',
            'app/Providers/TenancyServiceProvider.php',
            'app/Services/Tenancy/TenantContext.php',
            'config/octane.php',
            'config/tenancy.php',
            'Modules/Tenant/App/Models/Tenant.php',
            'tests/Feature/Tenancy/',
        ];

        foreach ($this->phpFiles([app_path(), base_path('Modules')]) as $file) {
            $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));
            $contents = (string) file_get_contents($file);
            if (! str_contains($contents, 'Stancl\\Tenancy')) {
                continue;
            }

            self::assertTrue(
                $this->startsWithAny($relative, $allowed),
                "Stancl tenancy import outside the approved infrastructure boundary: {$relative}",
            );
        }
    }

    public function test_forbidden_package_shortcuts_are_absent(): void
    {
        foreach ($this->phpFiles([app_path(), base_path('Modules')]) as $file) {
            $contents = (string) file_get_contents($file);
            self::assertStringNotContainsString('Tenancy::find(', $contents, $file);
            self::assertStringNotContainsString('runForMultiple(', $contents, $file);
            self::assertDoesNotMatchRegularExpression('/->initialize\(\s*\$?\w+Id\s*\)/', $contents, $file);
        }
    }

    public function test_the_retained_repository_predicate_uses_only_the_canonical_context(): void
    {
        $source = (string) file_get_contents(base_path('Modules/BaseModule/App/Repositories/CustomBaseRepository.php'));

        self::assertStringContainsString('TenantContextInterface::class)->id()', $source);
        self::assertStringNotContainsString("Auth::guard('tenant-api')", $source);
        self::assertStringNotContainsString("header('X-Tenant-ID')", $source);
        self::assertStringNotContainsString("input('tenant_id')", $source);
        self::assertStringNotContainsString("query('tenant_id')", $source);
    }

    /** @param array<int, string> $roots @return array<int, string> */
    private function phpFiles(array $roots): array
    {
        $files = [];
        foreach ($roots as $root) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $entry) {
                if ($entry instanceof SplFileInfo && $entry->isFile() && $entry->getExtension() === 'php') {
                    $files[] = $entry->getPathname();
                }
            }
        }

        return $files;
    }

    /** @param array<int, string> $prefixes */
    private function startsWithAny(string $value, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($value, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
