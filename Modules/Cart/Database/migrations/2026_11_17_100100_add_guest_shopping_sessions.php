<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest shopping sessions and the storefront toggle, split out of the users
 * marker migration (which moved to the User module: the users columns must
 * exist before centralize_customer_identity reads them).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('storefront_settings', 'guest_checkout_enabled')) {
            Schema::table('storefront_settings', fn (Blueprint $table) => $table->unsignedTinyInteger('guest_checkout_enabled')->default(1));
        }
        if (! Schema::hasTable('guest_shopping_sessions')) {
            Schema::create('guest_shopping_sessions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        if (DB::table(config('database.migrations.table', 'migrations'))
            ->where('migration', '2026_11_17_100000_add_guest_shopping')->exists()) {
            return; // These structures still belong to the already-applied combined migration.
        }

        Schema::dropIfExists('guest_shopping_sessions');
        Schema::table('storefront_settings', fn (Blueprint $table) => $table->dropColumn('guest_checkout_enabled'));
    }
};
