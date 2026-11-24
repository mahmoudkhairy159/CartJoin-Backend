<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_release_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('release_key', 100);
            $table->unsignedBigInteger('revision');
            $table->json('tenant_ids');
            $table->json('translations');
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedInteger('recipient_count')->default(0);
            $table->timestamps();
            $table->unique(['release_key', 'revision']);
            $table->index(['delivered_at', 'cancelled_at', 'id']);
        });

        Schema::create('feature_release_health_counts', function (Blueprint $table): void {
            $table->timestamp('hour')->primary();
            $table->unsignedBigInteger('quote_conflicts')->default(0);
            $table->unsignedBigInteger('reservation_rejections')->default(0);
        });

        Schema::create('storefront_early_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('feature_key', 100);
            $table->unsignedTinyInteger('opted_in')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'feature_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_early_access');
        Schema::dropIfExists('feature_release_health_counts');
        Schema::dropIfExists('feature_release_notices');
    }
};
