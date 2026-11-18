<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class OrderRewardSchemaTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    private function order(): Order
    {
        return Order::factory()->create(['tenant_id' => Tenant::factory()->create()->id,
            'currency_id' => Currency::factory()->create()->id, 'user_id' => null, 'vendor_id' => null]);
    }

    private function work(Order $order): array
    {
        return ['tenant_id' => $order->tenant_id, 'order_id' => $order->id,
            'source_hash' => str_repeat('a', 64), 'available_at' => now()];
    }

    public function test_cross_tenant_order_work_is_rejected_by_the_database(): void
    {
        $order = $this->order();
        $row = $this->work($order);
        $row['tenant_id'] = Tenant::factory()->create()->id;
        $this->expectException(QueryException::class);
        DB::table('loyalty_order_reconciliations')->insert($row);
    }

    public function test_one_order_cannot_have_duplicate_work_rows(): void
    {
        $row = $this->work($this->order());
        DB::table('loyalty_order_reconciliations')->insert($row);
        $this->expectException(QueryException::class);
        DB::table('loyalty_order_reconciliations')->insert($row);
    }

    public function test_reversal_preserves_order_and_existing_loyalty_ledger(): void
    {
        $order = $this->order();
        DB::table('loyalty_order_reconciliations')->insert($this->work($order));
        $before = DB::table('loyalty_transactions')->count();
        $migration = require module_path('Loyalty', 'Database/migrations/2026_11_18_235300_create_loyalty_order_reconciliations_table.php');
        $migration->down();
        self::assertSame(1, Order::whereKey($order->id)->count());
        self::assertSame($before, DB::table('loyalty_transactions')->count());
        $migration->up();
        self::assertSame(0, DB::table('loyalty_order_reconciliations')->count());
    }
}
