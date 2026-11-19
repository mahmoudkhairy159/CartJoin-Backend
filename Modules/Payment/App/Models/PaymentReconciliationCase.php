<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use Modules\Payment\App\Reconciliation\ReconciliationCase;

final class PaymentReconciliationCase extends ReconciliationCase
{
    protected $table = 'payment_reconciliation_cases';

    public function area(): string
    {
        return 'payment';
    }
}
