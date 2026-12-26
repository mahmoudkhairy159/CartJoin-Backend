<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Requests\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListBrandsRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['search'] ?? null)) {
            $data['search'] = mb_substr(trim($data['search']), 0, 100);
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string', 'max:100'],
            'name_initial' => ['nullable', 'string', 'regex:/^\p{L}$/u'],
            'sort' => ['nullable', 'string', Rule::in(['name', 'sort_order'])],
        ];
    }
}
