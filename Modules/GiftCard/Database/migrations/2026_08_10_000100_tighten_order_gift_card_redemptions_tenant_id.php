<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('order_gift_card_redemptions')->whereNull('tenant_id')->orderBy('id')->eachById(function (object $row): void {
            $tenantId = DB::table('orders')->where('id', $row->order_id)->value('tenant_id');
            if ($tenantId !== null) {
                DB::table('order_gift_card_redemptions')->where('id', $row->id)->update(['tenant_id' => $tenantId]);
            }
        });

        if (DB::table('order_gift_card_redemptions')->whereNull('tenant_id')->exists()) {
            throw new RuntimeException('Unresolved order gift-card redemption tenant ownership.');
        }

        Schema::table('order_gift_card_redemptions', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('order_gift_card_redemptions', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable()->change());
    }
};
