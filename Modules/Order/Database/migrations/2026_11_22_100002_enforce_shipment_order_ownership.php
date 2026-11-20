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
        $orphans = DB::table('shipments as shipment')
            ->leftJoin('orders as parent', function ($join): void {
                $join->on('parent.id', '=', 'shipment.order_id')->on('parent.tenant_id', '=', 'shipment.tenant_id');
            })
            ->whereNull('parent.id')->orderBy('shipment.id')->limit(20)->pluck('shipment.id');

        if ($orphans->isNotEmpty()) {
            throw new RuntimeException('Resolve shipments without a matching tenant order before applying the ownership constraint. Shipment IDs: '.$orphans->implode(', '));
        }

        Schema::table('shipments', function (Blueprint $table): void {
            $table->foreign(['order_id', 'tenant_id'], 'shipments_order_owner_foreign')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $table) => $table->dropForeign('shipments_order_owner_foreign'));
    }
};
