<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Adds defense-in-depth tenant_id, stable public identity/codes, monotonic
 * thresholds, rational earn multiplier, effective dating, and translated names.
 *
 * Thresholds must be strictly increasing within a program (enforced in service
 * transaction). qualification_metric is a positive tinyInteger enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_tiers', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->foreignId('tenant_id')->nullable()->after('public_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 64)->nullable()->after('tenant_id');
            $table->tinyInteger('qualification_metric')->unsigned()->default(1)->after('code'); // QualificationMetric
            $table->unsignedBigInteger('threshold_value')->default(0)->after('qualification_metric');
            $table->unsignedInteger('evaluation_window_days')->default(365)->after('threshold_value');
            $table->unsignedInteger('grace_period_days')->default(0)->after('evaluation_window_days');
            $table->unsignedBigInteger('earn_multiplier_numerator')->default(1)->after('grace_period_days');
            $table->unsignedBigInteger('earn_multiplier_denominator')->default(1)->after('earn_multiplier_numerator');
            $table->json('benefit_codes')->nullable()->after('earn_multiplier_denominator');
            $table->tinyInteger('status')->unsigned()->default(1)->after('benefit_codes'); // TierStatus
            $table->unsignedSmallInteger('sort_order')->default(1)->after('status');
            $table->timestamp('effective_from')->nullable()->after('sort_order');
            $table->timestamp('effective_to')->nullable()->after('effective_from');
        });

        // Backfill tenant_id from program + identity for legacy rows.
        DB::table('loyalty_tiers')->eachById(function ($tier): void {
            $program = DB::table('loyalty_programs')->where('id', $tier->loyalty_program_id)->first();
            DB::table('loyalty_tiers')->where('id', $tier->id)->update([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $program?->tenant_id,
                'code' => $tier->code ?? ('TIER-'.$tier->id),
                'qualification_metric' => 1,
                'threshold_value' => $tier->min_points_required ?? 0,
                'earn_multiplier_numerator' => bccomp((string) ($tier->earn_multiplier ?? '1'), '1', 4) >= 0
                    ? (int) bcmul((string) $tier->earn_multiplier, '100', 0)
                    : 1,
                'earn_multiplier_denominator' => 100,
                'status' => 1,
            ]);
        });

        Schema::table('loyalty_tiers', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'loyalty_program_id', 'code']);
            $table->index(['tenant_id', 'loyalty_program_id', 'status']);
            $table->index(['loyalty_program_id', 'threshold_value']);
        });

        Schema::create('loyalty_tier_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_tier_id')->constrained('loyalty_tiers')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['loyalty_tier_id', 'locale']);
            $table->index(['tenant_id', 'locale']);
        });

        // Migrate legacy tier names into translations.
        DB::table('loyalty_tiers')->eachById(function ($tier): void {
            DB::table('loyalty_tier_translations')->insert([
                'tenant_id' => $tier->tenant_id,
                'loyalty_tier_id' => $tier->id,
                'locale' => 'en',
                'name' => $tier->name ?? ('Tier '.$tier->id),
                'description' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_tier_translations');

        Schema::table('loyalty_tiers', function (Blueprint $table): void {
            $table->dropIndex(['loyalty_program_id', 'threshold_value']);
            $table->dropIndex(['tenant_id', 'loyalty_program_id', 'status']);
            $table->dropUnique(['tenant_id', 'loyalty_program_id', 'code']);
            if (collect(DB::connection()->getSchemaBuilder()->getColumnListing('loyalty_tiers'))->contains('tenant_id')) {
                try {
                    $table->dropForeign(['tenant_id']);
                } catch (Throwable) {
                }
            }
            $table->dropColumn([
                'public_id', 'tenant_id', 'code', 'qualification_metric', 'threshold_value',
                'evaluation_window_days', 'grace_period_days', 'earn_multiplier_numerator',
                'earn_multiplier_denominator', 'benefit_codes', 'status', 'sort_order',
                'effective_from', 'effective_to',
            ]);
        });
    }
};
