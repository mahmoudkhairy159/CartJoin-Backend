<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TopicSubscriptionRequest extends BaseFormRequest
{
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
