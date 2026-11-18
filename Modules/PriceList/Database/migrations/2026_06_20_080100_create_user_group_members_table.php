<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_group_members', function (Blueprint $table) {
            $table->unsignedBigInteger('user_group_id');
            $table->unsignedBigInteger('user_id');

            $table->primary(['user_group_id', 'user_id']);

            $table->foreign('user_group_id')->references('id')->on('user_groups')->onDelete('cascade');

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_group_members');
    }
};
