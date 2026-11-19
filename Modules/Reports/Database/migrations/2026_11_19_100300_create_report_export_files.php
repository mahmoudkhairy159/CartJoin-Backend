<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Reports\App\Enums\CohortWorkStatus;

return new class extends Migration
{
    public function up(): void
    {
        // Durable ownership/cleanup metadata for the legacy generic report
        // exports. Unlike the transient cache entry this survives eviction and
        // actor deletion, so finished artifacts can expire instead of becoming
        // permanent orphans. No foreign keys: platform-wide rows carry a null
        // tenant, and metadata must outlive the actor and tenant records.
        Schema::create('report_export_files', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            // Open generator-registry key (the registered report set is
            // code-defined and extensible), not a closed enum.
            $t->string('report_type', 64);
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('vendor_id')->nullable();
            $t->tinyInteger('period_granularity');
            $t->date('period_start');
            $t->date('period_end');
            $t->tinyInteger('status')->default(CohortWorkStatus::QUEUED->value);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('expires_at');
            $t->tinyInteger('actor_type');
            $t->unsignedBigInteger('actor_id');
            $t->tinyInteger('definition_version')->nullable();
            $t->string('path')->nullable();
            $t->string('failure_reason', 64)->nullable();
            $t->string('error_class', 180)->nullable();
            // Durable cleanup cursor: set once this row's pinned artifacts have
            // been handled (deleted or already absent), so bounded cleanup
            // passes advance past cleared records and failed deletions retry.
            $t->timestamp('cleaned_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'available_at']);
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_export_files');
    }
};
