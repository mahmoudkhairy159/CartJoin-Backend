<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * WalletExport filter (T029).
 */
final class WalletExportFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereLike('export_type', "%$search%")
                ->orWhereLike('file_path', "%$search%")
                ->orWhereLike('failure_code', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function exportType($type): static
    {
        return $this->where('export_type', (string) $type);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
