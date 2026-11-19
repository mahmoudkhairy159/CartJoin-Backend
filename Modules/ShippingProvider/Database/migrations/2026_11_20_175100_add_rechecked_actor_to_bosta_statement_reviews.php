<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bosta_statement_reviews', function (Blueprint $table): void {
            $table->unsignedBigInteger('rechecked_by_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bosta_statement_reviews', function (Blueprint $table): void {
            $table->dropColumn('rechecked_by_id');
        });
    }
};
