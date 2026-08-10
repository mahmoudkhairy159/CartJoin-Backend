<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('held_background_work', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('job_class');
            $table->text('payload');
            $table->timestamp('held_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('quarantined_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'held_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_background_work');
    }
};
