<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Discovery;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class PublicDirectoryRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'cursor' => ['nullable', 'integer', 'min:0'],
            'after' => ['nullable', 'integer', 'min:0'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function cursor(): int
    {
        return (int) ($this->validated('cursor') ?? $this->validated('after') ?? 0);
    }

    public function perPage(): int
    {
        return min(24, ApiPagination::limit($this->validated('per_page'), 24));
    }

    public function searchTerm(): string
    {
        return (string) $this->validated('q');
    }
}
