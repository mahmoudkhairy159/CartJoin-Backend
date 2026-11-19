<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->string('name');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->unsignedTinyInteger('audience_type')->nullable();
            $table->foreignId('user_group_id')->nullable()->constrained('user_groups')->restrictOnDelete();
            $table->integer('priority')->default(0);
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->decimal('percentage_adjustment', 7, 4)->nullable();
            $table->dateTime('activates_at', 6)->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->timestamps();

            $table->index(['price_list_id', 'activates_at']);
            $table->index(['tenant_id', 'price_list_id', 'published_at'], 'pl_version_tenant_publication_idx');
        });

        Schema::create('price_list_version_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_version_id')->constrained('price_list_versions')->cascadeOnDelete();
            // A retained pricing version must survive removal of the catalog variant.
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('min_quantity')->default(1);
            $table->decimal('price', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['price_list_version_id', 'variant_id', 'min_quantity'], 'pl_version_items_tier_unique');
            $table->index('variant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_version_items');
        Schema::dropIfExists('price_list_versions');
    }
};
