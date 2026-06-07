<?php

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TopicSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('topic_key')) {
            $this->merge(['topic_key' => trim((string) $this->input('topic_key'))]);
        }
    }

    public function rules(): array
    {
        $channels = array_keys(config('notification.drivers', []));

        return [
            'topic_key' => ['required', 'string', 'max:191'],
            'channels' => ['nullable', 'array', 'min:1'],
            'channels.*' => [
                'string',
                Rule::in($channels),
            ],
        ];
    }
}


