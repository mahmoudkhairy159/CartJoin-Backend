<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bosta_return_pickups', function (Blueprint $table): void {
            $table->unsignedInteger('receipt_revision')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('bosta_return_pickups', function (Blueprint $table): void {
            $table->dropColumn('receipt_revision');
        });
    }
};
