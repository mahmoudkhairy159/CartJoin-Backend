<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Export jobs are now requested from two guards (admin-api and tenant-api),
 * whose actor ids overlap. Mirror the users export-jobs table: pin the
 * requesting guard so ownership never collides across guards, and persist the
 * tenant scope so the tenant surface can refuse another tenant's job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_admin_export_jobs', function (Blueprint $table) {
            $table->string('requester_guard')->default('admin-api')->after('status');
            $table->unsignedBigInteger('tenant_id')->nullable()->after('requester_guard');

            // Explicit short name: the auto-generated
            // "tenant_admin_export_jobs_tenant_id_requester_guard_requester_id_index"
            // is 71 characters, over MySQL's 64-character identifier limit.
            $table->index(['tenant_id', 'requester_guard', 'requester_id'], 'tenant_admin_export_jobs_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_admin_export_jobs', function (Blueprint $table) {
            $table->dropIndex('tenant_admin_export_jobs_scope_idx');
            $table->dropColumn(['requester_guard', 'tenant_id']);
        });
    }
};
