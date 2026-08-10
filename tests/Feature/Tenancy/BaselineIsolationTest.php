<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Historical before-state record. Executable post-adoption coverage lives in
 * the Faqs and cross-module isolation suites; this class intentionally remains
 * incomplete so it cannot be mistaken for current verification.
 */
final class BaselineIsolationTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function guardProvider(): array
    {
        return [
            'platform admin' => ['admin-api'],
            'tenant admin' => ['tenant-api'],
            'vendor admin' => ['vendor-api'],
            'customer' => ['user-api'],
        ];
    }

    #[DataProvider('guardProvider')]
    public function test_historical_read_update_delete_baseline(string $guard): void
    {
        $this->markTestIncomplete(
            "Historical {$guard} baseline: manual scoping and the known Faq toggle/vendor route defects existed before Feature 077. See package-surface.md and the executable post-adoption isolation suites.",
        );
    }
}
