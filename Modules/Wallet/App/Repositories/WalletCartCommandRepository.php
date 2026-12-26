<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletCartCommandRepositoryInterface;
use Modules\Wallet\App\Models\WalletCartCommand;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

final class WalletCartCommandRepository extends TenantScopedRepository implements WalletCartCommandRepositoryInterface
{
    public function model(): string
    {
        return WalletCartCommand::class;
    }

    public function lockForCustomer(int $tenantId, int $userId, string $key): ?WalletCartCommand
    {
        // Customer identity survives cart checkout/deletion and serializes the first receipt.
        DB::table('users')->where('id', $userId)->lockForUpdate()->first(['id']);

        return $this->queryForTenant($tenantId)->where('user_id', $userId)
            ->where('idempotency_key', $key)->lockForUpdate()->first();
    }

    public function record(int $tenantId, int $userId, string $key, string $hash, array $response): void
    {
        $command = new WalletCartCommand([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'idempotency_key' => $key,
            'payload_hash' => $hash, 'response' => $response, 'created_at' => now(),
        ]);
        if (! $command->save()) {
            throw new \RuntimeException('Wallet cart receipt was not recorded.');
        }
    }
}
