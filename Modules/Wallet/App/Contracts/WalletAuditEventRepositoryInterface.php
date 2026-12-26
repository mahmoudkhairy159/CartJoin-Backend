<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletAuditEvent;

interface WalletAuditEventRepositoryInterface
{
    public function appendEvent(int $tenantId, array $attributes): WalletAuditEvent;
}
