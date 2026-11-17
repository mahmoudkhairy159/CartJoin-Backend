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
        Schema::table('tenant_admins', fn (Blueprint $table) => $table->string('email')->nullable()->change());
    }

    public function down(): void
    {
        if (DB::table('tenant_admins')->whereNull('email')->exists()) {
            throw new RuntimeException('Assign email addresses before reversing optional-email support.');
        }
        Schema::table('tenant_admins', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
    }
};
