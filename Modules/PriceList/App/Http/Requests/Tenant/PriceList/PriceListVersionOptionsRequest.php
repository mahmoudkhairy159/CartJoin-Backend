<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Http\Requests\Shared\PriceListPageRequest;

final class PriceListVersionOptionsRequest extends PriceListPageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['search' => ['nullable', 'string', 'max:500']];
    }

    public function searchTerm(): string
    {
        return trim((string) $this->validated('search', ''));
    }
}
