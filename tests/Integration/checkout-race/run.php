<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
require __DIR__.'/request.php';

function race(string $path, array $headers, array $body, string $key, bool $same): void
{
    $barrier = bin2hex(random_bytes(16));
    $workers = $connections = $statuses = [];
    try {
        foreach ([$key, $same ? $key : (string) Str::uuid()] as $slot => $requestKey) {
            // Credentials and addresses travel only through stdin.
            $worker = new Process([PHP_BINARY, __DIR__.'/worker.php']);
            $worker->setInput(json_encode([$path, $headers, $body, $requestKey, $barrier, $slot], JSON_THROW_ON_ERROR));
            $worker->start();
            $workers[] = $worker;
        }

        foreach ($workers as $worker) {
            $worker->wait();
            check($worker->isSuccessful(), "Worker failed on $path: ".$worker->getErrorOutput().$worker->getOutput());
            [$connections[], $statuses[]] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }
        sort($statuses);
        $confirm = str_ends_with($path, 'checkout');
        check($connections[0] !== $connections[1], 'Expected independent MySQL connections');
        check($statuses === ($confirm ? [200, 201] : [200, 200]), "Unexpected $path statuses ".implode(',', $statuses));
        printf("%s connections %s, HTTP %s, both bodies discarded\n", str_ends_with($path, 'buy-again') ? 'buy-again' : $path, implode('/', $connections), implode('/', $statuses));
    } finally {
        foreach ($workers as $slot => $worker) {
            $worker->stop(1);
            $marker = sys_get_temp_dir().'/checkout-'.$barrier.$slot;
            if (is_file($marker)) {
                unlink($marker);
            }
        }
    }
}

function verifyPurchase(array $headers, string $prefix, array $body, string $key, int $count): void
{
    $session = DB::table('checkout_sessions')->where('purchase_cycle', $body['purchase_cycle'])->sole();
    check($session->public_id === $body['checkout_id'] && $session->confirmed_at !== null, 'Not confirmed');
    $invoice = DB::table('invoices')->where('checkout_session_id', $session->public_id)->sole();
    $orders = DB::table('orders')->where('invoice_id', $invoice->id)->orderBy('id')->get();
    $orderIds = $orders->pluck('id')->all();
    check($orders->count() === 2 && $orders->pluck('vendor_id')->unique()->count() === 2, 'Vendor split failed');
    check($invoice->grand_total === '20.00', 'Unexpected total');

    [, $recovery] = checkoutRequest($prefix.'checkout/recover', $headers);
    $recovered = collect($recovery['checkouts'])->sole('checkout_id', $session->public_id);
    check($recovered['invoice_id'] === $invoice->id && $recovered['order_ids'] === $orderIds, 'Could not recover without a key');
    [$status, $replay] = checkoutRequest($prefix.'checkout', $headers, $body, $key);
    check($status === 200 && $replay['invoice']['id'] === $invoice->id, 'Replay returned another invoice');
    check(array_column($replay['invoice']['orders'], 'id') === $orderIds, 'Replay returned other orders');
    check($recovered['payment_status'] === 'awaiting_confirmation' && $recovered['payment_status'] === $replay['payment']['status'] && ! $recovered['can_retry'], 'Inconsistent payment state');
    $payment = DB::table('payments')->where('invoice_id', $invoice->id)->sole();
    $operation = DB::table('checkout_payment_operations')->where('invoice_id', $invoice->id)->sole();
    check($operation->payment_intent_id === $payment->payment_intent_id && $payment->amount === '20.00', 'Unexpected COD intent or amount');
    check($operation->notified_at !== null, 'Notification work missing');
    foreach ($orders as $order) {
        $line = DB::table('order_items')->where('order_id', $order->id)->sole();
        $hold = DB::table('inventory_reservations')->where('referenceable_type', 'order')->where('referenceable_id', $order->id)->sole();
        check($line->variant_id === $hold->variant_id && $hold->quantity === 1, 'Unexpected line reservation');
    }

    foreach (['invoices', 'checkout_sessions', 'payment_intents', 'payments', 'checkout_payment_operations'] as $table) {
        check(DB::table($table)->count() === $count, "Unexpected $table count");
    }
    foreach (['orders', 'order_items', 'inventory_reservations', 'notification_deliveries'] as $table) {
        check(DB::table($table)->count() === 2 * $count, "Unexpected $table count");
    }
    foreach (['wallet_holds', 'gift_card_reservations', 'coupon_redemptions', 'notification_delivery_attempts'] as $table) {
        check(! DB::table($table)->exists(), "Unexpected $table effect");
    }
    foreach ([1, 2] as $variant) {
        $balance = DB::table('inventory_balances')->where('variant_id', $variant)->sole();
        check($balance->on_hand === 100 && $balance->reserved === $count, 'Stock changed twice');
    }
    check(DB::table('cart_items')->count() === 0, 'Cart was not consumed');
    printf("PASS invoice %d orders %s, %s, %d COD payments, %d reservations total\n",
        $invoice->id, implode('/', $orderIds), $recovered['payment_status'], $count, 2 * $count);
}

check(DB::table('tenants')->sole()->code === 'checkout-race' && ! DB::table('invoices')->exists(), 'Expected an unused fixture');
$count = 0;
foreach ([true, false] as $guest) {
    $prefix = $guest ? 'guest/' : '';
    [, $login] = $guest ? checkoutRequest('guest/session', [], [])
        : checkoutRequest('auth/login', [], ['identity' => '01012345677', 'password' => 'TestBuyer@123']);
    $headers = $guest ? ['X-Guest-Token' => $login['token']] : ['Authorization' => 'Bearer '.$login['token']];
    foreach ([1, 2] as $variant) {
        checkoutRequest($prefix.'cart/items', $headers, ['variant_id' => $variant, 'quantity' => 1]);
    }

    foreach ([true, false] as $sameKey) {
        printf("\n%s, %s keys\n", $guest ? 'guest' : 'signed in', $sameKey ? 'identical' : 'different');
        if (! $sameKey) {
            [, $empty] = checkoutRequest($prefix.'cart', $headers);
            $repeat = $prefix.'checkout/'.$body['checkout_id'].'/buy-again';
            $reference = Arr::only($empty, ['purchase_cycle', 'basket_version']);
            race($repeat, $headers, $reference, (string) Str::uuid(), true);
            // Late start and confirmation A while B is in the reused cart.
            [, $lateStart] = checkoutRequest($prefix.'checkout/start', $headers, $start, $key);
            check($lateStart['status'] === 'confirmed' && $lateStart['invoice_id'] === $firstInvoice, 'Old start rebound to B');
            [, $late] = checkoutRequest($prefix.'checkout', $headers, $body, $key);
            check($late['invoice']['id'] === $firstInvoice, 'Replayed a different invoice');
            [, $refilled] = checkoutRequest($prefix.'cart', $headers);
            check($refilled['id'] === $empty['id'] && count($refilled['items']) === 2
                && array_sum(array_column($refilled['items'], 'quantity')) === 2, 'Duplicate or lost refill');
            check($refilled['purchase_cycle'] !== $body['purchase_cycle'], 'Cycle reused');
        }
        [, $methods] = checkoutRequest($prefix.'cart/shipping-estimate', $headers, [
            'address' => ['country' => 'EG', 'region' => 'Cairo', 'city' => 'Cairo'],
        ]);
        $method = $methods[0];
        $quote = $method['quote'];
        $start = Arr::only($quote, ['purchase_cycle', 'basket_version']);
        $key = (string) Str::uuid();
        race($prefix.'checkout/start', $headers, $start, $key, $sameKey);
        [, $resumed] = checkoutRequest($prefix.'checkout/start', $headers, $start, $key);
        check($resumed['status'] === 'open' && $resumed['invoice_id'] === null, 'Could not recover lost start');
        check(DB::table('checkout_sessions')->where('purchase_cycle', $start['purchase_cycle'])->count() === 1, 'Duplicate start');
        $body = $start + [
            'checkout_id' => $resumed['checkout_id'], 'quote_revision' => $quote['revision'],
            'tender_revision' => $quote['tender_revision'], 'quoted_external_payment_due' => $quote['external_payment_due'],
            'wallet_hold_public_id' => null, 'payment_method' => 'cod',
            'shipping_method_id' => $method['id'], 'quoted_shipping_cost' => $method['cost'],
            'shipping_address' => ['first_name' => 'Test', 'last_name' => 'Buyer', 'phone' => '01012345678',
                'country' => 'EG', 'state' => 'Cairo', 'city' => 'Cairo', 'address_line_1' => 'Test Street'],
        ];
        race($prefix.'checkout', $headers, $body, $key, $sameKey);
        verifyPurchase($headers, $prefix, $body, $key, ++$count);
        if ($sameKey) {
            $firstInvoice = DB::table('invoices')->where('checkout_session_id', $body['checkout_id'])->sole()->id;
            $firstBody = $body;
            $firstKey = $key;
        } else {
            verifyPurchase($headers, $prefix, $firstBody, $firstKey, $count);
        }
    }
}

// Confirm the database independently enforces all three invariants. Each
// probe changes other unique columns, so a different index cannot mask a gap.
check(DB::table('checkout_keys')->count() === 14, 'Unexpected number of scoped request bindings');
foreach ([
    'checkout_sessions' => ['public_id' => (string) Str::uuid()],
    'checkout_keys' => ['input_hash' => hash('sha256', 'changed')],
    'invoices' => ['invoice_number' => null, 'idempotency_key' => null, 'sequence_ordinal' => null],
] as $table => $changes) {
    $row = Arr::except((array) DB::table($table)->orderBy('id')->first(), ['id']);
    DB::beginTransaction();
    try {
        DB::table($table)->insert($changes + $row);
        throw new RuntimeException("MySQL accepted duplicate $table row");
    } catch (UniqueConstraintViolationException $e) {
        check($e->errorInfo[1] === 1062, 'Expected duplicate-key rejection');
    } finally {
        DB::rollBack();
    }
}
echo "PASS MySQL rejected duplicate checkout cycle, scoped key and checkout invoice.\n";
