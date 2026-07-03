<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Attribute values are NOT translatable in Phase 1 (the AttributeValue model
 * uses plain varchar `label`/`value` columns). This migration is intentionally
 * a no-op; full attribute i18n is deferred to Phase 15 (multi-currency-i18n).
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
