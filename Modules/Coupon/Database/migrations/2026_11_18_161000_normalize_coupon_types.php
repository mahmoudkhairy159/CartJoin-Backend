<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Database\Support\NormalizeEnumColumn;

return new class extends Migration
{
    private const COLUMNS = [
        'type' => [1 => 'percentage', 'fixed', 'free_shipping'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column => $names) {
            NormalizeEnumColumn::convert('coupons', $column, $names, true);
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column => $names) {
            NormalizeEnumColumn::convert('coupons', $column, $names, false);
        }
    }
};
