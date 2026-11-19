<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use Modules\Payment\App\Reconciliation\ReconciliationCase;

final class RefundReconciliationCase extends ReconciliationCase
{
    protected $table = 'refund_reconciliation_cases';

    public function area(): string
    {
        return 'refund';
    }
}
