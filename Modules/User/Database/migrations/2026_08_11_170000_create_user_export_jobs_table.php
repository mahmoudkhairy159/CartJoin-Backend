<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_export_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            // Nullable: platform-admin exports are not scoped to a tenant.
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->tinyInteger('type')->default(UserExportJobType::EXPORT->value);
            $table->tinyInteger('status')->default(UserExportJobStatus::QUEUED->value);
            // Actor scoping for authorized status/download retrieval.
            $table->string('requester_guard');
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

            $table->index(['tenant_id', 'requester_guard', 'requester_id']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_export_jobs');
    }
};
