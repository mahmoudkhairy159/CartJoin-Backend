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
        Schema::table('commission_rules', function (Blueprint $table): void {
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->decimal('fixed_amount', 10, 2)->nullable();
            $table->decimal('minimum_amount', 10, 2)->nullable();
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            // The service maintains a tenant-scoped lineage. A soft reference
            // allows the tenant's own deletion policy to remove its rules.
            $table->unsignedBigInteger('replaces_rule_id')->nullable();
            $table->unique(['tenant_id', 'replaces_rule_id'], 'commission_rules_unique_successor');
            $table->index(['tenant_id', 'status', 'currency_id', 'effective_from'], 'commission_rules_currency_window');
        });
    }

    public function down(): void
    {
        $hasEffectiveTerms = DB::table('commission_rules')
            ->whereNotNull('currency_id')
            ->orWhereNotNull('fixed_amount')
            ->orWhereNotNull('minimum_amount')
            ->orWhereNotNull('effective_from')
            ->orWhereNotNull('effective_until')
            ->orWhereNotNull('replaces_rule_id')
            ->exists();

        if ($hasEffectiveTerms) {
            throw new RuntimeException('Cannot remove effective commission terms while rules depend on them.');
        }

        Schema::table('commission_rules', function (Blueprint $table): void {
            $table->dropForeign(['currency_id']);
            $table->dropUnique('commission_rules_unique_successor');
            $table->dropIndex('commission_rules_currency_window');
            $table->dropColumn(['currency_id', 'fixed_amount', 'minimum_amount', 'effective_from', 'effective_until', 'replaces_rule_id']);
        });
    }
};
