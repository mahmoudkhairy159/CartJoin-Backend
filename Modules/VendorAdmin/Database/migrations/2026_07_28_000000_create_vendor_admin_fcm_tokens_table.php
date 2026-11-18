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
        Schema::create('vendor_admin_fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_admin_id');
            $table->string('token');
            $table->string('device_id')->nullable();
            $table->string('device_type')->nullable();
            $table->string('device_name')->nullable();
            $table->string('app_version')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('vendor_admin_id')
                ->references('id')
                ->on('vendor_admins')
                ->onDelete('cascade');

            $table->index(['vendor_admin_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_admin_fcm_tokens');
    }
};
