<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Invoice\App\Enums\InvoiceStatus;

abstract class InvoiceListRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', 'integer', Rule::in(InvoiceStatus::getValues())],
            ...ListDateRange::rules('issuedAtRange'),
        ];
    }

    public function after(): array
    {
        return [static fn (Validator $validator) => ListDateRange::validate($validator, 'issuedAtRange')];
    }
}
