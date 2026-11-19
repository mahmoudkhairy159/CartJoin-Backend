<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->char('dispatch_binding_fingerprint', 64)->nullable();
            $table->timestamp('verified_non_execution_at')->nullable();
            $table->foreignId('retry_of_refund_id')->nullable()->constrained('refunds')->restrictOnDelete();
            $table->unique(['tenant_id', 'retry_of_refund_id'], 'refunds_tenant_retry_leg_unique');
            $table->index(['tenant_id', 'status', 'dispatch_started_at'], 'refunds_dispatch_review_due');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refunds_dispatch_review_due');
            $table->dropUnique('refunds_tenant_retry_leg_unique');
            $table->dropForeign(['retry_of_refund_id']);
            $table->dropColumn(['dispatch_binding_fingerprint', 'verified_non_execution_at', 'retry_of_refund_id']);
        });
    }
};
