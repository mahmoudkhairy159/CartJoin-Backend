<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_staff_export_jobs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('requester_id');
            // A null vendor identifies a platform admin request. Portal jobs retain their original scope for cleanup.
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->tinyInteger('status');
            $table->json('filters');
            $table->unsignedInteger('chunk_size');
            $table->unsignedInteger('row_count')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_staff_export_jobs');
    }
};
