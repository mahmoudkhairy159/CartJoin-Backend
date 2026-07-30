<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_query_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('query');
            $table->unsignedInteger('result_count')->default(0);
            $table->json('filters_json')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'result_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_query_logs');
    }
};
