<?php

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NotificationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('read')) {
            $read = filter_var($this->input('read'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $this->merge(['read' => $read]);
        }

        if ($this->has('per_page')) {
            $this->merge(['per_page' => (int) $this->input('per_page')]);
        }

        if ($this->has('channel')) {
            $this->merge(['channel' => trim((string) $this->input('channel'))]);
        }

        if ($this->has('search')) {
            $this->merge(['search' => trim((string) $this->input('search'))]);
        }
    }

    public function rules(): array
    {
        return [
            'read' => ['nullable', 'boolean'],
            'channel' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'string', Rule::in(['pending', 'sent', 'failed'])],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}


