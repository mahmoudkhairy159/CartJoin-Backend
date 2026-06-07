<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Driver\App\Enums\DriverStatus;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('phone')->unique();

            $table->string('password');
            $table->string('image')->nullable();
            $table->tinyInteger('status')->default(DriverStatus::ACTIVE->value); // 'active', 'inactive', 'on_leave'
            $table->boolean('blocked')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deleted_by_user_at')->nullable()->index();
            $table->timestamp('last_failed_login_at')->nullable();
            $table->unsignedInteger('login_attempts')->default(0);
            $table->rememberToken();
            $table->timestamps();

            // Optimize with additional database indexing
            $table->index(['status']);
            $table->index(['email', 'status']);
            $table->index(['phone', 'status']);
            $table->index('name');
            $table->index('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
