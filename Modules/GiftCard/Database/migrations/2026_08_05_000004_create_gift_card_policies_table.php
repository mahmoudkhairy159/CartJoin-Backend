<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->tinyInteger('card_type');
            $table->json('denominations')->nullable();
            $table->decimal('minimum_amount', 10, 2)->default('1.00');
            $table->decimal('maximum_amount', 10, 2)->default('10000.00');
            $table->unsignedInteger('expiry_days')->nullable();
            $table->tinyInteger('purchase_refundable')->default(1);
            $table->tinyInteger('stacking_enabled')->default(1);
            $table->unsignedSmallInteger('maximum_cards_per_order')->default(5);
            $table->unsignedSmallInteger('reservation_ttl_minutes')->default(30);
            $table->tinyInteger('notify_on_issue')->default(1);
            $table->tinyInteger('notify_on_redemption')->default(1);
            $table->tinyInteger('notify_before_expiry')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'card_type']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_policies');
    }
};
