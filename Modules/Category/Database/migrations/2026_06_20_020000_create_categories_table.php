<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('image')->nullable();
            $table->string('icon')->nullable();
            $table->integer('sort_order')->default(1);
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->index('tenant_id');
            $table->index(['tenant_id', 'parent_id', 'sort_order'], 'categories_tenant_parent_sort_idx');
            $table->index(['tenant_id', 'is_active', 'sort_order'], 'categories_tenant_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
