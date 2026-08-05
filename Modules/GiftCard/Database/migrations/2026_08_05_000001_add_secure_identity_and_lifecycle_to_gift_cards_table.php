<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->string('code')->nullable()->change();
            $table->decimal('initial_balance', 10, 2)->default('0.00')->change();
            $table->decimal('current_balance', 10, 2)->default('0.00')->change();
        });

        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('tenant_id');
            $table->tinyInteger('card_type')->nullable()->after('type');
            $table->string('code_digest', 64)->nullable()->after('code');
            $table->string('code_prefix', 8)->nullable()->after('code_digest');
            $table->string('code_last_four', 4)->nullable()->after('code_prefix');
            $table->unsignedBigInteger('owner_user_id')->nullable()->after('purchaser_user_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable()->after('order_id');
            $table->json('policy_snapshot')->nullable()->after('gift_message');
            $table->string('idempotency_key')->nullable()->after('policy_snapshot');
            $table->string('purchase_source_key')->nullable()->after('idempotency_key');
            $table->tinyInteger('lifecycle_status')->nullable()->after('purchase_source_key');
            $table->timestamp('activated_at')->nullable()->after('expires_at');
            $table->timestamp('claimed_at')->nullable()->after('activated_at');
            $table->timestamp('delivered_at')->nullable()->after('claimed_at');
            $table->timestamp('suspended_at')->nullable()->after('delivered_at');
            $table->timestamp('cancelled_at')->nullable()->after('suspended_at');
            $table->timestamp('depleted_at')->nullable()->after('cancelled_at');
            $table->timestamp('legacy_quarantined_at')->nullable()->after('depleted_at');
            $table->string('legacy_quarantine_reason')->nullable()->after('legacy_quarantined_at');
            $table->unsignedInteger('lock_version')->default(0)->after('legacy_quarantine_reason');
            $table->json('metadata')->nullable()->after('lock_version');

            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 'code_digest']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'purchase_source_key']);
            $table->index(['tenant_id', 'currency_id', 'status']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('gift_cards')->whereNull('code')->update(['code' => \Illuminate\Support\Facades\DB::raw('public_id')]);
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'public_id']);
            $table->dropUnique(['tenant_id', 'code_digest']);
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropUnique(['tenant_id', 'purchase_source_key']);
            $table->dropIndex(['tenant_id', 'currency_id', 'status']);
            $table->dropIndex(['tenant_id', 'owner_user_id']);
            $table->dropIndex(['tenant_id', 'expires_at']);
            $table->dropColumn([
                'public_id', 'card_type', 'code_digest', 'code_prefix', 'code_last_four',
                'owner_user_id', 'purchase_order_id', 'policy_snapshot',
                'idempotency_key', 'purchase_source_key', 'lifecycle_status', 'activated_at',
                'claimed_at', 'delivered_at', 'suspended_at', 'cancelled_at',
                'depleted_at', 'legacy_quarantined_at',
                'legacy_quarantine_reason', 'lock_version', 'metadata',
            ]);
            $table->string('code')->nullable(false)->change();
            $table->decimal('initial_balance', 12, 2)->default(0)->change();
            $table->decimal('current_balance', 12, 2)->default(0)->change();
        });
    }
};
