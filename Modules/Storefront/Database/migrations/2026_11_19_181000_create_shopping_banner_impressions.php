<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopping_journeys', function (Blueprint $table): void {
            $table->tinyInteger('banner_measurement_allowed')->default(0);
        });

        Schema::create('shopping_banner_impressions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('journey_id');
            $table->unsignedBigInteger('banner_id');
            $table->unsignedTinyInteger('placement');
            $table->char('view_hash', 64);
            $table->timestamp('impressed_at', 6);
            $table->timestamp('clicked_at', 6)->nullable();
            $table->foreign(['journey_id', 'tenant_id'], 'shopping_banner_journey_fk')
                ->references(['id', 'tenant_id'])->on('shopping_journeys')->cascadeOnDelete();
            $table->unique(['journey_id', 'view_hash'], 'shopping_banner_view_unique');
            $table->index(['tenant_id', 'impressed_at'], 'shopping_banner_report_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopping_banner_impressions');
        Schema::table('shopping_journeys', function (Blueprint $table): void {
            $table->dropColumn('banner_measurement_allowed');
        });
    }
};
