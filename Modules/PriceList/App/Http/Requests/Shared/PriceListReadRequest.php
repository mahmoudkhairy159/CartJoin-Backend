<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Shared;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;

abstract class PriceListReadRequest extends ListQueryRequest
{
    protected const REQUIRES_DRAFT = false;

    protected const FLAG = null;

    public function validationData(): array
    {
        $data = parent::validationData();
        $flag = static::FLAG;
        if ($flag !== null && is_string($data[$flag] ?? null) && $data[$flag] !== '') {
            // Preserve the URL spellings accepted by Request::boolean(), but reject unknown values.
            $data[$flag] = filter_var($data[$flag], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $data[$flag];
        }

        return $data;
    }

    protected function failedValidation(Validator $validator): void
    {
        // A rejected query must not turn a missing or foreign list into a 422.
        // Successful reads already enforce visibility, so never repeat their lookup.
        $id = $this->route('id');
        if ($id !== null) {
            $this->container->make(PriceListServiceInterface::class)->assertReadable((int) $id, static::REQUIRES_DRAFT);
        }

        parent::failedValidation($validator);
    }
}
