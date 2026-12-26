<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListColorsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'title' => ['nullable', 'string', 'max:2048'],
            'code' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
