<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Filters;

use EloquentFilter\ModelFilter;

class ServiceCaseFilter extends ModelFilter
{
    public function vendor($value): static
    {
        return $this->vendorId($value);
    }

    public function owner($value): static
    {
        return $this->ownerId($value);
    }

    public function status($value): static
    {
        return $this->where('marketplace_service_cases.status', (int) $value);
    }

    public function kind($value): static
    {
        return $this->where('marketplace_service_cases.kind', (int) $value);
    }

    public function vendorId($value): static
    {
        return $this->where('marketplace_service_cases.vendor_id', (int) $value);
    }

    public function ownerId($value): static
    {
        return $this->where('marketplace_service_cases.owner_id', (int) $value);
    }

    public function search($value): static
    {
        return $this->where(function ($query) use ($value): void {
            $query->where('marketplace_service_cases.title', 'like', '%'.$value.'%')->orWhere('marketplace_service_cases.source_reference', 'like', '%'.$value.'%');
        });
    }
}
