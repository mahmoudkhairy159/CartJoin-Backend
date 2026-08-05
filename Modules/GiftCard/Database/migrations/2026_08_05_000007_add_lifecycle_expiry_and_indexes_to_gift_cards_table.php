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
            // Distinct from the policy-driven `expires_at` deadline: this records
            // when the expiry transition actually ran, so the deadline itself is
            // never overwritten by the lifecycle state machine.
            $table->timestamp('expired_at')->nullable()->after('depleted_at');

            // The 000001 indexes target the legacy `status` column; every query in
            // the module filters `lifecycle_status`.
            $table->index(['tenant_id', 'lifecycle_status'], 'gift_cards_tenant_lifecycle_index');
            $table->index(['tenant_id', 'currency_id', 'lifecycle_status'], 'gift_cards_tenant_currency_lifecycle_index');
            $table->index(['tenant_id', 'lifecycle_status', 'expires_at'], 'gift_cards_tenant_lifecycle_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->dropIndex('gift_cards_tenant_lifecycle_index');
            $table->dropIndex('gift_cards_tenant_currency_lifecycle_index');
            $table->dropIndex('gift_cards_tenant_lifecycle_expiry_index');
            $table->dropColumn('expired_at');
        });
    }
};
