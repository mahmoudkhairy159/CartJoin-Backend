<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cart\App\Models\Cart;
use Modules\Category\App\Models\Category;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class CrossModuleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogue_cart_and_order_queries_keep_one_tenant_end_to_end(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);

        Schema::disableForeignKeyConstraints();
        try {
            DB::table('categories')->insert([
                ['id' => 7701, 'tenant_id' => $first->id, 'is_active' => 1, 'sort_order' => 1],
                ['id' => 7702, 'tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 1],
            ]);
            DB::table('carts')->insert([
                ['id' => 7711, 'tenant_id' => $first->id, 'user_id' => 999001, 'currency_id' => 999001],
                ['id' => 7712, 'tenant_id' => $second->id, 'user_id' => 999002, 'currency_id' => 999001],
            ]);
            DB::table('orders')->insert([
                ['id' => 7721, 'tenant_id' => $first->id, 'order_number' => 'TENANT-A', 'currency_id' => 999001, 'payable_total' => '0.00'],
                ['id' => 7722, 'tenant_id' => $second->id, 'order_number' => 'TENANT-B', 'currency_id' => 999001, 'payable_total' => '0.00'],
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        app(TenantContextInterface::class)->run(
            $first,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            function () use ($first, $second): void {
                foreach ([Category::class, Cart::class, Order::class] as $model) {
                    self::assertSame(1, $model::query()->where('tenant_id', $first->id)->count());
                    self::assertSame(0, $model::query()->where('tenant_id', $second->id)->count());
                }
            },
        );
    }
}
