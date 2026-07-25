<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TopicIndexRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', 'max:191'],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
