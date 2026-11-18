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
        Schema::create('tenant_admin_fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_admin_id')->nullable();
            $table->text('token')->nullable();
            $table->string('device_id')->nullable();
            $table->string('device_type')->nullable();
            $table->string('device_name')->nullable();
            $table->string('app_version')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_admin_id')
                ->references('id')
                ->on('tenant_admins')
                ->onDelete('cascade');

            $table->index(['tenant_admin_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_admin_fcm_tokens');
    }
};
