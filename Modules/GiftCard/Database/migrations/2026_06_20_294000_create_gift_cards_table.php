<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->uuid('public_id')->nullable();

            $table->string('code')->nullable();
            $table->string('code_digest', 64)->nullable();
            $table->string('code_prefix', 8)->nullable();
            $table->string('code_last_four', 4)->nullable();

            // 1=purchased, 2=store_credit (legacy), 3=promotional (legacy)
            $table->tinyInteger('type')->default(1);
            $table->tinyInteger('card_type')->nullable();

            $table->decimal('initial_balance', 10, 2)->default('0.00');
            $table->decimal('current_balance', 10, 2)->default('0.00');
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            // 1=active, 2=depleted, 3=expired, 4=cancelled (legacy projection)
            $table->tinyInteger('status')->default(1);

            // Soft references — keep snapshot integrity
            $table->unsignedBigInteger('purchaser_user_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();

            $table->string('recipient_email')->nullable();
            $table->string('recipient_name')->nullable();
            $table->text('gift_message')->nullable();

            $table->json('policy_snapshot')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->string('purchase_source_key')->nullable();
            $table->tinyInteger('lifecycle_status')->nullable();

            $table->timestamp('expires_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('depleted_at')->nullable();
            // Distinct from the policy-driven `expires_at` deadline: this records
            // when the expiry transition actually ran, so the deadline itself is
            // never overwritten by the lifecycle state machine.
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('legacy_quarantined_at')->nullable();
            $table->string('legacy_quarantine_reason')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 'code_digest']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'purchase_source_key']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'currency_id', 'status']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'expires_at']);
            $table->index(['tenant_id', 'lifecycle_status'], 'gift_cards_tenant_lifecycle_index');
            $table->index(['tenant_id', 'currency_id', 'lifecycle_status'], 'gift_cards_tenant_currency_lifecycle_index');
            $table->index(['tenant_id', 'lifecycle_status', 'expires_at'], 'gift_cards_tenant_lifecycle_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
