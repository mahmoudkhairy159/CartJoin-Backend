<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Currency\App\Repositories\CurrencyRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CrudRepositoryPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public static function writes(): iterable
    {
        yield 'create' => ['creating'];
        yield 'update' => ['updating'];
        yield 'delete' => ['deleting'];
    }

    #[DataProvider('writes')]
    public function test_vetoed_writes_rollback_listener_changes_inside_the_callers_transaction(string $event): void
    {
        $repository = app(CurrencyRepository::class);
        $currency = Currency::factory()->create(['code' => 'ZZX', 'symbol' => 'A', 'is_active' => 1]);
        $before = DB::transactionLevel();
        $events = Currency::getEventDispatcher();
        Currency::setEventDispatcher(clone $events);
        $called = false;
        Currency::{$event}(static function () use ($currency, &$called): bool {
            $called = true;
            DB::table('currencies')->where('id', $currency->id)->update(['symbol' => 'B']);

            return false;
        });

        try {
            $result = match ($event) {
                'creating' => $repository->createOne(['code' => 'ZZY', 'symbol' => 'C', 'exchange_rate' => 1, 'is_active' => 1]),
                'updating' => $repository->updateOne(['symbol' => 'C'], $currency->id),
                'deleting' => $repository->deleteOne($currency->id),
            };
        } finally {
            Currency::setEventDispatcher($events);
        }

        self::assertTrue($called);
        self::assertFalse($result);
        self::assertSame($before, DB::transactionLevel());
        $this->assertDatabaseHas('currencies', ['id' => $currency->id, 'symbol' => 'A']);
        $this->assertDatabaseMissing('currencies', ['code' => 'ZZY']);
    }

    public function test_accepted_writes_commit_at_the_callers_transaction_level(): void
    {
        $repository = app(CurrencyRepository::class);
        $before = DB::transactionLevel();
        $currency = $repository->createOne(['code' => 'ZZY', 'symbol' => 'A', 'exchange_rate' => 1, 'is_active' => 1]);
        self::assertInstanceOf(Currency::class, $currency);
        self::assertTrue($currency->exists);
        self::assertTrue($repository->updateOne(['symbol' => 'B'], $currency->id));
        $this->assertDatabaseHas('currencies', ['id' => $currency->id, 'symbol' => 'B']);
        self::assertTrue($repository->deleteOne($currency->id));
        $this->assertDatabaseMissing('currencies', ['code' => 'ZZY']);
        self::assertSame($before, DB::transactionLevel());
    }
}
