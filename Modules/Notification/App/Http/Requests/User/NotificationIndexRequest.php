<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Notification\App\Support\InboxCategory;

class NotificationIndexRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $read = $this->input('read');
        if (is_scalar($read)) {
            $this->merge(['read' => filter_var($read, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $read]);
        }
    }

    public function rules(): array
    {
        return [
            'read' => ['nullable', 'boolean'],
            'channel' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'string', Rule::in(['pending', 'sent', 'failed'])],
            'category' => ['nullable', 'string', Rule::in(InboxCategory::values())],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
