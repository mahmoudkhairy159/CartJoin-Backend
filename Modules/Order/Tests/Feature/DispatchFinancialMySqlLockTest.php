<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Payment\App\Repositories\PaymentRepository;
use Tests\TestCase;

final class DispatchFinancialMySqlLockTest extends TestCase
{
    public function test_payment_writer_waits_for_the_same_store_lock_as_fulfillment(): void
    {
        $schema = getenv('CARTJOIN_LOCK_TEST_SCHEMA');
        if (! $schema) {
            $this->markTestSkipped('Set CARTJOIN_LOCK_TEST_SCHEMA for the two-connection InnoDB check.');
        }
        $config = config('database.connections.mysql');
        $config['database'] = $schema;
        $config['prefix'] = 'cj_tender_'.bin2hex(random_bytes(8)).'_';
        config(['database.connections.tender_writer' => $config, 'database.connections.tender_reader' => $config]);
        $previous = DB::getDefaultConnection();
        $tables = Schema::connection('tender_writer');
        $writer = DB::connection('tender_writer');
        $tables->create('tenants', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
        });
        $tables->create('payments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('tenant_id');
        });
        try {
            $writer->table('tenants')->insert(['id' => 1]);
            $writer->table('payments')->insert(['id' => 1, 'tenant_id' => 1]);
            DB::setDefaultConnection('tender_reader');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            $writer->beginTransaction();
            $writer->table('tenants')->where('id', 1)->lockForUpdate()->first();
            try {
                DB::transaction(fn () => app(PaymentRepository::class)->findByIdGlobalForUpdate(1));
                self::fail('Expected the retained store lock to block payment mutation');
            } catch (QueryException $error) {
                self::assertSame(1205, $error->errorInfo[1]);
            }
            $writer->commit();
            $payment = DB::transaction(fn () => app(PaymentRepository::class)->findByIdGlobalForUpdate(1));
            self::assertSame(1, (int) $payment->tenant_id);
        } finally {
            $writer->rollBack();
            DB::setDefaultConnection($previous);
            $tables->drop('payments');
            $tables->drop('tenants');
            DB::purge('tender_writer');
            DB::purge('tender_reader');
        }
    }
}
