<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant;

use App\Support\ApiPagination;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\FlaggedListQueryRequest;

abstract class SortableShippingListRequest extends FlaggedListQueryRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'sortBy' => ['nullable', 'string', 'max:128'],
            'sortDirection' => ['nullable', 'string', 'max:16'],
        ];
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'));
    }

    public function sortBy(array $allowed): ?string
    {
        $column = Str::snake((string) $this->validated('sortBy'));

        return in_array($column, $allowed, true) ? $column : null;
    }

    public function sortDirection(): string
    {
        return strtolower((string) $this->validated('sortDirection')) === 'asc' ? 'asc' : 'desc';
    }
}
