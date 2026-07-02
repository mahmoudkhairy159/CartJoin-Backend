<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Http\Requests\Admin\ContactMessages;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;

class UpdateContactStatusRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(ContactMessageStatus::values())],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:admins,id'],
        ];
    }
}
