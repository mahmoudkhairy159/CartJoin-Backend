<?php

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

            $table->timestamps();

            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_sessions');
    }
};
