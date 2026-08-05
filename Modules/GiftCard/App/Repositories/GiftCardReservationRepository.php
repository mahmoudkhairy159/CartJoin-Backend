<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardReservationRepository extends TenantScopedRepository implements GiftCardReservationRepositoryInterface
{
    public function model(): string
    {
        return GiftCardReservation::class;
    }
}
