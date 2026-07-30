<?php

declare(strict_types=1);

namespace Modules\Settings\App\Filters;

use EloquentFilter\ModelFilter;

class FeatureFlagFilter extends ModelFilter
{
    public function search(string $search): static
    {
        return $this->where('key', 'like', "%{$search}%");
    }

    public function key(string $key): static
    {
        return $this->where('key', $key);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    /**
     * Restrict to the platform-wide default rows (tenant_id IS NULL).
     */
    public function platformWide($value): static
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN)
            ? $this->whereNull('tenant_id')
            : $this->whereNotNull('tenant_id');
    }

    public function isEnabled($value): static
    {
        return $this->where('is_enabled', filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }
}
