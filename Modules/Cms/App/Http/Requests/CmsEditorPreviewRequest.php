<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Contracts\CmsEditorPreviewInterface;
use Modules\Cms\App\Traits\RespondsWithEditorialValidationErrors;

final class CmsEditorPreviewRequest extends BaseFormRequest
{
    use RespondsWithEditorialValidationErrors;

    public function rules(): array
    {
        $id = ['required', 'integer', 'min:1'];

        return [
            'kind' => ['required', 'string', Rule::in(array_keys(CmsEditorPreviewInterface::PERMISSIONS))],
            'id' => $this->routeIs('tenant-api.cms.editor-preview') ? ['sometimes', ...$id] : $id,
        ];
    }
}
