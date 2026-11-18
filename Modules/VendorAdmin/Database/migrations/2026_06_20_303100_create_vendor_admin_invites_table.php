<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_admin_invites', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('vendor_id');
            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');

            $table->string('email');
            $table->unsignedBigInteger('role_id')->nullable();

            $table->string('token_hash');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            // Polymorphic inviter (vendor_admin, admin)
            $table->nullableMorphs('invited_by');

            $table->timestamps();

            $table->index(['vendor_id', 'email']);
            $table->index('token_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_admin_invites');
    }
};
