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
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique()->nullable();
            $table->string('phone')->unique()->nullable();
            $table->date('birth_date')->nullable();
            $table->string('password')->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedTinyInteger('blocked')->default(0);
            $table->unsignedInteger('login_attempts')->default(0);
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamp('last_failed_login_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->index(['email']);
            $table->index(['username']);
            $table->index(['is_active']);
            $table->index(['role_id']);
            $table->index(['created_by_id', 'created_by_type']);
            $table->index(['updated_by_id', 'updated_by_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
