<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 effects-publication retry state: the maintenance sweeper re-dispatches
 * `RefundSucceeded` for every SUCCEEDED refund whose effects never published,
 * forever and unbounded (M5). `effects_attempts` counts publication attempts
 * and `effects_last_attempt_at` drives the exponential backoff, so the
 * re-dispatch can be capped and dead-lettered into a reconciliation case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->unsignedTinyInteger('effects_attempts')->default(0);
            $table->timestamp('effects_last_attempt_at')->nullable();
            $table->index(['tenant_id', 'effects_published_at', 'effects_last_attempt_at'], 'refund_effects_retry');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refund_effects_retry');
            $table->dropColumn(['effects_attempts', 'effects_last_attempt_at']);
        });
    }
};
