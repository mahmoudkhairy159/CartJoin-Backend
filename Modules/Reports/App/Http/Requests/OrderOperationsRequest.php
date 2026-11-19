<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Reports\App\Support\OrderOperationsPeriod;

final class OrderOperationsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'],
            'tenant_id' => ['prohibited'], 'vendor_id' => ['prohibited'], 'user_id' => ['prohibited']];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->request->has('tenantId') || $this->json()->has('tenantId')) {
                $validator->errors()->add('tenantId', __('reports::app.operations.query-scope-only'));
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            try {
                OrderOperationsPeriod::fromInput($this->only(['from', 'to']));
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
