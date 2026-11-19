<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->timestamp('fee_effective_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->dropColumn('fee_effective_at');
        });
    }
};
