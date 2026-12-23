<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require __DIR__.'/bootstrap.php';

$paths = [
    'Modules/Cart/Database/migrations/2026_12_23_000100_add_purchase_cycle_to_carts_table.php',
    'Modules/Invoice/Database/migrations/2026_12_23_000200_create_checkout_sessions_table.php',
    'Modules/Payment/Database/migrations/2026_12_23_010000_create_checkout_payment_operations_table.php',
];

function migrateCheckout(array $paths): void
{
    check(Artisan::call('migrate', ['--path' => $paths, '--force' => true]) === 0, Artisan::output());
}

Migrator::withoutMigrations($paths);
require __DIR__.'/prepare.php';
Migrator::withoutMigrations([]);

check(! Schema::hasTable('checkout_sessions') && ! Schema::hasColumn('carts', 'purchase_cycle'), 'Expected the pre-upgrade schema');
check(DB::table('tenants')->sole()->code === 'checkout-race' && ! DB::table('invoices')->exists(), 'Expected an unused test store');
$buyer = [
    'tenant_id' => 1, 'user_id' => DB::table('users')->where('username', 'test_buyer')->sole()->id,
    'currency_id' => DB::table('currencies')->sole()->id,
];
$cartId = DB::table('carts')->insertGetId($buyer + ['subtotal' => '10.00', 'grand_total' => '10.00', 'expires_at' => now()->addDay()]);
DB::table('cart_items')->insert(['cart_id' => $cartId, 'tenant_id' => 1, 'variant_id' => 1, 'quantity' => 1, 'unit_price' => '10.00', 'line_total' => '10.00']);
DB::table('carts')->insert($buyer + ['expires_at' => now()->subDay()]);
foreach (['prior-key', null, null] as $key) {
    DB::table('invoices')->insert($buyer + ['idempotency_key' => $key, 'subtotal' => '10.00', 'grand_total' => '10.00', 'amount_due' => '10.00']);
}
DB::table('order_drafts')->insert($buyer + [
    'public_id' => Str::uuid(), 'request_key' => Str::uuid(), 'expires_at' => now()->addHour(),
    'lines' => json_encode([['variant_id' => 1, 'quantity' => 1]], JSON_THROW_ON_ERROR),
]);

$snapshot = static fn () => json_encode(array_map(
    static fn (string $table) => DB::table($table)->orderBy('id')->get(),
    ['carts', 'cart_items', 'invoices', 'order_drafts'],
), JSON_THROW_ON_ERROR);
$before = $snapshot();
$verify = static function (): void {
    check(DB::table('invoices')->whereNull('checkout_session_id')->count() === 3, 'Historical invoices were attached');
    check(DB::table('carts')->where('basket_version', 1)->distinct()->count('purchase_cycle') === 2, 'Cart backfill failed');
    check(! DB::table('checkout_payment_operations')->exists(), 'Legacy invoice was scheduled for payment');
};

migrateCheckout($paths);
$verify();
check(Artisan::call('migrate:rollback', ['--path' => $paths, '--force' => true]) === 0, Artisan::output());
check(! Schema::hasTable('checkout_sessions') && ! Schema::hasTable('checkout_keys') && ! Schema::hasTable('checkout_payment_operations'), 'Rollback left tables');
check($snapshot() === $before, 'Legacy data changed');
migrateCheckout($paths);
$verify();
echo "PASS upgrade, rollback and re-apply preserving one active and one expired cart, one line, three invoices and one draft.\n";
