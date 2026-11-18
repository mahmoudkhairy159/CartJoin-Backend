<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class OrderMySqlLockTest extends TestCase
{
    public function test_staff_transition_waits_for_competing_writer_and_rechecks_committed_status(): void
    {
        $schema = getenv('CARTJOIN_LOCK_TEST_SCHEMA');
        if (! $schema) {
            $this->markTestSkipped('Set CARTJOIN_LOCK_TEST_SCHEMA to run the two-connection InnoDB check.');
        }

        $config = config('database.connections.mysql');
        $config['database'] = $schema;
        $config['prefix'] = 'cj_lock_'.bin2hex(random_bytes(8)).'_';
        config(['database.connections.order_writer' => $config, 'database.connections.order_reader' => $config]);
        $previous = DB::getDefaultConnection();
        $tables = Schema::connection('order_writer');
        $writer = DB::connection('order_writer');
        $tables->create('tenants', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
        });
        $tables->create('orders', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedTinyInteger('status');
        });

        try {
            DB::setDefaultConnection('order_reader');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            $writer->table('tenants')->insert(['id' => 1]);
            $writer->table('orders')->insert(['id' => 1, 'tenant_id' => 1, 'status' => OrderStatusCode::PENDING->value]);
            $stale = Order::query()->findOrFail(1);
            $writer->beginTransaction();
            $writer->table('orders')->where('id', 1)->update(['status' => OrderStatusCode::CANCELLED->value]);
            $orders = app(OrderServiceInterface::class);

            try {
                $orders->updateStatus($stale, OrderStatus::CONFIRMED, new TenantAdmin);
                $this->fail('The competing writer must block the transition.');
            } catch (QueryException $error) {
                $this->assertSame(1205, $error->errorInfo[1]);
            }

            $writer->commit();
            $this->expectException(InvalidOrderStatusTransitionException::class);
            $orders->updateStatus($stale, OrderStatus::CONFIRMED, new TenantAdmin);
        } finally {
            $writer->rollBack();
            DB::setDefaultConnection($previous);
            $tables->drop('orders');
            $tables->drop('tenants');
            DB::purge('order_writer');
            DB::purge('order_reader');
        }
    }
}
