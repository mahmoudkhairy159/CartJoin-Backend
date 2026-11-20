<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlement_payment_evidence', function (Blueprint $table): void {
            $table->string('movement_reference', 128)->nullable();
            $table->decimal('movement_amount', 10, 2)->nullable();
            $table->decimal('seller_principal', 10, 2)->nullable();
            $table->index(['tenant_id', 'payment_id', 'case_reference', 'kind'], 'settlement_provider_movement_scope');
        });
        Schema::table('settlement_lines', fn (Blueprint $table) => $table->index(
            ['tenant_id', 'vendor_id', 'currency_id', 'source_type', 'source_id'], 'settlement_line_posted_source',
        ));
    }

    public function down(): void
    {
        if (DB::table('settlement_payment_evidence')->whereNotNull('movement_reference')->orWhereNotNull('seller_principal')->exists()) {
            throw new RuntimeException('Verified movement allocations must be retained.');
        }
        Schema::table('settlement_lines', fn (Blueprint $table) => $table->dropIndex('settlement_line_posted_source'));
        Schema::table('settlement_payment_evidence', function (Blueprint $table): void {
            $table->dropIndex('settlement_provider_movement_scope');
            $table->dropColumn(['movement_reference', 'movement_amount', 'seller_principal']);
        });
    }
};
