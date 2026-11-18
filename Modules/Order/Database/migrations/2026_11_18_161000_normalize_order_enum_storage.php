<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Database\Support\NormalizeEnumColumn;

return new class extends Migration
{
    private const COLUMNS = [
        ['orders', 'status', [1 => 'pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'refund_requested', 'refunded']],
        ['orders', 'payment_status', [1 => 'pending', 'awaiting_confirmation', 'pending_approval', 'paid', 'failed', 'refunded', 'partial_refund']],
        ['orders', 'shipping_status', [1 => 'pending', 'processing', 'shipped', 'delivered', 'returned']],
        ['order_addresses', 'type', [1 => 'shipping', 'billing']],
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
