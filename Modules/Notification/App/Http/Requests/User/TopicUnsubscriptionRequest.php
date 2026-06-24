<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TopicUnsubscriptionRequest extends BaseFormRequest
{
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
