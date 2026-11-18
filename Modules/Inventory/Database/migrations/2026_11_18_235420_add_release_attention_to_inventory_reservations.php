<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_reservations', function (Blueprint $table): void {
            $table->timestamp('release_blocked_at')->nullable();
            $table->unsignedTinyInteger('release_blocked_reason')->nullable()->comment('1=retained_physical_obligation');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_reservations', fn (Blueprint $table) => $table->dropColumn(['release_blocked_at', 'release_blocked_reason']));
    }
};
