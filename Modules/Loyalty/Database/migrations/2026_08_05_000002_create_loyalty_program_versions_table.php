<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Immutable program-version snapshots. Every ledger/lot/reservation references
 * one version so historical calculations stay reproducible after policy edits.
 *
 * All closed-set fields are positive tinyInteger enums (first value = 1).
 * All policy toggles are tinyInteger restricted to 0|1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_program_versions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);

            // Lifecycle
            $table->tinyInteger('status')->unsigned()->default(1); // ProgramVersionStatus
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('approved_by');

            // Earning policy (rational ratios: numerator/denominator)
            $table->unsignedBigInteger('earn_numerator')->default(1);
            $table->unsignedBigInteger('earn_denominator')->default(1);
            $table->json('eligible_order_statuses')->nullable();
            $table->json('excluded_product_ids')->nullable();
            $table->json('excluded_category_ids')->nullable();
            $table->json('excluded_brand_ids')->nullable();
            $table->json('excluded_vendor_ids')->nullable();
            $table->tinyInteger('fund_discount')->unsigned()->default(0); // 0|1
            $table->tinyInteger('fund_tax')->unsigned()->default(0); // 0|1
            $table->tinyInteger('fund_shipping')->unsigned()->default(0); // 0|1
            $table->tinyInteger('fund_fees')->unsigned()->default(0); // 0|1
            $table->tinyInteger('fund_gift_card')->unsigned()->default(0); // 0|1
            $table->tinyInteger('fund_loyalty')->unsigned()->default(0); // 0|1
            $table->tinyInteger('rounding_mode')->unsigned()->default(1); // 1=floor,2=ceil,3=half_up
            $table->unsignedInteger('stacking_order')->default(1);
            $table->unsignedInteger('per_order_points_limit')->nullable();
            $table->unsignedInteger('daily_account_points_limit')->nullable();

            // Redemption policy
            $table->unsignedBigInteger('value_numerator')->default(1);
            $table->unsignedBigInteger('value_denominator')->default(100);
            $table->unsignedInteger('minimum_redemption_points')->default(1);
            $table->unsignedInteger('redemption_increment')->default(1);
            $table->decimal('percentage_cap', 5, 2)->default(100.00);
            $table->unsignedBigInteger('amount_cap_minor')->nullable();
            $table->unsignedInteger('reservation_ttl_minutes')->default(30);
            $table->tinyInteger('redeem_discount')->unsigned()->default(1); // 0|1
            $table->tinyInteger('redeem_tax')->unsigned()->default(0); // 0|1
            $table->tinyInteger('redeem_shipping')->unsigned()->default(0); // 0|1
            $table->tinyInteger('redeem_fees')->unsigned()->default(0); // 0|1
            $table->tinyInteger('stacking_allowed')->unsigned()->default(0); // 0|1

            // Expiry/restoration
            $table->unsignedInteger('expiry_days')->nullable();
            $table->json('reminder_offset_days')->nullable();
            $table->tinyInteger('restored_points_policy')->unsigned()->default(1); // 1=original_expiry,2=extend_grace
            $table->unsignedInteger('minimum_grace_days')->default(0);

            // Tier/bonus/risk
            $table->tinyInteger('qualification_metric')->unsigned()->default(1); // QualificationMetric
            $table->unsignedInteger('qualification_window_days')->default(365);
            $table->tinyInteger('first_order_bonus_enabled')->unsigned()->default(0); // 0|1
            $table->unsignedInteger('first_order_bonus_points')->default(0);
            $table->tinyInteger('referral_bonus_enabled')->unsigned()->default(0); // 0|1
            $table->tinyInteger('birthday_bonus_enabled')->unsigned()->default(0); // 0|1
            $table->tinyInteger('review_bonus_enabled')->unsigned()->default(0); // 0|1
            $table->bigInteger('negative_floor')->default(0);
            $table->unsignedInteger('adjustment_threshold_points')->default(0);
            $table->tinyInteger('maker_checker_required')->unsigned()->default(0); // 0|1
            $table->unsignedInteger('daily_earn_limit_per_account')->nullable();
            $table->unsignedInteger('preview_rate_limit_per_minute')->nullable();
            $table->unsignedInteger('apply_rate_limit_per_minute')->nullable();

            // Notification/tax/funding
            $table->string('tenant_timezone', 64)->default('UTC');
            $table->tinyInteger('notify_on_earn')->unsigned()->default(1); // 0|1
            $table->tinyInteger('notify_on_expiry_reminder')->unsigned()->default(1); // 0|1
            $table->tinyInteger('notify_on_tier_change')->unsigned()->default(1); // 0|1
            $table->tinyInteger('tenant_funded')->unsigned()->default(1); // 0|1
            $table->tinyInteger('tax_treatment')->unsigned()->default(1); // 1=pre_discount,2=post_discount

            // Extensible immutable snapshot + integrity checksum
            $table->json('policy_snapshot')->nullable();
            $table->string('checksum', 128)->nullable();
            $table->string('name')->nullable();
            $table->text('description')->nullable();

            $table->timestamps();

            // Explicit short names: MySQL identifiers max 64 chars.
            $table->unique(
                ['tenant_id', 'loyalty_program_id', 'version_number'],
                'lpv_tenant_program_version_uq'
            );
            $table->index(
                ['tenant_id', 'loyalty_program_id', 'status'],
                'lpv_tenant_program_status_idx'
            );
            $table->index(['tenant_id', 'status', 'effective_from']);
        });

        // Link programs to their versions FK (column added in prior migration).
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->foreign('current_rule_version_id')
                ->references('id')
                ->on('loyalty_program_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $collect = collect(DB::connection()->getSchemaBuilder()->getColumnListing('loyalty_programs'));
            if ($collect->contains('current_rule_version_id')) {
                try {
                    $table->dropForeign(['current_rule_version_id']);
                } catch (Throwable) {
                }
            }
        });
        Schema::dropIfExists('loyalty_program_versions');
    }
};
