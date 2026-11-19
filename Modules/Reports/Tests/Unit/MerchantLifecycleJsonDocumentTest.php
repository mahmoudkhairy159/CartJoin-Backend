<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\App\Support\MerchantLifecycleJsonDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MerchantLifecycleJsonDocumentTest extends TestCase
{
    public static function dictionaries(): array
    {
        return [[['activation', 'businesses', 'milestones']], [['activation', 'workspaces', 'milestones']],
            [['billing_recovery', 'episodes']], [['billing_recovery', 'event_counts']], [['coverage', 'sources']]];
    }

    #[DataProvider('dictionaries')]
    public function test_empty_objects_are_restored_without_mutating_input_or_coercing_nonempty_lists(array $path): void
    {
        $input = [];
        $cursor = &$input['data'];
        foreach ($path as $key) {
            $cursor = &$cursor[$key];
        }
        $cursor = [];
        unset($cursor);
        $normalized = MerchantLifecycleJsonDocument::normalize($input);
        $value = $normalized['data'];
        $original = $input['data'];
        foreach ($path as $key) {
            $value = $value[$key];
            $original = $original[$key];
        }
        self::assertInstanceOf(\stdClass::class, $value);
        self::assertSame([], $original);
        $cursor = &$input['data'];
        foreach ($path as $key) {
            $cursor = &$cursor[$key];
        }
        $cursor = ['invalid-list'];
        unset($cursor);
        $this->expectException(\DomainException::class);
        MerchantLifecycleJsonDocument::normalize($input);
    }

    public function test_status_and_missing_paths_do_not_gain_invented_data(): void
    {
        self::assertSame(['status' => 'queued'], MerchantLifecycleJsonDocument::normalize(['status' => 'queued']));
        self::assertSame(['data' => ['unrelated' => []]], MerchantLifecycleJsonDocument::normalize(['data' => ['unrelated' => []]]));
    }
}
