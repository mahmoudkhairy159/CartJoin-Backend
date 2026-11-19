<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_export_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('export_job_id')->unique()->constrained('export_jobs')->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->uuid('public_id')->unique();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->json('filters');
            $table->unsignedBigInteger('max_order_id');
            $table->uuid('lease')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'actor_id', 'request_key'], 'order_export_scope_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_export_requests');
    }
};
