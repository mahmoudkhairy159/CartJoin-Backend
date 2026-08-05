<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Modules\Commission\App\Enums\TaxTreatment;

/**
 * The commission base, built from frozen order-item snapshots, with the
 * components preserved so the base is re-derivable from the audit row.
 */
final readonly class CommissionBase
{
    public function __construct(
        public string $lineGross,
        public string $lineTax,
        public string $lineNet,
        public string $shippingShare,
        public string $base,
        public TaxTreatment $taxTreatment,
        public bool $includeShipping,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'line_gross' => $this->lineGross,
            'line_tax' => $this->lineTax,
            'line_net' => $this->lineNet,
            'shipping_share' => $this->shippingShare,
            'base' => $this->base,
            'tax_treatment' => $this->taxTreatment->value,
            'include_shipping' => $this->includeShipping,
        ];
    }
}
