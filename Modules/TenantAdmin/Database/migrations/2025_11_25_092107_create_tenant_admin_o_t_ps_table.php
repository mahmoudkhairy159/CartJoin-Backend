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
        Schema::create('tenant_admin_o_t_ps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('otp');
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->foreign('admin_id')->references('id')->on('tenant_admins')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * REQ-028-006: drop `tenant_admin_o_t_ps` (this migration's own table), not
     * `admin_o_t_ps` (the Admin module's unrelated table) — the previous
     * copy-paste error left this migration un-reversible and risked corrupting
     * the Admin module's rollback state.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_admin_o_t_ps');
    }
};
