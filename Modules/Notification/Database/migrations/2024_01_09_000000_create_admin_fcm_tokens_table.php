<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Create admin_fcm_tokens table for Admin users
     */
    public function up(): void
    {
        if (! Schema::hasTable('admin_fcm_tokens')) {
            Schema::create('admin_fcm_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('token');
                $table->string('device_id')->nullable()->index(); // Device identifier (optional)
                $table->string('device_type')->nullable()->index(); // ios, android, web
                $table->string('device_name')->nullable(); // Device name/model
                $table->string('app_version')->nullable(); // App version if applicable

                // Token status
                $table->unsignedTinyInteger('is_active')->default(1)->index(); // Whether token is active
                $table->timestamp('last_used_at')->nullable(); // Last time token was used
                $table->timestamp('expires_at')->nullable(); // Token expiration (if applicable)

                $table->timestamps();

                // The `admin_id` foreign key is NOT declared here. `admins` is
                // created by 2024_02_13_092951_create_admins_table, five weeks
                // later in the global migration order, and MySQL refuses a
                // constraint whose referenced table does not exist yet
                // ("1824 Failed to open the referenced table 'admins'"), which
                // broke `migrate:fresh` outright. SQLite resolves foreign keys
                // lazily, which is why the test suite never saw it.
                //
                // 2024_02_13_093000_add_admin_foreign_key_to_admin_fcm_tokens_table
                // adds it once `admins` exists.

                // Indexes for common queries (removed token from indexes as TEXT cannot be indexed)
                $table->index(['admin_id', 'is_active']);
                $table->index(['device_id', 'admin_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_fcm_tokens');
    }
};
