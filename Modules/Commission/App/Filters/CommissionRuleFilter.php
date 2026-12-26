<?php

declare(strict_types=1);

namespace Modules\Commission\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Modules\Commission\App\Enums\CommissionRuleStatusCode;
use Modules\Commission\App\Enums\CommissionRuleTypeCode;

class CommissionRuleFilter extends ModelFilter
{
    public $relations = [];

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $types = array_filter(CommissionRuleTypeCode::cases(), fn ($type) => str_contains($type->wireName(), strtolower((string) $search)));
            $q->whereIn('type', array_column($types, 'value'))
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', CommissionRuleStatusCode::tryFromWire($status)?->value ?? 0);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', (int) $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', (int) $id);
    }

    public function categoryId($id)
    {
        return $this->where('category_id', (int) $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', (int) $id);
    }

    public function type($type)
    {
        return $this->where('type', CommissionRuleTypeCode::tryFromWire($type)?->value ?? 0);
    }

    public function currencyId($id): static
    {
        return $this->where('currency_id', (int) $id);
    }

    public function priority($priority)
    {
        return $this->where('priority', (int) $priority);
    }

    public function scope($scope)
    {
        return match ($scope) {
            'product' => $this->whereNotNull('product_id'),
            'category' => $this->whereNotNull('category_id'),
            'vendor' => $this->whereNotNull('vendor_id'),
            'tenant' => $this->whereNull('vendor_id')->whereNull('category_id')->whereNull('product_id'),
            default => $this,
        };
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('value', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
