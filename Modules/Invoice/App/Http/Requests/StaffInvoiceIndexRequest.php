<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\Invoice\App\Enums\InvoiceSeries;

final class StaffInvoiceIndexRequest extends InvoiceListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('tenantId', 'userId', 'orderId'),
            'series' => ['nullable', Rule::enum(InvoiceSeries::class)],
            'invoiceableType' => ['nullable', 'string', 'max:255'],
            'orderReference' => ['nullable', 'string', 'max:100'],
            'orderState' => ['nullable', Rule::in(['open', 'delivered', 'cancelled', 'returnable'])],
            'purchaseSearch' => ['nullable', 'string', 'max:100'],
        ];
    }
}
