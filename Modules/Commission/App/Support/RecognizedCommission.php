<?php

declare(strict_types=1);

namespace Modules\Commission\App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Modules\Commission\App\Enums\CommissionStatus;

final class RecognizedCommission
{
    public static function query(Builder $query): Builder
    {
        $status = $query->qualifyColumn('status');
        $settledAt = $query->qualifyColumn('settled_at');
        $availableAt = $query->qualifyColumn('available_at');

        return $query->where(function ($q) use ($status, $settledAt, $availableAt): void {
            $q->whereIn($status, [CommissionStatus::AVAILABLE->value, CommissionStatus::SETTLED->value])->orWhere(function ($reversed) use ($status, $settledAt, $availableAt): void {
                $reversed->where($status, CommissionStatus::REVERSED->value)->where(function ($proof) use ($settledAt, $availableAt): void {
                    $proof->whereNotNull($settledAt);
                    if (Schema::hasColumn('order_item_commissions', 'available_at')) {
                        $proof->orWhereNotNull($availableAt);
                    }
                });
            });
        });
    }

    public static function adjustmentOriginal(object $row): bool
    {
        return $row->original_id !== null && (in_array((int) $row->original_status, [CommissionStatus::AVAILABLE->value, CommissionStatus::SETTLED->value], true)
            || ((int) $row->original_status === CommissionStatus::REVERSED->value && ($row->original_available_at !== null || $row->original_settled_at !== null)));
    }
}
