<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Enums\CmsPageStatus;

/**
 * Body of the generic status endpoint. The dedicated publish/archive routes
 * carry no body at all — this backs `PATCH /cms/pages/{id}/status`, which
 * also covers restoring an archived page to draft.
 */
class TransitionCmsPageStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in(CmsPageStatus::getValues())],
        ];
    }
}
