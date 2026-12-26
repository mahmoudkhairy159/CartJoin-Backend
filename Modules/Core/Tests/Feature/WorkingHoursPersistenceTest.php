<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class WorkingHoursPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_week_is_replaced_in_batches_without_mutating_another_tenant(): void
    {
        $store = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $hours = $this->app->make(WorkingHoursServiceInterface::class);
        $week = array_map(static fn (int $day): array => ['day' => $day, 'is_open' => 1, 'slots' => [
            ['from' => '09:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '18:00'],
        ]], range(1, 7));
        $hours->createOrUpdate($other, [$week[0]]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $hours->createOrUpdate($store, $week);
            $queries = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'working_hour'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $original = $store->workingHours()->orderBy('day')->firstOrFail();
        self::assertSame(7, $store->workingHours()->count());
        self::assertSame('09:00', $original->slots()->oldest('id')->firstOrFail()->start_time->format('H:i'));
        $hours->createOrUpdate($store, [['day' => 1, 'is_open' => 0, 'slots' => []]]);
        self::assertSame($original->id, $store->workingHours()->sole()->id);
        self::assertSame(0, $original->slots()->count());
        self::assertSame(2, $other->workingHours()->sole()->slots()->count());
        $hours->createOrUpdate($store, []);
        self::assertSame(0, $store->workingHours()->count());
        self::assertSame(1, $other->workingHours()->count());
        self::assertCount(5, $queries);
    }
}
