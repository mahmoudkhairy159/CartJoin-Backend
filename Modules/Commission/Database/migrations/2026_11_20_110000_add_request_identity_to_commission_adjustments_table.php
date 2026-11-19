<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->char('request_key_hash', 64)->nullable();
            // Settlement owns and validates the original statement. Commission
            // is migrated before SettlementPayout, so this is a source reference.
            $table->unsignedBigInteger('source_settlement_id')->nullable();
            $table->unique(['tenant_id', 'request_key_hash'], 'commission_adjustments_request_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->dropUnique('commission_adjustments_request_key_unique');
            $table->dropColumn(['request_key_hash', 'source_settlement_id']);
        });
    }
};
