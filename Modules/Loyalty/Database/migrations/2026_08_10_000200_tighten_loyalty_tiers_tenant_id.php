<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('loyalty_tiers')->whereNull('tenant_id')->orderBy('id')->eachById(function (object $row): void {
            $tenantId = DB::table('loyalty_programs')->where('id', $row->loyalty_program_id)->value('tenant_id');
            if ($tenantId !== null) {
                DB::table('loyalty_tiers')->where('id', $row->id)->update(['tenant_id' => $tenantId]);
            }
        });

        if (DB::table('loyalty_tiers')->whereNull('tenant_id')->exists()) {
            throw new RuntimeException('Unresolved loyalty tier tenant ownership.');
        }

        Schema::table('loyalty_tiers', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('loyalty_tiers', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable()->change());
    }
};
