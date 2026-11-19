<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface OrderReplacementInterface
{
    /**
     * Called from the return transaction after locking and validating the inspected return.
     *
     * @param  array<int, int>  $quantities  Inspected quantity by original order item ID
     */
    public function place(int $tenantId, int $originalOrderId, int $returnId, array $quantities, TenantAdmin $actor): Order;
}
