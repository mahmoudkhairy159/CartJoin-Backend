<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_payout_account_verifications', function (Blueprint $table): void {
            $table->uuid('version')->primary();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            // Retain the verified version even if the account is later deleted.
            $table->unsignedBigInteger('payout_account_id');
            $table->unsignedBigInteger('destination_revision');
            $table->string('provider');
            $table->string('destination_fingerprint', 64);
            $table->unsignedBigInteger('verified_by_id');
            $table->dateTime('verified_at');
            $table->text('evidence_reference');

            $table->index(['tenant_id', 'payout_account_id'], 'vendor_payout_verifications_account_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_payout_account_verifications');
    }
};
