<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListNotificationsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('userId'),
            'userType' => ['nullable', 'string'],
            'isBroadcast' => ['nullable', 'in:1,0,true,false,yes,no,on,off'],
            'readAt' => ['nullable', 'string'],
            'createdAtRange' => ['sometimes', 'array:0,1,from,to', 'max:2'],
            'createdAtRange.*' => ['nullable', 'string', 'date'],
            ...$this->selectionRules('channel'),
            ...$this->selectionRules('type'),
            ...$this->selectionRules('status'),
            ...$this->selectionRules('topicId', 'integer'),
        ];
    }

    private function selectionRules(string $key, string $type = 'string'): array
    {
        if (is_array($this->validationData()[$key] ?? null)) {
            return [$key => ['array', 'list'], $key.'.*' => ['required', $type]];
        }

        return [$key => ['nullable', $type]];
    }
}
