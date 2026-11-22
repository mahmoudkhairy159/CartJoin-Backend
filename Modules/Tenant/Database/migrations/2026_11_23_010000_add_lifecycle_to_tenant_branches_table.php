<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_branches', function (Blueprint $table): void {
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedBigInteger('default_for_tenant_id')->nullable()->unique();
            $table->unsignedTinyInteger('is_pickup_point')->default(0);
            $table->json('working_hours')->nullable();
            $table->index(['tenant_id', 'status']);
        });

        DB::table('tenant_branches')->update(['status' => 2]);
    }

    public function down(): void
    {
        Schema::table('tenant_branches', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropUnique(['default_for_tenant_id']);
            $table->dropColumn(['status', 'default_for_tenant_id', 'is_pickup_point', 'working_hours']);
        });
    }
};
