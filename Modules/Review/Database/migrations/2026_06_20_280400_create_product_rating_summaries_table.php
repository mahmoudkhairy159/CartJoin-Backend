<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_rating_summaries', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('product_id');

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->integer('review_count')->default(0);
            $table->integer('rating_1_count')->default(0);
            $table->integer('rating_2_count')->default(0);
            $table->integer('rating_3_count')->default(0);
            $table->integer('rating_4_count')->default(0);
            $table->integer('rating_5_count')->default(0);

            $table->timestamps();

            $table->unique(['product_id', 'tenant_id']);
            $table->index(['tenant_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_rating_summaries');
    }
};
