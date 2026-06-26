<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Update tenant_admin_fcm_tokens table with additional columns
     */
    public function up(): void
    {
        if (Schema::hasTable('tenant_admin_fcm_tokens')) {
            Schema::table('tenant_admin_fcm_tokens', function (Blueprint $table) {
                // Update token column to text if it's currently string
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'token')) {
                    $table->text('token')->change();
                }
                
                // Add new columns if they don't exist
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'device_type')) {
                    $table->string('device_type')->nullable()->index()->after('device_id');
                }
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'device_name')) {
                    $table->string('device_name')->nullable()->after('device_type');
                }
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'app_version')) {
                    $table->string('app_version')->nullable()->after('device_name');
                }
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'is_active')) {
                    $table->unsignedTinyInteger('is_active')->default(1)->index()->after('app_version');
                }
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'last_used_at')) {
                    $table->timestamp('last_used_at')->nullable()->after('is_active');
                }
                if (!Schema::hasColumn('tenant_admin_fcm_tokens', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable()->after('last_used_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tenant_admin_fcm_tokens')) {
            Schema::table('tenant_admin_fcm_tokens', function (Blueprint $table) {
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'expires_at')) {
                    $table->dropColumn('expires_at');
                }
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'last_used_at')) {
                    $table->dropColumn('last_used_at');
                }
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'is_active')) {
                    $table->dropColumn('is_active');
                }
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'app_version')) {
                    $table->dropColumn('app_version');
                }
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'device_name')) {
                    $table->dropColumn('device_name');
                }
                if (Schema::hasColumn('tenant_admin_fcm_tokens', 'device_type')) {
                    $table->dropColumn('device_type');
                }
            });
        }
    }
};

