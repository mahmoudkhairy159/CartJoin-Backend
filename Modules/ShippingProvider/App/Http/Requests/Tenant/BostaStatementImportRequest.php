<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\ShippingProvider\App\Enums\BostaStatementEntryType;
use Modules\ShippingProvider\App\Services\BostaStatementService;

final class BostaStatementImportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $reference = ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$/D'];

        return [
            'version' => ['required', 'integer', Rule::in(BostaStatementService::VERSION)],
            'binding_id' => ['required', 'integer', 'min:1'],
            'tenant_id' => ['prohibited'],
            'statement_reference' => $reference,
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:line_reference,tracking_number,occurred_at,currency,type,amount'],
            'rows.*.line_reference' => [...$reference, 'distinct:strict'],
            'rows.*.tracking_number' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,89}$/D'],
            'rows.*.occurred_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Africa/Cairo')->toDateString()],
            'rows.*.currency' => ['required', 'string', Rule::in('EGP')],
            'rows.*.type' => ['required', 'string',
                Rule::in(array_map(fn (BostaStatementEntryType $type): string => $type->wireName(), BostaStatementEntryType::cases()))],
            'rows.*.amount' => ['required', 'string', 'regex:/^-?(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($validator->validated()['rows'] as $index => $row) {
                $type = BostaStatementEntryType::fromWire($row['type']);
                $amount = bccomp($row['amount'], '0', 2);
                if ($type !== BostaStatementEntryType::ADJUSTMENT
                    && ($amount < 0 || str_starts_with($row['amount'], '-') || ($amount === 0 && $type !== BostaStatementEntryType::FEE))) {
                    $validator->errors()->add("rows.{$index}.amount", __('shippingprovider::bosta.statement-amount'));
                }
            }
        }];
    }
}
