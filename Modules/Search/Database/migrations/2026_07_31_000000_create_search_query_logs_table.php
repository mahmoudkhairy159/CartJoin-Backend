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

            // Platform and tenant logs filter by date; tenants can narrow to zero-result searches.
            $table->index('created_at');
            $table->index(['tenant_id', 'created_at'], 'search_query_logs_tenant_created_idx');
            $table->index(['tenant_id', 'result_count', 'created_at'], 'search_query_logs_tenant_results_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_query_logs');
    }
};
