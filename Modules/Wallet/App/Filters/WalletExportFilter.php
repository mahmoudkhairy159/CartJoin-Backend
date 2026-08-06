<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * WalletExport filter (T029).
 */
final class WalletExportFilter extends ModelFilter
{
    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function exportType($type): static
    {
        return $this->where('export_type', (string) $type);
    }
}
