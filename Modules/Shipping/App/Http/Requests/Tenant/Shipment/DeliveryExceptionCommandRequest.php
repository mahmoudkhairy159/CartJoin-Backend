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
            'action' => ['required', 'in:report_attempt,acknowledge,record_retry,assign_review,resolve_review'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'exception_id' => ['required_unless:action,report_attempt', 'prohibited_if:action,report_attempt', 'integer', 'min:1'],
            'follow_up_at' => ['required_if:action,record_retry,assign_review', 'prohibited_unless:action,record_retry,assign_review',
                'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D'],
            'assigned_to_id' => ['prohibited_unless:action,assign_review', 'integer', 'min:1'],
        ];
    }
}
