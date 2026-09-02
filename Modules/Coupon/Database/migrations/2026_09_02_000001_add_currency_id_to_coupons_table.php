<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Coupons of type `fixed` carry a monetary value, but the row never knew
     * which currency it was denominated in — the admin UI could only render a
     * bare number. Adds the nullable FK plus a one-time backfill from each
     * tenant's `tenant_settings.currency_id` so existing rows keep rendering.
     */
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->unsignedBigInteger('currency_id')->nullable()->after('tenant_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->nullOnDelete();
        });

        $tenantCurrencies = DB::table('tenant_settings')
            ->whereNotNull('currency_id')
            ->pluck('currency_id', 'tenant_id');

        foreach ($tenantCurrencies as $tenantId => $currencyId) {
            DB::table('coupons')
                ->where('tenant_id', $tenantId)
                ->whereNull('currency_id')
                ->update(['currency_id' => $currencyId]);
        }
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropForeign(['currency_id']);
            $table->dropColumn('currency_id');
        });
    }
};
