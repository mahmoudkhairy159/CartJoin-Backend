<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_csv_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignId('price_list_version_id')->constrained('price_list_versions')->cascadeOnDelete();
            $table->foreignId('tenant_admin_id')->constrained('tenant_admins')->cascadeOnDelete();
            $table->unsignedTinyInteger('kind');
            $table->unsignedTinyInteger('status');
            $table->unsignedBigInteger('draft_revision');
            $table->unsignedBigInteger('applied_revision')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->json('errors')->nullable();
            $table->json('validated_rows')->nullable();
            $table->mediumText('csv')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_csv_runs');
    }
};
