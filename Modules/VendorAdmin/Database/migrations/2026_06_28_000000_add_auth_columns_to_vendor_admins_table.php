<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_admins', function (Blueprint $table) {
            $table->unsignedTinyInteger('blocked')->default(0)->after('is_owner');
            $table->unsignedInteger('login_attempts')->default(0)->after('blocked');
            $table->timestamp('last_failed_login_at')->nullable()->after('login_attempts');
            $table->timestamp('last_login_at')->nullable()->after('last_failed_login_at');
            $table->timestamp('deleted_by_user_at')->nullable()->after('last_login_at');
            $table->string('fcm_token')->nullable()->after('deleted_by_user_at');

            $table->index('blocked');
            $table->index('deleted_by_user_at');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_admins', function (Blueprint $table) {
            $table->dropIndex(['blocked']);
            $table->dropIndex(['deleted_by_user_at']);
            $table->dropColumn([
                'blocked',
                'login_attempts',
                'last_failed_login_at',
                'last_login_at',
                'deleted_by_user_at',
                'fcm_token',
            ]);
        });
    }
};
