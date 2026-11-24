<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('subscription_invoices')->cascadeOnDelete();
            $table->foreignId('payer_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('provider_order_id', 128)->nullable()->unique();
            $table->text('redirect_url')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('is_automatic')->default(0);
            $table->unsignedInteger('integration_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'resolved_at'], 'subscription_attempts_unresolved');
            $table->index(['tenant_id', 'invoice_id', 'is_automatic'], 'subscription_attempts_invoice');
        });

        DB::table('subscription_payment_sessions')->orderBy('id')->chunkById(200, function ($sessions): void {
            foreach ($sessions as $session) {
                $paid = DB::table('subscription_invoices')->where('id', $session->invoice_id)->where('status', 2)
                    ->where('payment_reference', 'like', 'paymob:%')->exists();
                $row = (array) $session;
                unset($row['id']);
                if ($paid) {
                    $row['redirect_url'] = null;
                    $row['resolved_at'] = now();
                }
                DB::table('subscription_payment_attempts')->insert($row);
            }
        });

        Schema::create('subscription_provider_observations', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_order_id', 128);
            $table->string('provider_transaction_id', 128);
            $table->unsignedInteger('integration_id');
            $table->string('event_type', 48);
            $table->string('reference_hint', 100)->nullable();
            $table->char('currency_code', 3);
            $table->decimal('amount', 10, 2);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('review_reason', 64)->nullable();
            $table->timestamp('retry_at');
            $table->timestamps();
            $table->unique(['provider_transaction_id', 'event_type'], 'subscription_observation_identity');
            $table->index(['processed_at', 'retry_at'], 'subscription_observation_retry');
        });

        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('billing_anchor_day')->nullable();
            $table->unsignedTinyInteger('billing_anchor_month')->nullable();
            $table->unsignedBigInteger('prepaid_invoice_id')->nullable();
            $table->timestamp('cancellation_scheduled_at')->nullable();
            $table->index(['status', 'period_ends_at'], 'subscription_cycle_due');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->dropIndex('subscription_cycle_due');
            $table->dropColumn(['billing_anchor_day', 'billing_anchor_month', 'prepaid_invoice_id', 'cancellation_scheduled_at']);
        });
        Schema::dropIfExists('subscription_provider_observations');
        Schema::dropIfExists('subscription_payment_attempts');
    }
};
