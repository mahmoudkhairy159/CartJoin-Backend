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
        // Nullable means explicitly platform-global. Private store rows are
        // removed with that store, never converted to global by SET NULL.
        Schema::table('system_notifications', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'user_id', 'channel']);
        });
        // Tenant-topic broadcasts have no direct recipient. Preserve their
        // private boundary before unscoped platform messages become global.
        DB::table('notification_topics')->where('type', 'tenant')->orderBy('id')
            ->chunkById(500, function ($topics): void {
                foreach ($topics as $topic) {
                    $tenantId = filter_var($topic->identifier, FILTER_VALIDATE_INT);
                    if ($tenantId && DB::table('tenants')->where('id', $tenantId)->exists()) {
                        DB::table('system_notifications')->where('topic_id', $topic->id)->update(['tenant_id' => $tenantId]);
                    }
                }
            });
        // Before identity cutover a customer's direct inbox belonged to its
        // originating shop. Preserve that boundary for existing direct rows.
        DB::table('system_notifications')->whereNull('tenant_id')->whereNotNull('user_id')
            ->whereIn('user_type', ['Modules\\User\\App\\Models\\User', 'User', 'user'])
            ->orderBy('id')->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $tenantId = DB::table('users')->where('id', $row->user_id)->value('tenant_id');
                    if ($tenantId !== null) {
                        DB::table('system_notifications')->where('id', $row->id)->update(['tenant_id' => $tenantId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('system_notifications', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'user_id', 'channel']);
            $table->dropColumn('tenant_id');
        });
    }
};
