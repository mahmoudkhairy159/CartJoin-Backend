<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Invoice\App\Models\Invoice;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\CheckoutPaymentOperation;

interface CheckoutPaymentOperationRepositoryInterface
{
    public function stage(Invoice $invoice, ?string $provider, string $amount): void;

    public function reserve(Invoice $invoice, PaymentGatewayProvider $provider, string $amount, ?int $retryAfter): ?CheckoutPaymentOperation;

    public function current(Invoice $invoice): ?CheckoutPaymentOperation;

    public function blockUnallocated(Invoice $invoice): void;
}
