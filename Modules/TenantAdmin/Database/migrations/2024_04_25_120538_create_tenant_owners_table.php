<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * tenant_owners table removed: owners are now TenantAdmins with is_owner = true
     */
    public function up(): void
    {
        Schema::dropIfExists('tenant_owners');
    }

    public function down(): void
    {
        //
    }
};
