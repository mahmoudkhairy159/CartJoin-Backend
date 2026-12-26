<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

interface WalletOverviewServiceInterface
{
    public function platformOverview(array $filters = []): array;

    public function insights(array $validated): array;
}
