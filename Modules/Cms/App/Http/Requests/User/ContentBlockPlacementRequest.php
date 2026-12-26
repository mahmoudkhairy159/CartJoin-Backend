<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ContentBlockPlacementRequest extends BaseFormRequest
{
    use ApiResponseTrait;

    public function validationData(): array
    {
        return $this->query->all();
    }

    public function rules(): array
    {
        return ['placement' => ['bail', 'nullable', 'string', 'in:journal']];
    }

    protected function failedValidation(Validator $validator): void
    {
        // This storefront route treats an unknown placement like a missing block.
        throw new HttpResponseException(
            $this->errorResponse([], __('cms::app.content-blocks.not-found'), 404)
                ->header('Cache-Control', 'private, no-store')
        );
    }
}
