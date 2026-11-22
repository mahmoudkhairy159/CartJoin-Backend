<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_admin_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('role_id')->nullable()->constrained('tenant_roles')->nullOnDelete();
            $table->foreignId('invited_by_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->foreignId('accepted_by_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->json('branch_ids')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'email', 'accepted_at', 'revoked_at'], 'tenant_admin_invitations_email_lookup');
            $table->index(['tenant_id', 'phone', 'accepted_at', 'revoked_at'], 'tenant_admin_invitations_phone_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_admin_invitations');
    }
};
