<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;

interface CheckoutSessionInterface
{
    public function start(int $tenant, int $buyer, ?GuestShoppingSession $guest, string $key, array $input): array;

    public function recover(int $tenant, int $buyer, ?GuestShoppingSession $guest, ?string $id = null): array;

    public function buyAgain(int $tenant, int $buyer, ?GuestShoppingSession $guest, string $id, string $key, array $input): Cart;
}
