<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Wallet\App\Contracts\WalletAuditEventRepositoryInterface;
use Modules\Wallet\App\Models\WalletAuditEvent;

/**
 * WalletAuditEvent repository (T032). Append-only.
 */
final class WalletAuditEventRepository extends CustomBaseRepository implements WalletAuditEventRepositoryInterface
{
    public function model(): string
    {
        return WalletAuditEvent::class;
    }

    public function appendEvent(int $tenantId, array $attributes): WalletAuditEvent
    {
        $record = new WalletAuditEvent(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet audit event was not recorded.');
        }

        return $record;
    }
}
