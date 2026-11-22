<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedInteger('lifecycle_version')->default(1);
            $table->string('lifecycle_reason', 500)->nullable();
            $table->timestamp('lifecycle_changed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedTinyInteger('launch_required')->default(0);
            $table->timestamp('launched_at')->nullable();
            $table->string('provisioning_key', 96)->nullable()->unique();
            $table->char('provisioning_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['provisioning_key']);
            $table->dropColumn(['lifecycle_version', 'lifecycle_reason', 'lifecycle_changed_at', 'archived_at', 'launch_required', 'launched_at', 'provisioning_key', 'provisioning_fingerprint']);
        });
    }
};
