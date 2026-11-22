<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_applications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('email')->unique();
            $table->string('phone', 16);
            $table->string('owner_name');
            $table->string('name_en');
            $table->string('name_ar');
            $table->string('challenge_hash', 64)->nullable();
            $table->timestamp('challenge_expires_at');
            $table->string('password_hash')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->index();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_applications');
    }
};
