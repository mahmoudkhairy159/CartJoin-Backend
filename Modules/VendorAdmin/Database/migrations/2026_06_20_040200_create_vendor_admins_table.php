<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_admins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('role_id')->nullable()->constrained('vendor_roles')->onDelete('set null');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedTinyInteger('is_owner')->default(0);
            $table->unsignedTinyInteger('blocked')->default(0);
            $table->unsignedInteger('login_attempts')->default(0);
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamp('last_failed_login_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deleted_by_user_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'is_active']);
            $table->index(['role_id']);
            $table->index('blocked');
            $table->index('deleted_by_user_at');

            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_admins');
    }
};
