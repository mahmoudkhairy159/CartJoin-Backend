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
        foreach (['merchant_lifecycle_generations', 'merchant_lifecycle_exports'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->string('scope_key', 90);
                // Central work/expiry tombstones must survive parent removal to clean private files.
                // These nullable-scope registries are not tenant-owned source event tables.
                $table->unsignedBigInteger('tenant_id')->nullable();
                $table->unsignedBigInteger('vendor_id')->nullable();
                $table->date('period_start');
                $table->date('period_end');
                $table->timestamp('as_of');
                $table->tinyInteger('definition_version')->default(1);
                // Reuse existing Reports work/actor enums without changing cohort semantics.
                $table->tinyInteger('status')->default(CohortWorkStatus::QUEUED->value);
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('available_at');
                $table->tinyInteger('actor_type');
                $table->unsignedBigInteger('actor_id');
                $table->string('error_class', 180)->nullable();
                if ($name === 'merchant_lifecycle_exports') {
                    $table->date('request_day');
                    $table->unique(['scope_key', 'actor_type', 'actor_id', 'period_start', 'period_end', 'as_of', 'definition_version', 'request_day'], 'lifecycle_export_identity');
                    $table->timestamp('expires_at');
                    $table->string('path')->nullable();
                    $table->timestamp('files_cleaned_at')->nullable();
                }
                $table->timestamps();
                $table->index(['status', 'available_at']);
                if ($name === 'merchant_lifecycle_generations') {
                    $table->unique(['scope_key', 'period_start', 'period_end', 'as_of', 'definition_version'], 'lifecycle_generation_identity');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_lifecycle_exports');
        Schema::dropIfExists('merchant_lifecycle_generations');
    }
};
