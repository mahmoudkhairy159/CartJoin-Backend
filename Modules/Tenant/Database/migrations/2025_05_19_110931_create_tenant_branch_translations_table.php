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
        Schema::create('tenant_branch_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_branch_id')->constrained('tenant_branches')->cascadeOnDelete();
            $table->string('locale')->index();

            $table->string('name')->nullable();
            $table->string('slug')->nullable();

            $table->unique(['tenant_branch_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_branch_translations');
    }
};
