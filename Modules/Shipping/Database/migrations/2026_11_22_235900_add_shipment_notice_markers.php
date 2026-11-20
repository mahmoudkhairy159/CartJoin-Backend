<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->timestamp('dispatch_notice_at')->nullable();
            $table->timestamp('delivery_notice_at')->nullable();
        });
        Schema::table('shipment_delivery_exceptions', function (Blueprint $table): void {
            $table->timestamp('buyer_notice_at')->nullable();
            $table->index(['tenant_id', 'buyer_notice_at', 'id'], 'shipment_exception_notices');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_delivery_exceptions', function (Blueprint $table): void {
            $table->dropIndex('shipment_exception_notices');
            $table->dropColumn('buyer_notice_at');
        });
        Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn(['dispatch_notice_at', 'delivery_notice_at']));
    }
};
