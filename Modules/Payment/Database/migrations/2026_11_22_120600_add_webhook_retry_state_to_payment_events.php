<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 webhook retry hygiene: a poison webhook event was re-dispatched by
 * the sweeper every five minutes forever (M3). `retry_attempts` counts
 * sweeper re-dispatches and `last_retry_at` drives the exponential backoff,
 * so the retry loop can be capped and dead-lettered into a reconciliation
 * case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_events', function (Blueprint $table): void {
            $table->unsignedTinyInteger('retry_attempts')->default(0);
            $table->timestamp('last_retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table): void {
            $table->dropColumn(['retry_attempts', 'last_retry_at']);
        });
    }
};
