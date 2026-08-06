<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Adjustment\DecideWalletAdjustmentData;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;

/**
 * Maker-checker manual adjustment service (T039).
 *
 * Approval and posting occur under one outer transaction. Requester and
 * decider identity are trusted context, not DTO fields derived from request
 * data.
 */
interface WalletAdjustmentServiceInterface
{
    public function request(CreateWalletAdjustmentData $data): WalletAdjustmentRequest;

    public function approve(DecideWalletAdjustmentData $data): WalletAdjustmentRequest;

    public function reject(DecideWalletAdjustmentData $data): WalletAdjustmentRequest;

    /**
     * @return array{items: array, pagination: array}
     */
    public function list(int $tenantId, array $filters = []): array;
}
