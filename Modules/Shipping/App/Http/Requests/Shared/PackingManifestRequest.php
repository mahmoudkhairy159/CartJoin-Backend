<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Shared;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PackingManifestRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->isMethod('GET') ? $this->query->all() : ($this->isJson() ? $this->json()->all() : $this->request->all());
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return $this->route()?->getActionMethod() === 'events' ? ['before_id' => 'sometimes|integer|min:1'] : [];
        }
        $rules = ['idempotency_key' => 'required|uuid', 'expected_revision' => 'required|integer|min:1',
            'content_fingerprint' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'message' => 'required|string|min:10|max:4000'];
        if ($this->route()?->getActionMethod() === 'confirmPhysical') {
            $rules += ['shipment_id' => 'required|integer|min:1', 'physical_status' => 'required|integer|in:4,6,7',
                'occurred_at' => 'required|date_format:Y-m-d\\TH:i:sP', 'is_test' => 'required|boolean'];
        } elseif ($this->route()?->getActionMethod() === 'save') {
            $rules += ['allocations' => 'present|array|max:2000', 'allocations.*' => 'array:shipment_id,order_item_id,quantity',
                'allocations.*.shipment_id' => 'required|integer|min:1', 'allocations.*.order_item_id' => 'required|integer|min:1',
                'allocations.*.quantity' => 'required|integer|min:1'];
        } elseif ($this->route()?->getActionMethod() === 'voidParcel') {
            $rules['shipment_id'] = 'required|integer|min:1';
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $known = array_filter(array_keys($this->rules()), fn ($key) => ! str_contains($key, '.'));
            foreach (array_diff(array_keys($this->validationData()), $known) as $field) {
                $validator->errors()->add($field, __('shipping::app.fulfillment.errors.scope'));
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['success' => false, 'errors' => $validator->errors(),
            'message' => __('basemodule::app.validation-error-message'), 'statusCode' => 422], 422));
    }
}
