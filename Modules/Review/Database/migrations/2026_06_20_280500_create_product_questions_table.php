<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('product_id');

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->text('question');

            // tinyInteger-backed enum (project convention — never DB-native
            // enum). 1 = pending (default), 2 = published, 3 = hidden. See
            // Modules\Review\App\Enums\ProductQuestionStatus.
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamps();

            // Storefront questions and staff moderation lists are sorted by recency.
            $table->index(['tenant_id', 'product_id', 'status', 'created_at'], 'product_questions_tenant_product_status_created_idx');
            $table->index(['tenant_id', 'created_at'], 'product_questions_tenant_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'product_questions_tenant_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_questions');
    }
};
