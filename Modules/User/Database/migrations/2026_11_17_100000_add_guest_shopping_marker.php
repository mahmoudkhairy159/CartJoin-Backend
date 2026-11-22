<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest-shopping marker on the users table. Lives in the User module so the
 * columns exist before centralize_customer_identity reads is_guest — the
 * module order runs User long before Cart/Order, whose migrations also
 * reference this column. The storefront_settings flag and the
 * guest_shopping_sessions table stay with the Cart module.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_guest')) {
            Schema::table('users', fn (Blueprint $table) => $table->unsignedTinyInteger('is_guest')->default(0));
        }
        if (! Schema::hasIndex('users', ['is_guest'])) {
            Schema::table('users', fn (Blueprint $table) => $table->index('is_guest'));
        }
        // Session contacts do not establish account ownership or consume unique identities.
        if (! Schema::hasColumn('users', 'guest_phone')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('guest_phone', 30)->nullable());
        }
        if (! Schema::hasColumn('users', 'guest_email')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('guest_email')->nullable());
        }
    }

    public function down(): void
    {
        if (DB::table(config('database.migrations.table', 'migrations'))
            ->where('migration', '2026_11_17_100000_add_guest_shopping')->exists()) {
            return; // These columns still belong to the already-applied combined migration.
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_guest']);
            $table->dropColumn(['is_guest', 'guest_phone', 'guest_email']);
        });
    }
};
