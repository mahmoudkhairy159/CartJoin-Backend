<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RecoverBostaReturnPickupRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tracking_number' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,90}$/D'],
            'revision' => ['required', 'integer', 'between:1,4294967295'],
        ];
    }
}
