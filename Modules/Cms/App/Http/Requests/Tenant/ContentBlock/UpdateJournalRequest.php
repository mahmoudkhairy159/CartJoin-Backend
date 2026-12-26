<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\ContentBlock;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\RespondsWithEditorialValidationErrors;

final class UpdateJournalRequest extends BaseFormRequest
{
    use RespondsWithEditorialValidationErrors;

    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array', 'list', 'max:12'],
            'blocks.*' => ['array:block_id,sort_order'],
            'blocks.*.block_id' => ['required', 'integer', 'distinct', 'min:1'],
            'blocks.*.sort_order' => ['sometimes', 'integer', 'min:0', 'max:99999'],
        ];
    }
}
