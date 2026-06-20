<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_closures', function (Blueprint $table) {
            $table->unsignedBigInteger('ancestor_id');
            $table->unsignedBigInteger('descendant_id');
            $table->integer('depth')->default(0);

            $table->primary(['ancestor_id', 'descendant_id']);
            $table->index('descendant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_closures');
    }
};
