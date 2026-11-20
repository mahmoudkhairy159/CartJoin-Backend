<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_rate_quotes', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('provider_id');
            $table->foreign('provider_id')->references('id')->on('shipping_providers')->onDelete('cascade');

            $table->unsignedBigInteger('shipment_id')->nullable();

            $table->decimal('amount', 10, 2);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'created_at'], 'rate_quotes_tenant_created_idx');
            $table->index(['tenant_id', 'provider_id', 'created_at'], 'rate_quotes_tenant_provider_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_rate_quotes');
    }
};
