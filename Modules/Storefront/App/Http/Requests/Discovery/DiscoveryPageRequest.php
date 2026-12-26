<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Discovery;

use App\Support\ApiPagination;
use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

abstract class DiscoveryPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'), 20);
    }
}
