<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenant_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            // Physical address lives in branch_addresses (1:1 relation) — see
            // TenantBranch::address() and the create_branch_addresses migration.

            $table->string('phone')->nullable();
            $table->string('email')->nullable();

            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_branches');
    }
};
