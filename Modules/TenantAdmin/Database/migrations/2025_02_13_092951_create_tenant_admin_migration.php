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
        Schema::create('tenant_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete(); // REQUIRED: all tenant admins belong to a tenant
            $table->foreignId('role_id')->nullable()->constrained('tenant_roles')->onDelete('set null');
            $table->string('name');
            $table->string('username');
            $table->string('email');
            $table->string('phone');
            $table->string('password');
            $table->date('birth_date')->nullable();
            $table->string('image')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedTinyInteger('blocked')->default(0);
            $table->unsignedTinyInteger('is_owner')->default(0);
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deleted_by_user_at')->nullable()->index();
            $table->timestamp('last_failed_login_at')->nullable();
            $table->unsignedInteger('login_attempts')->default(0);
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamps();

            // Composite unique constraints to ensure uniqueness within tenant scope
            $table->unique(['tenant_id', 'username'], 'tenant_admins_tenant_username_unique');
            $table->unique(['tenant_id', 'email'], 'tenant_admins_tenant_email_unique');
            $table->unique(['tenant_id', 'phone'], 'tenant_admins_tenant_phone_unique');

            // Performance indexes
            $table->index(['email', 'is_active']);
            $table->index(['phone', 'is_active']);
            $table->index(['tenant_id', 'is_active']);
            $table->index(['role_id']);
            $table->index(['username']);
            $table->index(['blocked', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_admins');
    }
};
