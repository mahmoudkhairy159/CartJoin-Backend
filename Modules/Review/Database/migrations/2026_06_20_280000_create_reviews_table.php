<?php

declare(strict_types=1);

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

            // tinyInteger-backed enum (project convention — never DB-native
            // enum). 1 = pending (default), 2 = approved, 3 = rejected,
            // 4 = hidden. See Modules\Review\App\Enums\ReviewStatus.
            $table->unsignedTinyInteger('status')->default(1);

            $table->unsignedTinyInteger('is_verified_purchase')->default(0);
            $table->integer('helpful_count')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'product_id', 'user_id']);
            // The storefront reads approved product reviews newest first.
            $table->index(['tenant_id', 'product_id', 'status', 'created_at'], 'reviews_tenant_product_status_created_idx');

            // Moderation lists with and without a tenant or a status selection.
            $table->index('created_at');
            $table->index(['tenant_id', 'created_at'], 'reviews_tenant_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'reviews_tenant_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
