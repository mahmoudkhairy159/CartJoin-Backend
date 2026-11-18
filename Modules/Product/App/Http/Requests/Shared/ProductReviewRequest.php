<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Shared;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ProductReviewRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->isMethod('GET') ? $this->query->all() : ($this->isJson() ? $this->json()->all() : $this->request->all());
    }

    public function rules(): array
    {
        if ($this->route()?->getActionMethod() === 'unpublish') {
            return [];
        }
        if ($this->isMethod('GET')) {
            return $this->route()?->getActionMethod() === 'events' ? ['before_id' => 'sometimes|integer|min:1'] : [];
        }

        return ['idempotency_key' => 'required|uuid', 'expected_revision' => 'required|integer|min:1',
            'content_fingerprint' => 'required|string|size:64|regex:/^[a-f0-9]{64}$/D', 'message' => 'required|string|min:10|max:4000'];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            foreach (array_diff(array_keys($this->validationData()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, __('product::app.review.errors.scope'));
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['success' => false, 'errors' => $validator->errors(),
            'message' => __('basemodule::app.validation-error-message'), 'statusCode' => 422], 422));
    }
}
