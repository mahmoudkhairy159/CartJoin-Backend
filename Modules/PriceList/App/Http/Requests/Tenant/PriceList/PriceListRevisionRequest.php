<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class PriceListRevisionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['expected_revision' => ['sometimes', 'required', 'integer', 'min:1']];
    }

    public function expectedRevision(): ?int
    {
        $revision = $this->validated('expected_revision');

        return $revision === null ? null : (int) $revision;
    }
}
