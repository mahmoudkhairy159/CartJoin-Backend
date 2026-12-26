<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

interface GiftCardEvidenceRepositoryInterface
{
    public function cardsWithTotals(int $tenantId): Builder;

    public function journal(int $tenantId, int $cardId): iterable;

    public function redemptions(int $tenantId, int $cardId): iterable;

    public function reservations(int $tenantId, int $cardId): LazyCollection;

    public function observations(int $tenantId): iterable;
}
