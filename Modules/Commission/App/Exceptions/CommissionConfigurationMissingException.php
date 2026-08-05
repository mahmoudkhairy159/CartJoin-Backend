<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class CommissionConfigurationMissingException extends CommissionConfigurationException
{
    public static function forVendor(int $tenantId, int $vendorId): self
    {
        return new self(__('commission::app.errors.configuration-missing').' [tenant='.$tenantId.', vendor='.$vendorId.']');
    }
}
