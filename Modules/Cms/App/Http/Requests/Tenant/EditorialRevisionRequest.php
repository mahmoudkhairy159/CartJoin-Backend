<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\RespondsWithEditorialValidationErrors;

final class EditorialRevisionRequest extends BaseFormRequest
{
    use RespondsWithEditorialValidationErrors;

    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:0']];
    }

    public function expectedRevision(): int
    {
        return (int) $this->validated('revision');
    }
}
