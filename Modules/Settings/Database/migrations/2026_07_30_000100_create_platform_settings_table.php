<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-032-001 — the platform-wide typed settings registry.
 *
 * Shape mirrors `core_configs` (key/type/value/section) plus `is_encrypted`
 * (REQ-032-008). Deliberately NOT tenant-scoped: platform settings are global.
 * The polymorphic `created_by`/`updated_by` columns satisfy REQ-032-007's
 * "who changed this" half via the existing TracksUserActionsTrait, without
 * depending on the not-yet-built Modules/AuditLog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('type', 20);
            $table->text('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->string('section', 50);
            $table->string('display_name')->nullable();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->index('section');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
