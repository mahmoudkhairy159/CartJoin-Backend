<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface GiftCardEvidenceRepositoryInterface
{
    public function cardsWithTotals(int $tenantId): Builder;

    public function observations(int $tenantId): iterable;
}
