<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Enums\AdminExportJobType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_export_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->tinyInteger('type')->default(AdminExportJobType::EXPORT->value);
            $table->tinyInteger('status')->default(AdminExportJobStatus::QUEUED->value);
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
        Schema::dropIfExists('admin_export_jobs');
    }
};
