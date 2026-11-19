<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class PriceListCsvRevisionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['expected_revision' => ['required', 'integer', 'min:1']];
    }

    public function expectedRevision(): int
    {
        return (int) $this->validated('expected_revision');
    }
}
