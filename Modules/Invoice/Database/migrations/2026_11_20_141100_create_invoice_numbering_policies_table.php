<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_numbering_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedTinyInteger('numbering_reset');
            $table->unsignedTinyInteger('previous_numbering_reset');
            $table->date('effective_on');
            $table->timestamp('requested_at');
            $table->unsignedBigInteger('requested_by')->nullable();

            $table->unique(['tenant_id', 'version']);
            $table->index(['tenant_id', 'effective_on', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_numbering_policies');
    }
};
