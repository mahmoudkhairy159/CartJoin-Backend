<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 refund integrity: a provider refund reference is unique per payment.
 * Until now the (payment_id, provider_refund_id) pair was only checked in
 * code under the tenant lock (L5); the database now enforces it. NULL
 * provider_refund_id rows (undispatched legs) stay allowed — both engines
 * treat NULLs as distinct in a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->unique(['payment_id', 'provider_refund_id'], 'refunds_payment_provider_refund_unique');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropUnique('refunds_payment_provider_refund_unique');
        });
    }
};
