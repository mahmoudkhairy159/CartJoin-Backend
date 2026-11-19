<?php

declare(strict_types=1);

namespace Modules\Invoice\App\DTOs;

final readonly class PaymentInitiationResult
{
    public function __construct(
        public string $status,
        public ?string $redirectUrl = null,
        public ?string $gatewayReference = null,
        public bool $isTest = false,
        public ?int $paymentId = null,
        public ?string $proofExpiresAt = null,
    ) {}
}
