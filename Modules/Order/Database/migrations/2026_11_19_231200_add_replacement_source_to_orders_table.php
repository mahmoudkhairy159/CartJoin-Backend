<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('replacement_for_return_id')->nullable();
            $table->unique(['tenant_id', 'replacement_for_return_id'], 'order_replacement_source_unique');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('order_replacement_source_unique');
            $table->dropColumn('replacement_for_return_id');
        });
    }
};
