<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class DeliveryExceptionCommandRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'action' => ['required', 'in:report_attempt,acknowledge'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'exception_id' => ['required_if:action,acknowledge', 'prohibited_if:action,report_attempt', 'integer', 'min:1'],
        ];
    }
}
