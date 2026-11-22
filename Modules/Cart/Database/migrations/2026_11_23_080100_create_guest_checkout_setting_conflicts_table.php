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
        Schema::create('guest_checkout_setting_conflicts', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedTinyInteger('storefront_enabled');
            $table->unsignedTinyInteger('legacy_enabled');
            $table->timestamp('captured_at');
        });

        // Both old write paths could be used deliberately. Without publish history,
        // a mismatch is evidence for review, not permission to change checkout.
        DB::table('guest_checkout_setting_conflicts')->insertUsing(
            ['tenant_id', 'storefront_enabled', 'legacy_enabled', 'captured_at'],
            DB::table('storefront_settings as storefront')
                ->join('tenant_settings as legacy', 'legacy.tenant_id', '=', 'storefront.tenant_id')
                ->whereColumn('storefront.guest_checkout_enabled', '!=', 'legacy.allow_guest_checkout')
                ->select('storefront.tenant_id', 'storefront.guest_checkout_enabled', 'legacy.allow_guest_checkout')
                ->selectRaw('? AS captured_at', [now()]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_checkout_setting_conflicts');
    }
};
