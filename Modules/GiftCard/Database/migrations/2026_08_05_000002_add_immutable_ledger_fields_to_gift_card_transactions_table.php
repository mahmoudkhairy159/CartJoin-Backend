<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_card_transactions', function (Blueprint $table): void {
            $table->decimal('amount', 10, 2)->default('0.00')->change();
            $table->decimal('balance_after', 10, 2)->default('0.00')->change();
        });
        Schema::table('gift_card_transactions', function (Blueprint $table): void {
            $table->foreignId('currency_id')->nullable()->after('gift_card_id')->constrained('currencies')->restrictOnDelete();
            $table->tinyInteger('entry_type')->nullable()->after('type');
            $table->decimal('balance_before', 10, 2)->nullable()->after('amount');
            $table->string('idempotency_key')->nullable()->after('balance_after');
            $table->string('source_event_key')->nullable()->after('idempotency_key');
            $table->nullableMorphs('actor');
            $table->unsignedBigInteger('reverses_transaction_id')->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->json('metadata')->nullable();

            $table->foreign('reverses_transaction_id')->references('id')->on('gift_card_transactions')->restrictOnDelete();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'source_event_key']);
            // Short name: default auto-name is exactly 64 chars; keep clear headroom.
            $table->index(
                ['tenant_id', 'gift_card_id', 'effective_at'],
                'gct_tenant_card_eff_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('gift_card_transactions', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropUnique(['tenant_id', 'source_event_key']);
            $table->dropIndex('gct_tenant_card_eff_idx');
            $table->dropForeign(['currency_id']);
            $table->dropForeign(['reverses_transaction_id']);
            $table->dropMorphs('actor');
            $table->dropColumn([
                'currency_id', 'entry_type', 'balance_before', 'idempotency_key',
                'source_event_key', 'reverses_transaction_id', 'effective_at',
                'metadata',
            ]);
            $table->decimal('amount', 12, 2)->default(0)->change();
            $table->decimal('balance_after', 12, 2)->default(0)->change();
        });
    }
};
