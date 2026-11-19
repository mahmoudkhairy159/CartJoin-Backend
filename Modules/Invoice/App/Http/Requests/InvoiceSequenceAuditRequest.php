<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Invoice\App\Enums\InvoiceSequenceExceptionKind;
use Modules\Invoice\App\Enums\InvoiceSeries;

final class InvoiceSequenceAuditRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => $this->routeIs('admin-api.*') ? ['sometimes', 'nullable', 'integer', 'min:1'] : ['prohibited'],
            'series' => ['sometimes', Rule::enum(InvoiceSeries::class)],
            'period' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D'],
            'kind' => ['sometimes', Rule::in(array_map(fn (InvoiceSequenceExceptionKind $kind) => $kind->wireName(), InvoiceSequenceExceptionKind::cases()))],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
