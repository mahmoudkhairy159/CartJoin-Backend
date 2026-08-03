<?php

declare(strict_types=1);

namespace Modules\Payment\App\DTOs;

/**
 * Returned by PaymentGatewayInterface::refund().
 *
 * Online drivers return a provider reference; manual drivers return
 * a "settle out-of-band" result (no provider call was made).
 */
final readonly class RefundResult
{
    public function __construct(
        public bool $successful,
        public ?string $providerRefundReference = null,
        public ?string $status = null,
    ) {}
}
