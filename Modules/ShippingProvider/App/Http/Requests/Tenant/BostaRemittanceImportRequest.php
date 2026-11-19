<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BostaRemittanceImportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $amount = ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D'];

        return [
            'binding_id' => ['required', 'integer', 'min:1'],
            'tenant_id' => ['prohibited'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:tracking_number,transfer_reference,collected_amount,fee_amount,net_amount,transferred_at'],
            'rows.*.tracking_number' => ['required', 'string', 'regex:/^[0-9A-Za-z][0-9A-Za-z._-]{0,89}$/D'],
            'rows.*.transfer_reference' => ['required', 'string', 'max:120'],
            'rows.*.collected_amount' => $amount,
            'rows.*.fee_amount' => $amount,
            'rows.*.net_amount' => $amount,
            'rows.*.transferred_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Africa/Cairo')->toDateString()],
        ];
    }
}
