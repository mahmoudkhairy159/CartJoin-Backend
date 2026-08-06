<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Wallet\App\Models\WalletAuditEvent;

/**
 * WalletAuditEvent repository (T032). Append-only.
 */
final class WalletAuditEventRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return WalletAuditEvent::class;
    }
}
