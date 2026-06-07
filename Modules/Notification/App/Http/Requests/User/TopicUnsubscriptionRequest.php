<?php

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class TopicUnsubscriptionRequest extends FormRequest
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
        return [
            'topic_key' => ['required', 'string', 'max:191'],
        ];
    }
}


