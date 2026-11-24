<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Http\Request;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Subscription\App\Models\SubscriptionInvoice;

interface LiveSubscriptionPaymentInterface
{
    public function createSession(int $tenantId, int $invoiceId, TenantAdmin $actor): array;

    public function handlePaymobCallback(Request $request): void;

    public function processObservation(int $id): void;

    public function retryObservations(): void;

    public function reconcile(int $tenantId, int $invoiceId): SubscriptionInvoice;
}
