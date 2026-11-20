<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_payout_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('destination_revision')->default(1);
            $table->uuid('verification_version')->nullable();
            $table->dateTime('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_payout_accounts', function (Blueprint $table): void {
            $table->dropColumn(['destination_revision', 'verification_version', 'verified_at']);
        });
    }
};
