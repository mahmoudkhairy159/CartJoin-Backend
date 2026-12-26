<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\ContentBlock;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\RespondsWithEditorialValidationErrors;

final class PreviewContentBlocksRequest extends BaseFormRequest
{
    use RespondsWithEditorialValidationErrors;

    public function rules(): array
    {
        return [
            'ids' => ['sometimes', 'array', 'list', 'max:12'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'locale' => ['sometimes', 'required', Rule::in(['en', 'ar'])],
        ];
    }

    /** @return list<array{block_id: int, sort_order: int}> */
    public function placements(): array
    {
        $placements = [];
        foreach ($this->validated('ids', []) as $position => $id) {
            $placements[] = ['block_id' => (int) $id, 'sort_order' => $position];
        }

        return $placements;
    }
}
