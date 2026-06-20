<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('product_id');

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->unsignedBigInteger('order_item_id')->nullable();

            $table->tinyInteger('rating');

            $table->string('title')->nullable();
            $table->text('body')->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'hidden'])->default('pending');

            $table->unsignedTinyInteger('is_verified_purchase')->default(0);
            $table->integer('helpful_count')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'product_id', 'user_id']);
            $table->index(['tenant_id', 'product_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
