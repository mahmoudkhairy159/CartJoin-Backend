<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\User\App\Enums\UserTypeEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('username')->unique();
            $table->string('email')->unique()->nullable();
            $table->string('phone')->unique()->nullable();
            $table->string('password')->nullable();
            $table->tinyInteger('type')->default(UserTypeEnum::Employee)->index();
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('blocked')->default(0);
            $table->tinyInteger('allowed_to_send_special_trip_requests')->default(1);
            $table->tinyInteger('allowed_to_send_dynamic_trip_requests')->default(1);
            $table->text('image')->nullable();
            $table->unsignedInteger('login_attempts')->default(0);
            $table->timestamp('last_failed_login_at')->nullable();
            $table->string('preferable_language', 10)->nullable()->default('en')->comment('User\'s preferred language code');
            $table->boolean('dark_mode')->default(false)->comment('User dark mode preference');
            $table->string('registered_from', 50)->nullable()->comment('Registration source (e.g., web, mobile)');
            $table->timestampTz('last_login_at')->nullable();
            $table->timestamp('deleted_by_user_at')->nullable()->index();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // address
            $table->text('address')->nullable();
            $table->decimal('address_latitude', 10, 7)->nullable();
            $table->decimal('address_longitude', 10, 7)->nullable();
            $table->timestamps();

            $table->index(['email']);
            $table->index(['username']);
            $table->index(['status', 'type']);
            $table->index(['login_attempts']);
            $table->index(['last_failed_login_at']);
            $table->index(['allowed_to_send_special_trip_requests']);
            $table->index(['allowed_to_send_dynamic_trip_requests']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
