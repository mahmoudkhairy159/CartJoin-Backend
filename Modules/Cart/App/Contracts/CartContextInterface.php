<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

/**
 * Producer-owned read port for checkout tenders that need the authoritative
 * active-cart currency and payable remainder.
 */
interface CartContextInterface
{
    public function lockActiveCartId(int $tenantId, int $userId): ?int;

    /** @return array{cart_id:int, currency_id:int, payable_remainder:string, quote_revision:string} */
    public function activePayableContext(int $tenantId, int $userId, array $selection = []): array;
}
