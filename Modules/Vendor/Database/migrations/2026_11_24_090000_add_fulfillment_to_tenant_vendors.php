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
        Schema::table('tenant_vendors', function (Blueprint $table): void {
            $table->json('fulfillment_settings')->nullable();
            $table->unsignedTinyInteger('requires_branch_assignment')->default(0);
        });

        DB::table('tenant_vendors')->whereExists(fn ($query) => $query->selectRaw('1')->from('branch_vendor_access')
            ->whereColumn('branch_vendor_access.tenant_id', 'tenant_vendors.tenant_id')
            ->whereColumn('branch_vendor_access.vendor_id', 'tenant_vendors.vendor_id'))
            ->update(['requires_branch_assignment' => 1]);
    }

    public function down(): void
    {
        Schema::table('tenant_vendors', fn (Blueprint $table) => $table->dropColumn(['fulfillment_settings', 'requires_branch_assignment']));
    }
};
