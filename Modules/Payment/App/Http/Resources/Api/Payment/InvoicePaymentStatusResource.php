<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Api\Payment;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * BE-3: lightweight polling payload for the buyer's payment-return page
 * (`GET …/invoices/{invoice}/payment-status`, user and guest surfaces).
 * The underlying resource is the array built by
 * PaymentServiceInterface::invoicePaymentStatus().
 *
 * @property array $resource
 */
class InvoicePaymentStatusResource extends JsonResource
{
    /**
     * @return array{invoice_id: int, invoice_status: string, invoice_number: ?string, payment_status: ?string, amount_due: string, currency_code: ?string, can_retry: bool, retry_deadline: ?string}
     */
    public function toArray($request): array
    {
        return [
            'invoice_id' => (int) $this->resource['invoice_id'],
            'invoice_status' => (string) $this->resource['invoice_status'],
            'invoice_number' => $this->resource['invoice_number'],
            'payment_status' => $this->resource['payment_status'],
            'amount_due' => (string) $this->resource['amount_due'],
            'currency_code' => $this->resource['currency_code'],
            'can_retry' => (bool) $this->resource['can_retry'],
            'retry_deadline' => $this->resource['retry_deadline'],
        ];
    }
}
