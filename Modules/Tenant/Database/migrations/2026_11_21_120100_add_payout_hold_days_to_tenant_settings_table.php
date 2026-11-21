<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BE-4: tenant payout hold window in days. Nullable — the effective
     * value falls back to the tenant's return window when unset, and to 14
     * days when neither exists (resolved in the SettlementPayout hold
     * policy, never defaulted at write time so return-window changes keep
     * flowing through).
     */
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table): void {
            $table->integer('payout_hold_days')->nullable()->after('return_window_days');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table): void {
            $table->dropColumn('payout_hold_days');
        });
    }
};
