<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;

return new class extends Migration
{
    public function up(): void
    {
        // Central private-file metadata survives tenant and actor deletion until cleanup.
        Schema::create('finance_statement_exports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->tinyInteger('statement_type');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('currency_id');
            $table->tinyInteger('actor_surface');
            $table->unsignedBigInteger('actor_id');
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->tinyInteger('status')->default(StatementExportStatus::QUEUED->value);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('expires_at');
            $table->string('failure_reason', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_statement_exports');
    }
};
