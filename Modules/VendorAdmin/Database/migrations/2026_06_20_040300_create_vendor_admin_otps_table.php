<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_admin_otps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_admin_id');
            $table->string('otp');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->string('type');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('vendor_admin_id')->references('id')->on('vendor_admins')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_admin_otps');
    }
};
