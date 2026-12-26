<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class AuditFiltersRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string'],
            'event' => ['sometimes', 'nullable', 'string'],
            'subjectType' => ['sometimes', 'nullable', 'string'],
            'subjectId' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'causerType' => ['sometimes', 'nullable', 'string'],
            'causerId' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ...ListDateRange::rules(),
        ];
    }

    public function after(): array
    {
        return [ListDateRange::validate(...)];
    }

    public function filters(): array
    {
        return $this->safe()->except(['page', 'per_page']);
    }

    protected function paginationRules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
