<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('wallet_holds')->selectRaw('1')->where('status', 1)->whereNull('order_id')
            ->whereNotNull('cart_id')->groupBy('tenant_id', 'cart_id')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates || DB::table('wallet_accounts')->whereColumn('held_balance', '>', 'balance')->exists()
            || DB::table('order_wallet_payments')->whereColumn('captured_amount', '>', 'wallet_amount')->exists()) {
            throw new RuntimeException('Resolve conflicting wallet holds, projections or captured tender amounts before this migration.');
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE wallet_holds ADD active_cart_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status = 1 AND order_id IS NULL THEN cart_id END) STORED, ADD UNIQUE INDEX wh_active_cart (tenant_id, active_cart_id)');
        } else {
            DB::statement('CREATE UNIQUE INDEX wh_active_cart ON wallet_holds (tenant_id, cart_id) WHERE order_id IS NULL AND status = 1');
        }
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE wallet_accounts ADD CONSTRAINT wa_held_within_balance CHECK (held_balance <= balance)');
            DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_capture_limit CHECK (captured_amount <= wallet_amount)');
        } else {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::statement("CREATE TRIGGER wa_held_limit_{$operation} BEFORE {$operation} ON wallet_accounts WHEN NEW.held_balance > NEW.balance BEGIN SELECT RAISE(ABORT, 'invalid wallet held balance'); END");
                DB::statement("CREATE TRIGGER owp_capture_limit_{$operation} BEFORE {$operation} ON order_wallet_payments WHEN NEW.captured_amount > NEW.wallet_amount BEGIN SELECT RAISE(ABORT, 'invalid captured amount'); END");
            }
        }

        Schema::create('wallet_cart_commands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('idempotency_key', 128);
            $table->char('payload_hash', 64);
            $table->json('response');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'user_id', 'idempotency_key'], 'wcc_customer_command');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_cart_commands');
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE wallet_holds DROP INDEX wh_active_cart, DROP COLUMN active_cart_id');
        } else {
            DB::statement('DROP INDEX wh_active_cart');
        }
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::statement("DROP TRIGGER wa_held_limit_{$operation}");
                DB::statement("DROP TRIGGER owp_capture_limit_{$operation}");
            }
        } else {
            $drop = DB::getDriverName() === 'mysql' ? 'DROP CHECK' : 'DROP CONSTRAINT';
            DB::statement("ALTER TABLE wallet_accounts {$drop} wa_held_within_balance");
            DB::statement("ALTER TABLE order_wallet_payments {$drop} owp_capture_limit");
        }
    }
};
