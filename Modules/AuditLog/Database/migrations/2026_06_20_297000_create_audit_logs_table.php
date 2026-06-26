<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            // tenant_id nullable — NULL = platform-wide event
            $table->unsignedBigInteger('tenant_id')->nullable();

            // Polymorphic auditable entity (the model being changed)
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');

            $table->enum('event', ['created', 'updated', 'deleted', 'restored', 'custom'])->default('custom');

            // Polymorphic actor (who performed the change)
            $table->nullableMorphs('actor');
            $table->string('actor_name')->nullable();

            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('url')->nullable();

            // Append-only audit trail — created_at only
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'auditable_type', 'auditable_id']);
            $table->index(['tenant_id', 'actor_type', 'actor_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
