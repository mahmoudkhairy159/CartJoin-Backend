<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\App\Enums\OtpPurpose;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('o_t_ps', function (Blueprint $table) {
            $table->id();
            $table->string('otp');
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('purpose')->default(OtpPurpose::PasswordReset->value);
            $table->string('target_phone', 32)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->timestamps();

            $table->index(['user_id', 'purpose', 'target_phone', 'expires_at'], 'user_otps_lookup_idx');
            $table->index(['user_id', 'purpose', 'created_at'], 'user_otps_issuance_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('o_t_ps');
    }
};
