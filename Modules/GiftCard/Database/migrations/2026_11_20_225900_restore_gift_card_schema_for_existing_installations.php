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
        $legacyCards = ! Schema::hasColumn('gift_cards', 'code_digest');
        $legacyLedger = ! Schema::hasColumn('gift_card_transactions', 'entry_type');
        $legacyRedemptions = ! Schema::hasColumn('order_gift_card_redemptions', 'tenant_id');

        if ($legacyCards) {
            Schema::table('gift_cards', function (Blueprint $table): void {
                $table->string('code')->nullable()->change();
                $table->decimal('initial_balance', 10, 2)->default('0.00')->change();
                $table->decimal('current_balance', 10, 2)->default('0.00')->change();
                $table->uuid('public_id')->nullable();
                $table->tinyInteger('card_type')->nullable();
                $table->string('code_digest', 64)->nullable();
                $table->string('code_prefix', 8)->nullable();
                $table->string('code_last_four', 4)->nullable();
                $table->unsignedBigInteger('owner_user_id')->nullable();
                $table->unsignedBigInteger('purchase_order_id')->nullable();
                $table->json('policy_snapshot')->nullable();
                $table->string('idempotency_key')->nullable();
                $table->string('purchase_source_key')->nullable();
                $table->tinyInteger('lifecycle_status')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->timestamp('claimed_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('suspended_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamp('depleted_at')->nullable();
                $table->timestamp('legacy_quarantined_at')->nullable();
                $table->string('legacy_quarantine_reason')->nullable();
                $table->unsignedInteger('lock_version')->default(0);
                $table->json('metadata')->nullable();
                $table->unique(['tenant_id', 'public_id']);
                $table->unique(['tenant_id', 'code_digest']);
                $table->unique(['tenant_id', 'idempotency_key']);
                $table->unique(['tenant_id', 'purchase_source_key']);
                $table->index(['tenant_id', 'currency_id', 'status']);
                $table->index(['tenant_id', 'owner_user_id']);
                $table->index(['tenant_id', 'expires_at']);
            });
        }
        if (! Schema::hasColumn('gift_cards', 'expired_at')) {
            Schema::table('gift_cards', function (Blueprint $table): void {
                $table->timestamp('expired_at')->nullable();
                $table->index(['tenant_id', 'lifecycle_status'], 'gift_cards_tenant_lifecycle_index');
                $table->index(['tenant_id', 'currency_id', 'lifecycle_status'], 'gift_cards_tenant_currency_lifecycle_index');
                $table->index(['tenant_id', 'lifecycle_status', 'expires_at'], 'gift_cards_tenant_lifecycle_expiry_index');
            });
        }
        if ($legacyLedger) {
            Schema::table('gift_card_transactions', function (Blueprint $table): void {
                $table->decimal('amount', 10, 2)->default('0.00')->change();
                $table->decimal('balance_after', 10, 2)->default('0.00')->change();
                $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
                $table->tinyInteger('entry_type')->nullable();
                $table->decimal('balance_before', 10, 2)->nullable();
                $table->string('idempotency_key')->nullable();
                $table->string('source_event_key')->nullable();
                $table->nullableMorphs('actor');
                $table->foreignId('reverses_transaction_id')->nullable()->constrained('gift_card_transactions')->restrictOnDelete();
                $table->timestamp('effective_at')->nullable();
                $table->json('metadata')->nullable();
                $table->unique(['tenant_id', 'idempotency_key']);
                $table->unique(['tenant_id', 'source_event_key']);
                $table->index(['tenant_id', 'gift_card_id', 'effective_at'], 'gct_tenant_card_eff_idx');
            });
        }
        if ($legacyRedemptions) {
            Schema::table('order_gift_card_redemptions', function (Blueprint $table): void {
                $table->decimal('amount_used', 10, 2)->default('0.00')->change();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
                $table->foreignId('gift_card_transaction_id')->nullable()->constrained('gift_card_transactions')->restrictOnDelete();
                $table->decimal('restored_amount', 10, 2)->default('0.00');
                $table->json('allocation_metadata')->nullable();
                $table->unique('gift_card_transaction_id');
                $table->index(['tenant_id', 'currency_id']);
                $table->index(['tenant_id', 'order_id']);
            });
        }
        if (collect(Schema::getColumns('order_gift_card_redemptions'))->firstWhere('name', 'tenant_id')['nullable'] ?? false) {
            DB::table('order_gift_card_redemptions')->whereNull('tenant_id')->eachById(function (object $row): void {
                $order = DB::table('orders')->where('id', $row->order_id)->first(['tenant_id', 'currency_id']);
                $card = DB::table('gift_cards')->where('id', $row->gift_card_id)->first(['tenant_id']);
                if ($order !== null && (int) $card?->tenant_id === (int) $order->tenant_id) {
                    DB::table('order_gift_card_redemptions')->where('id', $row->id)->whereNull('tenant_id')->update([
                        'tenant_id' => $order->tenant_id, 'currency_id' => $row->currency_id ?? $order->currency_id,
                    ]);
                }
            });
            if (DB::table('order_gift_card_redemptions')->whereNull('tenant_id')->exists()) {
                throw new RuntimeException('Review unresolved order gift-card redemption ownership before completing the schema upgrade.');
            }
            Schema::table('order_gift_card_redemptions', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        // These columns are part of the consolidated baseline. Removing them on
        // rollback would also remove pre-existing keys and financial history.
    }
};
