<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Database\Support\NormalizeEnumColumn;

return new class extends Migration
{
    private const COLUMNS = [
        ['payments', 'status', [1 => 'pending', 'awaiting_confirmation', 'pending_approval', 'paid', 'failed', 'refunded', 'partial_refund']],
        ['payment_intents', 'status', [1 => 'pending', 'requires_action', 'processing', 'succeeded', 'failed', 'cancelled']],
        ['payment_gateways', 'provider', [1 => 'cod', 'bank_transfer', 'paymob']],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column, $names]) {
            NormalizeEnumColumn::convert($table, $column, $names, true);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::COLUMNS) as [$table, $column, $names]) {
            NormalizeEnumColumn::convert($table, $column, $names, false);
        }
    }
};
