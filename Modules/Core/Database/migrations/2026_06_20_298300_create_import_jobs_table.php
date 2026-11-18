<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Polymorphic actor (admin, tenant_admin, vendor_admin)
            $table->nullableMorphs('actor');

            $table->string('module');
            $table->string('file_path');

            $table->enum('status', ['queued', 'previewing', 'processing', 'completed', 'failed', 'cancelled'])->default('queued');

            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('error_count')->default(0);

            $table->timestamps();

            $table->index(['tenant_id', 'module']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_jobs');
    }
};
