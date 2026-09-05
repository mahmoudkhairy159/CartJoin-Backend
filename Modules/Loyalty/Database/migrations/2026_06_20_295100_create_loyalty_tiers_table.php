<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thresholds must be strictly increasing within a program (enforced in service
 * transaction). qualification_metric is a positive tinyInteger enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_tiers', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 64)->nullable();
            $table->tinyInteger('qualification_metric')->unsigned()->default(1); // QualificationMetric
            $table->unsignedBigInteger('threshold_value')->default(0);
            $table->unsignedInteger('evaluation_window_days')->default(365);
            $table->unsignedInteger('grace_period_days')->default(0);
            $table->unsignedBigInteger('earn_multiplier_numerator')->default(1);
            $table->unsignedBigInteger('earn_multiplier_denominator')->default(1);
            $table->json('benefit_codes')->nullable();
            $table->tinyInteger('status')->unsigned()->default(1); // TierStatus
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();

            $table->unsignedBigInteger('loyalty_program_id');
            $table->foreign('loyalty_program_id')->references('id')->on('loyalty_programs')->onDelete('cascade');

            // Legacy compat columns — the tier name now lives in
            // loyalty_tier_translations, so `name` must not be required here.
            $table->string('name')->nullable();
            $table->unsignedBigInteger('min_points_required')->default(0);
            $table->decimal('earn_multiplier', 5, 2)->default(1);
            $table->json('benefits')->nullable();

            $table->timestamps();

            $table->index('loyalty_program_id');
            $table->unique(['tenant_id', 'loyalty_program_id', 'code']);
            $table->index(['tenant_id', 'loyalty_program_id', 'status']);
            $table->index(['loyalty_program_id', 'threshold_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_tiers');
    }
};
