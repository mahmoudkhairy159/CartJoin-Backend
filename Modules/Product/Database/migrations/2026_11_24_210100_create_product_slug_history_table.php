<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_slug_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->char('path_key', 64);
            $table->string('slug');
            $table->string('locale', 10)->nullable();
            $table->unique(['tenant_id', 'path_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_slug_history');
    }
};
