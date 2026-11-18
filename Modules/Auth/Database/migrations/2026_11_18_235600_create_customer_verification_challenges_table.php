<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global authentication challenges are deliberately not tenant-owned.
        Schema::create('customer_verification_challenges', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('destination_hash', 64);
            $table->text('destination'); // Encrypted model cast; never queue the destination/code.
            $table->unsignedTinyInteger('purpose');
            $table->unsignedTinyInteger('locale')->default(1); // PreferredLanguageEnum English=1, Arabic=2.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('user_token_version')->nullable();
            $table->string('code_hash', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('issued_at');
            $table->timestamp('delivery_started_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            // A stable row serializes destination cooldown, resend and completion.
            $table->unique(['destination_hash', 'purpose'], 'customer_challenge_destination_purpose_unique');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_verification_challenges');
    }
};
