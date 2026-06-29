<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\Contacts;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Models\ContactMessage;

class UpdateContactStatusRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(ContactMessage::getAvailableStatus())],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
