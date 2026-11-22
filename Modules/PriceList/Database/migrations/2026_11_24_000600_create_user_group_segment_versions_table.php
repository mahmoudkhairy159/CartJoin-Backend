<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_group_segment_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('minimum_orders');
            $table->decimal('minimum_net_spend', 12, 2)->nullable();
            $table->foreignId('currency_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('match_count')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('evaluation_failed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_group_id', 'revision']);
            $table->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_group_segment_versions');
    }
};
