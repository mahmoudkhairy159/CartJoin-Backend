<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Create admin_fcm_tokens table for Admin users
     */
    public function up(): void
    {
        if (!Schema::hasTable('admin_fcm_tokens')) {
            Schema::create('admin_fcm_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('token'); 
                $table->string('device_id')->nullable()->index(); // Device identifier (optional)
                $table->string('device_type')->nullable()->index(); // ios, android, web
                $table->string('device_name')->nullable(); // Device name/model
                $table->string('app_version')->nullable(); // App version if applicable
                
                // Token status
                $table->unsignedTinyInteger('is_active')->default(1)->index(); // Whether token is active
                $table->timestamp('last_used_at')->nullable(); // Last time token was used
                $table->timestamp('expires_at')->nullable(); // Token expiration (if applicable)
                
                $table->timestamps();
                
                // Foreign key constraint
                $table->foreign('admin_id')->references('id')->on('admins')->onDelete('cascade');
                
                // Indexes for common queries (removed token from indexes as TEXT cannot be indexed)
                $table->index(['admin_id', 'is_active']);
                $table->index(['device_id', 'admin_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_fcm_tokens');
    }
};

