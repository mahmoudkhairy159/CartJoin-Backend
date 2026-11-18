<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_sessions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id')->nullable();

            // Polymorphic actor (admin, tenant_admin, vendor_admin, user)
            $table->nullableMorphs('actor');

            $table->enum('status', ['open', 'committed', 'rolled_back', 'expired'])->default('open');
            $table->timestamp('expires_at')->nullable();

            $table->uuid('upload_group_uuid')->nullable();
            $table->string('model')->nullable();
            $table->string('disk')->default('s3');
            $table->string('s3_key')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_type')->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();

            $table->timestamps();

            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['upload_group_uuid'], 'upload_sessions_group_idx');
            $table->index(['actor_type', 'actor_id', 'status'], 'upload_sessions_actor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_sessions');
    }
};
