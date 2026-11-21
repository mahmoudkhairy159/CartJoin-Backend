<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BE-4: manual settle evidence. `settlement_reference` is the mandatory
     * human reference (bank/COD receipt number) for every manual settlement;
     * `settlement_proof_path` is an optional private-disk object path that
     * is never exposed through the API (surfaces carry a boolean
     * has_settlement_proof instead).
     */
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->string('settlement_reference')->nullable()->after('failure_reason');
            $table->string('settlement_proof_path')->nullable()->after('settlement_reference');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropColumn(['settlement_reference', 'settlement_proof_path']);
        });
    }
};
