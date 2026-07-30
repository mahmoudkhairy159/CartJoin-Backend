<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-032-007 — actor tracking on tenant settings writes.
 *
 * `tenant_settings` already exists, created by Modules/Tenant
 * (2026_06_20_010000_create_tenant_settings_table.php) but never wired to any
 * service, controller or route. Modules/Settings takes over its BEHAVIOUR
 * (service / repository / controllers / typed registry) and therefore owns the
 * audit-column requirement, so this additive alter lives here rather than
 * being retrofitted into Tenant's original create migration.
 *
 * This is the only schema change Settings makes to the table — the columns
 * themselves stay owned by Modules/Tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropMorphs('created_by');
            $table->dropMorphs('updated_by');
        });
    }
};
