<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;
use PDO;
use RuntimeException;
use Tests\TestCase;

final class ShoppingMeasurementTransactionGuardTest extends TestCase
{
    public function test_an_ordinary_optional_failure_leaves_an_active_parent_available(): void
    {
        $this->parentConnectionStillActive(true);

        ShoppingMeasurementTransaction::failed(new RuntimeException('Optional storage missing.'));

        $this->assertTrue(request()->attributes->get('shopping_measurement.disabled'));
    }

    public function test_a_nested_deadlock_reaches_the_outer_business_retry_without_being_swallowed(): void
    {
        $deadlock = new DeadlockException('Deadlock found when trying to get lock.');
        try {
            ShoppingMeasurementTransaction::failed($deadlock);
            $this->fail('A deadlock must not be treated as a harmless optional failure.');
        } catch (DeadlockException $actual) {
            $this->assertSame($deadlock, $actual);
            $this->assertTrue(request()->attributes->get('shopping_measurement.disabled'));
        }
    }

    public function test_a_swallowed_engine_rollback_cannot_be_mistaken_for_a_committable_parent(): void
    {
        $this->parentConnectionStillActive(false);

        try {
            ShoppingMeasurementTransaction::assertUsable();
            $this->fail('Native engine rollback must invalidate the enclosing purchase transaction.');
        } catch (DeadlockException) {
            $this->assertTrue(request()->attributes->get('shopping_measurement.disabled'));
        }
    }

    private function parentConnectionStillActive(bool $active): void
    {
        $pdo = Mockery::mock(PDO::class);
        $pdo->shouldReceive('inTransaction')->once()->andReturn($active);
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->once()->andReturn($pdo);
        DB::shouldReceive('transactionLevel')->once()->andReturn(1);
        DB::shouldReceive('connection')->once()->andReturn($connection);
    }
}
