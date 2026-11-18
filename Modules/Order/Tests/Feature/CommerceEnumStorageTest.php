<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CommerceEnumStorageTest extends TestCase
{
    public static function engines(): array
    {
        return [['sqlite'], ['mysql']];
    }

    #[DataProvider('engines')]
    public function test_populated_lifecycle_columns_and_related_rows_round_trip(string $engine): void
    {
        $schema = getenv('CARTJOIN_ENUM_TEST_SCHEMA');
        if ($engine === 'mysql' && ! $schema) {
            $this->markTestSkipped('Set CARTJOIN_ENUM_TEST_SCHEMA to an isolated MySQL schema.');
        }

        $previous = DB::getDefaultConnection();
        $connection = config("database.connections.{$engine}");
        $connection['database'] = $engine === 'mysql' ? $schema : ':memory:';
        $connection['prefix'] = 'enum_'.bin2hex(random_bytes(4)).'_';
        config(['database.connections.enum_test' => $connection]);
        DB::setDefaultConnection('enum_test');

        try {
            Schema::create('orders', function (Blueprint $table): void {
                $table->id();
                $table->enum('status', ['pending', 'delivered'])->default('pending');
                $table->enum('payment_status', ['pending', 'paid'])->default('pending');
                $table->enum('shipping_status', ['pending', 'shipped'])->default('pending');
                $table->index('status');
            });
            Schema::create('order_addresses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->enum('type', ['billing', 'shipping'])->default('shipping');
            });
            foreach (['payments' => 'paid', 'payment_intents' => 'succeeded'] as $table => $example) {
                Schema::create($table, function (Blueprint $columns) use ($example): void {
                    $columns->id();
                    $columns->enum('status', ['pending', $example])->default('pending');
                });
            }
            Schema::create('payment_gateways', function (Blueprint $table): void {
                $table->id();
                $table->enum('provider', ['cod', 'bank_transfer', 'paymob'])->default('cod');
                $table->unique('provider');
            });

            DB::table('orders')->insert(['id' => 1, 'status' => 'delivered', 'payment_status' => 'paid', 'shipping_status' => 'shipped']);
            DB::table('order_addresses')->insert(['id' => 1, 'order_id' => 1, 'type' => 'billing']);
            DB::table('payments')->insert(['id' => 1, 'status' => 'paid']);
            DB::table('payment_intents')->insert(['id' => 1, 'status' => 'succeeded']);
            DB::table('payment_gateways')->insert(['id' => 1, 'provider' => 'paymob']);

            $orders = require base_path('Modules/Order/Database/migrations/2026_11_18_161000_normalize_order_enum_storage.php');
            $payments = require base_path('Modules/Payment/Database/migrations/2026_11_18_161010_normalize_payment_enum_storage.php');
            $orders->up();
            $payments->up();

            $order = Order::withoutGlobalScopes()->firstOrFail();
            $this->assertSame(5, (int) $order->getRawOriginal('status'));
            $this->assertSame(OrderStatus::DELIVERED, $order->status);
            $this->assertSame('paid', $order->payment_status->value);
            $this->assertSame('shipped', $order->shipping_status->value);
            $this->assertSame('billing', OrderAddress::withoutGlobalScopes()->firstOrFail()->type);
            $this->assertSame(PaymentStatus::PAID, Payment::withoutGlobalScopes()->firstOrFail()->status);
            $this->assertSame(PaymentIntentStatus::SUCCEEDED, PaymentIntent::withoutGlobalScopes()->firstOrFail()->status);
            $this->assertSame(PaymentGatewayProvider::PAYMOB, PaymentGateway::withoutGlobalScopes()->firstOrFail()->provider);
            $this->assertTrue(Schema::hasIndex('payment_gateways', ['provider'], 'unique'));
            $this->assertTrue(Schema::hasIndex('orders', ['status']));
            $order->timestamps = false;
            $order->status = OrderStatus::SHIPPED;
            $order->saveQuietly();

            $payments->down();
            $orders->down();
            $this->assertSame('shipped', DB::table('orders')->value('status'));
            $this->assertSame('paid', DB::table('payments')->value('status'));
            $this->assertSame('succeeded', DB::table('payment_intents')->value('status'));
            $this->assertSame('paymob', DB::table('payment_gateways')->value('provider'));
            $this->assertSame('billing', DB::table('order_addresses')->value('type'));
        } finally {
            foreach (['order_addresses', 'orders', 'payments', 'payment_intents', 'payment_gateways'] as $table) {
                Schema::dropIfExists($table);
            }
            DB::setDefaultConnection($previous);
            DB::purge('enum_test');
        }
    }
}
