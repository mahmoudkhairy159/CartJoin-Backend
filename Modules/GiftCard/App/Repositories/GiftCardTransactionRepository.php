<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardTransactionRepository extends TenantScopedRepository implements GiftCardTransactionRepositoryInterface
{
    public function model(): string
    {
        return GiftCardTransaction::class;
    }
}
