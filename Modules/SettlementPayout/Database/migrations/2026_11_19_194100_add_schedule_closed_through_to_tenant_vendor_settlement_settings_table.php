<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_vendor_settlement_settings', function (Blueprint $table): void {
            $table->dateTime('schedule_closed_through')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_vendor_settlement_settings', function (Blueprint $table): void {
            $table->dropColumn('schedule_closed_through');
        });
    }
};
