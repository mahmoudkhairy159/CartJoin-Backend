<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Discovery;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['approved' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'min:1'], 'source_hash' => [Rule::requiredIf($this->route('product') !== null), 'nullable', 'string', 'regex:/^[a-f0-9]{64}$/'], 'notes' => ['required', 'string', 'min:10', 'max:2000'], 'tenant_id' => ['prohibited']];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
