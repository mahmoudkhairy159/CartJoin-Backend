<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::table('users', function (Blueprint $table): void {
            $table->tinyInteger('is_guest')->default(0)->index();
            // Contact details do not establish account ownership or consume unique identities.
            $table->string('guest_phone', 30)->nullable();
            $table->string('guest_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_guest']);
            $table->dropColumn(['is_guest', 'guest_phone', 'guest_email']);
        });
    }
};
