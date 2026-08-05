<?php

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

            $table->string('code');
            // 1=purchased, 2=store_credit (legacy), 3=promotional (legacy)
            $table->tinyInteger('type')->default(1);

            $table->decimal('initial_balance', 12, 2)->default(0);
            $table->decimal('current_balance', 12, 2)->default(0);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            // 1=active, 2=depleted, 3=expired, 4=cancelled (legacy projection)
            $table->tinyInteger('status')->default(1);

            // Soft references — keep snapshot integrity
            $table->unsignedBigInteger('purchaser_user_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();

            $table->string('recipient_email')->nullable();
            $table->string('recipient_name')->nullable();
            $table->text('gift_message')->nullable();

            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
