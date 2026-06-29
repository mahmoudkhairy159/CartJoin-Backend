<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\User\Contacts;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreContactMessageRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ];
    }
}
