<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_requests', fn (Blueprint $table) => $table->unsignedTinyInteger('requested_refund_method')->nullable());
    }

    public function down(): void
    {
        Schema::table('return_requests', fn (Blueprint $table) => $table->dropColumn('requested_refund_method'));
    }
};
