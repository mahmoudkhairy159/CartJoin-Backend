<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T020 — wallet_exports (queued export lifecycle).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_exports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id');
            $table->unsignedBigInteger('tenant_id');
            $table->nullableMorphs('requester');
            $table->string('export_type', 32);
            $table->json('filter_snapshot');
            $table->unsignedTinyInteger('status')->default(1); // QUEUED
            $table->string('storage_disk', 64)->nullable();
            $table->string('file_path')->nullable();
            $table->string('checksum', 128)->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unique('public_id', 'wallet_exports_public_id_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'wallet_exports_tenant_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_exports');
    }
};
