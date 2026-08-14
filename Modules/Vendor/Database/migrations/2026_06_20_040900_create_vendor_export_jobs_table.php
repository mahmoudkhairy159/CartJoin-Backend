<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Enums\VendorExportJobType;

return new class extends Migration
{
    public function up(): void
    {
        // Queued export/import-preview job lifecycle (PERF-001): tracks Excel
        // export generation and import-preview parsing so both run on the
        // named exports/imports queues instead of inside the API request.
        Schema::create('vendor_export_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->tinyInteger('type')->default(VendorExportJobType::EXPORT->value);
            $table->tinyInteger('status')->default(VendorExportJobStatus::QUEUED->value);
            // Actor scoping for authorized status/download retrieval (admin-api only).
            $table->unsignedBigInteger('requester_id')->nullable();
            $table->json('filters_snapshot')->nullable();
            $table->string('storage_disk')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            // Import-preview result payload (ImportPreviewResponse::fromImportStats()).
            $table->json('stats_snapshot')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index('requester_id');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_export_jobs');
    }
};
