<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletHold;

interface WalletHoldExpiryInterface
{
    public function expireHold(WalletHold $hold): void;
}
