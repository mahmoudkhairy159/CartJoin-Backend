<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GiftCard\App\Services\GiftCardRedemptionService;
use Tests\TestCase;

final class GiftCardConsumeMySqlLockTest extends TestCase
{
    public function test_consumption_holds_card_lock_before_waiting_for_reservation_lock(): void
    {
        $schema = getenv('CARTJOIN_LOCK_TEST_SCHEMA');
        if (! $schema) {
            $this->markTestSkipped('Set CARTJOIN_LOCK_TEST_SCHEMA for the isolated two-connection InnoDB check.');
        }
        $config = config('database.connections.mysql');
        $config['database'] = $schema;
        $config['prefix'] = 'cj_giftlock_'.bin2hex(random_bytes(8)).'_';
        config(['database.connections.gift_lock_writer' => $config, 'database.connections.gift_lock_reader' => $config]);
        $previous = DB::getDefaultConnection();
        $tables = Schema::connection('gift_lock_writer');
        $writer = DB::connection('gift_lock_writer');
        $definitions = [
            'tenants' => [], 'orders' => ['tenant_id'], 'gift_cards' => ['tenant_id'],
            'gift_card_reservations' => ['tenant_id', 'order_id', 'gift_card_id'],
        ];
        $created = [];
        try {
            foreach ($definitions as $name => $columns) {
                $tables->create($name, function (Blueprint $table) use ($columns): void {
                    $table->engine = 'InnoDB';
                    $table->id();
                    foreach ($columns as $column) {
                        $table->unsignedBigInteger($column);
                    }
                });
                $created[] = $name;
            }
            $writer->table('tenants')->insert(['id' => 1]);
            $writer->table('orders')->insert(['id' => 1, 'tenant_id' => 1]);
            $writer->table('gift_cards')->insert(['id' => 1, 'tenant_id' => 1]);
            $writer->table('gift_card_reservations')->insert(['id' => 1, 'tenant_id' => 1, 'order_id' => 1, 'gift_card_id' => 1]);
            DB::setDefaultConnection('gift_lock_reader');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            $writer->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $writer->beginTransaction();
            $writer->table('gift_card_reservations')->where('id', 1)->lockForUpdate()->first();
            $verified = false;
            DB::listen(function ($query) use ($writer, &$verified): void {
                if ($query->connectionName !== 'gift_lock_reader' || ! str_contains($query->sql, 'gift_cards')
                    || ! str_contains(strtolower($query->sql), 'for update')) {
                    return;
                }
                try {
                    $writer->table('gift_cards')->where('id', 1)->lockForUpdate()->first();
                    self::fail('The consumption transaction must already hold the card lock.');
                } catch (QueryException $error) {
                    self::assertSame(1205, $error->errorInfo[1]);
                    $verified = true;
                }
                // Abort before the reservation write: this test needs only locks,
                // and intentionally creates no financial ledger/schema fixtures.
                throw new \RuntimeException('card-before-reservation-verified');
            });
            try {
                app(GiftCardRedemptionService::class)->consume(1, 1, 'lock-proof');
                self::fail('The lock proof must roll back before financial mutation.');
            } catch (\RuntimeException $error) {
                self::assertSame('card-before-reservation-verified', $error->getMessage());
            }
            self::assertTrue($verified);
        } finally {
            if ($writer->transactionLevel() > 0) {
                $writer->rollBack();
            }
            DB::setDefaultConnection($previous);
            foreach (array_reverse($created) as $name) {
                $tables->drop($name);
            }
            DB::purge('gift_lock_writer');
            DB::purge('gift_lock_reader');
        }
    }
}
