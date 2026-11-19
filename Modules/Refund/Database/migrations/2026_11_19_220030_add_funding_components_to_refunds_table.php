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
            $table->decimal('shipping_amount', 10, 2)->default(0);
            $table->unsignedTinyInteger('funding_rail')->nullable();
            $table->timestamp('dispatch_started_at')->nullable();
            $table->timestamp('effects_requested_at')->nullable();
            $table->timestamp('effects_published_at')->nullable();
            $table->index(['tenant_id', 'effects_published_at', 'effects_requested_at'], 'refund_effects_due');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refund_effects_due');
            $table->dropColumn([
                'shipping_amount', 'funding_rail', 'dispatch_started_at', 'effects_requested_at', 'effects_published_at',
            ]);
        });
    }
};
