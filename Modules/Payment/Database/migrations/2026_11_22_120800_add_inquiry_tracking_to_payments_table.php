<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-3 expiry inquiry tracking: ExpireStalePaymentsJob inquires the provider
 * for every PENDING online payment whose intent TTL has lapsed. When the
 * inquiry stays "unknown" the payment is retried on the next sweep tick;
 * `inquiry_attempts` counts those retries and `last_inquiry_at` orders them,
 * so the BE-1 attempt-cap pattern (config payment.expiry_inquiry_max_attempts,
 * dead-letter into a hosted_attempt_unknown case) applies here too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('inquiry_attempts')->default(0);
            $table->timestamp('last_inquiry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['inquiry_attempts', 'last_inquiry_at']);
        });
    }
};
