<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_admins', function (Blueprint $table) {
            $table->unsignedInteger('token_version')->default(1)->after('login_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_admins', function (Blueprint $table) {
            $table->dropColumn('token_version');
        });
    }
};
