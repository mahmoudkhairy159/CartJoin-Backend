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
        $invalid = DB::table('provider_rate_quotes as quote')
            ->leftJoin('shipments as shipment', function ($join): void {
                $join->on('shipment.id', '=', 'quote.shipment_id')->on('shipment.tenant_id', '=', 'quote.tenant_id');
            })
            ->whereNotNull('quote.shipment_id')->whereNull('shipment.id')
            ->orderBy('quote.id')->limit(20)->pluck('quote.id');
        if ($invalid->isNotEmpty()) {
            throw new RuntimeException('Resolve provider quotes with invalid shipment ownership before applying the constraint. Quote IDs: '.$invalid->implode(', '));
        }

        Schema::table('shipments', fn (Blueprint $table) => $table->unique(['id', 'tenant_id'], 'shipments_quote_owner_unique'));
        Schema::table('provider_rate_quotes', function (Blueprint $table): void {
            $table->foreign(['shipment_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])->on('shipments')->restrictOnDelete();
        });
        Schema::table('bosta_statement_allocations', fn (Blueprint $table) => $table->index(['tenant_id', 'shipment_id'], 'bosta_allocation_shipment'));
    }

    public function down(): void
    {
        Schema::table('bosta_statement_allocations', fn (Blueprint $table) => $table->dropIndex('bosta_allocation_shipment'));
        Schema::table('provider_rate_quotes', fn (Blueprint $table) => $table->dropForeign(['shipment_id', 'tenant_id']));
        Schema::table('shipments', fn (Blueprint $table) => $table->dropUnique('shipments_quote_owner_unique'));
    }
};
