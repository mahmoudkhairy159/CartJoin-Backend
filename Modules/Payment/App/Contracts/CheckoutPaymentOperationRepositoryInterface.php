<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Invoice\App\Models\Invoice;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\CheckoutPaymentOperation;
use Modules\Payment\App\Models\PaymentIntent;

interface CheckoutPaymentOperationRepositoryInterface
{
    public function stage(Invoice $invoice, ?string $provider, string $amount): void;

    public function reserve(Invoice $invoice, PaymentGatewayProvider $provider, string $amount, ?int $retryAfter): ?CheckoutPaymentOperation;

    public function current(Invoice $invoice): ?CheckoutPaymentOperation;

    public function blockUnallocated(Invoice $invoice): void;

    public function assignIntent(CheckoutPaymentOperation $operation, PaymentIntent $intent): void;
}
