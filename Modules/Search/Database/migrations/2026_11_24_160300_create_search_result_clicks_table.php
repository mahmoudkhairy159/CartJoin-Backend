<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_result_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('search_event_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedSmallInteger('position');
            $table->timestamp('created_at')->index();
            $table->unique(['tenant_id', 'search_event_id', 'product_id'], 'search_clicks_tenant_event_product_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_result_clicks');
    }
};
