<?php

declare(strict_types=1);

namespace Modules\Payment\App\DTOs;

use Modules\Payment\App\Enums\GatewayKind;

/**
 * Readonly DTO describing what a gateway driver supports.
 *
 * Services and consumers (e.g. Refund 052) branch on these flags —
 * never on provider-name strings.
 */
final readonly class GatewayCapabilities
{
    public function __construct(
        public GatewayKind $kind,
        public bool $supportsWebhook,
        public bool $supportsPartialRefund,
        public bool $requiresProof,
    ) {}
}
