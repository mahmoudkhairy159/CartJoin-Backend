<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class CmsPageRevisionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['revision' => ['sometimes', 'required', 'integer', 'min:0']];
    }

    public function expectedRevision(): ?int
    {
        return $this->has('revision') ? (int) $this->validated('revision') : null;
    }
}
