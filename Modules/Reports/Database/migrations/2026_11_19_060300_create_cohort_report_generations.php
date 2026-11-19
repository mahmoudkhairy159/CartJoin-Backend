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
        Schema::create('cohort_report_generations', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->string('scope_key', 90);
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('vendor_id')->nullable();
            $t->date('period_start');
            $t->date('period_end');
            $t->timestamp('as_of');
            $t->tinyInteger('definition_version')->default(1);
            $t->tinyInteger('status')->default(CohortWorkStatus::QUEUED->value);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->tinyInteger('actor_type');
            $t->unsignedBigInteger('actor_id');
            $t->string('error_class', 180)->nullable();
            $t->timestamps();
            $t->unique(['scope_key', 'period_start', 'period_end', 'as_of', 'definition_version'], 'cohort_generation_identity');
            $t->index(['status', 'available_at']);
        });
        Schema::create('cohort_report_exports', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->string('scope_key', 90);
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('vendor_id')->nullable();
            $t->date('period_start');
            $t->date('period_end');
            $t->timestamp('as_of');
            $t->tinyInteger('status')->default(CohortWorkStatus::QUEUED->value);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('expires_at');
            $t->tinyInteger('actor_type');
            $t->unsignedBigInteger('actor_id');
            $t->string('path')->nullable();
            $t->string('error_class', 180)->nullable();
            $t->timestamps();
            $t->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_report_exports');
        Schema::dropIfExists('cohort_report_generations');
    }
};
