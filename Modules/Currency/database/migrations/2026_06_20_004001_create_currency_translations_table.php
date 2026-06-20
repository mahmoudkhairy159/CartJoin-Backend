<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('currency_id')->constrained('currencies')->onDelete('cascade');
            $table->string('locale')->index();
            $table->string('name');
            $table->unique(['currency_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_translations');
    }
};
