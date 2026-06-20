<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_gift_card_redemptions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('gift_card_id');

            $table->decimal('amount_used', 12, 2)->default(0);

            $table->timestamps();

            $table->index('order_id');
            $table->index('gift_card_id');
            $table->unique(['order_id', 'gift_card_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_gift_card_redemptions');
    }
};
