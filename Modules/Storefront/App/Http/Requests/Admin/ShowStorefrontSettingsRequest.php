<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Admin;

use App\Support\FilterKeys;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ShowStorefrontSettingsRequest extends BaseFormRequest
{
    use ApiResponseTrait;

    public function validationData(): array
    {
        $data = FilterKeys::normalize($this->query());
        foreach (['tenant_id', 'tenantId'] as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && ctype_digit($data[$key])) {
                $data[$key] = ltrim($data[$key], '0');
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['required', 'integer', 'min:1', 'same:tenantId']];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException($this->errorResponse(
            $validator->errors()->toArray(), __('storefront::app.settings.tenant-id-required'), 422,
        ));
    }
}
