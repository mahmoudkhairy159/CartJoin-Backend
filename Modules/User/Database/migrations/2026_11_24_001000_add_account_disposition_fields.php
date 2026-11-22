<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('account_erased_at')->nullable();
            $table->string('erasure_photo_path')->nullable();
        });
        Schema::table('customer_duplicate_cases', function (Blueprint $table): void {
            $table->unsignedBigInteger('surviving_customer_id')->nullable();
            $table->unsignedInteger('first_proof_version')->nullable();
            $table->unsignedInteger('second_proof_version')->nullable();
            $table->timestamp('proof_expires_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_duplicate_cases', function (Blueprint $table): void {
            $table->dropColumn(['surviving_customer_id', 'first_proof_version', 'second_proof_version', 'proof_expires_at', 'resolved_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['account_erased_at', 'erasure_photo_path']));
    }
};
