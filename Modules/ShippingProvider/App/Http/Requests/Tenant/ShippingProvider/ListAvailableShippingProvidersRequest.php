<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListAvailableShippingProvidersRequest extends ListQueryRequest
{
    public function searchTerm(): string
    {
        return trim((string) $this->validated('search'));
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'), 100);
    }
}
