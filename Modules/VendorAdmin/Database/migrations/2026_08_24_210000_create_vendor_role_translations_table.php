<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_role_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_role_id')->constrained('vendor_roles')->cascadeOnDelete();
            $table->string('locale', 10)->index();

            $table->string('name')->nullable();
            $table->text('description')->nullable();

            $table->unique(['vendor_role_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_role_translations');
    }
};
