<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_status_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_id');
            $table->unsignedBigInteger('tenant_id');
            // RefundStatus int values (nullable from_status on first transition)
            $table->unsignedTinyInteger('from_status')->nullable();
            $table->unsignedTinyInteger('to_status');
            $table->text('comment')->nullable();
            $table->nullableMorphs('changed_by');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('refund_id')->references('id')->on('refunds')->onDelete('cascade');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->index('refund_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_status_history');
    }
};
