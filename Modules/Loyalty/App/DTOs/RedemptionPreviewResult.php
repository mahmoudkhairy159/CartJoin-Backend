<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class RedemptionPreviewResult
{
    public function __construct(
        public int $requestedPoints,
        public int $applicablePoints,
        public string $applicableValue,
        public ?string $capReason,
        public ?array $expiryImpact,
        public string $policyChecksum,
        public string $payableRemainder,
    ) {}

    public function toArray(): array
    {
        return [
            'requested_points' => $this->requestedPoints,
            'applicable_points' => $this->applicablePoints,
            'applicable_value' => $this->applicableValue,
            'cap_reason' => $this->capReason,
            'expiry_impact' => $this->expiryImpact,
            'policy_checksum' => $this->policyChecksum,
            'payable_remainder' => $this->payableRemainder,
        ];
    }
}
