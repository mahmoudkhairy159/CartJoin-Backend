<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

interface CodCollectionEvidenceInterface
{
    /**
     * Assert carrier-backed cash collection, while allowing the established
     * manual confirmation flow for orders without a carrier booking.
     *
     * @param array<int, string> $orderAmounts Exact external amounts keyed by seller-order ID.
     */
    public function assertForCodCapture(int $tenantId, int $currencyId, array $orderAmounts): void;
}
