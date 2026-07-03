<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('image')->nullable();
            $table->string('mobile_image')->nullable();
            $table->string('link_url')->nullable();
            $table->string('link_target')->default('_self');
            // Placement is stored as a tinyInteger referencing BannerPlacement enum.
            $table->unsignedTinyInteger('placement')->default(1);
            $table->integer('sort_order')->default(0);
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->index(['tenant_id', 'placement', 'is_active']);
            $table->index(['tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
