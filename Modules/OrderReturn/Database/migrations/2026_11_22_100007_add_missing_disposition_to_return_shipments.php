<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_shipments', function (Blueprint $table): void {
            $table->timestamp('missing_at')->nullable();
            $table->unsignedBigInteger('missing_by_id')->nullable();
            $table->string('missing_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('return_shipments', fn (Blueprint $table) => $table->dropColumn(['missing_at', 'missing_by_id', 'missing_reason']));
    }
};
