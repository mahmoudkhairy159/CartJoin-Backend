<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tier histories (append-only qualification transitions) and maker-checker
 * adjustment requests with step-up verification. All closed-set fields are
 * positive tinyInteger enums; toggles are tinyInteger 0|1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_tier_histories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->foreignId('prior_tier_id')->nullable(); // soft ref
            $table->foreignId('new_tier_id')->nullable(); // soft ref
            $table->foreignId('program_version_id')->nullable(); // soft ref
            $table->tinyInteger('qualification_metric')->unsigned()->default(1); // QualificationMetric
            $table->bigInteger('qualification_value')->default(0);
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->string('reason', 100)->nullable();
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->json('evaluation_snapshot')->nullable();
            $table->timestamps();

            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'effective_from'],
                'lth_tenant_acct_eff_idx'
            );
            $table->index(['tenant_id', 'new_tier_id']);
        });

        Schema::create('loyalty_adjustment_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->foreignId('program_version_id')->nullable(); // soft ref
            $table->bigInteger('points'); // signed
            $table->tinyInteger('reason_code')->unsigned()->default(1); // AdjustmentReason
            $table->text('explanation')->nullable();
            $table->tinyInteger('credit_expiry_policy')->unsigned()->default(1); // 1=original,2=custom_date,3=no_expiry
            $table->timestamp('credit_expires_at')->nullable();
            $table->tinyInteger('status')->unsigned()->default(1); // AdjustmentStatus
            $table->nullableMorphs('maker');
            $table->nullableMorphs('checker');
            $table->timestamp('step_up_verified_at')->nullable();
            $table->string('idempotency_key', 128);
            $table->foreignId('posted_transaction_id')->nullable()->constrained('loyalty_transactions')->restrictOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'status']);
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'status'],
                'lar_tenant_acct_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_adjustment_requests');
        Schema::dropIfExists('loyalty_tier_histories');
    }
};
