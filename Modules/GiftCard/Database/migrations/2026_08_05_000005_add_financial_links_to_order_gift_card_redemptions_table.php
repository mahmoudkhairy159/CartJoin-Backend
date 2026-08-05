<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_gift_card_redemptions', function (Blueprint $table): void {
            $table->decimal('amount_used', 10, 2)->default('0.00')->change();
        });
        Schema::table('order_gift_card_redemptions', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('currency_id')->nullable()->after('gift_card_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('gift_card_transaction_id')->nullable()->after('currency_id')->constrained('gift_card_transactions')->restrictOnDelete();
            $table->decimal('restored_amount', 10, 2)->default('0.00')->after('amount_used');
            $table->json('allocation_metadata')->nullable()->after('restored_amount');

            $table->unique('gift_card_transaction_id');
            $table->index(['tenant_id', 'currency_id']);
            $table->index(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::table('order_gift_card_redemptions', function (Blueprint $table): void {
            $table->dropUnique(['gift_card_transaction_id']);
            $table->dropIndex(['tenant_id', 'currency_id']);
            $table->dropIndex(['tenant_id', 'order_id']);
            $table->dropForeign(['tenant_id']);
            $table->dropForeign(['currency_id']);
            $table->dropForeign(['gift_card_transaction_id']);
            $table->dropColumn([
                'tenant_id', 'currency_id', 'gift_card_transaction_id',
                'restored_amount', 'allocation_metadata',
            ]);
            $table->decimal('amount_used', 12, 2)->default(0)->change();
        });
    }
};
