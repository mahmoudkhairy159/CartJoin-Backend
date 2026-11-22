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
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['email']);
            $table->dropUnique(['phone']);
        });
    }

    public function down(): void
    {
        foreach (['email', 'phone'] as $column) {
            if (DB::table('tenants')->select($column)->whereNotNull($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Resolve duplicate tenant store contacts before restoring global uniqueness.');
            }
        }

        Schema::table('tenants', function (Blueprint $table): void {
            $table->unique('email');
            $table->unique('phone');
        });
    }
};
