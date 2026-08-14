<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_admin_o_t_ps', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0)->after('otp');
            $table->unsignedSmallInteger('max_attempts')->default(5)->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_admin_o_t_ps', function (Blueprint $table) {
            $table->dropColumn(['attempts', 'max_attempts']);
        });
    }
};
