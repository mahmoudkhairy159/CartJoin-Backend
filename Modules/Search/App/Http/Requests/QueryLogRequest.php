<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

abstract class QueryLogRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['zeroResultsOnly'] ?? null)) {
            $value = $data['zeroResultsOnly'];
            $data['zeroResultsOnly'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string'],
            'tenantId' => ['nullable', 'required_with:tenant_id', 'integer', 'min:1', 'same:tenant_id'],
            'zeroResultsOnly' => ['sometimes', 'boolean'],
            ...ListDateRange::rules(),
        ];
    }

    public function filters(): array
    {
        return array_filter(parent::filters(), static fn ($value) => $value !== null && $value !== '' && $value !== false);
    }
}
