<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class QueueBostaBookingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'district_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,80}$/D'],
            'size' => ['required', Rule::in(['SMALL', 'MEDIUM', 'LARGE'])],
        ];
    }
}
