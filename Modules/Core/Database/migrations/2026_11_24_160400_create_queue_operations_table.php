<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('operation_reference')->nullable()->index();
            $table->string('kind', 160);
            $table->string('connection', 64);
            $table->string('queue', 128);
            $table->unsignedTinyInteger('status');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
            $table->index(['queue', 'status', 'id']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_operations');
    }
};
