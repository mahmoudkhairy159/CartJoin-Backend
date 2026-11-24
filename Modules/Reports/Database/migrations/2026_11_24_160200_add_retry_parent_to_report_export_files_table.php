<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_export_files', function (Blueprint $table): void {
            $table->uuid('retry_of')->nullable()->unique();
            $table->json('export_filters')->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->index(['actor_type', 'actor_id', 'tenant_id', 'vendor_id', 'id'], 'report_export_files_history_idx');
        });
    }

    public function down(): void
    {
        Schema::table('report_export_files', function (Blueprint $table): void {
            $table->dropUnique(['retry_of']);
            $table->dropIndex('report_export_files_history_idx');
            $table->dropColumn(['retry_of', 'export_filters', 'cancel_requested_at']);
        });
    }
};
