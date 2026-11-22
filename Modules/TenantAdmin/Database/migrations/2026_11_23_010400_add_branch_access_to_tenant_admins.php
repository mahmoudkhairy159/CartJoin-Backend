<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_admins', function (Blueprint $table): void {
            $table->unsignedTinyInteger('branch_access_restricted')->default(0);
        });
        Schema::create('tenant_admin_branch_access', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_admin_id')->constrained('tenant_admins')->cascadeOnDelete();
            $table->foreignId('tenant_branch_id')->constrained('tenant_branches')->cascadeOnDelete();
            $table->primary(['tenant_admin_id', 'tenant_branch_id'], 'tenant_admin_branch_access_pk');
            $table->index(['tenant_id', 'tenant_admin_id'], 'tenant_admin_branch_access_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_admin_branch_access');
        Schema::table('tenant_admins', fn (Blueprint $table) => $table->dropColumn('branch_access_restricted'));
    }
};
