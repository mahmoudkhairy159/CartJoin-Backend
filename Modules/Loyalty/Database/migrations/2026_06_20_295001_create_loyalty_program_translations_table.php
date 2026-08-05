<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_program_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('loyalty_program_id');
            $table->foreign('loyalty_program_id')->references('id')->on('loyalty_programs')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();

            $table->unique(['loyalty_program_id', 'locale', 'slug'], 'loyalty_prog_trans_unique');
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_program_translations');
    }
};
