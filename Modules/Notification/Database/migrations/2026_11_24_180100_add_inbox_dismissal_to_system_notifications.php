<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_notifications', function (Blueprint $table): void {
            $table->timestamp('dismissed_at')->nullable();
            $table->index(['user_id', 'user_type', 'channel', 'dismissed_at', 'read_at'], 'sys_notif_inbox_visibility_idx');
        });

        Schema::table('system_notification_users', function (Blueprint $table): void {
            $table->timestamp('dismissed_at')->nullable();
            $table->index(['user_id', 'user_type', 'channel', 'dismissed_at', 'read_at'], 'sys_notif_user_inbox_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::table('system_notification_users', function (Blueprint $table): void {
            $table->dropIndex('sys_notif_user_inbox_visibility_idx');
            $table->dropColumn('dismissed_at');
        });

        Schema::table('system_notifications', function (Blueprint $table): void {
            $table->dropIndex('sys_notif_inbox_visibility_idx');
            $table->dropColumn('dismissed_at');
        });
    }
};
