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
        Schema::table('vendor_admins', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable()->unique();
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('vendor_admins')->whereNull('email')->exists()) {
            throw new RuntimeException('Assign email addresses before removing phone-only vendor staff support.');
        }
        Schema::table('vendor_admins', function (Blueprint $table): void {
            $table->dropUnique(['phone']);
            $table->dropColumn('phone');
            $table->string('email')->nullable(false)->change();
        });
    }
};
