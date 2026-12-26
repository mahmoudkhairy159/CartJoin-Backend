<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use InvalidArgumentException;

/** Trusted actor boundaries are independent of optional search filters. */
final readonly class CommissionLedgerScope
{
    private function __construct(public ?int $tenantId, public ?int $vendorId)
    {
        if (($tenantId !== null && $tenantId < 1) || ($vendorId !== null && $vendorId < 1)) {
            throw new InvalidArgumentException('Invalid commission scope.');
        }
    }

    public static function platform(): self
    {
        return new self(null, null);
    }

    public static function tenant(int $tenantId): self
    {
        return new self($tenantId, null);
    }

    public static function vendor(int $tenantId, int $vendorId): self
    {
        return new self($tenantId, $vendorId);
    }
}
