<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only transition audit for return requests (REQ-053-002).
 *
 * Mirrors `refund_status_history` field for field so the two post-order
 * audit trails read identically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_status_history', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('return_request_id');
            $table->foreign('return_request_id')->references('id')->on('return_requests')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_id');

            $table->unsignedTinyInteger('from_status')->nullable();
            $table->unsignedTinyInteger('to_status');

            $table->string('comment')->nullable();

            // Polymorphic actor — nullable for system-driven transitions.
            $table->string('changed_by_type')->nullable();
            $table->unsignedBigInteger('changed_by_id')->nullable();

            // Append-only: no updated_at, and the row is never modified.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['return_request_id', 'created_at']);
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_status_history');
    }
};
