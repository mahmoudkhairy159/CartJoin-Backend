<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_duplicate_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('first_customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('second_customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['first_customer_id', 'second_customer_id'], 'duplicate_customer_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_duplicate_cases');
    }
};
