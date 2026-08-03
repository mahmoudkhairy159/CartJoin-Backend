<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AddNoteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
        ];
    }
}
