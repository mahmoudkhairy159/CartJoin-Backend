<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_admin_invites', function (Blueprint $table): void {
            $table->foreignId('origin_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->char('role_grant_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_admin_invites', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_tenant_id');
            $table->dropColumn('role_grant_fingerprint');
        });
    }
};
