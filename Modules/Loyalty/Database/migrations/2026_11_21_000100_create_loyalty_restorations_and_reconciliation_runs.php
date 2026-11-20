<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_redemption_restorations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('order_loyalty_redemption_id')->constrained('order_loyalty_redemptions', indexName: 'loyalty_restorations_redemption_fk')->cascadeOnDelete();
            $table->string('source_key', 128);
            $table->unsignedBigInteger('points');
            $table->unsignedBigInteger('value_minor');
            $table->json('item_quantities');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'order_loyalty_redemption_id', 'source_key'], 'loyalty_restoration_source_unique');
        });

        Schema::create('loyalty_risk_alert_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_risk_alert_id')->constrained('loyalty_risk_alerts')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'loyalty_risk_alert_id', 'admin_id'], 'loyalty_risk_notification_unique');
        });

        Schema::create('loyalty_reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->nullableMorphs('requested_by', 'loyalty_runs_requested_by_index');
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedInteger('mismatches')->nullable();
            $table->string('error_class', 180)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_reconciliation_runs');
        Schema::dropIfExists('loyalty_risk_alert_notifications');
        Schema::dropIfExists('loyalty_redemption_restorations');
    }
};
